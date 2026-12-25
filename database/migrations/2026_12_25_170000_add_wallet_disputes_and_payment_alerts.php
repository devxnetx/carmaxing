<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('wallet_hold_cents')->default(0)->after('wallet_balance_cents');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->timestamp('mail_failed_at')->nullable()->after('is_sample');
        });

        Schema::table('credit_notes', function (Blueprint $table) {
            $table->timestamp('mail_failed_at')->nullable()->after('stripe_charge_id');
        });

        Schema::create('wallet_disputes', function (Blueprint $table) {
            $table->id();
            $table->string('stripe_dispute_id')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('amount_cents');
            $table->string('status', 10);
            $table->string('stripe_charge_id')->nullable();
            $table->string('stripe_payment_intent_id')->nullable();
            $table->timestamps();
        });

        Schema::create('stripe_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 40);
            $table->string('stripe_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('amount_cents')->nullable();
            $table->text('message');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['kind', 'stripe_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_alerts');
        Schema::dropIfExists('wallet_disputes');
        Schema::table('credit_notes', function (Blueprint $table) {
            $table->dropColumn('mail_failed_at');
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('mail_failed_at');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('wallet_hold_cents');
        });
    }
};
