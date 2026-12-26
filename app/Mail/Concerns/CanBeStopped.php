<?php

namespace App\Mail\Concerns;

use Illuminate\Mail\Mailables\Headers;

/** For emails that people can switch off: the link at the bottom and the button of Gmail, Apple Mail and others. */
trait CanBeStopped
{
    public ?string $stopUrl = null;

    public function headers(): Headers
    {
        return new Headers(text: $this->stopUrl === null ? [] : [
            'List-Unsubscribe' => '<'.$this->stopUrl.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }
}
