<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class AuthenticatedAccounts
{
    public const SESSION_KEY = 'auth.accounts';

    public const ADDING_KEY = 'auth.adding';

    public const ACTIVE_KEY = 'auth.active';

    public const COOKIE = 'auth_accounts';

    /**
     * @return array<int, int>
     */
    public static function ids(): array
    {
        $ids = self::sessionIds();
        $current = (int) auth()->id();

        if ($current && ! in_array($current, $ids, true)) {
            $ids[] = $current;
        }

        return $ids;
    }

    /**
     * @return Collection<int, User>
     */
    public static function users(): Collection
    {
        $ids = self::ids();

        if ($ids === []) {
            return collect();
        }

        $users = User::query()
            ->with(['socialAccounts', 'company', 'roles'])
            ->whereIn('id', $ids)
            ->whereNull('suspended_at')
            ->get()
            ->keyBy('id');

        return collect($ids)
            ->map(fn (int $id) => $users->get($id))
            ->filter()
            ->values();
    }

    public static function hasSeveral(): bool
    {
        return self::users()->count() > 1;
    }

    public static function adding(): bool
    {
        return (bool) session(self::ADDING_KEY);
    }

    public static function beginAdd(): void
    {
        session([self::ADDING_KEY => true]);

        $user = auth()->user();

        if ($user instanceof User) {
            self::sync($user);
        }
    }

    public static function sync(User $user): void
    {
        $current = (int) $user->id;
        $previous = (int) session(self::ACTIVE_KEY);
        $sessionIds = self::sessionIds();

        if (self::adding() || in_array($current, $sessionIds, true)) {
            if (! in_array($current, $sessionIds, true)) {
                $sessionIds[] = $current;
            }
        } else {
            $cookieIds = self::cookieIds();
            $sessionIds = in_array($current, $cookieIds, true) ? $cookieIds : [$current];
        }

        if ($sessionIds === []) {
            $sessionIds = [$current];
        }

        if ($previous && $previous !== $current) {
            session()->forget(ActingProfile::SESSION_KEY);
        }

        session([self::ACTIVE_KEY => $current]);
        self::persist($sessionIds);
    }

    public static function switchTo(int $id): bool
    {
        if (! in_array($id, self::ids(), true)) {
            return false;
        }

        $user = User::query()->whereKey($id)->whereNull('suspended_at')->first();

        if (! $user) {
            return false;
        }

        $ids = self::ids();
        Auth::login($user, remember: true);
        request()->session()->regenerate();
        session()->forget(ActingProfile::SESSION_KEY);
        session([self::ACTIVE_KEY => (int) $user->id]);
        self::persist($ids);

        return true;
    }

    public static function logoutCurrent(): ?User
    {
        $current = (int) auth()->id();
        $ids = array_values(array_filter(self::ids(), fn (int $id) => $id !== $current));
        $users = $ids === []
            ? collect()
            : User::query()->whereIn('id', $ids)->whereNull('suspended_at')->get()->keyBy('id');

        $next = null;

        foreach (array_reverse($ids) as $id) {
            if ($users->has($id)) {
                $next = $users->get($id);
                break;
            }
        }

        if (! $next instanceof User) {
            self::clear();

            return null;
        }

        $kept = array_values(array_filter($ids, fn (int $id) => $users->has($id)));
        Auth::login($next, remember: true);
        request()->session()->regenerate();
        session()->forget(ActingProfile::SESSION_KEY);
        session([self::ACTIVE_KEY => (int) $next->id]);
        self::persist($kept);

        return $next;
    }

    public static function clear(): void
    {
        session()->forget([self::SESSION_KEY, self::ADDING_KEY, self::ACTIVE_KEY, ActingProfile::SESSION_KEY]);
        cookie()->queue(cookie()->forget(self::COOKIE));
    }

    /**
     * @param  array<int, int>  $ids
     */
    public static function persist(array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        session([self::SESSION_KEY => $ids]);
        cookie()->queue(cookie(self::COOKIE, json_encode($ids), 60 * 24 * 365));
    }

    /**
     * @return array<int, int>
     */
    private static function sessionIds(): array
    {
        return array_values(array_unique(array_filter(array_map(
            'intval',
            (array) session(self::SESSION_KEY, []),
        ))));
    }

    /**
     * @return array<int, int>
     */
    private static function cookieIds(): array
    {
        $decoded = json_decode((string) request()->cookie(self::COOKIE), true);

        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $decoded))));
    }
}
