<?php

namespace App\Services;

use App\Mail\StaffInviteMail;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class StaffInvites
{
    public const CAP = 10;

    public function send(Company $company, User $inviter, string $email, string $role): CompanyMember
    {
        abort_unless((int) $company->user_id === (int) $inviter->id, 403);

        if ($role !== CompanyMember::ROLE_STAFF) {
            throw ValidationException::withMessages([
                'role' => __('messages.staff_role_invalid'),
            ]);
        }

        $email = mb_strtolower(trim($email));

        if ($email === mb_strtolower(trim((string) $inviter->email))) {
            throw ValidationException::withMessages([
                'email' => __('messages.staff_invite_self'),
            ]);
        }

        $latest = CompanyMember::query()
            ->where('company_id', $company->id)
            ->latest('id')
            ->first();

        if ($latest?->created_at && $latest->created_at->greaterThan(now()->subSeconds(2))) {
            throw ValidationException::withMessages([
                'email' => __('messages.staff_invite_fast'),
            ]);
        }

        $active = CompanyMember::query()
            ->where('company_id', $company->id)
            ->whereRaw('lower(email) = ?', [$email])
            ->whereIn('status', [CompanyMember::PENDING, CompanyMember::ACCEPTED]);

        if ($active->exists()) {
            throw ValidationException::withMessages([
                'email' => __('messages.staff_invite_exists'),
            ]);
        }

        $occupied = CompanyMember::query()
            ->where('company_id', $company->id)
            ->whereIn('status', [CompanyMember::PENDING, CompanyMember::ACCEPTED])
            ->count();

        if ($occupied >= self::CAP) {
            throw ValidationException::withMessages([
                'email' => __('messages.staff_invite_cap'),
            ]);
        }

        $sentToday = CompanyMember::query()
            ->where('company_id', $company->id)
            ->where('created_at', '>=', now()->startOfDay())
            ->count();

        if ($sentToday >= (int) config('staff.invites_per_day', 10)) {
            throw ValidationException::withMessages([
                'email' => __('messages.staff_invite_daily'),
            ]);
        }

        $account = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        $member = CompanyMember::query()->create([
            'company_id' => $company->id,
            'email' => $email,
            'user_id' => $account?->id,
            'role' => CompanyMember::ROLE_STAFF,
            'status' => CompanyMember::PENDING,
            'invited_by' => $inviter->id,
        ]);

        if (! $account) {
            Mail::to($email)->locale(app()->getLocale())->send(new StaffInviteMail($company));
        }

        return $member;
    }
}
