<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

final class PageAccess
{
    public const STATES = [
        'live' => 'Live', 'hidden' => 'Hidden', 'maintenance' => 'Maintenance',
        'upcoming' => 'Coming soon', 'disabled' => 'Disabled',
    ];

    public const GROUPS = [
        'Website' => [
            'home' => ['Home', 'home'],
            'services' => ['Services', 'services.*'],
            'work' => ['Portfolio', 'work.*'],
            'about' => ['About', 'about'],
            'creators' => ['Collaboration', 'creators', 'creators.*', 'collaboration.brand'],
            'insights' => ['Insights', 'insights', 'insights.show'],
            'contact' => ['Contact', 'contact', 'contact.store'],
            'newsletter' => ['Newsletter signup', 'newsletter.store'],
            'shared-invoices' => ['Shared invoices', 'invoices.shared'],
        ],
        'Portals' => [
            'client' => ['Client workspace', 'portal.client.home', 'portal.client.signup*'],
            'client-invoices' => ['Client invoices', 'portal.client.invoices.*'],
            'client-work' => ['Client projects', 'portal.client.work.*'],
            'partner' => ['Partner workspace', 'portal.partner.home', 'portal.partner.signup*'],
            'influencer' => ['Influencer workspace', 'portal.influencer.home', 'portal.influencer.profile', 'portal.influencer.signup*'],
        ],
        'Workspace' => [
            'projects' => ['Projects and tasks', 'admin.work.*'],
            'clients' => ['Clients', 'admin.strategy-calls.*'],
            'applications' => ['Creators', 'admin.creators.*'],
            'subscribers' => ['Subscribers', 'admin.subscribers.*'],
            'traffic' => ['Traffic and visitors', 'admin.traffic.*'],
            'activity' => ['Activity log', 'admin.logs.activity*'],
            'invoices' => ['Invoices', 'admin.invoices.*', 'admin.invoice-drafts.*', 'admin.invoice-templates.*'],
            'finance' => ['Finance', 'admin.finance.*'],
        ],
        'Admin pages' => [
            'dashboard' => ['Dashboard and search', 'admin.dashboard', 'admin.dashboard.*'],
            'invites' => ['Staff invitations', 'admin.users.store', 'admin.staff.invite', 'admin.staff.store-invite'],
            'users' => ['User accounts', 'admin.users.*'],
            'staff' => ['Staff directory and access', 'admin.staff.*'],
            'profile' => ['Account settings', 'admin.profile', 'admin.profile.*'],
            'requests' => ['Access requests', 'admin.onboarding.*', 'admin.creators.access', 'admin.strategy-calls.*access'],
            'notifications' => ['Notifications', 'admin.notifications.*'],
            'operations' => ['Operations and file quarantine', 'admin.governance.*', 'admin.files.*'],
            'history' => ['Login history and IP rules', 'admin.logs.login-history*', 'admin.security.ip-rules.*'],
            'system' => ['System logs', 'admin.logs.system*'],
            'settings' => ['General settings', 'admin.settings.*'],
        ],
        'Admin work and billing' => [
            'work-create' => ['New projects', 'admin.work.projects.create', 'admin.work.projects.store'],
            'tasks' => ['Task board and task details', 'admin.work.tasks.*'],
            'work-alerts' => ['Task notifications', 'admin.work.notifications.*'],
            'presence' => ['Team availability', 'admin.work.presence.*'],
            'visitors' => ['Visitor details', 'admin.traffic.visitors', 'admin.traffic.rights.*'],
            'drafts' => ['Invoice drafts', 'admin.invoice-drafts.*', 'admin.invoices.create'],
            'templates' => ['Invoice templates', 'admin.invoice-templates.*'],
            'income' => ['Income', 'admin.finance.section.income', 'admin.finance.sync-invoices'],
            'expenses' => ['Expenses', 'admin.finance.section.expenses', 'admin.finance.expenses.*'],
            'journals' => ['Journals', 'admin.finance.section.journals', 'admin.finance.journals.*'],
            'reports' => ['Financial reports and exports', 'admin.finance.section.reports', 'admin.finance.reports.*', 'admin.finance.exports.*'],
            'pending' => ['Pending transactions', 'admin.finance.section.pending'],
            'periods' => ['Accounting periods', 'admin.finance.section.periods', 'admin.finance.periods.*'],
            'bank' => ['Bank reconciliation', 'admin.finance.section.bank', 'admin.finance.bank-imports.*'],
        ],
    ];

