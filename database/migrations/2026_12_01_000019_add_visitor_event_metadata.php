<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visitor_traffic', function (Blueprint $table): void {
            $table->uuid('event_id')->nullable()->unique();
            $table->string('event_type', 32)->nullable();
            $table->dateTime('occurred_at')->nullable();
            $table->dateTime('received_at')->nullable();
            $table->string('source_category', 24)->nullable();
            $table->string('consent_mode', 16)->nullable();
            $table->string('consent_version', 16)->nullable();
            $table->string('site_id', 64)->nullable();
            $table->index(['site_id', 'event_type', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::table('visitor_traffic', function (Blueprint $table): void {
            $table->dropUnique(['event_id']);
            $table->dropIndex(['site_id', 'event_type', 'occurred_at']);
        });
        Schema::table('visitor_traffic', function (Blueprint $table): void {
            $table->dropColumn(['event_id', 'event_type', 'occurred_at', 'received_at', 'source_category', 'consent_mode', 'consent_version', 'site_id']);
        });
    }
};
