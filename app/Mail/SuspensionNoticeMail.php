<?php

namespace App\Mail;

use App\Support\WebsiteManager;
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
            // The email asks for a reply, so the reply has to reach a person.
            replyTo: [WebsiteManager::email()],
            subject: $this->companyName
                ? __('emails.suspended.subject_company', ['company' => $this->companyName])
                : __('emails.suspended.subject'),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.suspension');
    }
}
