<?php

namespace App\Mail;

use App\Models\TenderBid;
use App\Models\User;
use App\Support\EmailCar;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TenderBidLeadsMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public TenderBid $bid,
        public User $user,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('emails.leads_again.subject', ['vehicle' => $this->bid->tender->vehicleName()]));
    }

    public function content(): Content
    {
        $amount = EmailCar::euros((int) $this->bid->amount);

        return new Content(view: 'emails.auction-notice', with: [
            'car' => [...EmailCar::from($this->bid->tender), 'price' => $amount],
            'title' => __('emails.leads_again.title'),
            'text' => __('emails.leads_again.text', ['amount' => $amount]),
            'note' => __('emails.leads_again.note'),
            'reason' => '',
            'tone' => 'good',
            'cta' => __('emails.auction.cta'),
        ]);
    }
}
