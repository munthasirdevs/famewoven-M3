<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'staff_pages')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('staff_title', 80)->nullable();
                $table->json('staff_pages')->nullable();
                $table->string('role')->default('staff')->change();
            });
        }

        DB::transaction(function (): void {
            $workspaceId = DB::table('workspaces')->where('slug', 'famewoven')->value('id');
            // Temporary elevations must never turn into permanent administrator access.
            DB::table('temporary_access_grants')->whereIn('role', ['admin', 'super_admin'])->whereNull('revoked_at')->eachById(function ($grant): void {
                DB::table('workspace_memberships')->where('user_id', $grant->user_id)
                    ->where('workspace_id', $grant->workspace_id)->where('role', $grant->role)
                    ->where('created_at', '>=', $grant->created_at ?? $grant->expires_at)->delete();
                DB::table('temporary_access_grants')->where('id', $grant->id)->update(['revoked_at' => now(), 'revoked_reason' => 'Administrative role migration']);
                DB::table('users')->where('id', $grant->user_id)->update(['auth_epoch' => Str::random(48)]);
            });

            DB::table('workspace_memberships')->whereIn('role', ['super_admin', 'editor', 'viewer'])
                ->eachById(function ($membership) use ($workspaceId): void {
                    $query = DB::table('workspace_memberships')->where('workspace_id', $membership->workspace_id)
                        ->where('user_id', $membership->user_id);
                    $roles = (clone $query)->pluck('role')->all();
                    if (! array_intersect(['super_admin', 'editor', 'viewer'], $roles)) {
                        return;
                    }
                    $admin = (bool) array_intersect(['admin', 'super_admin'], $roles);
                    $role = $admin ? 'admin' : 'staff';
                    $pages = ['projects', 'clients', 'applications', 'subscribers', 'traffic', 'activity', 'dashboard'];
                    if (in_array('editor', $roles, true)) {
                        $pages[] = 'create-work';
                        $pages[] = 'edit-intake';
                    }
                    (clone $query)->whereIn('role', ['super_admin', 'editor', 'viewer', $admin ? 'staff' : 'admin'])->delete();
                    if (! in_array($role, $roles, true)) {
                        DB::table('workspace_memberships')->insert([
                            'workspace_id' => $membership->workspace_id, 'user_id' => $membership->user_id,
                            'role' => $role, 'created_at' => $membership->created_at, 'updated_at' => now(),
                        ]);
                    }
                    if ((int) $membership->workspace_id === (int) $workspaceId) {
                        DB::table('users')->where('id', $membership->user_id)->update([
                            'role' => $role, 'auth_epoch' => Str::random(48),
                            'staff_pages' => $admin ? null : json_encode($pages, JSON_THROW_ON_ERROR),
                        ]);
                    }
                });

            foreach (['users', 'onboarding_requests', 'temporary_access_grants'] as $table) {
                DB::table($table)->where('role', 'super_admin')->update(['role' => 'admin']);
                DB::table($table)->whereIn('role', ['editor', 'viewer'])->update(['role' => 'staff']);
            }
            DB::table('god_change_requests')->whereIn('change_type', ['owner_add', 'owner_remove'])
                ->whereIn('status', ['pending_approval', 'approved'])->update(['status' => 'cancelled']);
        });

        if (Schema::hasColumn('users', 'is_designated_owner')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_designated_owner'));
        }
    }

    public function down(): void
    {
        throw new RuntimeException('The former overlapping roles cannot be reconstructed. Restore a backup.');
    }
};
