<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_session_records', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('auth_epoch', 48)->nullable();
            $table->string('portal', 16);
            $table->string('device_description', 120);
            $table->unsignedBigInteger('last_activity_at');
            $table->unsignedBigInteger('expires_at')->index();
            $table->index(['user_id', 'auth_epoch', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_session_records');
    }
};
