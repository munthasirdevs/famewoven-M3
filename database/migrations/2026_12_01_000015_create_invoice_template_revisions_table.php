<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_template_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->string('layout', 16);
            $table->unsignedInteger('revision');
            $table->unsignedSmallInteger('layout_version');
            $table->json('settings');
            $table->uuid('preview_id');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at');
            $table->unique(['workspace_id', 'layout', 'revision'], 'invoice_template_revision_unique');
            $table->unique(['workspace_id', 'preview_id'], 'invoice_template_preview_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_template_revisions');
    }
};
