<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('traffic_daily_aggregates', function (Blueprint $table): void {
            $table->id();
            $table->date('aggregate_date');
            $table->string('site_id', 64)->default('famewoven');
            $table->string('path', 255);
            $table->string('source_category', 24)->default('direct');
            $table->string('device_type', 24)->default('unknown');
            $table->string('traffic_classification', 24)->default('human');
            $table->unsignedInteger('page_views')->default(0);
            $table->unsignedInteger('conversions')->default(0);
            $table->unsignedInteger('event_count')->default(0);
            $table->timestamps();

            $table->unique(
                ['aggregate_date', 'site_id', 'path', 'source_category', 'device_type', 'traffic_classification'],
                'tda_dimensions_unique'
            );
            $table->index('aggregate_date');
        });

        Schema::create('analytics_rights_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('request_id')->unique();
            $table->string('request_type', 20); // access, deletion
            $table->char('identifier_hash', 64);
            $table->string('status', 20)->default('fulfilled');
            $table->unsignedInteger('records_affected')->default(0);
            $table->unsignedBigInteger('requested_by_user_id')->nullable();
            $table->dateTime('requested_at');
            $table->dateTime('fulfilled_at');
            $table->timestamps();

            $table->index(['request_type', 'fulfilled_at']);
            $table->index('identifier_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_rights_requests');
        Schema::dropIfExists('traffic_daily_aggregates');
    }
};
