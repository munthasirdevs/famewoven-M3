<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'is_designated_owner')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('is_designated_owner')->default(false)->after('status');
            });

            DB::table('users')
                ->where('role', 'super_admin')
                ->where('status', 'active')
                ->update(['is_designated_owner' => true]);
        }

        Schema::create('god_setting_policies', function (Blueprint $table): void {
            $table->id();
            $table->string('category', 48);
            $table->string('policy_key', 80)->unique();
            $table->text('value');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('category');
        });

        Schema::create('god_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('proposal_id')->unique();
            $table->string('category', 48);
            $table->string('change_type', 64);
            $table->string('summary', 255);
            $table->longText('payload_json');
            $table->text('secret_payload_encrypted')->nullable();
            $table->char('proposal_hash', 64);
            $table->char('approved_hash', 64)->nullable();
            $table->string('approval_mode', 24); // dual_owner | sole_owner
            $table->string('status', 32)->default('pending_approval'); // pending_approval | approved | applied | failed_recoverable | invalidated_tamper | cancelled
            $table->foreignId('proposed_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 255);
            $table->text('failure_reason')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('applied_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'category']);
        });

        Schema::create('god_integration_secrets', function (Blueprint $table): void {
            $table->id();
            $table->string('secret_key', 80)->unique();
            $table->string('label', 120);
            $table->string('masked_value', 48);
            $table->text('secret_encrypted');
            $table->unsignedInteger('rotation_version')->default(1);
            $table->foreignId('rotated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('last_rotated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('god_backup_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->uuid('snapshot_id')->unique();
            $table->string('label', 120);
            $table->char('checksum_sha256', 64);
            $table->unsignedInteger('invoice_count')->default(0);
            $table->unsignedInteger('payment_count')->default(0);
            $table->unsignedInteger('user_count')->default(0);
            $table->boolean('encrypted')->default(true);
            $table->string('status', 24)->default('verified');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('captured_at');
            $table->timestamps();
        });

        Schema::create('god_restore_dry_runs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('run_id')->unique();
            $table->foreignId('snapshot_db_id')->constrained('god_backup_snapshots')->cascadeOnDelete();
            $table->boolean('isolated_sandbox')->default(true);
            $table->boolean('checksum_valid')->default(false);
            $table->boolean('duplicates_detected')->default(false);
            $table->boolean('passed')->default(false);
            $table->text('report_summary');
            $table->foreignId('executed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('executed_at');
            $table->timestamps();
        });

        Schema::create('god_audit_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sequence_no')->unique();
            $table->uuid('event_uuid')->unique();
            $table->string('event_type', 64);
            $table->string('category', 48);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approver_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('proposal_id')->nullable();
            $table->string('summary', 255);
            $table->longText('metadata_json');
            $table->char('prev_hash', 64);
            $table->char('entry_hash', 64);
            $table->dateTime('created_at');

            $table->index(['category', 'sequence_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('god_audit_events');
        Schema::dropIfExists('god_restore_dry_runs');
        Schema::dropIfExists('god_backup_snapshots');
        Schema::dropIfExists('god_integration_secrets');
        Schema::dropIfExists('god_change_requests');
        Schema::dropIfExists('god_setting_policies');

        if (Schema::hasColumn('users', 'is_designated_owner')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('is_designated_owner');
            });
        }
    }
};
