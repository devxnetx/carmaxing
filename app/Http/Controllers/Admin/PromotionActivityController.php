<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ListingPromotion;
use App\Services\Promotions\PromotionInvoice;
use Illuminate\View\View;

class PromotionActivityController extends Controller
{
    public const PER_PAGE = 20;

    public function __construct(private PromotionInvoice $invoices) {}

    public function sponsorships(): View
    {
        $sponsorships = ListingPromotion::query()
            ->with(['listing.brand', 'listing.model', 'user.company'])
            ->where('status', ListingPromotion::ACTIVE)
            ->where('ends_at', '>', now())
            ->orderBy('ends_at')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.sponsorships', [
            'sponsorships' => $sponsorships,
            'perPage' => self::PER_PAGE,
        ]);
    }

    public function payments(): View
    {
        $payments = ListingPromotion::query()
            ->with(['listing.brand', 'listing.model', 'user.company'])
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        foreach ($payments as $payment) {
            $this->invoices->issue($payment);
        }

        return view('admin.payments', [
            'payments' => $payments,
        ]);
    }
}
