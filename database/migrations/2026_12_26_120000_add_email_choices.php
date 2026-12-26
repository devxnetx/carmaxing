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
            // These two emails went to everyone until now, so they start switched on.
            $table->boolean('notify_favorites')->default(true)->after('subscribe_news');
            $table->boolean('notify_listing_tips')->default(true)->after('notify_favorites');
        });

        // Proof of who agreed to which email, when and where.
        Schema::create('email_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 40);
            $table->boolean('granted');
            $table->string('source', 40);
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'kind']);
        });

        // Addresses that asked for no more offers. Only a hash is kept, so the list can stay after an account is deleted.
        Schema::create('email_stops', function (Blueprint $table) {
            $table->id();
            $table->char('email_hash', 64)->unique();
            $table->string('source', 40);
            $table->timestamp('created_at')->nullable();
        });

        // These people switched the news on before the site kept a record. The exact time is not known.
        DB::table('users')->where('subscribe_news', true)->orderBy('id')->select('id')->chunkById(500, function ($users) {
            DB::table('email_consents')->insert($users->map(fn ($user) => [
                'user_id' => $user->id,
                'kind' => 'news',
                'granted' => true,
                'source' => 'before_records',
                'created_at' => now(),
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_stops');
        Schema::dropIfExists('email_consents');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['notify_favorites', 'notify_listing_tips']);
        });
    }
};
