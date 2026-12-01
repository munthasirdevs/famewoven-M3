<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_task_activity', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('task_id')->constrained('work_tasks')->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('actor_user_id');
            $table->string('action', 32);
            $table->json('changes');
            $table->dateTime('created_at');
            $table->unique(['task_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_task_activity');
    }
};
