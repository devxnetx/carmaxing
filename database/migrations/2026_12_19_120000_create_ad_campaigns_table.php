<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('provider')->default('profitshare');
            $table->string('spot');
            $table->string('tracking_type');
            $table->string('link');
            $table->string('desktop_image_path');
            $table->string('mobile_image_path')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('impression_limit')->nullable();
            $table->unsignedInteger('impressions_served')->default(0);
            $table->unsignedSmallInteger('priority')->default(1);
            $table->unsignedInteger('price_cents')->nullable();
            $table->string('currency', 3)->default('EUR');
            $table->string('status');
            $table->boolean('is_paused')->default(false);
            $table->string('stripe_checkout_session_id')->nullable()->index();
            $table->string('stripe_payment_intent_id')->nullable();
            $table->string('invoice_number')->nullable()->unique();
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_campaigns');
    }
};
