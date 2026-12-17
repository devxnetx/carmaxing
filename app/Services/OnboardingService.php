<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Models\Company;
use App\Models\User;
use App\Rules\BulgarianPhoneLocal;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class OnboardingService
{
    public function complete(User $user, array $input): User
    {
        if (! $user->needsOnboarding()) {
            return $user;
        }

        $validated = Validator::make($input, [
            'account_type' => ['required', 'in:private,company'],
            'phone' => ['required_if:account_type,private', 'nullable', 'string', new BulgarianPhoneLocal],
            'company_name' => ['required_if:account_type,company', 'nullable', 'string', 'max:255'],
            'company_phone' => ['required_if:account_type,company', 'nullable', 'string', new BulgarianPhoneLocal],
            'company_city' => ['nullable', 'string', 'max:100'],
            'region_id' => ['nullable', 'exists:regions,id'],
        ])->validate();

        $user->account_type = AccountType::from($validated['account_type']);

        if ($user->account_type === AccountType::Private) {
            $user->phone = PhoneNumber::fromLocalPart($validated['phone']);
        }

        $user->onboarding_completed_at = now();
        $user->save();

        if ($user->account_type === AccountType::Company) {
            $slug = Str::slug($validated['company_name']);
            $baseSlug = $slug !== '' ? $slug : 'company';
            $slug = $baseSlug;
            $counter = 1;

            while (Company::query()->where('slug', $slug)->exists()) {
                $slug = $baseSlug.'-'.$counter++;
            }

            Company::query()->create([
                'user_id' => $user->id,
                'name' => $validated['company_name'],
                'slug' => $slug,
                'phone' => PhoneNumber::fromLocalPart($validated['company_phone']),
                'city' => $validated['company_city'] ?? null,
                'region_id' => $validated['region_id'] ?? null,
                'member_since_year' => now()->year,
            ]);
        }

        return $user->fresh();
    }
}
