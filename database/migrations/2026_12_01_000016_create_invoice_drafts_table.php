<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_drafts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('creation_id')->nullable();
            $table->unsignedInteger('revision');
            $table->json('document');
            $table->foreignUuid('reopened_from_draft_id')->nullable()->constrained('invoice_drafts')->restrictOnDelete();
            $table->uuid('reopened_from_save_id')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->unique(['workspace_id', 'created_by', 'creation_id'], 'invoice_draft_creation_unique');
            $table->unique(['reopened_from_draft_id', 'reopened_from_save_id'], 'invoice_draft_reopen_unique');
            $table->index(['workspace_id', 'updated_at', 'id']);
        });

        Schema::create('invoice_draft_saves', function (Blueprint $table): void {
            $table->foreignUuid('draft_id')->constrained('invoice_drafts')->cascadeOnDelete();
            $table->uuid('save_id');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('base_revision');
            $table->unsignedInteger('current_revision');
            $table->string('outcome', 10);
            $table->char('request_hash', 64);
            $table->json('winning_snapshot')->nullable();
            $table->json('proposed_snapshot')->nullable();
            $table->dateTime('created_at');
            $table->primary(['draft_id', 'save_id']);
            $table->index(['draft_id', 'outcome', 'created_at', 'save_id'], 'invoice_draft_conflict_history');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_draft_saves');
        if (Schema::hasTable('invoice_drafts')) {
            DB::table('invoice_drafts')->whereNotNull('reopened_from_draft_id')->update(['reopened_from_draft_id' => null]);
        }
        Schema::dropIfExists('invoice_drafts');
    }
};
