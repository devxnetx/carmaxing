<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Models\Company;
use App\Models\User;
use App\Rules\BulgarianPhoneLocal;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class OnboardingService
{
    public function complete(User $user, array $input): User
    {
        if (! $user->needsOnboarding()) {
            return $user;
        }

        if (($input['account_type'] ?? null) === 'company') {
            $input['company_eik'] = preg_replace('/\D/', '', (string) ($input['company_eik'] ?? ''));
            $vat = strtoupper(trim((string) ($input['company_vat_number'] ?? '')));
            $input['company_vat_number'] = $vat !== '' ? $vat : null;
            $mol = trim((string) ($input['company_mol'] ?? ''));
            $input['company_mol'] = $mol !== '' ? $mol : null;
        }

        $validated = Validator::make($input, [
            'account_type' => ['required', 'in:private,company'],
            'phone' => ['required_if:account_type,private', 'nullable', 'string', new BulgarianPhoneLocal],
            'company_name' => ['required_if:account_type,company', 'nullable', 'string', 'max:255'],
            'company_phone' => ['required_if:account_type,company', 'nullable', 'string', new BulgarianPhoneLocal],
            'company_city' => ['nullable', 'string', 'max:100'],
            'region_id' => ['nullable', 'exists:regions,id'],
            'company_address' => ['required_if:account_type,company', 'nullable', 'string', 'max:255'],
            'company_eik' => ['required_if:account_type,company', 'nullable', 'digits:9'],
            'company_vat_number' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z]{2}[A-Za-z0-9]+$/'],
            'company_mol' => ['nullable', 'string', 'max:255'],
        ])->validate();

        try {
            DB::transaction(fn () => $this->store($user, $validated));
        } catch (Throwable $exception) {
            // The database is back where it was. The user object has to be too,
            // or the rest of the request treats the step as done.
            $user->refresh();

            throw $exception;
        }

        return $user->fresh();
    }

    /** @param  array<string, mixed>  $validated */
    private function store(User $user, array $validated): void
    {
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

            $company = Company::query()->create([
                'user_id' => $user->id,
                'name' => $validated['company_name'],
                'slug' => $slug,
                'phone' => PhoneNumber::fromLocalPart($validated['company_phone']),
                'city' => $validated['company_city'] ?? null,
                'region_id' => $validated['region_id'] ?? null,
                'address' => $validated['company_address'],
                'eik' => $validated['company_eik'],
                'vat_number' => $validated['company_vat_number'] ?? null,
                'mol' => $validated['company_mol'] ?? null,
                'member_since_year' => now()->year,
            ]);
            $company->syncBillingProfile();
        }
    }
}
