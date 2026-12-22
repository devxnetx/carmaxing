<?php

use App\Services\ListingLifecycle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_events', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->date('occurred_on');
            $table->foreignId('listing_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('source', 40)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['occurred_on', 'name']);
            $table->index(['listing_id', 'name', 'occurred_on']);
        });

        Schema::table('ad_campaigns', function (Blueprint $table) {
            $table->unsignedInteger('clicks')->default(0);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 100)->nullable();
        });

        Schema::table('listings', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable();
            $table->boolean('free_renewal_used')->default(false);
            $table->timestamp('expiry_warning_sent_at')->nullable();
            $table->string('acquisition_source', 100)->nullable();
            $table->string('acquisition_medium', 100)->nullable();
            $table->string('acquisition_campaign', 100)->nullable();
        });

        app(ListingLifecycle::class)->grantExistingPublishedAds();
    }

    public function down(): void
    {
        Schema::dropIfExists('product_events');

        Schema::table('ad_campaigns', function (Blueprint $table) {
            $table->dropColumn('clicks');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['utm_source', 'utm_medium', 'utm_campaign']);
        });

        Schema::table('listings', function (Blueprint $table) {
            $table->dropColumn([
                'expires_at',
                'free_renewal_used',
                'expiry_warning_sent_at',
                'acquisition_source',
                'acquisition_medium',
                'acquisition_campaign',
            ]);
        });
    }
};
