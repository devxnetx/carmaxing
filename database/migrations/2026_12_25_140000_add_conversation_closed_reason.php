<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('closed_reason', 20)->nullable()->after('closed_at');
        });

        DB::table('conversations')->whereNotNull('closed_at')->update(['closed_reason' => 'sold']);
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn('closed_reason');
        });
    }
};
