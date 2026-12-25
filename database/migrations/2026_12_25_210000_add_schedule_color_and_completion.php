<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedule_entries', function (Blueprint $table) {
            $table->string('color', 7)->default('#1d4ed8');
            $table->json('completed_keys')->nullable();
        });

        $colors = [
            'Register LTD' => '#1d4ed8',
            'Hosting contabo' => '#0f766e',
            'Apple store registration' => '#7c3aed',
            'Google play store' => '#0369a1',
            'Grok AI' => '#be123c',
            'Register .bg domain' => '#b45309',
            'Google play testing' => '#15803d',
        ];

        foreach ($colors as $title => $color) {
            DB::table('schedule_entries')->where('title', $title)->update(['color' => $color]);
        }
    }

    public function down(): void
    {
        Schema::table('schedule_entries', function (Blueprint $table) {
            $table->dropColumn(['color', 'completed_keys']);
        });
    }
};
