<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sheet_workbooks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->string('locale', 20)->default('en-US');
            $table->string('timezone', 64)->default('UTC');
            $table->unsignedInteger('capacity_max_cells')->default(10000);
            $table->foreignId('active_editor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('lease_expires_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->dateTime('archived_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'archived_at']);
        });

        Schema::create('sheet_tabs', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('workbook_id')->constrained('sheet_workbooks')->cascadeOnDelete();
            $table->string('title', 120);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('tab_type', 24)->default('standard'); // standard | raw_responses | working
            $table->boolean('is_protected')->default(false);
            $table->unsignedInteger('frozen_rows')->default(1);
            $table->unsignedInteger('frozen_cols')->default(0);
            $table->timestamps();
        });

        Schema::create('sheet_cells', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tab_id')->constrained('sheet_tabs')->cascadeOnDelete();
            $table->unsignedInteger('row_index');
            $table->unsignedInteger('col_index');
            $table->text('raw_value')->nullable();
            $table->string('value_type', 20)->default('empty'); // empty | text | number | formula | date
            $table->text('computed_value')->nullable();
            $table->string('display_format', 32)->nullable();
            $table->string('error_code', 24)->nullable();
            $table->string('source_question_id', 64)->nullable();
            $table->string('source_response_id', 64)->nullable();
            $table->timestamps();

            $table->unique(['tab_id', 'row_index', 'col_index'], 'sc_tab_rc_unique');
            $table->index(['tab_id', 'source_response_id']);
        });

        Schema::create('sheet_protected_ranges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tab_id')->constrained('sheet_tabs')->cascadeOnDelete();
            $table->string('label', 120);
            $table->unsignedInteger('start_row');
            $table->unsignedInteger('end_row');
            $table->unsignedInteger('start_col');
            $table->unsignedInteger('end_col');
            $table->foreignId('allowed_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sheet_shares', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('workbook_id')->constrained('sheet_workbooks')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 24)->default('viewer'); // owner | editor | commenter | viewer
            $table->boolean('can_export')->default(false);
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['workbook_id', 'user_id']);
        });

        Schema::create('sheet_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('workbook_id')->constrained('sheet_workbooks')->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('label', 120)->nullable();
            $table->string('summary', 255);
            $table->longText('snapshot_json');
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at');
        });

        Schema::create('sheet_personal_filters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tab_id')->constrained('sheet_tabs')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('sort_col')->nullable();
            $table->string('sort_dir', 4)->default('asc');
            $table->text('filter_rules_json')->nullable();
            $table->timestamps();

            $table->unique(['tab_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sheet_personal_filters');
        Schema::dropIfExists('sheet_versions');
        Schema::dropIfExists('sheet_shares');
        Schema::dropIfExists('sheet_protected_ranges');
        Schema::dropIfExists('sheet_cells');
        Schema::dropIfExists('sheet_tabs');
        Schema::dropIfExists('sheet_workbooks');
    }
};
