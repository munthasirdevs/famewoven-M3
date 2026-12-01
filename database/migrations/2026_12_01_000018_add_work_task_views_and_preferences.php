<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_tasks', function (Blueprint $table): void {
            $table->string('priority', 8)->default('normal');
            $table->unsignedInteger('revision')->default(1);
            $table->index(['project_id', 'status', 'priority']);
        });

        Schema::create('work_task_preferences', function (Blueprint $table): void {
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('filters');
            $table->primary(['workspace_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_task_preferences');
        Schema::table('work_tasks', function (Blueprint $table): void {
            $table->dropIndex(['project_id', 'status', 'priority']);
            $table->dropColumn(['priority', 'revision']);
        });
    }
};
