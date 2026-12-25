<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Mail;
use Throwable;

class StripeAlert extends Model
{
    public const UPDATED_AT = null;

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

        $email = (string) CompanySetting::current()->accountant_email;

        if ($email === '') {
            return;
        }

        try {
            Mail::raw($message, function ($mail) use ($email, $kind) {
                $mail->to($email)->subject('Carmaxing '.$kind);
            });
        } catch (Throwable) {
            // The alert row is already saved for the admin page.
        }
    }
}
