<?php

use App\Models\CompanySetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stripe_payouts', function (Blueprint $table) {
            $table->boolean('is_test')->default(false);
            // Stripe does not say which payments and fees are inside a manual payout.
            $table->integer('gross_cents')->nullable()->change();
            $table->integer('fee_cents')->nullable()->change();
        });

        if (CompanySetting::testMode()) {
            DB::table('stripe_payouts')->update(['is_test' => true]);
        }
    }

    public function down(): void
    {
        DB::table('stripe_payouts')->whereNull('gross_cents')->update(['gross_cents' => DB::raw('net_cents'), 'fee_cents' => 0]);

        Schema::table('stripe_payouts', function (Blueprint $table) {
            $table->dropColumn('is_test');
            $table->integer('gross_cents')->nullable(false)->change();
            $table->integer('fee_cents')->nullable(false)->change();
        });
    }
};
