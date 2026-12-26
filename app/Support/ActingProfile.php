<?php

namespace App\Support;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Listing;
use App\Models\Tender;
use App\Models\User;
use App\Support\AppApi\PublicUrl;
use Illuminate\Http\Request;

class ActingProfile
{
    public const SESSION_KEY = 'acting_company';

    public const HEADER = 'X-Acting-Company';

    public static function company(?User $user = null, ?Request $request = null): ?Company
    {
        $user ??= auth()->user();

        if (! $user) {
            return null;
        }

        $choice = self::rawChoice($request);

        if (self::wantsPersonal($user, $request)) {
            return null;
        }

        if ($choice !== null && ctype_digit($choice)) {
            $company = Company::query()->find((int) $choice);

            if ($company && self::allows($user, $company)) {
                return $company;
            }
        }

        if ($user->isCompany()) {
            $user->loadMissing('company');

            return $user->company;
        }

        return null;
    }

    public static function principal(?User $user = null, ?Request $request = null): ?User
    {
        $user ??= auth()->user();
        $company = self::company($user, $request);

        if (! $company) {
            return $user;
        }

        $company->loadMissing('user');

        return $company->user ?? $user;
    }

    public static function allows(User $user, Company $company): bool
    {
        if ((int) $company->user_id === (int) $user->id) {
            return true;
        }

        return CompanyMember::query()
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->where('status', CompanyMember::ACCEPTED)
            ->exists();
    }

    public static function owns(?User $user = null, ?Request $request = null): bool
    {
        $user ??= auth()->user();

        if (! $user) {
            return false;
        }

        $company = self::company($user, $request);

        return $company !== null && (int) $company->user_id === (int) $user->id;
    }

    public static function companyMenu(?User $user = null, ?Request $request = null): bool
    {
        $user ??= auth()->user();

        if (! $user) {
            return false;
        }

        if (self::wantsPersonal($user, $request)) {
            return false;
        }

        if (self::company($user, $request)) {
            return true;
        }

        return $user->isCompany() && self::rawChoice($request) === null;
    }

    public static function canTopUp(?User $user = null, ?Request $request = null): bool
    {
        $user ??= auth()->user();

        if (! $user || self::wantsPersonal($user, $request)) {
            return false;
        }

        if (self::owns($user, $request)) {
            return true;
        }

        return self::company($user, $request) === null && $user->isCompany();
    }

    /** Who can add money and see the balance: a company owner or a private person. Company staff can't. */
    public static function canUseWallet(?User $user = null, ?Request $request = null): bool
    {
        $user ??= auth()->user();

        if (! $user || $user->isAdmin()) {
            return false;
        }

        return self::canTopUp($user, $request)
            || (! $user->isCompany() && self::company($user, $request) === null);
    }

    /** Who can pay for boosts, bumps and renewals: also company staff, from the company balance. */
    public static function canSpend(?User $user = null, ?Request $request = null): bool
    {
        return self::companyMenu($user, $request) || self::canUseWallet($user, $request);
    }

    public static function managesListing(?User $actor, Listing $listing, ?Request $request = null): bool
    {
        if (! $actor) {
            return false;
        }

        $company = self::company($actor, $request);

        if ($company) {
            return (int) $listing->company_id === (int) $company->id
                && (int) $listing->user_id === (int) $company->user_id;
        }

        return (int) $listing->user_id === (int) $actor->id && $listing->company_id === null;
    }

    public static function belongsToSeller(?User $user, Listing|Tender $listing): bool
    {
        if (! $user) {
            return false;
        }

        if ((int) $listing->user_id === (int) $user->id) {
            return true;
        }

        if (! $listing->company_id) {
            return false;
        }

        return CompanyMember::query()
            ->where('company_id', $listing->company_id)
            ->where('user_id', $user->id)
            ->where('status', CompanyMember::ACCEPTED)
            ->exists();
    }

    public static function canSwitch(User $user, ?Request $request = null): bool
    {
        return count(self::profiles($user, $request)) > 1;
    }

    /** A private account acting for a dealership, or a company account acting for a different one. */
    public static function impersonating(?User $user = null, ?Request $request = null): bool
    {
        $user ??= auth()->user();
        $company = self::company($user, $request);

        if (! $user || ! $company) {
            return false;
        }

        return ! $user->isCompany() || (int) $company->user_id !== (int) $user->id;
    }

    /**
     * @return list<array{type: string, id: int|null, name: string, logo_url: ?string, current: bool}>
     */
    public static function profiles(User $user, ?Request $request = null): array
    {
        $current = self::company($user, $request);
        $profiles = [];

        if (! $user->isCompany()) {
            $profiles[] = [
                'type' => 'personal',
                'id' => null,
                'name' => (string) $user->name,
                'logo_url' => PublicUrl::storage($user->avatarUrl()),
                'current' => $current === null,
            ];
        }

        if ($user->isCompany()) {
            $user->loadMissing('company');
        }

        if ($user->company) {
            $profiles[] = self::card($user->company, $current);
        }

        $memberships = CompanyMember::query()
            ->where('user_id', $user->id)
            ->where('status', CompanyMember::ACCEPTED)
            ->with('company')
            ->orderBy('id')
            ->get();

        foreach ($memberships as $member) {
            if (! $member->company || ($user->company && (int) $member->company_id === (int) $user->company->id)) {
                continue;
            }

            $profiles[] = self::card($member->company, $current);
        }

        return $profiles;
    }

    public static function attachPending(User $user): void
    {
        $email = mb_strtolower(trim((string) $user->email));

        if ($email === '') {
            return;
        }

        CompanyMember::query()
            ->whereNull('user_id')
            ->where('status', CompanyMember::PENDING)
            ->whereRaw('lower(email) = ?', [$email])
            ->update(['user_id' => $user->id]);
    }

    public static function pendingInvite(User $user): ?CompanyMember
    {
        self::attachPending($user);

        return CompanyMember::query()
            ->where('user_id', $user->id)
            ->where('status', CompanyMember::PENDING)
            ->with('company')
            ->orderBy('id')
            ->first();
    }

    public static function remember(Request $request, string $value): void
    {
        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $value);
        }
    }

    private static function wantsPersonal(?User $user, ?Request $request): bool
    {
        return $user && ! $user->isCompany() && self::rawChoice($request) === 'personal';
    }

    public static function rawChoice(?Request $request = null): ?string
    {
        $request ??= request();

        if (! $request) {
            return null;
        }

        $header = $request->headers->get(self::HEADER);

        if (is_string($header) && $header !== '') {
            return $header;
        }

        if ($request->hasSession() && $request->session()->has(self::SESSION_KEY)) {
            $value = $request->session()->get(self::SESSION_KEY);

            return is_scalar($value) ? (string) $value : null;
        }

        return null;
    }

    /**
     * @return array{type: string, id: int, name: string, logo_url: ?string, current: bool}
     */
    private static function card(Company $company, ?Company $current): array
    {
        return [
            'type' => 'company',
            'id' => $company->id,
            'name' => (string) $company->name,
            'logo_url' => PublicUrl::storage($company->logoUrl()),
            'current' => $current !== null && (int) $current->id === (int) $company->id,
        ];
    }
}
