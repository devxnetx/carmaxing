<?php

namespace Tests\Unit;

use App\Models\Listing;
use Tests\TestCase;

class ListingCardFactsTest extends TestCase
{
    public function test_an_empty_card_fact_is_left_out(): void
    {
        $listing = new Listing([
            'year' => 2018,
            'mileage' => null,
            'fuel_type' => 'diesel',
            'euro_standard' => null,
            'transmission' => 'automatic',
            'engine_power_hp' => null,
        ]);

        $html = view('components.listing-card-facts', ['listing' => $listing])->render();

        $this->assertStringContainsString('2018', $html);
        $this->assertStringContainsString(__('messages.fuel_diesel'), $html);
        $this->assertStringContainsString(__('messages.transmission_automatic'), $html);
        $this->assertStringNotContainsString('—', $html);
        $this->assertStringNotContainsString(__('messages.km'), $html);
        $this->assertStringNotContainsString(__('messages.hp'), $html);
    }
}
