<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_task_checklist_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('task_id')->constrained('work_tasks')->restrictOnDelete();
            $table->string('title', 160);
            $table->boolean('is_checked')->default(false);
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('created_by');
            $table->uuid('submission_id');
            $table->char('request_hash', 64);
            $table->timestamps();
            $table->unique(['task_id', 'created_by', 'submission_id'], 'work_checklist_submission_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_task_checklist_items');
    }
};
