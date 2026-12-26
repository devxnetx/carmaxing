<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Listing;
use App\Models\ListingBid;
use App\Models\ListingPromotion;
use App\Models\Message;
use App\Models\Region;
use App\Models\SavedSearch;
use App\Models\User;
use App\Services\MarketValueService;
use App\Services\SavedSearchAlertService;
use App\Support\CarParts;
use App\Support\VehicleCatalog;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CarsForPartsTest extends TestCase
{
    use RefreshDatabase;

    private User $yard;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
        $this->yard = User::factory()->create(['account_type' => 'company']);
        $this->company = Company::query()->create(['user_id' => $this->yard->id, 'name' => 'Yard', 'slug' => 'yard']);
    }

    public function test_every_part_has_a_name_in_both_languages_and_an_icon(): void
    {
        $icons = file_get_contents(resource_path('views/components/part-icon.blade.php'));

        foreach (CarParts::codes() as $code) {
            foreach (['bg', 'en'] as $locale) {
                $this->assertNotSame('parts.names.'.$code, __('parts.names.'.$code, [], $locale));
            }

            $this->assertStringContainsString("'".CarParts::icon($code)."' =>", $icons);
        }

        app()->setLocale('en');
        $this->assertSame(['left headlight', 'ABS unit'], [CarParts::nameInText('headlight_left'), CarParts::nameInText('abs_unit')]);
    }

    public function test_a_company_posts_a_car_for_parts_without_mileage_gearbox_or_price(): void
    {
        $this->actingAs($this->yard)->get(route('listings.create'))->assertOk()->assertSee('name="for_parts"', false)->assertSee('parts[engine][state]', false);

        $ad = $this->partsCar([
            'engine' => ['state' => 'available', 'price' => 650],
            'gearbox' => ['state' => 'available', 'price' => ''],
            'hood' => ['state' => 'missing'],
            'made_up' => ['state' => 'available'],
        ]);

        $this->assertTrue($ad->for_parts);
        $this->assertNull($ad->mileage);
        $this->assertSame(['engine' => 650, 'gearbox' => null], $ad->parts()->orderBy('part')->pluck('price', 'part')->all());

        $this->actingAs(User::factory()->create())->get(route('listings.show', $ad))
            ->assertOk()
            ->assertSee('650 '.__('messages.eur'))
            ->assertSee(__('messages.part_ask'))
            ->assertDontSee('title="'.__('messages.compare_add').'"', false);
    }

    public function test_only_a_company_can_and_an_auction_or_a_paid_promotion_stands_in_the_way(): void
    {
        $private = User::factory()->create();
        $this->actingAs($private)->get(route('listings.create'))->assertOk()->assertDontSee('name="for_parts"', false);
        $this->post(route('listings.store'), $this->ad(['for_parts' => 1, 'pricing_type' => 'negotiable', 'parts' => ['engine' => ['state' => 'available']]]))->assertSessionHasErrors('for_parts');

        $this->actingAs($this->yard);
        $this->post(route('listings.store'), $this->ad(['for_parts' => 1, 'pricing_type' => 'negotiable', 'parts' => ['engine' => ['state' => 'missing']]]))->assertSessionHasErrors('parts');
        $this->post(route('listings.store'), $this->ad(['for_parts' => 1, 'pricing_type' => 'auction', 'price' => 100, 'parts' => ['engine' => ['state' => 'available']]]))->assertSessionHasErrors('pricing_type');
        $this->assertSame(0, Listing::query()->count());

        $whole = $this->wholeCar();
        $change = ['for_parts' => 1, 'pricing_type' => 'negotiable', 'parts' => ['engine' => ['state' => 'available']]];
        $promotion = ListingPromotion::query()->create([
            'listing_id' => $whole->id, 'user_id' => $this->yard->id, 'plan_name' => 'Top', 'price_cents' => 100, 'currency' => 'EUR', 'duration_days' => 7,
            'status' => ListingPromotion::ACTIVE, 'starts_at' => now(), 'ends_at' => now()->addWeek(), 'priority' => 1, 'border_color' => '#ff0000',
        ]);
        $this->put(route('listings.update', $whole), $this->ad($change))->assertSessionHasErrors('for_parts');
        $promotion->delete();
        ListingBid::query()->create(['listing_id' => $whole->id, 'user_id' => $private->id, 'amount' => 500]);
        $this->put(route('listings.update', $whole), $this->ad($change))->assertSessionHasErrors('for_parts');
        $this->assertFalse($whole->fresh()->for_parts);
    }

    public function test_a_whole_car_becomes_one_for_parts_and_keeps_its_photos_and_facts(): void
    {
        $this->actingAs($this->yard);
        $ad = $this->wholeCar();
        $photo = $ad->images()->value('id');
        $form = $this->ad();
        unset($form['images']);

        $this->put(route('listings.update', $ad), [...$form, 'for_parts' => 1, 'pricing_type' => 'negotiable', 'parts' => ['engine' => ['state' => 'available']]])->assertSessionHasNoErrors();
        $ad->refresh();
        $this->assertSame([true, $photo, 120000], [$ad->for_parts, $ad->images()->value('id'), $ad->mileage]);

        // Back to a whole car needs everything that a whole car needs.
        unset($form['mileage']);
        $this->put(route('listings.update', $ad), [...$form, 'for_parts' => 0, 'price' => 9000])->assertSessionHasErrors('mileage');
    }

    public function test_it_is_only_in_its_own_search(): void
    {
        $ad = $this->partsCar(['headlight_left' => ['state' => 'available', 'price' => 120], 'hood' => ['state' => 'available']], ['pricing_type' => 'fixed', 'price' => 1400]);
        $whole = $this->wholeCar();
        auth()->logout();
        $title = 'href="'.route('listings.show', $ad).'"';

        foreach ([route('search'), route('home'), route('company.show', $this->company)] as $page) {
            $this->get($page)->assertOk()->assertDontSee($title, false);
        }

        $this->get(route('company.show', $this->company))->assertSee(route('search.parts', ['company_id' => $this->company->id]));
        $this->get(route('search.parts'))->assertOk()->assertSee($title, false)->assertDontSee(route('listings.show', $whole));
        $this->get(route('search.parts', ['part' => 'headlight_left', 'brand_id' => $ad->brand_id, 'model_id' => $ad->model_id]))->assertOk()->assertSee('120 '.__('messages.eur'));
        $this->get(route('search.parts', ['part' => 'engine']))->assertOk()->assertSee(__('messages.parts_none_found'));
        $this->get(route('search.parts', ['part' => ['x'], 'modification' => ['y'], 'sort' => ['z']]))->assertOk();
        $this->get(route('search.form', ['scope' => 'parts', 'part' => 'hood']))->assertRedirect(route('search.parts').'?scope=parts&part=hood');

        // Its price says nothing about whole cars.
        $this->assertNull(app(MarketValueService::class)->estimate($ad));
        $this->assertSame([$whole->id], Listing::query()->inMarket()->pluck('id')->all());
    }

    public function test_with_a_part_picked_the_price_order_is_the_one_of_the_part(): void
    {
        $none = $this->partsCar(['hood' => ['state' => 'available']]);
        $dear = $this->partsCar(['hood' => ['state' => 'available', 'price' => 200]]);
        $cheap = $this->partsCar(['hood' => ['state' => 'available', 'price' => 90]]);

        $order = fn (string $sort) => $this->get(route('search.parts', ['part' => 'hood', 'sort' => $sort]))->assertOk()->viewData('listings')->pluck('id')->all();
        $this->assertSame([$cheap->id, $dear->id, $none->id], $order('price_asc'));
        $this->assertSame([$dear->id, $cheap->id, $none->id], $order('price_desc'));
    }

    public function test_a_buyer_asks_about_a_part_and_the_seller_marks_it_sold(): void
    {
        $ad = $this->partsCar(['headlight_left' => ['state' => 'available'], 'hood' => ['state' => 'available']]);
        $buyer = User::factory()->create(['locale' => 'bg']);

        $this->actingAs($buyer)->post(route('listings.messages.start', $ad), ['part' => 'headlight_left'])->assertRedirect();
        $sent = Message::query()->value('body');
        $this->assertStringContainsString(CarParts::nameInText('headlight_left'), $sent);
        $this->assertStringContainsString($ad->composeDisplayTitle(), $sent);

        $this->post(route('listings.parts.update', [$ad, 'headlight_left']), ['sold' => 1])->assertForbidden();
        $this->actingAs($this->yard)->get(route('listings.show', $ad))->assertSee(__('messages.part_mark_sold'));
        $this->post(route('listings.parts.update', [$ad, 'headlight_left']), ['sold' => 1])->assertRedirect();

        $this->actingAs($buyer)->get(route('search.parts', ['part' => 'headlight_left']))->assertSee(__('messages.parts_none_found'));
        $this->post(route('listings.messages.start', $ad), ['part' => 'headlight_left'])->assertSessionHasErrors('part');
        $this->get(route('listings.show', $ad))->assertOk()->assertSee(__('messages.part_sold'));

        // Saving the form again keeps it sold, and it can be sold again later.
        $form = $this->ad(['for_parts' => 1, 'pricing_type' => 'negotiable', 'parts' => ['headlight_left' => ['state' => 'sold']]]);
        unset($form['images']);
        $this->actingAs($this->yard)->put(route('listings.update', $ad), $form)->assertSessionHasNoErrors();
        $this->assertNotNull($ad->parts()->where('part', 'headlight_left')->value('sold_at'));
        $this->assertTrue($ad->parts()->where('part', 'hood')->exists());
        $this->post(route('listings.parts.update', [$ad, 'headlight_left']), ['sold' => 0]);
        $this->assertNull($ad->parts()->where('part', 'headlight_left')->value('sold_at'));
    }

    public function test_a_saved_parts_search_writes_about_new_cars(): void
    {
        Mail::fake();
        $buyer = User::factory()->create();
        $this->actingAs($buyer)->post(route('saved-searches.store'), ['scope' => 'parts', 'part' => 'hood'])->assertSessionHasNoErrors();
        $search = SavedSearch::query()->firstOrFail();
        $this->assertStringContainsString(CarParts::name('hood'), $search->name);

        $this->partsCar(['hood' => ['state' => 'available']]);
        $this->assertSame(1, app(SavedSearchAlertService::class)->matchCount($search));
        $this->actingAs($buyer)->get(route('saved-searches.index'))->assertOk()->assertSee('search-parts');
    }

    public function test_the_phone_app_gets_them_only_when_it_knows_them(): void
    {
        $ad = $this->partsCar(['engine' => ['state' => 'available', 'price' => 650], 'hood' => ['state' => 'available']]);
        $knows = ['X-App-Parts' => '1'];

        Sanctum::actingAs($this->yard);
        $this->getJson('/api/app/listings/'.$ad->id)->assertNotFound();
        $this->getJson('/api/app/listings')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/app/my/listings')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/app/my/listings', $knows)->assertOk()->assertJsonPath('data.0.for_parts', true)->assertJsonPath('data.0.parts_count', 2);
        $this->getJson('/api/app/listings/'.$ad->id, $knows)->assertOk()->assertJsonPath('data.parts.0.code', 'engine')->assertJsonPath('data.parts.0.price', 650)->assertJsonPath('data.leasing', null);
        $this->getJson('/api/app/listings?for_parts=1&part=engine', $knows)->assertOk()->assertJsonPath('data.0.part.price', 650);
        $this->getJson('/api/app/my/ad-form', $knows)->assertOk()->assertJsonPath('data.can_sell_parts', true);
        $this->getJson('/api/app/catalog')->assertOk()->assertJsonPath('part_groups.0.parts.0.code', 'engine');

        $this->getJson('/api/app/catalog/counts')->assertOk()->assertJsonPath('parts_count', 1);
        $this->getJson('/api/app/companies/'.$this->company->id)->assertOk()->assertJsonPath('company.parts_count', 1);

        $this->postJson("/api/app/my/listings/{$ad->id}/parts/engine", ['sold' => true], $knows)->assertOk()->assertJsonPath('data.sold', true);

        // An older version that saves the ad says nothing about parts, so they stay.
        $form = $this->ad(['pricing_type' => 'negotiable']);
        unset($form['images']);
        $this->putJson('/api/app/my/listings/'.$ad->id, $form)->assertOk();
        $this->assertSame([true, 2], [$ad->fresh()->for_parts, $ad->parts()->count()]);

        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/app/listings/{$ad->id}/messages", ['part' => 'hood'], $knows)->assertCreated();
        $this->getJson('/api/app/my/ad-form', $knows)->assertJsonPath('data.can_sell_parts', false);
    }

    /** @param  array<string, array<string, mixed>>  $parts */
    private function partsCar(array $parts, array $more = []): Listing
    {
        $form = $this->ad(['for_parts' => 1, 'pricing_type' => 'negotiable', 'parts' => $parts, ...$more]);
        unset($form['mileage'], $form['transmission']);
        $this->actingAs($this->yard)->post(route('listings.store'), $form)->assertSessionHasNoErrors();

        return Listing::query()->latest('id')->firstOrFail();
    }

    private function wholeCar(): Listing
    {
        $this->actingAs($this->yard)->post(route('listings.store'), $this->ad(['pricing_type' => 'fixed', 'price' => 9000]))->assertSessionHasNoErrors();

        return Listing::query()->latest('id')->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function ad(array $more = []): array
    {
        $brand = VehicleCatalog::findBrand('BMW');

        return [
            ...$this->requiredAdFacts(),
            'brand_id' => $brand->id,
            'model_id' => VehicleCatalog::findModel($brand, 'X3')->id,
            'year' => 2012,
            'currency' => 'EUR',
            'location_type' => 'bg',
            'city' => Region::query()->where('slug', 'plovdiv')->firstOrFail()->id.'::Пловдив',
            ...$more,
        ];
    }
}
