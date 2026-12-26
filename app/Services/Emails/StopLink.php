<?php

namespace App\Services\Emails;

use App\Models\SavedSearch;
use App\Models\User;

/**
 * The unsubscribe link in an email. It works without signing in, so the address carries a
 * signature that nobody can make up. It never expires, because old emails stay in the inbox.
 */
class StopLink
{
    public const SEARCH = 'search';

    public const ADDRESS = 'address';

    /** In a sample from the admin page there is no real saved search behind the link. */
    private const SAMPLE = '0';

    public static function forUser(User $user, string $kind): string
    {
        return self::url($kind, (string) ($user->id ?? self::SAMPLE));
    }

    public static function forSearch(SavedSearch $search): string
    {
        return self::url(self::SEARCH, (string) ($search->id ?? self::SAMPLE));
    }

    public static function forAddress(string $email): string
    {
        return self::url(self::ADDRESS, rtrim(strtr(base64_encode(mb_strtolower(trim($email))), '+/', '-_'), '='));
    }

    public static function isValid(string $kind, string $target, string $signature): bool
    {
        return hash_equals(self::sign($kind, $target), $signature);
    }

    public static function isSample(string $target): bool
    {
        return $target === self::SAMPLE;
    }

    public static function address(string $target): string
    {
        return (string) base64_decode(strtr($target, '-_', '+/'));
    }

    private static function url(string $kind, string $target): string
    {
        return route('emails.stop', ['kind' => $kind, 'target' => $target, 'signature' => self::sign($kind, $target)]);
    }

    /** Only the path is signed, so the links keep working when the site moves to another domain. */
    private static function sign(string $kind, string $target): string
    {
        return substr(hash_hmac('sha256', 'email-stop|'.$kind.'|'.$target, (string) config('app.key')), 0, 40);
    }
}