    private const PARENTS = [
        'work-create' => 'projects', 'tasks' => 'projects', 'work-alerts' => 'projects', 'presence' => 'projects',
        'visitors' => 'traffic', 'drafts' => 'invoices', 'templates' => 'invoices',
        'income' => 'finance', 'expenses' => 'finance', 'journals' => 'finance', 'reports' => 'finance',
        'pending' => 'finance', 'periods' => 'finance', 'bank' => 'finance',
        'client-invoices' => 'client', 'client-work' => 'client', 'invites' => 'staff',
    ];

    public const EXTRA = ['dashboard' => 'Dashboard reports and search', 'create-work' => 'Create and manage own projects', 'edit-intake' => 'Edit accessible inquiries and subscriptions'];

    public static function staffOptions(): array
    {
        return array_map(fn ($entry) => $entry[0], self::GROUPS['Workspace']) + self::EXTRA;
    }

    public static function key(?string $route): ?string
    {
        if ($route === 'admin.finance.section' && request()->route('section')) {
            $route .= '.'.request()->route('section');
        }
        if (! $route) {
            return null;
        }
        foreach (array_reverse(self::GROUPS) as $group) {
            foreach ($group as $key => $definition) {
                if (Str::is(array_slice($definition, 1), $route)) {
                    return $key;
                }
            }
        }

        return null;
    }

    public static function state(?string $route): string
    {
        $policy = request()->attributes->get('page_policy', []);
        if (empty($policy['enabled'])) {
            return 'live';
        }
        $states = $policy['pages'] ?? [];
        $key = self::key($route);
        $parent = self::PARENTS[$key] ?? null;
        if ($parent && ($states[$parent] ?? 'live') !== 'live') {
            return $states[$parent];
        }
        if ($route === 'admin.users.store' && ($states['users'] ?? 'live') !== 'live') {
            return $states['users'];
        }

        return $states[$key] ?? 'live';
    }

    public static function visible(string $route): bool
    {
        return self::state($route) !== 'hidden';
    }

    public static function reportsAvailable(): bool
    {
        foreach (['admin.creators.index', 'admin.strategy-calls.index', 'admin.traffic.index',
            'admin.subscribers.index', 'admin.onboarding.index', 'admin.users.index'] as $route) {
            if (self::state($route) !== 'live') {
                return false;
            }
        }

        return true;
    }

    public static function staffReports(User $user): bool
    {
        if (! $user->hasPage('dashboard') || ! self::reportsAvailable()) {
            return false;
        }
        foreach (['clients', 'applications', 'subscribers', 'traffic'] as $key) {
            $pattern = self::GROUPS['Workspace'][$key][1];
            if (! $user->hasPage($key) || self::state(str_replace('*', 'index', $pattern)) !== 'live') {
                return false;
            }
        }

        return true;
    }

    public static function staffAllowed(User $user, ?string $route): bool
    {
        if (in_array($route, ['admin.home', 'admin.profile', 'admin.security', 'admin.dashboard'], true)
            || Str::is(['admin.profile.*', 'admin.security.revoke*', 'security.*'], $route ?? '')) {
            return true;
        }
        if (Str::is('admin.dashboard.*', $route ?? '')) {
            return self::staffReports($user);
        }
        $key = self::key($route);
        $key = self::PARENTS[$key] ?? $key;
        if (! isset(self::GROUPS['Workspace'][$key]) || ! $user->hasPage($key)) {
            return false;
        }
        if (Str::is(['admin.strategy-calls.store', 'admin.strategy-calls.update', 'admin.creators.store',
            'admin.creators.update', 'admin.subscribers.store', 'admin.subscribers.toggle'], $route)) {
            return $user->hasPage('edit-intake');
        }

        return true;
    }
}
