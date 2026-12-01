<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('multi_factor_recovery_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('code_digest', 64);
            $table->timestamp('created_at');
            $table->timestamp('used_at')->nullable();
            $table->unique(['user_id', 'code_digest']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('multi_factor_recovery_codes');
    }
};
