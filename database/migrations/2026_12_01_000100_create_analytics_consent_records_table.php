<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_consent_records', function (Blueprint $table): void {
            $table->id();
            $table->uuid('record_id')->unique();
            $table->string('purpose', 40);
            $table->string('decision', 20);
            $table->string('policy_version', 20);
            $table->string('signal_state', 30)->default('explicit_choice');
            $table->timestamp('decided_at');
            $table->timestamps();

            $table->index(['purpose', 'decision', 'decided_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_consent_records');
    }
};
