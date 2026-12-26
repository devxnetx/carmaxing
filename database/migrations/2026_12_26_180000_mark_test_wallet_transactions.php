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
        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->boolean('is_test')->default(false);
        });

        // A top-up or a refund is a test when its invoice is. What was spent follows the
        // customer's last top-up or refund before it.
        $testInvoices = DB::table('invoices')->where('is_test', true)->pluck('id')->flip();
        $lastKind = [];

        DB::table('wallet_transactions')
            ->select(['id', 'user_id', 'invoice_id'])
            ->orderBy('id')
            ->chunk(500, function ($rows) use ($testInvoices, &$lastKind) {
                $testIds = [];

                foreach ($rows as $row) {
                    if ($row->invoice_id !== null) {
                        $lastKind[$row->user_id] = $testInvoices->has($row->invoice_id);
                    }

                    if ($lastKind[$row->user_id] ?? CompanySetting::testMode()) {
                        $testIds[] = $row->id;
                    }
                }

                DB::table('wallet_transactions')->whereIn('id', $testIds)->update(['is_test' => true]);
            });
    }

    public function down(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->dropColumn('is_test');
        });
    }
};
