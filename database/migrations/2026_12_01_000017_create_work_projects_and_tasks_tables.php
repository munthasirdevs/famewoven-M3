<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_projects', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->uuid('submission_id');
            $table->char('request_hash', 64);
            $table->timestamps();
            $table->unique(['workspace_id', 'created_by', 'submission_id'], 'work_project_submission_unique');
            $table->index(['workspace_id', 'owner_user_id']);
        });

        Schema::create('work_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('work_projects')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assignee_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->string('status', 16);
            $table->date('start_date')->nullable();
            $table->string('deadline_kind', 8);
            $table->date('due_on')->nullable();
            $table->dateTime('due_at')->nullable();
            $table->string('due_timezone', 16)->nullable();
            $table->uuid('submission_id');
            $table->char('request_hash', 64);
            $table->timestamps();
            $table->unique(['project_id', 'created_by', 'submission_id'], 'work_task_submission_unique');
            $table->index(['project_id', 'assignee_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_tasks');
        Schema::dropIfExists('work_projects');
    }
};
