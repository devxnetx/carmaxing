<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Older rows stored the Sofia wall clock in issued_at. The column is read as UTC.
        $this->convertIssuedAt('invoices');
        $this->convertIssuedAt('credit_notes');
        $this->keepInvoices();
    }

    public function down(): void
    {
        $this->convertIssuedAt('invoices', toSofia: true);
        $this->convertIssuedAt('credit_notes', toSofia: true);
    }

    public function convertIssuedAt(string $table, bool $toSofia = false): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'issued_at')) {
            return;
        }

        foreach (DB::table($table)->whereNotNull('issued_at')->get(['id', 'issued_at']) as $row) {
            $parsed = Carbon::parse((string) $row->issued_at, $toSofia ? 'UTC' : 'Europe/Sofia');
            $stored = $toSofia ? $parsed->timezone('Europe/Sofia') : $parsed->utc();

            DB::table($table)->where('id', $row->id)->update([
                'issued_at' => $stored->format('Y-m-d H:i:s'),
            ]);
        }
    }

    private function keepInvoices(): void
    {
        foreach (['invoices', 'credit_notes', 'wallet_topups', 'wallet_transactions'] as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'user_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropForeign(['user_id']);
                $blueprint->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            });
        }
    }
};
