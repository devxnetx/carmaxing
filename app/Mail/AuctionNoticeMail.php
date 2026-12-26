<?php

namespace App\Mail;

use App\Models\Listing;
use App\Models\User;
use App\Support\EmailCar;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AuctionNoticeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Listing $listing,
        public User $user,
        public string $kind,
        public ?int $amount = null,
        public string $reason = '',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->words('subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.auction-notice', with: [
            'car' => [
                ...EmailCar::from($this->listing),
                ...($this->amount ? ['price' => EmailCar::euros($this->amount)] : []),
            ],
            'title' => $this->words('title'),
            'text' => $this->words('text'),
            'note' => '',
            'tone' => match ($this->kind) {
                'you_won', 'new_bid' => 'good',
                'outbid', 'ending_soon' => 'warn',
                'cancelled' => 'danger',
                default => 'brand',
            },
            'cta' => __('emails.auction.'.match ($this->kind) {
                'outbid', 'restarted' => 'cta_bid',
                'closed_seller' => 'cta_choose',
                'you_won', 'dropped' => 'cta_ad',
                default => 'cta',
            }),
        ]);
    }

    private function words(string $part): string
    {
        return __('emails.auction.'.$this->kind.'.'.$part, [
            'vehicle' => $this->listing->composeDisplayTitle(),
            'amount' => EmailCar::euros((int) $this->amount),
        ]);
    }
}
