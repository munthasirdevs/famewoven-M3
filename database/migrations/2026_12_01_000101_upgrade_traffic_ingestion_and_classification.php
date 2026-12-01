<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visitor_traffic', function (Blueprint $table): void {
            $table->string('traffic_classification', 24)->default('human')->after('is_bot');
            $table->boolean('is_conversion')->default(false)->after('traffic_classification');
            $table->index(['traffic_classification', 'created_at'], 'visitor_traffic_classification_created_idx');
        });

        DB::table('visitor_traffic')->where('is_bot', true)->update(['traffic_classification' => 'known_bot']);
        DB::table('visitor_traffic')->whereIn('event_type', ['inquiry_submitted', 'creator_application_submitted'])
            ->update(['is_conversion' => true]);

        Schema::create('analytics_quarantined_events', function (Blueprint $table): void {
            $table->id();
            $table->string('event_id', 64)->nullable();
            $table->string('site_id', 64)->nullable();
            $table->string('event_type', 40)->nullable();
            $table->string('path', 255)->nullable();
            $table->string('quarantine_reason', 64);
            $table->char('payload_digest', 64);
            $table->timestamp('quarantined_at');
            $table->timestamps();

            $table->index(['quarantine_reason', 'quarantined_at'], 'aqe_reason_at_idx');
        });

        Schema::create('analytics_ingestion_failures', function (Blueprint $table): void {
            $table->id();
            $table->string('stage', 40);
            $table->string('error_code', 64);
            $table->string('reason', 255);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_ingestion_failures');
        Schema::dropIfExists('analytics_quarantined_events');

        Schema::table('visitor_traffic', function (Blueprint $table): void {
            $table->dropIndex('visitor_traffic_classification_created_idx');
            $table->dropColumn(['traffic_classification', 'is_conversion']);
        });
    }
};
