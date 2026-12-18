<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ListingPromotion;
use App\Models\PromotionPlan;
use App\Services\Promotions\PromotionInvoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PromotionPlanController extends Controller
{
    public function __construct(private PromotionInvoice $invoices) {}

    public function index(): View
    {
        $payments = ListingPromotion::query()
            ->with(['listing.brand', 'listing.model', 'user.company'])
            ->orderByDesc('id')
            ->get();

        foreach ($payments as $payment) {
            $this->invoices->issue($payment);
        }

        $sponsorships = $payments
            ->filter(fn (ListingPromotion $payment) => $payment->isPaid() && $payment->ends_at?->isFuture())
            ->sortBy(fn (ListingPromotion $payment) => $payment->ends_at?->getTimestamp() ?? 0)
            ->values();

        return view('admin.sales', [
            'plans' => PromotionPlan::query()->orderByDesc('priority')->orderBy('price_cents')->get(),
            'payments' => $payments,
            'sponsorships' => $sponsorships,
        ]);
    }

    public function create(): View
    {
        return view('admin.sales-create');
    }

    public function store(Request $request): RedirectResponse
    {
        PromotionPlan::query()->create($this->validated($request));

        return redirect()->route('admin.sales')->with('success', __('admin.plan_saved'));
    }

    public function edit(PromotionPlan $plan): View
    {
        return view('admin.sales-edit', [
            'plan' => $plan,
        ]);
    }

    public function update(Request $request, PromotionPlan $plan): RedirectResponse
    {
        $plan->update($this->validated($request));

        return redirect()->route('admin.sales')->with('success', __('admin.plan_saved'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'numeric', 'min:0.5', 'max:10000'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:365'],
            'border_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'priority' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'price_cents' => (int) round(((float) $data['price']) * 100),
            'currency' => 'EUR',
            'duration_days' => (int) $data['duration_days'],
            'border_color' => strtoupper($data['border_color']),
            'priority' => (int) $data['priority'],
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
