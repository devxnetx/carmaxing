<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A change to an approved banner waits here, so the approved banner can keep running. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ad_campaigns', function (Blueprint $table) {
            $table->timestamp('change_requested_at')->nullable();
            $table->string('pending_spot')->nullable();
            $table->string('pending_link', 500)->nullable();
            $table->string('pending_desktop_image_path')->nullable();
            $table->string('pending_mobile_image_path')->nullable();
            $table->text('change_refusal_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ad_campaigns', function (Blueprint $table) {
            $table->dropColumn(['change_requested_at', 'pending_spot', 'pending_link', 'pending_desktop_image_path', 'pending_mobile_image_path', 'change_refusal_reason']);
        });
    }
};
