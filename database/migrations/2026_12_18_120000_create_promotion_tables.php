<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotion_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('price_cents');
            $table->string('currency', 3)->default('EUR');
            $table->unsignedSmallInteger('duration_days');
            $table->string('border_color', 7);
            $table->unsignedSmallInteger('priority');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('listing_promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('promotion_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('plan_name');
            $table->text('plan_description')->nullable();
            $table->unsignedInteger('price_cents');
            $table->string('currency', 3)->default('EUR');
            $table->unsignedSmallInteger('duration_days');
            $table->string('border_color', 7);
            $table->unsignedSmallInteger('priority');
            $table->string('status', 20)->default('pending');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('stripe_checkout_session_id')->nullable()->unique();
            $table->string('stripe_payment_intent_id')->nullable();
            $table->timestamps();

            $table->index(['listing_id', 'status', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_promotions');
        Schema::dropIfExists('promotion_plans');
    }
};
