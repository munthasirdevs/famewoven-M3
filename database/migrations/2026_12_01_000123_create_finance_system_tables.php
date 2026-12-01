<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('code', 24);
            $table->string('name', 120);
            $table->string('type', 24); // asset | liability | equity | revenue | expense
            $table->char('currency', 3)->default('USD');
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['workspace_id', 'code']);
        });

        Schema::create('finance_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('period_key', 16); // YYYY-MM
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 20)->default('open'); // open | closed | reopened
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reopened_at')->nullable();
            $table->string('reopen_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'period_key']);
        });

        Schema::create('finance_journals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('journal_number', 50)->unique();
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->date('entry_date');
            $table->string('period_key', 16);
            $table->string('source_type', 32)->default('manual'); // manual | invoice_event | expense | bank_reconciliation | correction | reversal
            $table->string('source_id', 64)->nullable();
            $table->string('description', 255);
            $table->string('status', 20)->default('posted'); // posted | reversed
            $table->uuid('reverses_journal_id')->nullable();
            $table->char('original_currency', 3)->default('USD');
            $table->char('reporting_currency', 3)->default('USD');
            $table->decimal('fx_rate', 16, 6)->default(1.000000);
            $table->string('fx_source', 64)->default('identity');
            $table->date('fx_date')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('posted_at');
            $table->timestamps();

            $table->index(['workspace_id', 'period_key', 'status']);
        });

        Schema::create('finance_journal_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('journal_id')->constrained('finance_journals')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('finance_accounts')->cascadeOnDelete();
            $table->decimal('debit_amount', 16, 2)->default(0.00);
            $table->decimal('credit_amount', 16, 2)->default(0.00);
            $table->decimal('original_amount', 16, 2)->default(0.00);
            $table->char('currency', 3)->default('USD');
            $table->string('memo', 255)->nullable();
            $table->timestamps();

            $table->index(['journal_id', 'account_id']);
        });

        Schema::create('finance_expenses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('expense_number', 50)->unique();
            $table->string('vendor_name', 160);
            $table->string('category_kind', 32)->default('expense'); // expense | asset | loan_repayment | owner_draw
            $table->foreignId('account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->date('incurred_date');
            $table->char('currency', 3)->default('USD');
            $table->decimal('amount', 14, 2);
            $table->decimal('tax_amount', 14, 2)->default(0.00);
            $table->decimal('fx_rate', 16, 6)->default(1.000000);
            $table->string('description', 255);
            $table->string('receipt_reference', 160)->nullable();
            $table->string('status', 20)->default('draft'); // draft | submitted | approved | rejected | posted | reversed
            $table->boolean('requires_dual_approval')->default(false);
            $table->boolean('sole_owner_override')->default(false);
            $table->string('sole_owner_override_reason', 255)->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->uuid('posted_journal_id')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'status', 'incurred_date']);
        });

        Schema::create('finance_bank_imports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('bank_account_name', 120);
            $table->char('currency', 3)->default('USD');
            $table->decimal('opening_balance', 16, 2)->default(0.00);
            $table->decimal('closing_balance', 16, 2)->default(0.00);
            $table->string('status', 20)->default('preview'); // preview | committed | reconciled
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('committed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('finance_bank_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('import_id')->constrained('finance_bank_imports')->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('line_hash', 64);
            $table->date('tx_date');
            $table->string('description', 255);
            $table->string('reference', 120)->nullable();
            $table->decimal('amount', 16, 2); // signed: + deposit, - withdrawal
            $table->string('reconcile_status', 24)->default('unmatched'); // unmatched | matched | excluded | duplicate
            $table->string('matched_type', 32)->nullable(); // invoice_payment | expense | journal
            $table->string('matched_id', 64)->nullable();
            $table->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reconciled_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'line_hash'], 'fbl_ws_hash_unique');
        });

        Schema::create('finance_export_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('report_type', 48); // trial_balance | profit_and_cash | ar_aging | ledger
            $table->string('format', 16)->default('csv');
            $table->longText('payload_content')->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('downloaded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_export_jobs');
        Schema::dropIfExists('finance_bank_lines');
        Schema::dropIfExists('finance_bank_imports');
        Schema::dropIfExists('finance_expenses');
        Schema::dropIfExists('finance_journal_lines');
        Schema::dropIfExists('finance_journals');
        Schema::dropIfExists('finance_periods');
        Schema::dropIfExists('finance_accounts');
    }
};
