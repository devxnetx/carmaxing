<?php

namespace App\Http\Controllers;

use App\Models\StripeAlert;
use App\Models\WalletTopup;
use App\Services\Ads\AdCampaignCheckout;
use App\Services\Promotions\PromotionCheckout;
use App\Services\Wallet\WalletDisputeService;
use App\Services\Wallet\WalletPayoutService;
use App\Services\Wallet\WalletRefundDesk;
use App\Services\Wallet\WalletRefundService;
use App\Services\Wallet\WalletTopupService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Stripe\Webhook;

class StripeWebhookController extends Controller
{
    public function __construct(
        private PromotionCheckout $checkout,
        private AdCampaignCheckout $campaigns,
        private WalletTopupService $topups,
        private WalletRefundService $refunds,
        private WalletDisputeService $disputes,
        private WalletPayoutService $payouts,
        private WalletRefundDesk $desk,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $secret = config('services.stripe.webhook_secret');

        if (! is_string($secret) || $secret === '') {
            return response()->json(['message' => 'Stripe webhook is not configured.'], 503);
        }

        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                $secret,
            );
        } catch (\Throwable) {
            return response()->json(['message' => 'Invalid signature.'], 400);
        }

        return $this->handle($event);
    }

    public function handle(object $event): JsonResponse
    {
        $object = $event->data->object ?? null;

        if (! is_object($object)) {
            return response()->json(['received' => true]);
        }

        $paidSession = ($event->type === 'checkout.session.completed' && ($object->payment_status ?? null) === 'paid')
            || $event->type === 'checkout.session.async_payment_succeeded';

        if ($paidSession) {
            if ($this->meta($object, 'purpose') === 'wallet_topup') {
                $this->topups->confirm((string) $object->id);
            } else {
                $intent = $object->payment_intent ?? null;
                $paymentIntent = is_object($intent) ? ($intent->id ?? null) : ($intent ?: null);
                $this->checkout->activatePaidSession((string) $object->id, $paymentIntent ? (string) $paymentIntent : null);
                $this->campaigns->activatePaidSession((string) $object->id, $paymentIntent ? (string) $paymentIntent : null);
            }
        }

        if ($event->type === 'checkout.session.expired' || $event->type === 'checkout.session.async_payment_failed') {
            if ($this->meta($object, 'purpose') === 'wallet_topup') {
                $this->topups->cancel((string) $object->id);
            } else {
                $this->checkout->cancelSession((string) $object->id);
                $this->campaigns->cancelSession((string) $object->id);
            }
        }

        if ($event->type === 'payment_intent.succeeded' && $this->meta($object, 'purpose') === 'wallet_topup') {
            $topup = WalletTopup::query()->find($this->meta($object, 'wallet_topup_id'));

            if ($topup?->stripe_checkout_session_id) {
                $this->topups->confirm($topup->stripe_checkout_session_id);
            } elseif ($topup?->isBankTransfer()) {
                $this->topups->confirmIntent((string) $object->id);
            }
        }

        if ($event->type === 'payment_intent.partially_funded' && $this->meta($object, 'purpose') === 'wallet_topup') {
            $topup = WalletTopup::query()->find($this->meta($object, 'wallet_topup_id'));
            $left = Money::euros((int) ($object->amount_remaining ?? 0));
            StripeAlert::notify(
                'transfer_too_small',
                (string) ($event->id ?? $object->id),
                'Преводът по проформа '.$topup?->proforma_number.' е по-малък от нужното. Остават '.$left.'. Помолете клиента да преведе остатъка със същото основание.',
                $topup?->user_id,
            );
        }

        if ($event->type === 'cash_balance.funds_available') {
            StripeAlert::notify(
                'transfer_unmatched',
                (string) ($event->id ?? ''),
                'В Stripe има банков превод, който не е свързан с проформа. Отворете клиента '.$this->stringId($object->customer ?? null).' в Stripe и свържете парите с плащане или ги върнете.',
            );
        }

        if ($event->type === 'refund.failed') {
            StripeAlert::notify(
                'refund_failed',
                (string) ($object->id ?? ''),
                'Stripe не успя да върне парите по възстановяване '.($object->id ?? '').'. Кредитното известие вече е издадено, затова върнете сумата по друг начин и кажете на счетоводителя.',
            );
        }

        if ($event->type === 'charge.refunded') {
            $refundId = $this->refundId($object);
            $amount = (int) ($object->amount_refunded ?? 0);

            if ($refundId) {
                $intent = $object->payment_intent ?? null;
                $intentId = is_object($intent) ? ($intent->id ?? null) : $intent;
                $note = $this->refunds->apply(
                    (string) ($object->id ?? ''),
                    $amount,
                    $refundId,
                    is_string($intentId) ? $intentId : null,
                );

                if ($note) {
                    $this->desk->settle($note);
                }
            }
        }

        if ($event->type === 'charge.dispute.created') {
            $this->disputes->open(
                (string) ($object->id ?? ''),
                (int) ($object->amount ?? 0),
                $this->stringId($object->charge ?? null),
                $this->stringId($object->payment_intent ?? null),
            );
        }

        if ($event->type === 'charge.dispute.closed') {
            $this->disputes->close((string) ($object->id ?? ''), (string) ($object->status ?? ''));
        }

        if ($event->type === 'payout.paid') {
            $this->payouts->attach((string) ($object->id ?? ''));
        }

        return response()->json(['received' => true]);
    }

    private function meta(object $object, string $key): ?string
    {
        $metadata = $object->metadata ?? null;

        if (is_object($metadata) && isset($metadata->{$key})) {
            return (string) $metadata->{$key};
        }

        if (is_array($metadata) && isset($metadata[$key])) {
            return (string) $metadata[$key];
        }

        return null;
    }

    private function refundId(object $charge): ?string
    {
        $refunds = $charge->refunds->data ?? null;
        $first = is_array($refunds) ? ($refunds[0] ?? null) : null;
        $id = is_object($first) ? ($first->id ?? null) : (is_array($first) ? ($first['id'] ?? null) : null);

        if (is_string($id) && $id !== '') {
            return $id;
        }

        $amount = (int) ($charge->amount_refunded ?? 0);

        if ($amount < 1 || ! isset($charge->id)) {
            return null;
        }

        return 'refund-'.$charge->id.'-'.$amount;
    }

    private function stringId(mixed $value): ?string
    {
        if (is_object($value)) {
            $value = $value->id ?? null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }
}
