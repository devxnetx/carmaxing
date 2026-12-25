<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\WalletRefund;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use App\Services\Promotions\PromotionCheckoutException;
use App\Services\Wallet\WalletRefundDesk;
use App\Services\Wallet\WalletRefundService;
use App\Services\Wallet\WalletTopupService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class BillingController extends Controller
{
    public const PER_PAGE = 20;

    public function __construct(
        private WalletRefundDesk $desk,
        private WalletTopupService $topups,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'show' => ['nullable', 'in:card,bank,refundable,refunded,test'],
        ]);
        $search = trim((string) ($filters['q'] ?? ''));
        $show = $filters['show'] ?? null;

        $invoices = Invoice::query()
            ->with('user.company')
            ->where('is_sample', false)
            ->when($show === 'card', fn ($query) => $query->where('payment_method', Invoice::CARD))
            ->when($show === 'bank', fn ($query) => $query->where('payment_method', Invoice::BANK_TRANSFER))
            ->when($show === 'refundable', fn ($query) => $query
                ->whereColumn('refunded_gross_cents', '<', 'gross_cents')
                ->where('issued_at', '>=', Carbon::now('Europe/Sofia')->subDays((int) config('invoicing.withdrawal_days'))->startOfDay()->utc()))
            ->when($show === 'refunded', fn ($query) => $query->where('refunded_gross_cents', '>', 0))
            ->when($show === 'test', fn ($query) => $query->where('is_test', true))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(fn ($query) => $query
                    ->where('number', 'like', $like)
                    ->orWhere('order_number', 'like', $like)
                    ->orWhere('customer_name', 'like', $like)
                    ->orWhere('customer_eik', 'like', $like)
                    ->orWhere('customer_email', 'like', $like)
                    ->orWhere('stripe_payment_intent_id', $search)
                    ->orWhere('stripe_charge_id', $search));
            })
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $start = Carbon::now('Europe/Sofia')->startOfMonth()->utc();
        // With Stripe test keys the totals show the test payments, or they would stay at zero.
        $test = CompanySetting::testMode();

        return view('admin.billing.index', [
            'invoices' => $invoices,
            'desk' => $this->desk,
            'search' => $search,
            'show' => $show,
            'testMode' => $test,
            'refunds' => WalletRefund::query()
                ->with(['invoice', 'user'])
                ->whereIn('status', WalletRefund::OPEN)
                ->oldest('id')
                ->get(),
            'proformas' => WalletTopup::query()
                ->with('user.company')
                ->where('payment_method', WalletTopup::BANK_TRANSFER)
                ->where('status', WalletTopup::PENDING)
                ->latest('id')
                ->get(),
            'stats' => [
                'received' => (int) Invoice::query()->where('is_sample', false)->where('is_test', $test)->where('issued_at', '>=', $start)->sum('gross_cents'),
                'refunded' => (int) CreditNote::query()->where('is_test', $test)->where('issued_at', '>=', $start)->sum('gross_cents'),
                'waiting' => (int) WalletTopup::query()
                    ->where('payment_method', WalletTopup::BANK_TRANSFER)
                    ->where('status', WalletTopup::PENDING)
                    ->sum('gross_cents'),
                'tests' => Invoice::query()->where('is_test', true)->exists(),
            ],
        ]);
    }

    /** For payments that Stripe took while the webhook was not working. */
    public function checkStripe(): RedirectResponse
    {
        $result = $this->topups->checkStripe(withCanceled: true);
        $message = trans_choice('admin.billing_check_found', $result['finished'], ['count' => $result['finished']]);

        return redirect()->route('admin.billing.index')->with(
            $result['failed'] > 0 ? 'error' : 'success',
            $result['failed'] > 0 ? $message.' '.__('admin.billing_check_failed', ['count' => $result['failed']]) : $message,
        );
    }

    public function show(Invoice $invoice): View
    {
        $invoice->load(['user.company', 'creditNotes', 'refunds.admin', 'topup']);

        return view('admin.billing.show', [
            'invoice' => $invoice,
            'refundable' => $this->desk->refundable($invoice),
            'open' => $this->desk->openRefund($invoice),
            'byHand' => $this->desk->needsBankReference($invoice),
            'stripeUrl' => $invoice->stripe_payment_intent_id
                ? 'https://dashboard.stripe.com/'.($invoice->is_test ? 'test/' : '').'payments/'.$invoice->stripe_payment_intent_id
                : null,
        ]);
    }

    public function refund(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:/^\d{1,6}([.,]\d{1,2})?$/'],
            'reason' => ['required', 'string', 'max:190'],
            'bank_reference' => ['nullable', 'string', 'max:100'],
            'confirmed' => ['accepted'],
        ]);
        $cents = (int) round((float) str_replace(',', '.', $data['amount']) * 100);

        return $this->run(
            $invoice,
            fn () => $this->desk->refund($invoice, $cents, $data['reason'], $request->user(), $data['bank_reference'] ?? null),
        );
    }

    public function complete(Request $request, WalletRefund $refund): RedirectResponse
    {
        $data = $request->validate(['bank_reference' => ['nullable', 'string', 'max:100']]);

        return $this->run(
            $refund->invoice,
            fn () => $this->desk->complete($refund, $request->user(), $data['bank_reference'] ?? null),
        );
    }

    public function received(Request $request, WalletTopup $topup): RedirectResponse
    {
        $data = $request->validate([
            'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Europe/Sofia')->toDateString()],
            'bank_reference' => ['required', 'string', 'max:100'],
        ]);

        try {
            $topup = $this->topups->markReceived($topup, Carbon::parse($data['received_on']), $data['bank_reference']);
        } catch (PromotionCheckoutException $exception) {
            return back()->with('error', __('messages.'.$exception->translationKey));
        }

        return redirect()->route('admin.billing.show', $topup->invoice_id)
            ->with('success', __('admin.billing_received_done', ['number' => $topup->invoice->number]));
    }

    public function cancelProforma(WalletTopup $topup): RedirectResponse
    {
        abort_unless($topup->isBankTransfer(), 404);
        $this->topups->cancelTopup($topup);

        return redirect()->route('admin.billing.index')->with('success', __('admin.billing_proforma_canceled', ['number' => $topup->proforma_number]));
    }

    public function resendInvoice(Invoice $invoice): RedirectResponse
    {
        $this->topups->sendInvoice($invoice);

        return $this->mailed($invoice->refresh());
    }

    public function resendCreditNote(CreditNote $creditNote, WalletRefundService $refunds): RedirectResponse
    {
        $refunds->send($creditNote);

        return $this->mailed($creditNote->refresh());
    }

    /** Every cent that went in or out of customer balances. */
    public function movements(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'reason' => ['nullable', 'string', 'max:40'],
        ]);
        $search = trim((string) ($filters['q'] ?? ''));
        $reason = $filters['reason'] ?? null;

        return view('admin.billing.movements', [
            'rows' => WalletTransaction::query()
                ->with(['user.company', 'listing'])
                ->when($reason, fn ($query) => $query->where('reason', $reason))
                ->when($search !== '', fn ($query) => $query->whereHas('user', function ($query) use ($search) {
                    $like = '%'.$search.'%';
                    $query->where(fn ($query) => $query
                        ->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhereHas('company', fn ($query) => $query->where('name', 'like', $like)->orWhere('eik', 'like', $like)));
                }))
                ->orderByDesc('id')
                ->paginate(self::PER_PAGE)
                ->withQueryString(),
            'search' => $search,
            'reason' => $reason,
            'reasons' => [
                WalletTransaction::TOPUP, WalletTransaction::REFUND, WalletTransaction::BOOST, WalletTransaction::BUMP,
                WalletTransaction::LISTING_RENEWAL, WalletTransaction::BANNER, WalletTransaction::AUCTION_RENEWAL,
            ],
        ]);
    }

    private function run(Invoice $invoice, \Closure $action): RedirectResponse
    {
        try {
            $refund = $action();
        } catch (PromotionCheckoutException $exception) {
            return redirect()->route('admin.billing.show', $invoice)->withInput()->with('error', __('messages.'.$exception->translationKey));
        }

        if ($refund->status !== WalletRefund::DONE) {
            return redirect()->route('admin.billing.show', $invoice)->with('error', __('admin.billing_refund_failed', ['error' => $refund->error]));
        }

        return redirect()->route('admin.billing.show', $invoice)->with('success', __('admin.billing_refund_done', [
            'amount' => Money::euros((int) $refund->gross_cents),
            'number' => $refund->creditNote?->number,
        ]));
    }

    private function mailed(Invoice|CreditNote $document): RedirectResponse
    {
        return $document->mail_failed_at
            ? back()->with('error', __('admin.accounting_mail_failed'))
            : back()->with('success', __('admin.accounting_mail_resent'));
    }
}
