<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_calculation_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('policy_key', 64);
            $table->string('label', 120);
            $table->string('approval_reference', 120);
            $table->char('currency', 3);
            $table->unsignedTinyInteger('currency_scale')->default(2);
            $table->string('method', 64)->default('round_lines_discount_then_invoice_tax');
            $table->string('money_rounding', 24)->default('HalfUp');
            $table->string('tax_rounding', 24)->default('HalfUp');
            $table->string('tax_mode', 16)->default('exclusive'); // none | inclusive | exclusive
            $table->string('tax_rate', 16)->nullable();
            $table->string('revenue_recognition', 24)->default('earned'); // earned | deferred
            $table->string('status', 20)->default('approved'); // approved | retired
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['workspace_id', 'policy_key'], 'icp_ws_key_unique');
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->uuid('issue_id')->nullable()->after('id');
            $table->uuid('draft_id')->nullable()->after('issue_id');
            $table->string('calculation_policy', 64)->nullable()->after('template');
            $table->decimal('net_amount', 14, 2)->default(0.00)->after('discount_amount');
            $table->string('tax_mode', 16)->default('none')->after('net_amount');
            $table->unsignedBigInteger('template_revision_id')->nullable()->after('calculation_policy');
            $table->longText('org_snapshot_json')->nullable()->after('payment_terms');
            $table->longText('customer_snapshot_json')->nullable()->after('org_snapshot_json');
            $table->longText('line_items_snapshot_json')->nullable()->after('customer_snapshot_json');
            $table->string('pdf_status', 20)->default('pending')->after('line_items_snapshot_json');
            $table->string('pdf_path', 255)->nullable()->after('pdf_status');
            $table->string('pdf_error', 255)->nullable()->after('pdf_path');
            $table->dateTime('pdf_generated_at')->nullable()->after('pdf_error');
            $table->decimal('credit_applied_amount', 14, 2)->default(0.00)->after('paid_amount');
            $table->decimal('overpayment_credit_amount', 14, 2)->default(0.00)->after('credit_applied_amount');
            $table->dateTime('written_off_at')->nullable()->after('voided_at');
            $table->string('written_off_reason', 255)->nullable()->after('written_off_at');
            $table->foreignId('written_off_by')->nullable()->after('written_off_reason')->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable()->after('written_off_by');
            $table->foreignId('voided_by')->nullable()->after('void_reason')->constrained('users')->nullOnDelete();

            $table->unique(['workspace_id', 'issue_id'], 'invoices_ws_issue_unique');
        });

        Schema::table('invoice_payments', function (Blueprint $table): void {
            $table->string('source', 24)->default('manual')->after('payment_method');
            $table->string('provider_account_id', 100)->nullable()->after('source');
            $table->string('source_transaction_id', 120)->nullable()->after('provider_account_id');
            $table->boolean('ambiguous_reference')->default(false)->after('source_transaction_id');
            $table->dateTime('reversed_at')->nullable()->after('confirmed_at');
            $table->foreignId('reversed_by')->nullable()->after('reversed_at')->constrained('users')->nullOnDelete();
            $table->string('reversal_reason', 255)->nullable()->after('reversed_by');

            $table->unique(['provider_account_id', 'source', 'source_transaction_id'], 'inv_pay_provider_tx_unique');
        });

        Schema::create('invoice_credits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->string('credit_number', 50)->unique();
            $table->decimal('amount', 14, 2);
            $table->char('currency', 3);
            $table->string('reason', 255);
            $table->string('status', 20)->default('applied');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['workspace_id', 'invoice_id']);
        });

        Schema::create('invoice_refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('invoice_payments')->nullOnDelete();
            $table->decimal('amount', 14, 2);
            $table->char('currency', 3);
            $table->string('payment_method', 50);
            $table->string('reference_number', 100)->nullable();
            $table->string('reason', 255);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('refunded_at');
            $table->timestamps();

            $table->index(['workspace_id', 'invoice_id']);
        });

        Schema::create('invoice_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->uuid('delivery_id')->unique();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->string('recipient_email', 254);
            $table->string('status', 20)->default('sent'); // sent | revoked | failed
            $table->char('access_token_hash', 64)->unique();
            $table->dateTime('expires_at');
            $table->dateTime('revoked_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'invoice_id']);
        });

        Schema::create('finance_ledger_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('event_key', 120)->unique();
            $table->string('event_type', 32);
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('invoice_payments')->nullOnDelete();
            $table->foreignId('credit_id')->nullable()->constrained('invoice_credits')->nullOnDelete();
            $table->foreignId('refund_id')->nullable()->constrained('invoice_refunds')->nullOnDelete();
            $table->string('debit_account', 64);
            $table->string('credit_account', 64);
            $table->char('currency', 3);
            $table->decimal('amount', 14, 2);
            $table->string('revenue_recognition', 24)->default('earned');
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 255);
            $table->dateTime('created_at');

            $table->index(['workspace_id', 'invoice_id', 'event_type'], 'fle_ws_inv_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_ledger_events');
        Schema::dropIfExists('invoice_deliveries');
        Schema::dropIfExists('invoice_refunds');
        Schema::dropIfExists('invoice_credits');

        Schema::table('invoice_payments', function (Blueprint $table): void {
            $table->dropUnique('inv_pay_provider_tx_unique');
            $table->dropConstrainedForeignId('reversed_by');
            $table->dropColumn(['source', 'provider_account_id', 'source_transaction_id', 'ambiguous_reference', 'reversed_at', 'reversal_reason']);
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropUnique('invoices_ws_issue_unique');
            $table->dropConstrainedForeignId('written_off_by');
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn([
                'issue_id', 'draft_id', 'calculation_policy', 'net_amount', 'tax_mode',
                'template_revision_id', 'org_snapshot_json', 'customer_snapshot_json',
                'line_items_snapshot_json', 'pdf_status', 'pdf_path', 'pdf_error',
                'pdf_generated_at', 'credit_applied_amount', 'overpayment_credit_amount',
                'written_off_at', 'written_off_reason', 'void_reason',
            ]);
        });

        Schema::dropIfExists('invoice_calculation_policies');
    }
};
