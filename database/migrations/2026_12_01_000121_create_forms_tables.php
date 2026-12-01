<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('linked_sheet_id')->nullable();
            $table->unsignedBigInteger('linked_work_project_id')->nullable();
            $table->string('title', 160);
            $table->string('slug', 160)->unique();
            $table->text('description')->nullable();
            $table->string('status', 24)->default('draft'); // draft | scheduled | open | paused | closed | archived
            $table->string('audience', 24)->default('public'); // public | signed_in | invited | role
            $table->text('allowed_roles_json')->nullable();
            $table->text('invited_emails_json')->nullable();
            $table->string('duplicate_policy', 32)->default('allow'); // allow | one_per_user | one_per_email
            $table->unsignedInteger('max_responses')->nullable();
            $table->unsignedInteger('response_count')->default(0);
            $table->dateTime('opens_at')->nullable();
            $table->dateTime('closes_at')->nullable();
            $table->string('timezone', 64)->default('UTC');
            $table->unsignedBigInteger('active_version_id')->nullable();
            $table->boolean('create_work_task_on_submit')->default(false);
            $table->dateTime('deleted_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'status']);
        });

        Schema::create('form_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('form_id')->constrained('forms')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->longText('schema_json');
            $table->foreignId('published_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('published_at');
            $table->dateTime('created_at');

            $table->unique(['form_id', 'version_number']);
        });

        Schema::create('form_responses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('form_id')->constrained('forms')->cascadeOnDelete();
            $table->foreignId('form_version_id')->constrained('form_versions')->cascadeOnDelete();
            $table->string('submission_id', 100)->unique();
            $table->foreignId('respondent_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('respondent_email', 191)->nullable();
            $table->longText('answers_json');
            $table->string('sheet_sync_status', 24)->default('pending'); // pending | synced | failed | not_linked
            $table->unsignedInteger('sheet_sync_attempts')->default(0);
            $table->text('sheet_sync_error')->nullable();
            $table->unsignedInteger('sheet_row_index')->nullable();
            $table->string('submitted_ip_hash', 64)->nullable();
            $table->dateTime('submitted_at');
            $table->dateTime('deleted_at')->nullable();
            $table->timestamps();

            $table->index(['form_id', 'submitted_at']);
            $table->index(['form_id', 'sheet_sync_status']);
        });

        Schema::create('form_collaborators', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('form_id')->constrained('forms')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 24)->default('editor'); // owner | editor | responder_viewer
            $table->boolean('can_view_responses')->default(false);
            $table->boolean('can_export')->default(false);
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['form_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_collaborators');
        Schema::dropIfExists('form_responses');
        Schema::dropIfExists('form_versions');
        Schema::dropIfExists('forms');
    }
};
