<?php

namespace App\Services\Emails;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;
use Throwable;

/** One email to one person from a long list. A bad address must not stop the rest of the list. */
class BulkMail
{
    /** @param  \Closure(): Mailable  $mail  Called again for the second try. */
    public static function send(User|string $to, \Closure $mail): bool
    {
        try {
            Mail::to($to)->send($mail());

            return true;
        } catch (Throwable $exception) {
            // The mail service refuses emails that come too fast. A second later it takes them again.
            if (! preg_match('/too many requests|rate limit/i', $exception->getMessage())) {
                report($exception);

                return false;
            }
        }

        Sleep::for(1)->second();

        try {
            Mail::to($to)->send($mail());

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }
}
