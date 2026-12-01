<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_task_notice_preferences', function (Blueprint $table): void {
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('assignment_enabled')->default(true);
            $table->boolean('reminder_enabled')->default(true);
            $table->primary(['workspace_id', 'user_id']);
        });

        Schema::create('work_task_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $table->foreignUuid('task_id')->constrained('work_tasks')->restrictOnDelete();
            $table->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 24);
            $table->string('event_key', 40);
            $table->string('status', 16)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('failure_reason', 160)->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->timestamps();
            $table->unique(['task_id', 'recipient_user_id', 'kind', 'event_key'], 'work_task_notice_event');
            $table->index(['workspace_id', 'status', 'id']);
            $table->index(['workspace_id', 'recipient_user_id', 'id'], 'work_task_notice_recipient');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_task_notices');
        Schema::dropIfExists('work_task_notice_preferences');
    }
};
