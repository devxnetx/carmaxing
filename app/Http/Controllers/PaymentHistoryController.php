<?php

namespace App\Http\Controllers;

use App\Models\ListingPromotion;
use App\Services\Promotions\PromotionInvoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PaymentHistoryController extends Controller
{
    public function __construct(private PromotionInvoice $invoices) {}

    public function index(): View
    {
        return view('payments.index', [
            'payments' => $this->invoices->history(auth()->user()),
        ]);
    }

    public function invoice(Request $request, ListingPromotion $promotion): Response
    {
        $user = $request->user();
        $allowed = ($user && ($user->id === $promotion->user_id || $user->isAdmin()))
            || $request->hasValidSignature();

        abort_unless($allowed && $promotion->status === ListingPromotion::ACTIVE, 404);

        $this->invoices->issue($promotion);
        $promotion->refresh()->load(['user.company', 'listing']);

        return Pdf::loadView('payments.invoice', [
            'promotion' => $promotion,
            'seller' => config('invoicing.seller'),
        ])->setPaper('a4')->download('invoice-'.$promotion->invoice_number.'.pdf');
    }
}
