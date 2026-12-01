<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_task_recurrences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('template_task_id')->constrained('work_tasks')->restrictOnDelete();
            $table->unsignedBigInteger('created_by');
            $table->unsignedInteger('revision')->default(1);
            $table->string('frequency', 8);
            $table->string('timezone', 64);
            $table->char('local_time', 5);
            $table->date('next_local_date');
            $table->dateTime('next_at');
            $table->dateTime('disabled_at')->nullable();
            $table->string('hold_reason', 160)->nullable();
            $table->timestamps();
            $table->unique('template_task_id');
            $table->index(['disabled_at', 'next_at']);
        });

        Schema::create('work_task_recurrence_occurrences', function (Blueprint $table): void {
            $table->foreignUuid('recurrence_id')->constrained('work_task_recurrences')->restrictOnDelete();
            $table->dateTime('scheduled_at');
            $table->foreignUuid('task_id')->constrained('work_tasks')->restrictOnDelete();
            $table->dateTime('created_at');
            $table->primary(['recurrence_id', 'scheduled_at'], 'work_task_occurrence_identity');
            $table->unique('task_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_task_recurrence_occurrences');
        Schema::dropIfExists('work_task_recurrences');
    }
};
