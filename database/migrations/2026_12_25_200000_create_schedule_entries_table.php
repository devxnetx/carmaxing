<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_entries', function (Blueprint $table) {
            $table->id();
            $table->string('type', 16);
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedInteger('amount_cents')->nullable();
            $table->string('currency', 3)->default('EUR');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('repeats_monthly')->default(false);
            $table->timestamps();
        });

        $now = now();

        DB::table('schedule_entries')->insert([
            [
                'type' => 'expense',
                'title' => 'Register LTD',
                'description' => null,
                'amount_cents' => 12000,
                'currency' => 'EUR',
                'starts_on' => '2026-12-25',
                'ends_on' => '2027-01-05',
                'repeats_monthly' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'type' => 'expense',
                'title' => 'Hosting contabo',
                'description' => null,
                'amount_cents' => 1000,
                'currency' => 'EUR',
                'starts_on' => '2026-12-01',
                'ends_on' => '2026-12-09',
                'repeats_monthly' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'type' => 'expense',
                'title' => 'Apple store registration',
                'description' => null,
                'amount_cents' => 10000,
                'currency' => 'USD',
                'starts_on' => '2027-01-05',
                'ends_on' => '2027-01-10',
                'repeats_monthly' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'type' => 'expense',
                'title' => 'Google play store',
                'description' => null,
                'amount_cents' => 2500,
                'currency' => 'USD',
                'starts_on' => '2027-01-05',
                'ends_on' => '2027-01-10',
                'repeats_monthly' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'type' => 'expense',
                'title' => 'Grok AI',
                'description' => null,
                'amount_cents' => 3600,
                'currency' => 'EUR',
                'starts_on' => '2026-12-10',
                'ends_on' => '2026-12-15',
                'repeats_monthly' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'type' => 'expense',
                'title' => 'Register .bg domain',
                'description' => null,
                'amount_cents' => 3000,
                'currency' => 'EUR',
                'starts_on' => '2026-12-25',
                'ends_on' => '2027-01-01',
                'repeats_monthly' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'type' => 'event',
                'title' => 'Google play testing',
                'description' => null,
                'amount_cents' => 1500,
                'currency' => 'EUR',
                'starts_on' => '2027-01-10',
                'ends_on' => '2027-01-25',
                'repeats_monthly' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_entries');
    }
};
