<?php

namespace App\Mail;

use App\Models\TenderBid;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The leader of a company auction withdrew, so this person's lower bid leads again. */
class TenderBidLeadsMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public TenderBid $bid,
        public User $user,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('tenders.leads_mail_subject', ['vehicle' => $this->bid->tender->vehicleName()]),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.tender-bid-leads');
    }
}
