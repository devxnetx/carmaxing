<?php

namespace App\Mail;

use App\Models\WalletTopup;
use App\Support\EmailCar;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ProformaMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public WalletTopup $topup,
        public string $pdf,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('emails.proforma.subject', ['number' => $this->topup->proforma_number]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.proforma', with: [
            'amount' => Money::euros((int) $this->topup->gross_cents),
            'date' => EmailCar::time($this->topup->expires_at, 'd.m.Y'),
        ]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->pdf, $this->topup->proforma_number.'.pdf')->withMime('application/pdf'),
        ];
    }
}
