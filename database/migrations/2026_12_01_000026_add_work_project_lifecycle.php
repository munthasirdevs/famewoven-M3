<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_projects', function (Blueprint $table): void {
            $table->unsignedInteger('revision')->default(1);
            $table->dateTime('archived_at')->nullable();
            $table->dateTime('paused_at')->nullable();
            $table->index(['workspace_id', 'archived_at']);
        });

        Schema::create('work_project_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('project_id')->constrained('work_projects')->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('actor_user_id');
            $table->string('action', 12);
            $table->string('old_state', 12);
            $table->string('new_state', 12);
            $table->string('reason', 1000);
            $table->dateTime('created_at');
            $table->unique(['project_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_project_events');
        Schema::table('work_projects', function (Blueprint $table): void {
            $table->dropIndex(['workspace_id', 'archived_at']);
            $table->dropColumn(['revision', 'archived_at', 'paused_at']);
        });
    }
};
