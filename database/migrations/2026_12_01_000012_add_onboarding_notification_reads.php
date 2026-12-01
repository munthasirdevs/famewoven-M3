<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('onboarding_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('review_generation')->default(0);
        });

        Schema::create('onboarding_request_reads', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('onboarding_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('review_generation');
            $table->timestamp('read_at');
            $table->primary(['user_id', 'onboarding_request_id', 'review_generation'], 'onboarding_request_reads_pk');
            $table->index('onboarding_request_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onboarding_request_reads');

        Schema::table('onboarding_requests', function (Blueprint $table): void {
            $table->dropColumn('review_generation');
        });
    }
};
