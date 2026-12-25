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
        Schema::table('company_settings', function (Blueprint $table) {
            $table->date('vat_from')->nullable()->after('vat_enabled');
            $table->string('bank_transfer_mode', 10)->default('stripe')->after('company_iban');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('stripe_customer_id')->nullable()->after('wallet_hold_cents');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('order_number', 20)->nullable()->unique()->after('number');
            $table->json('seller')->nullable()->after('gross_cents');
            $table->string('bank_reference')->nullable()->after('stripe_payout_id');
            $table->boolean('is_test')->default(false)->after('is_sample');
        });

        Schema::table('credit_notes', function (Blueprint $table) {
            $table->json('seller')->nullable()->after('gross_cents');
            $table->string('reason')->nullable()->after('seller');
            $table->string('bank_reference')->nullable()->after('stripe_charge_id');
            $table->boolean('is_test')->default(false)->after('bank_reference');
        });

        Schema::table('wallet_topups', function (Blueprint $table) {
            $table->string('payment_method', 20)->default('card')->after('status');
            $table->string('order_number', 20)->nullable()->unique()->after('payment_method');
            $table->string('proforma_number', 20)->nullable()->unique()->after('order_number');
            $table->json('bank_details')->nullable()->after('proforma_number');
            $table->json('seller')->nullable()->after('bank_details');
            $table->string('stripe_payment_intent_id')->nullable()->unique()->after('stripe_checkout_session_id');
            $table->timestamp('expires_at')->nullable()->after('seller');
            $table->timestamp('start_consent_at')->nullable()->after('expires_at');
        });

        Schema::create('wallet_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('gross_cents');
            $table->unsignedInteger('hold_cents')->default(0);
            $table->string('source', 12);
            $table->string('status', 12)->index();
            $table->string('reason')->nullable();
            $table->string('stripe_refund_id')->nullable()->unique();
            $table->string('bank_reference')->nullable();
            $table->foreignId('credit_note_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('error')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_refunds');
        Schema::table('wallet_topups', function (Blueprint $table) {
            $table->dropUnique(['order_number']);
            $table->dropUnique(['proforma_number']);
            $table->dropUnique(['stripe_payment_intent_id']);
            $table->dropColumn(['payment_method', 'order_number', 'proforma_number', 'bank_details', 'seller', 'stripe_payment_intent_id', 'expires_at', 'start_consent_at']);
        });
        Schema::table('credit_notes', function (Blueprint $table) {
            $table->dropColumn(['seller', 'reason', 'bank_reference', 'is_test']);
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['order_number']);
            $table->dropColumn(['order_number', 'seller', 'bank_reference', 'is_test']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('stripe_customer_id');
        });
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn(['vat_from', 'bank_transfer_mode']);
        });
    }

    private function backfill(): void
    {
        foreach (DB::table('wallet_topups')->orderBy('id')->get(['id', 'invoice_id']) as $topup) {
            $order = 'W'.str_pad((string) $topup->id, 9, '0', STR_PAD_LEFT);
            DB::table('wallet_topups')->where('id', $topup->id)->update(['order_number' => $order]);

            if ($topup->invoice_id) {
                DB::table('invoices')->where('id', $topup->invoice_id)->update(['order_number' => $order]);
            }
        }

        // Until now a document showed whatever the settings said on the day it was opened.
        $settings = DB::table('company_settings')->first();
        $seller = json_encode([
            'name' => $settings->company_name ?? 'CARMAXING',
            'address' => $settings->company_address ?? '',
            'eik' => $settings->company_eik ?? '',
            'vat' => $settings->company_vat_number ?? '',
            'mol' => $settings->company_mol ?? '',
            'bank' => $settings->company_bank_name ?? '',
            'iban' => $settings->company_iban ?? '',
            'eshop' => $settings->nra_eshop_number ?? '',
            'pos' => $settings->virtual_pos_number ?? '',
        ], JSON_UNESCAPED_UNICODE);
        $test = CompanySetting::testMode();

        DB::table('invoices')->update(['seller' => $seller, 'is_test' => $test]);
        DB::table('credit_notes')->update(['seller' => $seller, 'is_test' => $test]);
    }
};
