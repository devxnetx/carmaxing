<?php

namespace App\Mail;

use App\Models\WalletTopup;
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
        return new Envelope(subject: __('messages.wallet_proforma_subject', ['number' => $this->topup->proforma_number]));
    }

    public function content(): Content
    {
        return new Content(html: 'emails.proforma');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->pdf, $this->topup->proforma_number.'.pdf')->withMime('application/pdf'),
        ];
    }
}
