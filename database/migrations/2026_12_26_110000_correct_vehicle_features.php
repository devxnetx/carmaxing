<?php

use App\Support\VehicleFeatures;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $damaged = DB::table('vehicle_features')->where('slug', 'damaged')->value('id');

        // A new database gets the list from CatalogSeeder.
        if (! $damaged) {
            return;
        }

        // This one read "Бавария" in Bulgarian and "Damaged / import" in English, so nobody can tell
        // what a seller meant. Taking it off is safer than calling a good car damaged.
        DB::table('listing_feature')->where('vehicle_feature_id', $damaged)->delete();

        // Every other feature keeps the meaning of its Bulgarian name, which is what sellers read.
        VehicleFeatures::sync();
    }

    public function down(): void
    {
        // The old names were wrong, so there is nothing to put back.
    }
};
