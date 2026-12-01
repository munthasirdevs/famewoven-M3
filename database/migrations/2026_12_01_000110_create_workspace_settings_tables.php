<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('setting_key', 80);
            $table->text('value')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['workspace_id', 'setting_key']);
        });

        Schema::create('workspace_setting_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->uuid('revision_id')->unique();
            $table->string('setting_key', 80);
            $table->unsignedInteger('version');
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->string('reason', 255)->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_rollback')->default(false);
            $table->unsignedInteger('rolled_back_from_version')->nullable();
            $table->dateTime('effective_at');
            $table->dateTime('created_at');

            $table->index(['workspace_id', 'setting_key', 'version'], 'wsr_scope_key_ver_idx');
        });

        Schema::create('workspace_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('service_key', 64);
            $table->string('name', 120);
            $table->string('purpose', 255);
            $table->string('account_identity', 160);
            $table->string('permission_scope', 160);
            $table->string('status', 24)->default('connected');
            $table->string('masked_secret', 40)->nullable();
            $table->text('secret_encrypted')->nullable();
            $table->unsignedInteger('pending_sync_count')->default(0);
            $table->dateTime('last_synced_at')->nullable();
            $table->dateTime('disconnected_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'service_key']);
        });

        Schema::create('workspace_privacy_proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->uuid('proposal_id')->unique();
            $table->string('data_category', 64);
            $table->unsignedInteger('current_days');
            $table->unsignedInteger('proposed_days');
            $table->unsignedInteger('affected_records_preview')->default(0);
            $table->unsignedInteger('holds_preserved')->default(0);
            $table->string('status', 32)->default('pending_god_approval');
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 255);
            $table->dateTime('applied_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_privacy_proposals');
        Schema::dropIfExists('workspace_connections');
        Schema::dropIfExists('workspace_setting_revisions');
        Schema::dropIfExists('workspace_settings');
    }
};
