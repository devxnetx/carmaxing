<?php

namespace App\Http\Controllers;

use App\Models\AdCampaign;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\ListingPromotion;
use App\Services\Accounting\FiscalDocument;
use App\Services\Promotions\PromotionInvoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PaymentHistoryController extends Controller
{
    public function __construct(
        private PromotionInvoice $invoices,
        private FiscalDocument $documents,
    ) {}

    public function index(): View
    {
        $user = auth()->user();

        return view('payments.index', [
            'invoices' => Invoice::query()
                ->where('user_id', $user->id)
                ->where('is_sample', false)
                ->with('creditNotes')
                ->orderByDesc('issued_at')
                ->get(),
            'payments' => $this->invoices->history($user),
            'campaigns' => AdCampaign::query()
                ->where('user_id', $user->id)
                ->where('status', AdCampaign::ACTIVE)
                ->whereNotNull('price_cents')
                ->where(function ($query) {
                    $query->whereNotNull('invoice_number')
                        ->orWhereNotNull('stripe_payment_intent_id');
                })
                ->orderByDesc('id')
                ->get(),
        ]);
    }

    public function invoice(Request $request, ListingPromotion $promotion): Response
    {
        $user = $request->user();
        $allowed = ($user && ($user->id === $promotion->user_id || $user->isAdmin()))
            || $request->hasValidSignature();

        abort_unless($allowed && $promotion->status === ListingPromotion::ACTIVE, 404);
        abort_unless($promotion->invoice_number || $promotion->stripe_payment_intent_id || $promotion->stripe_checkout_session_id, 404);

        $this->invoices->issue($promotion);
        $promotion->refresh()->load(['user.company', 'listing']);
        abort_unless($promotion->invoice_number, 404);

        return Pdf::loadView('payments.invoice', [
            'promotion' => $promotion,
            'seller' => CompanySetting::current()->seller(),
        ])->setPaper('a4')->download('invoice-'.$promotion->invoice_number.'.pdf');
    }

    public function topupInvoice(Request $request, Invoice $invoice): Response
    {
        $this->authorizeDocument($request, $invoice->user_id);

        return response($this->documents->invoicePdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$invoice->issued_at?->timezone('Europe/Sofia')->format('Y-m-d').'_INV-'.$invoice->number.'.pdf"',
        ]);
    }

    public function creditNote(Request $request, CreditNote $creditNote): Response
    {
        $this->authorizeDocument($request, $creditNote->user_id);
        $creditNote->loadMissing('invoice');

        return response($this->documents->creditNotePdf($creditNote), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$creditNote->issued_at?->timezone('Europe/Sofia')->format('Y-m-d').'_CN-'.$creditNote->number.'.pdf"',
        ]);
    }

    private function authorizeDocument(Request $request, int $ownerId): void
    {
        $user = $request->user();
        $allowed = ($user && ($user->id === $ownerId || $user->isAdmin()))
            || $request->hasValidSignature();

        abort_unless($allowed, 404);
    }
}
