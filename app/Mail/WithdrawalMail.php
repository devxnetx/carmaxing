<?php

namespace App\Mail;

use App\Models\WalletRefund;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Чл. 52а ЗЗП: the customer gets the content, date and time of the withdrawal in writing. */
class WithdrawalMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public WalletRefund $refund) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('messages.withdraw_mail_subject', ['number' => $this->refund->invoice->number]));
    }

    public function content(): Content
    {
        return new Content(html: 'emails.withdrawal');
    }
}
