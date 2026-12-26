<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\ListingStatus;
use App\Mail\AuctionNoticeMail;
use App\Mail\LoginCodeMail;
use App\Mail\SuspensionNoticeMail;
use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Listing;
use App\Models\ListingBid;
use App\Models\Region;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Services\AccountSuspension;
use App\Services\DealerDirectoryService;
use App\Services\EmailLoginCode;
use App\Services\Promotions\PromotionCheckoutException;
use App\Services\Wallet\WalletLedger;
use App\Support\ActingProfile;
use App\Support\LocationCatalog;
use App\Support\SitemapBuilder;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SuspensionTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_can_suspend_a_user_and_restoring_brings_the_ad_back(): void
    {
        Mail::fake();
        $this->seed(CatalogSeeder::class);

        $admin = User::factory()->admin()->create(['name' => 'Модератор']);
        $seller = User::factory()->create([
            'wallet_balance_cents' => 8000,
            'password' => 'secret-pass-1',
        ]);
        $bidder = User::factory()->create();
        $listing = $this->listing($seller, [
            'ad_name' => 'ZXSUSPEND42',
            'pricing_type' => 'auction',
            'price' => 5000,
            'auction_start_price' => 5000,
            'auction_ends_at' => now()->addDays(7),
        ]);
        ListingBid::query()->create([
            'listing_id' => $listing->id,
            'user_id' => $bidder->id,
            'amount' => 5200,
        ]);
        $token = $seller->createToken('app')->plainTextToken;

        $this->get(route('search'))->assertOk()->assertSee('ZXSUSPEND42');
        $this->get(route('listings.show', $listing))->assertOk();

        $this->actingAs($admin)
            ->post(route('admin.users.suspend', $admin), ['reason' => 'Себе си.'])
            ->assertStatus(422);

        $this->actingAs($admin)
            ->post(route('admin.users.suspend', $seller), ['reason' => 'Фалшиви обяви.'])
            ->assertRedirect();

        $seller->refresh();
        $listing->refresh();
        $this->assertNotNull($seller->suspended_at);
        $this->assertSame('Фалшиви обяви.', $seller->suspension_reason);
        $this->assertSame('Модератор', $seller->suspended_by);
        $this->assertSame(8000, $seller->wallet_balance_cents);
        $this->assertSame(ListingStatus::Published, $listing->status);
        $this->assertFalse($listing->openAuction());
        $this->assertSame(0, $seller->tokens()->count());

        try {
            app(WalletLedger::class)->debit($seller, 100, 'BUMP', 'test');
            $this->fail('A suspended account spent from the wallet.');
        } catch (PromotionCheckoutException $exception) {
            $this->assertSame('account_suspended', $exception->translationKey);
        }
        $this->assertSame(8000, $seller->fresh()->wallet_balance_cents);

        Mail::assertSent(SuspensionNoticeMail::class, function (SuspensionNoticeMail $mail) use ($seller) {
            return $mail->hasTo($seller->email) && $mail->reason === 'Фалшиви обяви.';
        });
        Mail::assertSent(AuctionNoticeMail::class, function (AuctionNoticeMail $mail) use ($bidder) {
            return $mail->kind === 'cancelled' && $mail->hasTo($bidder->email);
        });

        $this->actingAsGuest()->flushSession();
        $this->get(route('search'))->assertOk()->assertDontSee('ZXSUSPEND42');
        $this->get(route('listings.show', $listing))->assertNotFound();
        $this->actingAs($admin)->get(route('listings.show', $listing))->assertOk();
        $this->actingAs($admin)->get(route('admin.users.show', $seller))
            ->assertOk()
            ->assertSee('Фалшиви обяви.')
            ->assertSee(__('admin.restore'));

        $this->actingAs($seller)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();

        app(EmailLoginCode::class)->send($seller->email);
        $code = null;
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });
        $this->withSession(['login.email' => $seller->email])
            ->post(route('login.code'), ['code' => $code])
            ->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->postJson('/api/app/login', [
            'email' => $seller->email,
            'password' => 'secret-pass-1',
        ])->assertStatus(422);

        $this->withToken($token)->getJson('/api/app/me')->assertUnauthorized();
        $again = $seller->fresh()->createToken('app')->plainTextToken;
        $this->withToken($again)->getJson('/api/app/me')->assertForbidden();
        $this->assertSame(0, $seller->tokens()->count());

        $this->actingAs($admin)->post(route('admin.users.restore', $seller))->assertRedirect();
        $seller->refresh();
        $listing->refresh();
        $this->assertNull($seller->suspended_at);
        $this->assertFalse($listing->openAuction());
        $this->assertSame(ListingStatus::Published, $listing->status);
        $this->get(route('search'))->assertOk()->assertSee('ZXSUSPEND42');
        $this->get(route('listings.show', $listing))->assertOk();
    }

    public function test_suspending_a_company_blocks_its_api_and_keeps_the_owner_wallet(): void
    {
        Mail::fake();
        $this->seed(CatalogSeeder::class);

        $admin = User::factory()->admin()->create();
        $owner = User::factory()->create([
            'account_type' => AccountType::Company,
            'wallet_balance_cents' => 5000,
        ]);
        $company = Company::query()->create([
            'user_id' => $owner->id,
            'name' => 'Спряна къща',
            'slug' => 'suspended-house',
        ]);
        $dealerCar = $this->listing($owner, [
            'company_id' => $company->id,
            'ad_name' => 'ZXDEALER9',
        ]);
        $personal = $this->listing($owner, [
            'ad_name' => 'ZXPERSONAL9',
        ]);
        $key = CompanyApiKey::generate('API', $company);

        $this->withToken($key['plain_key'])->getJson('/api/v1/listings')->assertOk();

        $this->actingAs($admin)
            ->post(route('admin.companies.suspend', $company), ['reason' => 'Невярна фирма.'])
            ->assertRedirect();

        $company->refresh();
        $this->assertNotNull($company->suspended_at);
        $this->assertSame('Невярна фирма.', $company->suspension_reason);
        $this->assertNull($owner->fresh()->suspended_at);

        $this->actingAsGuest()->flushSession();
        $this->get(route('search'))->assertOk()->assertDontSee('ZXDEALER9')->assertSee('ZXPERSONAL9');
        $this->get(route('listings.show', $dealerCar))->assertNotFound();
        $this->withToken($key['plain_key'])->getJson('/api/v1/listings')->assertForbidden();

        $this->actingAs($owner)
            ->from(route('dashboard'))
            ->post(route('listings.archive', $dealerCar))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('suspended');
        $this->assertSame(ListingStatus::Published, $dealerCar->fresh()->status);

        $this->actingAs($owner)
            ->withSession([ActingProfile::SESSION_KEY => 'personal'])
            ->from(route('dashboard'))
            ->post(route('listings.archive', $personal))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('suspended');
        $this->assertSame(ListingStatus::Published, $personal->fresh()->status);

        app(WalletLedger::class)->debit($owner->fresh(), 100, 'BUMP', 'test');
        $this->assertSame(4900, $owner->fresh()->wallet_balance_cents);

        Mail::assertSent(SuspensionNoticeMail::class, function (SuspensionNoticeMail $mail) use ($owner) {
            return $mail->hasTo($owner->email) && $mail->companyName === 'Спряна къща';
        });

        $this->actingAs($admin)->post(route('admin.companies.restore', $company))->assertRedirect();
        $this->assertNull($company->fresh()->suspended_at);
        $this->get(route('search'))->assertOk()->assertSee('ZXDEALER9');
        $this->withToken($key['plain_key'])->getJson('/api/v1/listings')->assertOk();
    }

    public function test_a_suspended_dealer_is_hidden_everywhere_until_restored(): void
    {
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->create();
        $region = Region::query()->firstOrFail();
        $city = LocationCatalog::citiesForRegion($region)[0];
        $company = Company::query()->create([
            'user_id' => $owner->id, 'name' => 'Hidden Wheels', 'slug' => 'hidden-wheels', 'region_id' => $region->id, 'city' => $city, 'phone' => '+359888000000',
        ]);

        $check = function (bool $shown) use ($company, $region): void {
            auth()->logout();
            $this->app['auth']->forgetGuards();
            $page = $this->get(route('company.show', $company));
            $shown ? $page->assertOk() : $page->assertNotFound();
            $this->getJson('/api/app/companies/'.$company->id)->assertStatus($shown ? 200 : 404);
            $this->assertSame($shown, app(DealerDirectoryService::class)->search(request())->total() === 1);
            $this->assertCount($shown ? 1 : 0, app(DealerDirectoryService::class)->mapMarkers(request()));
            $this->assertCount($shown ? 1 : 0, app(DealerDirectoryService::class)->citiesWithCounts($region));
            $this->assertSame($shown, str_contains(json_encode(app(SitemapBuilder::class)->htmlSections()), 'Hidden Wheels'));
            $this->assertSame($shown, str_contains($this->get('/sitemap.xml')->getContent(), 'hidden-wheels'));
        };

        $check(true);
        $suspension = app(AccountSuspension::class);
        $suspension->suspendCompany($company, $admin, 'Test');
        $check(false);
        $this->actingAs($admin)->get(route('company.show', $company))->assertOk();
        $suspension->restoreCompany($company);
        $check(true);

        $suspension->suspendUser($owner, $admin, 'Test');
        $check(false);
        $suspension->restoreUser($owner);
        $check(true);
    }

    public function test_an_app_token_unused_for_180_days_is_refused(): void
    {
        $user = User::factory()->create();
        $idle = $user->createToken('app');
        $user->tokens()->first()->forceFill([
            'last_used_at' => now()->subDays(181),
        ])->save();

        $this->withToken($idle->plainTextToken)->getJson('/api/app/me')->assertUnauthorized();
        $this->assertSame(0, $user->tokens()->count());

        $used = $user->fresh()->createToken('app');
        $user->tokens()->first()->forceFill([
            'created_at' => now()->subDays(200),
            'last_used_at' => now()->subDay(),
        ])->save();

        $this->withToken($used->plainTextToken)->getJson('/api/app/me')->assertOk();
    }

    private function listing(User $seller, array $extra): Listing
    {
        return Listing::query()->create(array_merge([
            'user_id' => $seller->id,
            'brand_id' => (int) VehicleBrand::query()->value('id'),
            'model_id' => (int) VehicleModel::query()->value('id'),
            'region_id' => (int) Region::query()->value('id'),
            'title' => 'Suspension car',
            'slug' => 'suspension-'.str()->lower(str()->random(8)),
            'status' => ListingStatus::Published,
            'price' => 12000,
            'year' => 2018,
            'published_at' => now(),
            'expires_at' => now()->addMonths(6),
        ], $extra));
    }
}
