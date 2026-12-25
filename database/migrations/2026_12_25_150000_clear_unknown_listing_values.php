<?php

use App\Support\ListingFields;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->clear('listings', [
            'fuel_type' => array_keys(ListingFields::FUELS),
            'transmission' => array_keys(ListingFields::TRANSMISSIONS),
            'drivetrain' => array_keys(ListingFields::DRIVETRAINS),
            'body_type' => array_keys(ListingFields::BODIES),
            'euro_standard' => ListingFields::EUROS,
            'registration_type' => array_keys(ListingFields::REGISTRATIONS),
        ]);

        if (Schema::hasTable('tenders')) {
            $this->clear('tenders', [
                'fuel_type' => array_keys(ListingFields::FUELS),
                'transmission' => array_keys(ListingFields::TRANSMISSIONS),
                'body_type' => array_keys(ListingFields::BODIES),
            ]);
        }
    }

    public function down(): void
    {
        // Cleared values were not in the allowed lists, so they are not restored.
    }

    /** @param  array<string, list<string>>  $columns */
    private function clear(string $table, array $columns): void
    {
        foreach ($columns as $column => $allowed) {
            if (! Schema::hasColumn($table, $column)) {
                continue;
            }

            DB::table($table)
                ->whereNotNull($column)
                ->whereNotIn($column, $allowed)
                ->update([$column => null]);
        }
    }
};
