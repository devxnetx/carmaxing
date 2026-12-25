<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SuspensionNoticeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $reason,
        public ?string $companyName = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('messages.suspension_mail_subject'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.suspension',
        );
    }
}
