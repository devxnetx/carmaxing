<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Technical data from outside sources, kept apart from users and ads. */
return new class extends Migration
{
    public function up(): void
    {
        // The same VIN is not looked up twice.
        Schema::create('vin_lookups', function (Blueprint $table) {
            $table->string('vin', 17)->primary();
            $table->json('data');
            $table->timestamps();
        });

        Schema::create('vehicle_modifications', function (Blueprint $table) {
            $table->id();
            $table->string('source', 20);
            $table->string('source_id', 40);
            $table->foreignId('brand_id')->constrained('vehicle_brands')->cascadeOnDelete();
            $table->foreignId('model_id')->constrained('vehicle_models')->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('generation', 100)->nullable();
            $table->unsignedSmallInteger('generation_from')->nullable();
            $table->unsignedSmallInteger('generation_to')->nullable();
            $table->unsignedSmallInteger('year_from')->nullable();
            $table->unsignedSmallInteger('year_to')->nullable();
            $table->string('body_type', 20)->nullable();
            $table->string('fuel_type', 20)->nullable();
            $table->string('transmission', 20)->nullable();
            $table->string('drivetrain', 10)->nullable();
            $table->unsignedSmallInteger('engine_power_hp')->nullable();
            $table->unsignedSmallInteger('engine_displacement_cc')->nullable();
            $table->timestamps();

            $table->unique(['source', 'source_id']);
            $table->index(['model_id', 'year_from', 'year_to']);
        });

        Schema::table('listings', function (Blueprint $table) {
            $table->foreignId('modification_id')->nullable()->constrained('vehicle_modifications')->nullOnDelete();
            // As text too, so the ad keeps them when the source of the data changes.
            $table->string('modification_name', 160)->nullable();
            $table->string('generation', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('modification_id');
            $table->dropColumn(['modification_name', 'generation']);
        });
        Schema::dropIfExists('vehicle_modifications');
        Schema::dropIfExists('vin_lookups');
    }
};
