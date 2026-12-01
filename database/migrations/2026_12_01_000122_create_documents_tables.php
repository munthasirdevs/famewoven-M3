<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doc_folders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->uuid('parent_id')->nullable();
            $table->string('name', 160);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('deleted_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'parent_id']);
        });

        Schema::create('documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->uuid('folder_id')->nullable();
            $table->unsignedBigInteger('linked_project_id')->nullable();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200);
            $table->string('slug', 200);
            $table->longText('content_html')->nullable();
            $table->longText('content_text')->nullable();
            $table->unsignedInteger('word_count')->default(0);
            $table->string('review_status', 24)->default('draft'); // draft | in_review | approved | archived
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->unsignedInteger('approved_revision')->nullable();
            $table->foreignId('active_editor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('lease_expires_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->dateTime('archived_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'review_status', 'archived_at']);
            $table->index(['folder_id', 'deleted_at']);
        });

        Schema::create('document_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('label', 120)->nullable();
            $table->string('summary', 255);
            $table->longText('content_html');
            $table->longText('content_text')->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at');

            $table->index(['document_id', 'revision']);
        });

        Schema::create('document_comments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->uuid('parent_id')->nullable();
            $table->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('anchor_quote')->nullable();
            $table->text('body');
            $table->string('status', 20)->default('open'); // open | resolved
            $table->boolean('detached')->default(false);
            $table->foreignId('resolved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['document_id', 'status']);
        });

        Schema::create('document_shares', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('share_token', 64)->nullable()->unique();
            $table->string('role', 24)->default('viewer'); // owner | editor | commenter | viewer
            $table->boolean('can_export')->default(false);
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['document_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_shares');
        Schema::dropIfExists('document_comments');
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('doc_folders');
    }
};
