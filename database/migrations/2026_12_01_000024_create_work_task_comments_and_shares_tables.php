<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_task_client_shares', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('task_id')->constrained('work_tasks')->restrictOnDelete();
            $table->foreignId('client_user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('shared_by');
            $table->string('client_title', 160);
            $table->text('client_summary')->nullable();
            $table->dateTime('created_at');
            $table->unique(['task_id', 'client_user_id']);
            $table->index(['client_user_id', 'task_id']);
        });

        Schema::create('work_task_comments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('task_id')->constrained('work_tasks')->restrictOnDelete();
            $table->unsignedBigInteger('author_user_id');
            $table->text('body');
            // Retain the original audience identifier after revocation.
            $table->uuid('client_share_id')->nullable();
            $table->uuid('submission_id');
            $table->char('request_hash', 64);
            $table->dateTime('created_at');
            $table->unique(['task_id', 'author_user_id', 'submission_id'], 'work_task_comment_submission');
            $table->index(['task_id', 'client_share_id', 'created_at']);
        });

        Schema::create('work_task_comment_mentions', function (Blueprint $table): void {
            $table->foreignUuid('comment_id')->constrained('work_task_comments')->restrictOnDelete();
            $table->foreignId('mentioned_user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['comment_id', 'mentioned_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_task_comment_mentions');
        Schema::dropIfExists('work_task_comments');
        Schema::dropIfExists('work_task_client_shares');
    }
};
