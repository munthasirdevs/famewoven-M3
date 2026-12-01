<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('temporary_access_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 32);
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 255);
            $table->dateTime('expires_at');
            $table->dateTime('notified_before_expiry_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->string('revoked_reason', 120)->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'user_id', 'revoked_at'], 'tag_ws_user_rev_idx');
            $table->index(['expires_at', 'revoked_at'], 'tag_exp_rev_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('temporary_access_grants');
    }
};
