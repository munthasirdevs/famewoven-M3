<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('creator_applications', function (Blueprint $table) {
            $table->string('profile_link', 500)->nullable()->after('handle');
            $table->unsignedInteger('follower_count')->nullable()->after('audience_size');
            $table->json('topics')->nullable()->after('niche');
            $table->string('preferred_contact', 100)->nullable()->after('email');
            $table->string('alternate_contact', 255)->nullable()->after('preferred_contact');
            $table->string('availability', 100)->nullable()->after('alternate_contact');
            $table->string('rate_currency', 20)->nullable()->after('availability');
            $table->decimal('rate_dedicated_post', 10, 2)->nullable()->after('rate_currency');
            $table->decimal('rate_thread', 10, 2)->nullable()->after('rate_dedicated_post');
            $table->decimal('rate_quote_post', 10, 2)->nullable()->after('rate_thread');
            $table->decimal('rate_repost', 10, 2)->nullable()->after('rate_quote_post');
            $table->text('rate_notes')->nullable()->after('rate_repost');
        });
    }

    public function down(): void
    {
        Schema::table('creator_applications', function (Blueprint $table) {
            $table->dropColumn([
                'profile_link',
                'follower_count',
                'topics',
                'preferred_contact',
                'alternate_contact',
                'availability',
                'rate_currency',
                'rate_dedicated_post',
                'rate_thread',
                'rate_quote_post',
                'rate_repost',
                'rate_notes',
            ]);
        });
    }
};
