<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Models\Company;
use App\Models\Lead;
use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\Region;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class SmallFaultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_settings_keeps_the_phone_of_a_company_account(): void
    {
        $user = User::factory()->create(['account_type' => AccountType::Company, 'onboarding_completed_at' => now(), 'phone' => '888123456']);

        $this->actingAs($user)->put(route('settings.update'), ['locale' => 'en'])->assertSessionHasNoErrors();

        $this->assertSame('888123456', $user->fresh()->phone);
        $this->assertSame('en', $user->fresh()->locale);
    }

    public function test_only_an_emptied_phone_field_clears_a_private_phone(): void
    {
        $user = User::factory()->create(['account_type' => AccountType::Private, 'onboarding_completed_at' => now(), 'phone' => '888123456']);
        Sanctum::actingAs($user);

        $this->putJson('/api/app/settings', ['locale' => 'bg'])->assertOk();
        $this->assertSame('888123456', $user->fresh()->phone);

        $this->putJson('/api/app/settings', ['locale' => 'bg', 'phone' => ''])->assertOk();
        $this->assertNull($user->fresh()->phone);
    }

    public function test_a_failed_company_sign_up_can_be_repeated(): void
    {
        $user = User::factory()->create(['onboarding_completed_at' => null]);
        $company = [
            'account_type' => 'company',
            'company_name' => 'Ratola Motors',
            'company_phone' => '888123456',
            'company_address' => 'ул. Витоша 1',
            'company_eik' => '123456789',
        ];

        $fail = true;
        Company::creating(function () use (&$fail) {
            if ($fail) {
                throw new RuntimeException('The company was not saved.');
            }
        });

        $this->actingAs($user)->post(route('onboarding.store'), $company)->assertServerError();
        $this->assertNull($user->fresh()->onboarding_completed_at);
        $this->assertTrue($user->needsOnboarding());

        $fail = false;
        $this->actingAs($user->fresh())->post(route('onboarding.store'), $company)->assertRedirect(route('dashboard'));
        $this->assertNotNull($user->fresh()->onboarding_completed_at);
        $this->assertSame(1, Company::query()->where('user_id', $user->id)->count());
    }

    public function test_the_leads_page_has_separate_forms_and_keeps_a_typo_in_its_own_row(): void
    {
        $admin = User::factory()->admin()->create();
        $first = Lead::query()->create(['name' => 'First', 'slug' => 'first', 'email' => 'first@example.com']);
        Lead::query()->create(['name' => 'Second', 'slug' => 'second', 'email' => 'second@example.com']);

        $html = (string) $this->actingAs($admin)->get(route('admin.leads.index'))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/<form\b(?:(?!<\/form>).)*<form\b/s', $html);
        $this->assertStringContainsString('form="refresh-car-counts"', $html);

        $this->actingAs($admin)
            ->from(route('admin.leads.index'))
            ->followingRedirects()
            ->put(route('admin.leads.update', $first), ['lead_id' => $first->id, 'email' => 'not-an-email'])
            ->assertOk()
            ->assertSee('value="second@example.com"', false)
            ->assertDontSee('value="first@example.com"', false)
            ->assertSeeInOrder(['value="not-an-email"'], false);
    }

    public function test_the_original_photo_is_private_and_only_the_owner_gets_its_address(): void
    {
        Storage::fake('public');
        Storage::fake('originals');
        [$listing, $image, $owner] = $this->carWithOriginal('listings/1/secret.webp');
        Storage::disk('originals')->put('listings/1/secret.webp', 'clean');
        $address = route('listings.photos.original', [$listing, $image]);

        $this->get($address)->assertRedirect();
        $this->actingAs(User::factory()->create(['onboarding_completed_at' => now()]))->get($address)->assertForbidden();
        $this->actingAs($owner)->get($address)->assertOk()->assertDownload('original.webp');

        $this->actingAs($owner)->get(route('listings.edit', $listing))->assertOk()->assertSee('original_url');

        Sanctum::actingAs($owner);
        $signed = $this->getJson('/api/app/my/listings/'.$listing->id)->assertOk()->json('data.images.0.original_url');
        $path = parse_url($signed, PHP_URL_PATH).'?'.parse_url($signed, PHP_URL_QUERY);
        $this->get($path)->assertOk()->assertDownload('original.webp');
        $this->get(parse_url($signed, PHP_URL_PATH))->assertForbidden();

        $image->deleteFiles();
        Storage::disk('originals')->assertMissing('listings/1/secret.webp');
    }

    public function test_old_originals_move_out_of_the_public_folder(): void
    {
        Storage::fake('public');
        Storage::fake('originals');
        [, $image] = $this->carWithOriginal('listings/1/photo_original.webp');
        [, $lost] = $this->carWithOriginal('listings/2/photo_original.webp');
        Storage::disk('public')->put('listings/1/photo_original.webp', 'clean');

        $migration = require database_path('migrations/2026_12_25_240000_move_photo_originals_out_of_the_public_folder.php');
        $migration->up();
        $moved = $image->fresh()->path_original;
        $migration->up();

        $this->assertSame($moved, $image->fresh()->path_original);
        $this->assertNotSame('listings/1/photo_original.webp', $moved);
        $this->assertSame('clean', Storage::disk('originals')->get($moved));
        Storage::disk('public')->assertMissing('listings/1/photo_original.webp');
        $this->assertNull($lost->fresh()->path_original);
    }

    public function test_robots_txt_has_the_full_address_of_the_sitemap(): void
    {
        $this->assertFileDoesNotExist(public_path('robots.txt'));
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.url('/sitemap.xml'), false);
    }

    /** @return array{Listing, ListingImage, User} */
    private function carWithOriginal(string $path): array
    {
        if (! VehicleBrand::query()->exists()) {
            $this->seed(CatalogSeeder::class);
        }

        $owner = User::factory()->create(['onboarding_completed_at' => now()]);
        $listing = Listing::query()->create([
            'user_id' => $owner->id,
            'brand_id' => (int) VehicleBrand::query()->value('id'),
            'model_id' => (int) VehicleModel::query()->value('id'),
            'region_id' => (int) Region::query()->value('id'),
            'title' => 'Photo car',
            'slug' => 'photo-car-'.$owner->id,
            'status' => 'published',
            'price' => 12000,
            'year' => 2018,
            'published_at' => now(),
            'expires_at' => now()->addMonths(6),
        ]);
        $image = $listing->images()->create([
            'path' => 'listings/1/photo_large.webp',
            'path_medium' => 'listings/1/photo_medium.webp',
            'path_thumb' => 'listings/1/photo_thumb.webp',
            'path_original' => $path,
            'sort_order' => 0,
            'is_primary' => true,
        ]);

        return [$listing, $image, $owner];
    }
}
