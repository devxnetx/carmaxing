<?php

use App\Support\VehicleCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['vehicle_brands', 'vehicle_models'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('is_other')->default(false);
            });
        }

        foreach (['listings', 'tenders'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('custom_brand', 60)->nullable()->after('model_id');
                $table->string('custom_model', 60)->nullable()->after('custom_brand');
            });
        }

        // A new database gets the list from CatalogSeeder.
        if (DB::table('vehicle_brands')->exists()) {
            VehicleCatalog::sync();
        }
    }

    public function down(): void
    {
        foreach (['listings', 'tenders'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['custom_brand', 'custom_model']);
            });
        }

        foreach (['vehicle_brands', 'vehicle_models'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('is_other');
            });
        }
    }
};
