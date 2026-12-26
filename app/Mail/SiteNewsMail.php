<?php

namespace App\Mail;

use App\Mail\Concerns\CanBeStopped;
use App\Models\SiteNewsPost;
use App\Models\User;
use App\Services\Emails\EmailPreferences;
use App\Services\Emails\StopLink;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SiteNewsMail extends Mailable
{
    use CanBeStopped, Queueable, SerializesModels;

    /** An important message goes to everyone, so it has no unsubscribe link. */
    public bool $important;

    public function __construct(
        public SiteNewsPost $post,
        public User $user,
    ) {
        $this->important = $post->isImportant();
        $this->stopUrl = $this->important ? null : StopLink::forUser($user, EmailPreferences::NEWS);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('emails.news.subject', ['title' => $this->post->title]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.site-news');
    }
}
