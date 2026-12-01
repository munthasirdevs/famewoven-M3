<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->string('project_reference', 100)->nullable();
            $table->timestamp('shared_with_client_at')->nullable();
            $table->index(['workspace_id', 'project_reference']);
            $table->index(['workspace_id', 'client_id', 'issue_date']);
        });

        Schema::table('invoice_payments', function (Blueprint $table): void {
            $table->char('currency', 3)->nullable();
            $table->timestamp('confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoice_payments', function (Blueprint $table): void {
            $table->dropColumn(['currency', 'confirmed_at']);
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropIndex(['workspace_id', 'client_id', 'issue_date']);
            $table->dropIndex(['workspace_id', 'project_reference']);
            $table->dropColumn(['project_reference', 'shared_with_client_at']);
        });
    }
};
