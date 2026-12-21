<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->integer('wallet_balance_cents')->default(0)->after('email');
        });

        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();
            $table->string('company_name')->default('CARMAXING');
            $table->string('company_eik', 9)->nullable();
            $table->string('company_vat_number', 20)->nullable();
            $table->string('company_mol')->nullable();
            $table->string('company_address')->nullable();
            $table->string('company_bank_name')->nullable();
            $table->string('company_iban', 34)->nullable();
            $table->boolean('vat_enabled')->default(false);
            $table->unsignedTinyInteger('vat_rate')->default(20);
            $table->string('nra_eshop_number', 32)->nullable();
            $table->string('virtual_pos_number', 32)->nullable();
            $table->string('accountant_email')->default('zgdevv@gmail.com');
            $table->boolean('auto_send_monthly_report')->default(true);
            $table->timestamps();
        });

        DB::table('company_settings')->insert([
            'company_name' => 'CARMAXING',
            'vat_enabled' => false,
            'vat_rate' => 20,
            'accountant_email' => 'zgdevv@gmail.com',
            'auto_send_monthly_report' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('fiscal_counters', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedBigInteger('last_number')->default(0);
        });

        DB::table('fiscal_counters')->insert([
            'name' => 'documents',
            'last_number' => 0,
        ]);

        Schema::create('billing_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('customer_type', 3)->default('b2c');
            $table->string('customer_name')->nullable();
            $table->string('eik', 13)->nullable();
            $table->string('vat_number', 20)->nullable();
            $table->string('mol')->nullable();
            $table->string('address')->nullable();
            $table->string('country_code', 2)->default('BG');
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('number', 10)->unique();
            $table->date('issue_date');
            $table->date('tax_event_date');
            $table->dateTime('issued_at');
            $table->char('currency', 3)->default('EUR');
            $table->unsignedInteger('net_cents');
            $table->unsignedTinyInteger('vat_rate');
            $table->unsignedInteger('vat_cents');
            $table->unsignedInteger('gross_cents');
            $table->unsignedInteger('refunded_gross_cents')->default(0);
            $table->string('payment_method', 20)->default('STRIPE_CARD');
            $table->string('customer_type', 3);
            $table->string('customer_name');
            $table->string('customer_eik', 13)->nullable();
            $table->string('customer_vat_number', 20)->nullable();
            $table->string('customer_mol')->nullable();
            $table->string('customer_address')->nullable();
            $table->string('customer_country', 2)->default('BG');
            $table->string('customer_email');
            $table->string('stripe_checkout_session_id')->nullable()->unique();
            $table->string('stripe_payment_intent_id')->nullable()->index();
            $table->string('stripe_charge_id')->nullable()->index();
            $table->string('stripe_balance_transaction_id')->nullable();
            $table->integer('stripe_fee_cents')->nullable();
            $table->integer('stripe_net_cents')->nullable();
            $table->string('stripe_payout_id')->nullable()->index();
            $table->boolean('is_sample')->default(false);
            $table->timestamps();
        });

        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('number', 10)->unique();
            $table->date('issue_date');
            $table->dateTime('issued_at');
            $table->unsignedInteger('net_cents');
            $table->unsignedTinyInteger('vat_rate');
            $table->unsignedInteger('vat_cents');
            $table->unsignedInteger('gross_cents');
            $table->string('stripe_refund_id')->nullable()->unique();
            $table->string('stripe_charge_id')->nullable();
            $table->timestamps();
        });

        Schema::create('wallet_topups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('net_cents');
            $table->unsignedTinyInteger('vat_rate');
            $table->unsignedInteger('vat_cents');
            $table->unsignedInteger('gross_cents');
            $table->string('status', 16)->default('pending')->index();
            $table->string('stripe_checkout_session_id')->nullable()->unique();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_type', 3);
            $table->string('customer_name');
            $table->string('customer_eik', 13)->nullable();
            $table->string('customer_vat_number', 20)->nullable();
            $table->string('customer_mol')->nullable();
            $table->string('customer_address')->nullable();
            $table->string('customer_country', 2)->default('BG');
            $table->timestamps();
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 6);
            $table->unsignedInteger('amount_cents');
            $table->integer('balance_after_cents');
            $table->string('reason', 32);
            $table->string('description');
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('credit_note_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('listing_promotion_id')->nullable()->constrained('listing_promotions')->nullOnDelete();
            $table->foreignId('ad_campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('stripe_payouts', function (Blueprint $table) {
            $table->id();
            $table->string('stripe_payout_id')->unique();
            $table->integer('gross_cents');
            $table->integer('fee_cents');
            $table->integer('net_cents');
            $table->char('currency', 3)->default('EUR');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_payouts');
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('wallet_topups');
        Schema::dropIfExists('credit_notes');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('billing_profiles');
        Schema::dropIfExists('fiscal_counters');
        Schema::dropIfExists('company_settings');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('wallet_balance_cents');
        });
    }
};
