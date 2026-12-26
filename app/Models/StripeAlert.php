<?php

namespace App\Models;

use App\Mail\TeamNoticeMail;
use App\Support\WebsiteManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Mail;
use Throwable;

class StripeAlert extends Model
{
    public const UPDATED_AT = null;

    /** Work for the person who runs the site, not for the accountant. */
    private const FOR_MANAGER = ['transfer_too_small', 'transfer_unmatched', 'withdrawal_mail_failed'];

    protected $fillable = [
        'kind',
        'stripe_id',
        'user_id',
        'invoice_id',
        'amount_cents',
        'message',
    ];

    public static function notify(string $kind, ?string $stripeId, string $message, ?int $userId = null, ?int $invoiceId = null, ?int $amountCents = null): void
    {
        $exists = self::query()
            ->where('kind', $kind)
            ->where('stripe_id', $stripeId)
            ->exists();

        if ($exists) {
            return;
        }

        self::query()->create([
            'kind' => $kind,
            'stripe_id' => $stripeId,
            'user_id' => $userId,
            'invoice_id' => $invoiceId,
            'amount_cents' => $amountCents,
            'message' => $message,
        ]);

        $accountant = (string) CompanySetting::current()->accountant_email;
        $emails = array_values(array_unique(array_filter(match (true) {
            in_array($kind, self::FOR_MANAGER, true) => [WebsiteManager::email()],
            str_starts_with($kind, 'vat_') => [WebsiteManager::email(), $accountant],
            default => [$accountant],
        })));

        if ($emails === []) {
            return;
        }

        try {
            foreach ($emails as $email) {
                Mail::to($email)->locale('bg')->send(new TeamNoticeMail(
                    __('emails.alerts', ['kind' => $kind], 'bg'),
                    __('emails.team.alert_title', [], 'bg'),
                    $message,
                    route('admin.billing.index'),
                ));
            }
        } catch (Throwable) {
            // The alert row is already saved for the admin page.
        }
    }
}
