<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('ad_campaigns')
            ->whereIn('spot', ['rail_left', 'rail_right'])
            ->update(['spot' => 'page_rails']);
    }

    public function down(): void
    {
        // The pair cannot be split back into a left spot and a right spot.
    }
};
