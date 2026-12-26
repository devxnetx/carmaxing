<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccountingPackageMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<array{name: string, contents: string, mime: string}>  $files
     */
    public function __construct(
        public string $subjectLine,
        public string $bodyText,
        public array $files,
        public ?string $downloadUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.accounting-package');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        if ($this->downloadUrl !== null) {
            return [];
        }

        return array_map(
            fn (array $file) => Attachment::fromData(fn () => $file['contents'], $file['name'])->withMime($file['mime']),
            $this->files,
        );
    }
}
