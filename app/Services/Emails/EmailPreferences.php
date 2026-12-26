<?php

namespace App\Services\Emails;

use App\Models\EmailConsent;
use App\Models\EmailStop;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The emails a person can switch on and off. The profile on the website, the phone app
 * and the link in the email all change the same setting here.
 */
class EmailPreferences
{
    public const NEWS = 'news';

    public const PRICE_DIGEST = 'price-digest';

    public const NEW_LISTINGS = 'new-listings';

    public const FAVORITES = 'favorites';

    public const LISTING_TIPS = 'listing-tips';

    /** Each kind of email with its column in the users table. */
    public const COLUMNS = [
        self::PRICE_DIGEST => 'subscribe_price_digest',
        self::NEW_LISTINGS => 'subscribe_new_listings_digest',
        self::FAVORITES => 'notify_favorites',
        self::LISTING_TIPS => 'notify_listing_tips',
        self::NEWS => 'subscribe_news',
    ];

    public function allows(User $user, string $kind): bool
    {
        return (bool) $user->{self::COLUMNS[$kind]};
    }

    /** @param  'website'|'app'|'email'  $source  Where the person made the choice. */
    public function set(User $user, string $kind, bool $enabled, string $source): void
    {
        DB::transaction(function () use ($user, $kind, $enabled, $source) {
            if ($this->allows($user, $kind) !== $enabled) {
                $user->update([self::COLUMNS[$kind] => $enabled]);
                EmailConsent::query()->create([
                    'user_id' => $user->id,
                    'kind' => $kind,
                    'granted' => $enabled,
                    'source' => $source,
                ]);
            }

            if ($kind === self::NEWS && filled($user->email)) {
                $enabled ? EmailStop::lift($user->email) : EmailStop::add($user->email, $source);
            }
        });
    }

    /** For an address from an offer or an invitation. It may or may not have an account. */
    public function setForAddress(string $email, bool $enabled): void
    {
        $user = $this->accountOf($email);

        if ($user) {
            $this->set($user, self::NEWS, $enabled, 'email');
        }

        $enabled ? EmailStop::lift($email) : EmailStop::add($email, 'email');
    }

    public function accountOf(string $email): ?User
    {
        return User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();
    }

    /**
     * Rows for the settings page.
     *
     * @return list<array{key: string, icon: string, title: string, text: string}>
     */
    public static function rows(): array
    {
        $icons = [
            self::PRICE_DIGEST => 'activity',
            self::NEW_LISTINGS => 'plus',
            self::FAVORITES => 'heart',
            self::LISTING_TIPS => 'car',
            self::NEWS => 'bell',
        ];

        return array_map(fn (string $kind) => [
            'key' => self::COLUMNS[$kind],
            'icon' => $icons[$kind],
            'title' => __('emails.kinds.'.$kind.'.title'),
            'text' => __('emails.kinds.'.$kind.'.text'),
        ], array_keys(self::COLUMNS));
    }

    public static function kindOf(string $column): string
    {
        return (string) array_search($column, self::COLUMNS, true);
    }
}
