<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The VIN mark now follows the VIN number. Until now the seller ticked it separately, and the app never did. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('listings')
            ->whereNotNull('vin')
            ->where('vin', '!=', '')
            ->where('has_vin', false)
            ->update(['has_vin' => true]);
    }

    public function down(): void {}
};
