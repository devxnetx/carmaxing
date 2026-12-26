<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            // Not a price type: a car for parts can also have a price for all of it.
            $table->boolean('for_parts')->default(false)->index();
        });

        // A missing part has no row.
        Schema::create('listing_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('part', 40);
            $table->unsignedInteger('price')->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->timestamps();
            $table->unique(['listing_id', 'part']);
            $table->index(['part', 'sold_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_parts');
        Schema::table('listings', function (Blueprint $table) {
            $table->dropIndex(['for_parts']);
            $table->dropColumn('for_parts');
        });
    }
};
