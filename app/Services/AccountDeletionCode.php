<?php

namespace App\Services;

use App\Mail\AccountDeletionCodeMail;
use Illuminate\Mail\Mailable;

/** A sign-in code can't delete an account, and a deletion code can't sign anyone in. */
class AccountDeletionCode extends EmailLoginCode
{
    protected function mail(string $code): Mailable
    {
        return new AccountDeletionCodeMail($code);
    }

    protected function key(string $email): string
    {
        return 'account-deletion:'.hash('sha256', $email);
    }
}
