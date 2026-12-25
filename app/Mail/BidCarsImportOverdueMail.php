<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

class BidCarsImportOverdueMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Carbon $lastImportAt) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('admin.us_import_mail_subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.us-import-overdue');
    }
}
