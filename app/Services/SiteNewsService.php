<?php

namespace App\Services;

use App\Mail\SiteNewsMail;
use App\Models\SiteNewsPost;
use App\Models\User;
use App\Services\Emails\BulkMail;
use App\Services\Emails\EmailPreferences;
use Illuminate\Database\Eloquent\Builder;

class SiteNewsService
{
    /** News and offers. The law allows these only with consent, so there is no way to send them to others. */
    public const TARGET_SUBSCRIBERS = 'subscribers';

    /** About the account or the rules of the site, such as new terms. Goes to everyone with an account. */
    public const TARGET_IMPORTANT = 'important';

    /** @return list<string> */
    public static function recipientTargets(): array
    {
        return [
            self::TARGET_SUBSCRIBERS,
            self::TARGET_IMPORTANT,
        ];
    }

    /** The audience is part of the message, because the email itself says why the person gets it. */
    public function send(SiteNewsPost $post): int
    {
        $sent = 0;

        $this->recipients($post)
            ->chunkById(50, function ($users) use ($post, &$sent) {
                foreach ($users as $user) {
                    $sent += BulkMail::send($user, fn () => new SiteNewsMail($post, $user)) ? 1 : 0;
                }
            });

        $post->update([
            'sent_at' => now(),
            'recipient_count' => $sent,
        ]);

        return $sent;
    }

    /** @return Builder<User> */
    private function recipients(SiteNewsPost $post): Builder
    {
        return User::query()
            ->whereNotNull('email')
            ->when(! $post->isImportant(), fn ($query) => $query->where(EmailPreferences::COLUMNS[EmailPreferences::NEWS], true));
    }
}
