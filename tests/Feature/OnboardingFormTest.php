<?php

namespace Tests\Feature;

use App\Models\BillingProfile;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OnboardingFormTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function test_inactive_account_type_fields_are_disabled(): void
    {
        $user = User::factory()->create(['onboarding_completed_at' => null]);

        $this->actingAs($user)
            ->get(route('onboarding.show'))
            ->assertOk()
            ->assertSee('name="phone"', false)
            ->assertSee('x-bind:disabled="type !== \'private\'"', false)
            ->assertSee('name="company_phone"', false)
            ->assertSee('name="company_eik"', false)
            ->assertSee('name="company_address"', false)
            ->assertSee('x-bind:disabled="type !== \'company\'"', false)
            ->assertSee(':disabled="type !== \'company\'"', false);
    }

    #[Test]
    public function test_company_onboarding_stores_invoice_fields_and_the_profile_can_edit_them(): void
    {
        $user = User::factory()->create(['onboarding_completed_at' => null]);

        $this->actingAs($user)->post(route('onboarding.store'), [
            'account_type' => 'company',
            'company_name' => 'Ratola Motors',
            'company_phone' => '888123456',
            'company_address' => 'ул. Витоша 1',
            'company_eik' => '12 345 6789',
            'company_vat_number' => 'bg123456789',
            'company_mol' => 'Иван',
        ])->assertRedirect(route('dashboard'));

        $company = Company::query()->where('user_id', $user->id)->first();
        $this->assertSame('123456789', $company->eik);
        $this->assertSame('BG123456789', $company->vat_number);
        $this->assertSame('ул. Витоша 1', $company->address);

        $this->actingAs($user)->get(route('company.edit'))
            ->assertOk()
            ->assertSee('name="eik"', false)
            ->assertSee('123456789', false);

        $this->actingAs($user)->put(route('company.update'), [
            'name' => 'Ratola Motors',
            'phone' => '888123456',
            'address' => 'бул. България 2',
            'eik' => '987654321',
            'vat_number' => 'bg987654321',
            'mol' => 'Петър',
        ])->assertRedirect()
            ->assertSessionHasNoErrors();

        $company->refresh();
        $this->assertSame('987654321', $company->eik);
        $this->assertSame('бул. България 2', $company->address);
        $this->assertSame('BG987654321', $company->vat_number);

        $profile = BillingProfile::query()->where('user_id', $user->id)->first();
        $this->assertSame('b2b', $profile->customer_type);
        $this->assertSame('987654321', $profile->eik);

        $this->actingAs($user, 'sanctum')->putJson('/api/app/my/company', [
            'name' => 'Ratola App',
            'address' => 'Пловдив',
            'eik' => '111222333',
            'vat_number' => 'bg111222333',
            'mol' => 'Мария',
        ])->assertOk()
            ->assertJsonPath('data.company.eik', '111222333')
            ->assertJsonPath('data.company.name', 'Ratola App')
            ->assertJsonPath('data.company.vat_number', 'BG111222333')
            ->assertJsonPath('data.company.address', 'Пловдив');

        $public = $this->getJson('/api/app/companies/'.$company->id)->assertOk();
        $this->assertArrayNotHasKey('eik', $public->json('company'));
        $this->assertArrayNotHasKey('vat_number', $public->json('company'));
        $this->assertArrayNotHasKey('mol', $public->json('company'));
    }
}
