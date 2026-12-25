<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\Promotions\PromotionCheckoutException;
use App\Services\Wallet\WalletRefundDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The online withdrawal function for private persons (чл. 52а ЗЗП). */
class WithdrawalController extends Controller
{
    public function __construct(private WalletRefundDesk $desk) {}

    public function show(Request $request, Invoice $invoice): View|RedirectResponse
    {
        $this->owned($request, $invoice);

        if (! $this->desk->canWithdraw($invoice)) {
            return redirect()->route('payments.index')->with('error', __('messages.withdraw_closed'));
        }

        return view('payments.withdraw', [
            'invoice' => $invoice,
            'amount' => $this->desk->refundable($invoice),
        ]);
    }

    public function store(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->owned($request, $invoice);

        try {
            $this->desk->withdraw($invoice);
        } catch (PromotionCheckoutException $exception) {
            return redirect()->route('payments.index')->with('error', __('messages.'.$exception->translationKey));
        }

        return redirect()->route('payments.index')->with('success', __('messages.withdraw_done', ['email' => $invoice->customer_email]));
    }

    private function owned(Request $request, Invoice $invoice): void
    {
        abort_unless((int) $invoice->user_id === (int) $request->user()->id, 404);
    }
}
