<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const WORKSPACE_SLUG = 'famewoven';

    private const LEGACY_ROLES = [
        'super_admin',
        'admin',
        'editor',
        'viewer',
        'influencer',
        'business_partner',
        'client',
    ];

    public function up(): void
    {
        $timestamp = now();

        DB::transaction(function () use ($timestamp) {
            // The workspace and initial grants commit together. A completed import must stay complete.
            if (DB::table('workspaces')->where('slug', self::WORKSPACE_SLUG)->exists()) {
                return;
            }

            $workspaceId = DB::table('workspaces')->insertGetId([
                'slug' => self::WORKSPACE_SLUG,
                'name' => 'Famewoven',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

            DB::table('users')
                ->select(['id', 'role'])
                ->whereIn('role', self::LEGACY_ROLES)
                ->chunkById(500, function ($users) use ($workspaceId, $timestamp) {
                    $memberships = [];

                    foreach ($users as $user) {
                        // Match exactly even on databases with case-insensitive role comparisons.
                        if (! in_array($user->role, self::LEGACY_ROLES, true)) {
                            continue;
                        }

                        $memberships[] = [
                            'workspace_id' => $workspaceId,
                            'user_id' => $user->id,
                            'role' => $user->role,
                            'created_at' => $timestamp,
                            'updated_at' => $timestamp,
                        ];
                    }

                    if ($memberships !== []) {
                        DB::table('workspace_memberships')->insert($memberships);
                    }
                });
        });
    }

    public function down(): void
    {
        // The table-creation migrations own removal of the workspace and memberships.
    }
};
