<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_presence', function (Blueprint $table): void {
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('auth_epoch', 64)->nullable();
            $table->dateTime('checked_at')->nullable();
            $table->dateTime('interacted_at')->nullable();
            $table->string('manual_availability', 16)->nullable();
            $table->primary(['workspace_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_presence');
    }
};
