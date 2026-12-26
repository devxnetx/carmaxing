<?php

namespace App\Mail;

use App\Mail\Concerns\CanBeStopped;
use App\Models\Lead;
use App\Services\Emails\StopLink;
use App\Support\WebsiteManager;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LeadInviteMail extends Mailable
{
    use CanBeStopped, Queueable, SerializesModels;

    public function __construct(
        public Lead $lead,
    ) {
        $this->stopUrl = StopLink::forAddress((string) $lead->email);
    }

    public function envelope(): Envelope
    {
        return new Envelope(replyTo: [WebsiteManager::email()], subject: __('emails.lead.subject', ['app' => config('app.name')]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.lead-invite');
    }
}
