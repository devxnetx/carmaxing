<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccountDeletedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public bool $keepsInvoices,
        public int $refundCents,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('messages.account_deleted_subject', ['app' => config('app.name')]));
    }

    public function content(): Content
    {
        return new Content(html: 'emails.account-deleted');
    }
}
