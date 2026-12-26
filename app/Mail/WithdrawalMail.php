<?php

namespace App\Mail;

use App\Models\WalletRefund;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WithdrawalMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public WalletRefund $refund,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('emails.withdrawal.subject', ['number' => $this->refund->invoice->number]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.withdrawal');
    }
}
