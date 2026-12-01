<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_tasks', function (Blueprint $table): void {
            $table->boolean('review_required')->default(false);
            $table->foreignId('reviewer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('blocker_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('block_reason')->nullable();
            $table->index(['project_id', 'reviewer_user_id']);
        });

        Schema::create('work_task_subtasks', function (Blueprint $table): void {
            $table->foreignUuid('parent_task_id')->constrained('work_tasks')->restrictOnDelete();
            $table->foreignUuid('child_task_id')->constrained('work_tasks')->restrictOnDelete();
            $table->boolean('is_required')->default(true);
            $table->primary('child_task_id');
            $table->index('parent_task_id');
        });

        Schema::create('work_task_dependencies', function (Blueprint $table): void {
            $table->foreignUuid('task_id')->constrained('work_tasks')->restrictOnDelete();
            $table->foreignUuid('prerequisite_task_id')->constrained('work_tasks')->restrictOnDelete();
            $table->primary(['task_id', 'prerequisite_task_id']);
        });

        Schema::create('work_task_transitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('task_id')->constrained('work_tasks')->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('actor_user_id');
            $table->string('action', 24);
            $table->string('old_status', 16);
            $table->string('new_status', 16);
            $table->text('reason')->nullable();
            $table->dateTime('created_at');
            $table->unique(['task_id', 'revision']);
        });
    }

    public function down(): void
    {
        // Earlier task views cannot represent review, blocked, or finished states.
        if (DB::table('work_tasks')->whereNotIn('status', ['backlog', 'todo', 'in_progress'])->exists()) {
            throw new RuntimeException('Task review cannot be rolled back while tasks use workflow statuses.');
        }

        Schema::dropIfExists('work_task_transitions');
        Schema::dropIfExists('work_task_dependencies');
        Schema::dropIfExists('work_task_subtasks');

        Schema::table('work_tasks', function (Blueprint $table): void {
            $table->dropIndex(['project_id', 'reviewer_user_id']);
            $table->dropConstrainedForeignId('blocker_user_id');
            $table->dropConstrainedForeignId('reviewer_user_id');
            $table->dropColumn(['review_required', 'block_reason']);
        });
    }
};
