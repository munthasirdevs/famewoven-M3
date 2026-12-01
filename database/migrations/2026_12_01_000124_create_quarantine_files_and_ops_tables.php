<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_files', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('entity_type', 32); // document | work_task | form_response | finance_expense | invoice
            $table->string('entity_id', 64);
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('original_name', 255);
            $table->string('stored_path', 255)->unique();
            $table->string('declared_mime', 120);
            $table->string('detected_mime', 120);
            $table->string('extension', 16);
            $table->unsignedBigInteger('byte_size');
            $table->char('sha256_hash', 64);
            $table->string('scan_status', 24)->default('processing'); // processing | available | rejected | scan_unavailable
            $table->text('scan_notes')->nullable();
            $table->dateTime('scanned_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'entity_type', 'entity_id'], 'wf_ws_entity_idx');
            $table->index(['workspace_id', 'scan_status']);
        });

        Schema::create('operational_alerts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('category', 40);
            $table->string('severity', 16)->default('warning'); // info | warning | critical
            $table->string('title', 180);
            $table->text('details');
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('open'); // open | acknowledged | resolved
            $table->unsignedInteger('retry_count')->default(0);
            $table->unsignedInteger('max_retries')->default(3);
            $table->dateTime('next_retry_at')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'status', 'category']);
        });

        Schema::create('backup_verification_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('backup_label', 120);
            $table->string('scope_summary', 255);
            $table->string('storage_location', 255);
            $table->boolean('encrypted')->default(true);
            $table->text('record_counts_json');
            $table->char('checksum_sha256', 64);
            $table->string('status', 20)->default('verified'); // verified | failed
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('verified_at');
            $table->dateTime('restore_tested_at')->nullable();
            $table->unsignedInteger('rto_seconds')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_verification_logs');
        Schema::dropIfExists('operational_alerts');
        Schema::dropIfExists('workspace_files');
    }
};
