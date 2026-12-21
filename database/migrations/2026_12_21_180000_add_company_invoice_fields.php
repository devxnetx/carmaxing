<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('eik', 9)->nullable()->after('address');
            $table->string('vat_number', 20)->nullable()->after('eik');
            $table->string('mol')->nullable()->after('vat_number');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['eik', 'vat_number', 'mol']);
        });
    }
};
