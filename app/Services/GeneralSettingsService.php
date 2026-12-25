<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\AnalyticsRightsRequest;
use App\Models\User;
use App\Models\VisitorTraffic;
use App\Models\Workspace;
use App\Models\WorkspaceConnection;
use App\Models\WorkspacePrivacyProposal;
use App\Models\WorkspaceSetting;
use App\Models\WorkspaceSettingRevision;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GeneralSettingsService
{
    public const SECTIONS = [
        'identity' => [
            'title' => 'Workspace Identity & Brand',
            'description' => 'Display identity and operational contact details used across workspace headers and outbound notices.',
        ],
        'organization' => [
            'title' => 'Organization Address & Invoice Defaults',
            'description' => 'Versioned organization address, tax identifier, payment terms, and footer applied to future invoice drafts only.',
        ],
        'locale' => [
            'title' => 'Date, Timezone & Number Formatting',
            'description' => 'Regional display rules for timestamps and formatted figures without altering stored numeric database records.',
        ],
        'workflow' => [
            'title' => 'Work & Task Workflow Defaults',
            'description' => 'Default starter states, review enforcement, and safe status replacement when retiring a starter workflow state.',
        ],
        'notifications' => [
            'title' => 'Notification Policy & Quiet Hours',
            'description' => 'Digest cadence, reminder windows, quiet hours, and non-bypassable critical alert delivery rules.',
        ],
        'limits' => [
            'title' => 'Operational Quotas & Limits',
            'description' => 'Bounded export row caps, upload sizes, and idle session ceilings within platform-safe limits.',
        ],
        'privacy' => [
            'title' => 'Privacy Register & Retention Governance',
            'description' => 'Data category retention windows, active legal holds, and God-gated retention shortening proposals.',
        ],
        'connections' => [
            'title' => 'Connected Services & Sync Health',
            'description' => 'Third-party integrations with masked credentials, permission scopes, pending sync counts, and safe disconnect.',
        ],
    ];

    public const CATALOG = [
        'brand_display_name' => [
            'section' => 'identity',
            'label' => 'Workspace display name',
            'type' => 'string',
            'default' => 'FameWoven Studio',
            'max' => 120,
            'high_impact' => false,
            'safety_rule' => 'Non-empty string up to 120 characters.',
            'effect' => 'Updates workspace navigation labels and portal headers.',
        ],
        'brand_tagline' => [
            'section' => 'identity',
            'label' => 'Workspace tagline',
            'type' => 'string',
            'default' => 'High-Trust Creator Operations',
            'max' => 160,
            'high_impact' => false,
            'safety_rule' => 'Optional label up to 160 characters.',
            'effect' => 'Displayed in workspace subheaders.',
        ],
        'support_email' => [
            'section' => 'identity',
            'label' => 'Operations support email',
            'type' => 'email',
            'default' => 'ops@famewoven.com',
            'max' => 160,
            'high_impact' => false,
            'safety_rule' => 'Valid RFC email address.',
            'effect' => 'Reply-to contact rendered on staff notices and invoice headers.',
        ],
        'org_legal_name' => [
            'section' => 'organization',
            'label' => 'Legal entity name',
            'type' => 'string',
            'default' => 'FameWoven Operations LLC',
            'max' => 160,
            'high_impact' => true,
            'safety_rule' => 'Non-empty legal entity up to 160 characters.',
            'effect' => 'Applied to new invoice drafts and outbound business documents; issued invoices keep their snapshot.',
        ],
        'org_address' => [
            'section' => 'organization',
            'label' => 'Organization billing address',
            'type' => 'string',
            'default' => '220 Market St, Suite 400, San Francisco, CA 94105',
            'max' => 400,
            'high_impact' => true,
            'safety_rule' => 'Non-empty address up to 400 characters.',
            'effect' => 'Populates newly created invoice drafts while preserving existing issued invoice snapshots.',
        ],
        'org_tax_id' => [
            'section' => 'organization',
            'label' => 'Tax / VAT registration ID',
            'type' => 'string',
            'default' => 'US-94-3829100',
            'max' => 80,
            'high_impact' => false,
            'safety_rule' => 'Alphanumeric tax reference up to 80 characters.',
            'effect' => 'Shown on new invoice drafts and finance exports.',
        ],
        'invoice_default_currency' => [
            'section' => 'organization',
            'label' => 'Default invoice currency',
            'type' => 'enum',
            'options' => ['USD', 'EUR', 'GBP', 'CAD', 'AUD'],
            'default' => 'USD',
            'high_impact' => false,
            'safety_rule' => 'Must be a supported ISO currency code.',
            'effect' => 'Pre-selects currency for newly created invoice drafts.',
        ],
        'invoice_default_due_days' => [
            'section' => 'organization',
            'label' => 'Default invoice payment term (days)',
            'type' => 'integer',
            'min' => 1,
            'max' => 180,
            'default' => '14',
            'high_impact' => false,
            'safety_rule' => 'Between 1 and 180 days.',
            'effect' => 'Pre-computes due date window for new drafts.',
        ],
        'invoice_default_terms' => [
            'section' => 'organization',
            'label' => 'Default invoice payment terms',
            'type' => 'string',
            'default' => 'Net 14 days from issue date.',
            'max' => 500,
            'high_impact' => true,
            'safety_rule' => 'Non-empty text up to 500 characters.',
            'effect' => 'Applies to future invoice drafts; issued invoices retain their original frozen terms.',
        ],
        'invoice_footer_text' => [
            'section' => 'organization',
            'label' => 'Default invoice footer note',
            'type' => 'string',
            'default' => 'Thank you for partnering with FameWoven.',
            'max' => 400,
            'high_impact' => true,
            'safety_rule' => 'Up to 400 characters.',
            'effect' => 'Applies to future invoice drafts without mutating issued PDFs or records.',
        ],
        'workspace_timezone' => [
            'section' => 'locale',
            'label' => 'Workspace display timezone',
            'type' => 'timezone',
            'default' => 'UTC',
            'high_impact' => false,
            'safety_rule' => 'Valid IANA timezone identifier.',
            'effect' => 'Adjusts displayed dates and quiet-hours evaluation without changing stored UTC timestamps.',
        ],
        'locale_code' => [
            'section' => 'locale',
            'label' => 'Formatting locale',
            'type' => 'enum',
            'options' => ['en-US', 'en-GB'],
            'default' => 'en-US',
            'high_impact' => false,
            'safety_rule' => 'US or UK English.',
            'effect' => 'Guides UI date and number formatting presentation.',
        ],
        'date_format' => [
            'section' => 'locale',
            'label' => 'Date display format',
            'type' => 'enum',
            'options' => ['Y-m-d', 'm/d/Y', 'd/m/Y', 'd.m.Y'],
            'default' => 'Y-m-d',
            'high_impact' => false,
            'safety_rule' => 'Supported display pattern.',
            'effect' => 'Controls table and card date formatting.',
        ],
        'number_thousands_separator' => [
            'section' => 'locale',
            'label' => 'Thousands separator',
            'type' => 'enum',
            'options' => [',', '.', ' '],
            'default' => ',',
            'high_impact' => false,
            'safety_rule' => 'Must differ from decimal separator.',
            'effect' => 'Visual grouping separator only; stored numeric values are untouched.',
        ],
        'number_decimal_separator' => [
            'section' => 'locale',
            'label' => 'Decimal separator',
            'type' => 'enum',
            'options' => ['.', ','],
            'default' => '.',
            'high_impact' => false,
            'safety_rule' => 'Must differ from thousands separator.',
            'effect' => 'Visual decimal separator only; stored numeric values remain raw.',
        ],
        'work_default_status' => [
            'section' => 'workflow',
            'label' => 'Default new task status',
            'type' => 'enum',
            'options' => ['backlog', 'todo', 'in_progress'],
            'default' => 'backlog',
            'high_impact' => true,
            'safety_rule' => 'Must be one of the enabled starter workflow states.',
            'effect' => 'Pre-selects initial state for newly created tasks.',
        ],
        'work_starter_states' => [
            'section' => 'workflow',
            'label' => 'Enabled starter workflow states',
            'type' => 'starter_states',
            'options' => ['backlog', 'todo', 'in_progress'],
            'default' => 'backlog,todo,in_progress',
            'high_impact' => true,
            'safety_rule' => 'At least one starter state must remain enabled and active tasks in retired states must be mapped.',
            'effect' => 'Controls available initial states and remaps open tasks from retired states.',
        ],
        'work_require_review' => [
            'section' => 'workflow',
            'label' => 'Require peer review before completion',
            'type' => 'boolean',
            'default' => '1',
            'high_impact' => false,
            'safety_rule' => 'Boolean flag (0 or 1).',
            'effect' => 'Sets default review gate expectation for newly created tasks.',
        ],
        'work_auto_archive_days' => [
            'section' => 'workflow',
            'label' => 'Completed task archive window (days)',
            'type' => 'integer',
            'min' => 7,
            'max' => 365,
            'default' => '30',
            'high_impact' => false,
            'safety_rule' => 'Between 7 and 365 days.',
            'effect' => 'Determines when done tasks become eligible for archival.',
        ],
        'digest_frequency' => [
            'section' => 'notifications',
            'label' => 'Operational digest cadence',
            'type' => 'enum',
            'options' => ['realtime', 'hourly', 'daily'],
            'default' => 'daily',
            'high_impact' => false,
            'safety_rule' => 'realtime, hourly, or daily.',
            'effect' => 'Controls non-critical notification batching.',
        ],
        'quiet_hours_enabled' => [
            'section' => 'notifications',
            'label' => 'Enable quiet hours window',
            'type' => 'boolean',
            'default' => '1',
            'high_impact' => false,
            'safety_rule' => 'Boolean flag (0 or 1); never blocks critical security alerts.',
            'effect' => 'Defers routine digests during configured overnight window.',
        ],
        'quiet_hours_start' => [
            'section' => 'notifications',
            'label' => 'Quiet hours start (24h HH:MM)',
            'type' => 'time',
            'default' => '22:00',
            'high_impact' => false,
            'safety_rule' => 'Valid 24-hour HH:MM time.',
            'effect' => 'Beginning of suppressed routine digest window in workspace timezone.',
        ],
        'quiet_hours_end' => [
            'section' => 'notifications',
            'label' => 'Quiet hours end (24h HH:MM)',
            'type' => 'time',
            'default' => '07:00',
            'high_impact' => false,
            'safety_rule' => 'Valid 24-hour HH:MM time.',
            'effect' => 'End of suppressed routine digest window in workspace timezone.',
        ],
        'task_reminder_lead_hours' => [
            'section' => 'notifications',
            'label' => 'Task due reminder lead time (hours)',
            'type' => 'integer',
            'min' => 1,
            'max' => 168,
            'default' => '24',
            'high_impact' => false,
            'safety_rule' => 'Between 1 and 168 hours.',
            'effect' => 'Lead time prior to due date for upcoming task reminders.',
        ],
        'invoice_overdue_reminder_days' => [
            'section' => 'notifications',
            'label' => 'Overdue invoice escalation window (days)',
            'type' => 'integer',
            'min' => 1,
            'max' => 60,
            'default' => '7',
            'high_impact' => true,
            'safety_rule' => 'Between 1 and 60 days.',
            'effect' => 'Controls automatic finance reminder trigger threshold.',
        ],
        'critical_alerts_bypass_quiet_hours' => [
            'section' => 'notifications',
            'label' => 'Critical security & system alerts bypass quiet hours',
            'type' => 'boolean',
            'default' => '1',
            'locked_true' => true,
            'high_impact' => false,
            'safety_rule' => 'Platform invariant: always enforced (1).',
            'effect' => 'Guarantees high-severity security and availability alerts always deliver immediately.',
        ],
        'max_export_rows' => [
            'section' => 'limits',
            'label' => 'CSV/report max export rows',
            'type' => 'integer',
            'min' => 100,
            'max' => 50000,
            'default' => '10000',
            'high_impact' => true,
            'safety_rule' => 'Bounded between 100 and 50,000 rows.',
            'effect' => 'Prevents unbounded export memory pressure across traffic and invoice reports.',
        ],
        'max_upload_mb' => [
            'section' => 'limits',
            'label' => 'Attachment upload ceiling (MB)',
            'type' => 'integer',
            'min' => 1,
            'max' => 100,
            'default' => '25',
            'high_impact' => false,
            'safety_rule' => 'Bounded between 1 and 100 MB.',
            'effect' => 'Caps single file upload payload across workspace workflows.',
        ],
        'session_timeout_minutes' => [
            'section' => 'limits',
            'label' => 'Staff idle session limit (minutes)',
            'type' => 'integer',
            'min' => 15,
            'max' => 1440,
            'default' => '480',
            'high_impact' => true,
            'safety_rule' => 'Bounded between 15 and 1,440 minutes (capped by God security ceiling).',
            'effect' => 'Shortens idle timeout without ever relaxing God Settings global security ceiling.',
        ],
    ];

    public const PRIVACY_CATEGORIES = [
        'traffic_events' => [
            'label' => 'Visitor Telemetry & Traffic Events',
            'basis' => 'Operational Security & Consented Analytics',
            'default_days' => 90,
            'min_days' => 30,
            'max_days' => 1095,
        ],
        'activity_logs' => [
            'label' => 'Staff Audit & Governance Trails',
            'basis' => 'Compliance & Access Traceability',
            'default_days' => 365,
            'min_days' => 90,
            'max_days' => 2555,
        ],
        'invoice_records' => [
            'label' => 'Invoices & Financial Ledger Snapshots',
            'basis' => 'Statutory Tax & Accounting Obligation',
            'default_days' => 2555,
            'min_days' => 1825,
            'max_days' => 3650,
        ],
        'work_archived_tasks' => [
            'label' => 'Archived Projects & Completed Tasks',
            'basis' => 'Contractual Delivery History',
            'default_days' => 365,
            'min_days' => 30,
            'max_days' => 1825,
        ],
    ];

    public function workspaceId(): int
    {
        return Workspace::defaultId();
    }

    /**
     * Load all catalog settings with persisted overrides and revision versions.
     *
     * @return array<string, array{value: string, version: int, default: string, meta: array}>
     */
    public function snapshot(?int $workspaceId = null): array
    {
        $wsId = $workspaceId ?? $this->workspaceId();
        $rows = Schema::hasTable('workspace_settings')
            ? WorkspaceSetting::query()->where('workspace_id', $wsId)->get()->keyBy('setting_key')
            : collect();

        $out = [];
        foreach (self::CATALOG as $key => $meta) {
            $row = $rows->get($key);
            $out[$key] = [
                'key' => $key,
                'value' => $this->displayValue($key, (string) ($row?->value ?? $meta['default'])),
                'version' => $row !== null ? (int) $row->version : 0,
                'default' => (string) $meta['default'],
                'meta' => $meta,
            ];
        }

        return $out;
    }

    /**
     * Flat key => value map for easy consumption by templates, invoice drafts, etc.
     *
     * @return array<string, string>
     */
    public function values(?int $workspaceId = null): array
    {
        $map = [];
        foreach ($this->snapshot($workspaceId) as $key => $entry) {
            $map[$key] = $entry['value'];
        }

        return $map;
    }

    public function get(string $key, ?string $fallback = null, ?int $workspaceId = null): string
    {
        $wsId = $workspaceId ?? $this->workspaceId();
        if (Schema::hasTable('workspace_settings')) {
            $val = WorkspaceSetting::query()
                ->where('workspace_id', $wsId)
                ->where('setting_key', $key)
                ->value('value');
            if ($val !== null) {
                return $this->displayValue($key, (string) $val);
            }
        }

        return (string) (self::CATALOG[$key]['default'] ?? $fallback ?? '');
    }

    private function displayValue(string $key, string $value): string
    {
        // Older workspaces may have saved a locale that is no longer offered.
        if ($key === 'locale_code' && ! in_array($value, self::CATALOG[$key]['options'], true)) {
            return self::CATALOG[$key]['default'];
        }

        return $value;
    }

    /**
     * Preview regional number & date formatting without mutating any stored data (11.05).
     *
     * @return array{raw_number: string, formatted_number: string, utc_sample: string, local_sample: string, date_sample: string, timezone: string}
     */
    public function formattingPreview(array $overrides = []): array
    {
        $values = array_merge($this->values(), $overrides);
        $thousands = $values['number_thousands_separator'] ?? ',';
        $decimal = $values['number_decimal_separator'] ?? '.';
        $tz = $values['workspace_timezone'] ?? 'UTC';
        $dateFmt = $values['date_format'] ?? 'Y-m-d';

        if (! in_array($tz, timezone_identifiers_list(), true)) {
            $tz = 'UTC';
        }

        $sampleUtc = CarbonImmutable::create(2026, 12, 1, 14, 30, 0, 'UTC');
        $local = $sampleUtc->setTimezone($tz);

        return [
            'raw_number' => '1250',
            'formatted_number' => number_format(1250.00, 2, $decimal, $thousands),
            'utc_sample' => $sampleUtc->format('Y-m-d H:i \U\T\C'),
            'local_sample' => $local->format($dateFmt.' H:i T'),
            'date_sample' => $local->format($dateFmt),
            'timezone' => $tz,
        ];
    }

    /**
     * Notification dispatch policy check: critical security/system alerts always bypass quiet hours (11.06-11.07).
     */
    public function shouldDeliverNotificationNow(string $severity, ?CarbonImmutable $at = null): array
    {
        $values = $this->values();
        $isCritical = in_array(strtolower($severity), ['critical', 'security', 'emergency'], true);
        if ($isCritical) {
            return [
                'deliver_now' => true,
                'reason' => 'Critical alerts always bypass workspace quiet hours.',
                'in_quiet_hours' => false,
            ];
        }

        $enabled = ($values['quiet_hours_enabled'] ?? '1') === '1';
        if (! $enabled) {
            return [
                'deliver_now' => true,
                'reason' => 'Quiet hours disabled; delivering immediately.',
                'in_quiet_hours' => false,
            ];
        }

        $tz = $values['workspace_timezone'] ?? 'UTC';
        if (! in_array($tz, timezone_identifiers_list(), true)) {
            $tz = 'UTC';
        }
        $localTime = ($at ?? CarbonImmutable::now('UTC'))->setTimezone($tz)->format('H:i');
        $start = $values['quiet_hours_start'] ?? '22:00';
        $end = $values['quiet_hours_end'] ?? '07:00';

        $inQuiet = $start <= $end
            ? ($localTime >= $start && $localTime < $end)
            : ($localTime >= $start || $localTime < $end);

        return [
            'deliver_now' => ! $inQuiet,
            'reason' => $inQuiet
                ? "Suppressed inside quiet hours ({$start}-{$end} {$tz}) until window ends."
                : "Outside quiet hours ({$start}-{$end} {$tz}).",
            'in_quiet_hours' => $inQuiet,
        ];
    }

    /**
     * Validate and apply settings update with optimistic version conflict check (11.04),
     * high-impact preview confirmation (11.14), and starter state remapping (11.08).
     *
     * @return array{
     *   status: 'saved'|'conflict'|'preview_required'|'no_changes',
     *   updated_keys: list<string>,
     *   conflicts: list<array>,
     *   preserved_edits: array<string, string>,
     *   high_impact_preview: list<array>,
     *   remapped_tasks: int,
     *   revisions: list<WorkspaceSettingRevision>
     * }
     */
    public function applyUpdate(
        User $actor,
        array $submittedValues,
        array $expectedVersions = [],
        array $statusReplacementMap = [],
        string $reason = '',
        bool $confirmHighImpact = false,
        ?int $workspaceId = null,
    ): array {
        $wsId = $workspaceId ?? $this->workspaceId();
        $normalized = $this->validateSubmission($submittedValues, $workspaceId);

        return DB::transaction(function () use (
            $wsId,
            $actor,
            $normalized,
            $expectedVersions,
            $statusReplacementMap,
            $reason,
            $confirmHighImpact
        ): array {
            $existingRows = WorkspaceSetting::query()
                ->where('workspace_id', $wsId)
                ->lockForUpdate()
                ->get()
                ->keyBy('setting_key');

            $currentValues = [];
            $currentVersions = [];
            foreach (self::CATALOG as $key => $meta) {
                $row = $existingRows->get($key);
                $currentValues[$key] = $row !== null && $row->value !== null ? (string) $row->value : (string) $meta['default'];
                $currentVersions[$key] = $row !== null ? (int) $row->version : 0;
            }

            $changedKeys = [];
            foreach ($normalized as $key => $newVal) {
                if ($newVal !== ($currentValues[$key] ?? '')) {
                    $changedKeys[] = $key;
                }
            }

            if ($changedKeys === []) {
                return [
                    'status' => 'no_changes',
                    'updated_keys' => [],
                    'conflicts' => [],
                    'preserved_edits' => [],
                    'high_impact_preview' => [],
                    'remapped_tasks' => 0,
                    'revisions' => [],
                ];
            }

            // Optimistic concurrency conflict check (11.04)
            $conflicts = [];
            $preservedEdits = [];
            foreach ($changedKeys as $key) {
                $hasExpected = array_key_exists($key, $expectedVersions);
                $expected = $hasExpected ? (int) $expectedVersions[$key] : $currentVersions[$key];
                if ($hasExpected && $expected !== $currentVersions[$key]) {
                    $conflicts[] = [
                        'key' => $key,
                        'label' => self::CATALOG[$key]['label'],
                        'base_version' => $expected,
                        'current_version' => $currentVersions[$key],
                        'current_value' => $currentValues[$key],
                        'proposed_value' => $normalized[$key],
                    ];
                } else {
                    $preservedEdits[$key] = $normalized[$key];
                }
            }

            if ($conflicts !== []) {
                return [
                    'status' => 'conflict',
                    'updated_keys' => [],
                    'conflicts' => $conflicts,
                    'preserved_edits' => $preservedEdits,
                    'high_impact_preview' => [],
                    'remapped_tasks' => 0,
                    'revisions' => [],
                ];
            }

            // Workflow retired starter states impact & replacement validation (11.08)
            $retiredStates = $this->detectRetiredStarterStates(
                $currentValues['work_starter_states'] ?? 'backlog,todo,in_progress',
                $normalized['work_starter_states'] ?? ($currentValues['work_starter_states'] ?? 'backlog,todo,in_progress')
            );
            $newStarterList = $this->parseStarterStates(
                $normalized['work_starter_states'] ?? ($currentValues['work_starter_states'] ?? 'backlog,todo,in_progress')
            );
            $affectedTaskCount = $this->countTasksInStates($wsId, $retiredStates);

            foreach ($retiredStates as $retired) {
                if ($affectedTaskCount > 0 || $this->countTasksInStates($wsId, [$retired]) > 0) {
                    $replacement = $statusReplacementMap[$retired] ?? null;
                    if (! is_string($replacement) || ! in_array($replacement, $newStarterList, true)) {
                        throw ValidationException::withMessages([
                            "status_replacement_map.{$retired}" => "Active tasks exist in '{$retired}'. Select a replacement status from the enabled starter states.",
                        ]);
                    }
                }
            }

            // High-impact change preview gate (11.14)
            $highImpactPreview = $this->buildHighImpactPreview($changedKeys, $currentValues, $normalized, $affectedTaskCount);
            if ($highImpactPreview !== [] && ! $confirmHighImpact) {
                return [
                    'status' => 'preview_required',
                    'updated_keys' => [],
                    'conflicts' => [],
                    'preserved_edits' => $normalized,
                    'high_impact_preview' => $highImpactPreview,
                    'remapped_tasks' => $affectedTaskCount,
                    'revisions' => [],
                ];
            }

            $remappedTasks = 0;
            if ($retiredStates !== []) {
                $remappedTasks = $this->remapRetiredTaskStates($wsId, $retiredStates, $statusReplacementMap, $newStarterList);
            }

            $now = now();
            $cleanReason = trim($reason) !== '' ? Str::limit(trim($reason), 255, '') : 'General settings updated.';
            $revisions = [];

            foreach ($changedKeys as $key) {
                $oldVal = $currentValues[$key];
                $newVal = $normalized[$key];
                $nextVersion = $currentVersions[$key] + 1;

                WorkspaceSetting::query()->updateOrCreate(
                    ['workspace_id' => $wsId, 'setting_key' => $key],
                    ['value' => $newVal, 'version' => $nextVersion, 'updated_by' => $actor->getKey()]
                );

                $revisions[] = WorkspaceSettingRevision::query()->create([
                    'workspace_id' => $wsId,
                    'revision_id' => (string) Str::uuid(),
                    'setting_key' => $key,
                    'version' => $nextVersion,
                    'old_value' => $oldVal,
                    'new_value' => $newVal,
                    'reason' => $cleanReason,
                    'actor_user_id' => $actor->getKey(),
                    'is_rollback' => false,
                    'rolled_back_from_version' => null,
                    'effective_at' => $now,
                    'created_at' => $now,
                ]);
            }

            ActivityLogger::log(
                'settings.general.updated',
                'Updated General Settings: '.implode(', ', $changedKeys),
                [
                    'workspace_id' => $wsId,
                    'updated_keys' => $changedKeys,
                    'remapped_tasks' => $remappedTasks,
                    'reason' => $cleanReason,
                ],
                $actor
            );

            return [
                'status' => 'saved',
                'updated_keys' => $changedKeys,
                'conflicts' => [],
                'preserved_edits' => [],
                'high_impact_preview' => $highImpactPreview,
                'remapped_tasks' => $remappedTasks,
                'revisions' => $revisions,
            ];
        });
    }

    /**
     * Roll back a single setting to a target prior revision's value (11.15).
     */
    public function rollbackRevision(User $actor, string $revisionUuid, string $reason = '', ?int $workspaceId = null): WorkspaceSettingRevision
    {
        $wsId = $workspaceId ?? $this->workspaceId();

        return DB::transaction(function () use ($wsId, $actor, $revisionUuid, $reason): WorkspaceSettingRevision {
            $target = WorkspaceSettingRevision::query()
                ->where('workspace_id', $wsId)
                ->where('revision_id', $revisionUuid)
                ->firstOrFail();

            $key = $target->setting_key;
            $meta = self::CATALOG[$key] ?? null;
            if ($meta === null) {
                throw ValidationException::withMessages(['revision_id' => 'Cannot roll back unknown setting key.']);
            }

            $restoreValue = $target->old_value !== null ? (string) $target->old_value : (string) $meta['default'];
            $setting = WorkspaceSetting::query()
                ->where('workspace_id', $wsId)
                ->where('setting_key', $key)
                ->lockForUpdate()
                ->first();

            $currentValue = $setting !== null && $setting->value !== null ? (string) $setting->value : (string) $meta['default'];
            $currentVersion = $setting !== null ? (int) $setting->version : 0;
            $nextVersion = $currentVersion + 1;

            WorkspaceSetting::query()->updateOrCreate(
                ['workspace_id' => $wsId, 'setting_key' => $key],
                ['value' => $restoreValue, 'version' => $nextVersion, 'updated_by' => $actor->getKey()]
            );

            $now = now();
            $cleanReason = trim($reason) !== ''
                ? Str::limit(trim($reason), 255, '')
                : "Rolled back {$key} from v{$currentVersion} to pre-v{$target->version} value.";

            $rollbackRevision = WorkspaceSettingRevision::query()->create([
                'workspace_id' => $wsId,
                'revision_id' => (string) Str::uuid(),
                'setting_key' => $key,
                'version' => $nextVersion,
                'old_value' => $currentValue,
                'new_value' => $restoreValue,
                'reason' => $cleanReason,
                'actor_user_id' => $actor->getKey(),
                'is_rollback' => true,
                'rolled_back_from_version' => $currentVersion,
                'effective_at' => $now,
                'created_at' => $now,
            ]);

            ActivityLogger::log(
                'settings.general.rolled_back',
                "Rolled back setting {$key} to value from revision v{$target->version}.",
                [
                    'workspace_id' => $wsId,
                    'setting_key' => $key,
                    'target_revision_id' => $revisionUuid,
                    'new_version' => $nextVersion,
                ],
                $actor
            );

            return $rollbackRevision;
        });
    }

    /**
     * Build Privacy & Retention register with live record counts and active legal holds (11.10).
     *
     * @return array<string, array>
     */
    public function privacyRegister(?int $workspaceId = null): array
    {
        $wsId = $workspaceId ?? $this->workspaceId();
        $rows = [];
        $persisted = Schema::hasTable('workspace_settings')
            ? WorkspaceSetting::query()->where('workspace_id', $wsId)->pluck('value', 'setting_key')
            : collect();

        foreach (self::PRIVACY_CATEGORIES as $category => $meta) {
            $settingKey = 'privacy_retention_'.$category.'_days';
            $currentDays = (int) ($persisted[$settingKey] ?? $meta['default_days']);

            $rows[$category] = [
                'category' => $category,
                'label' => $meta['label'],
                'basis' => $meta['basis'],
                'current_days' => $currentDays,
                'min_days' => $meta['min_days'],
                'max_days' => $meta['max_days'],
                'total_records' => $this->countCategoryRecords($category, $wsId),
                'holds_count' => $this->countCategoryHolds($category, $wsId),
            ];
        }

        return $rows;
    }

    /**
     * Propose retention period adjustment (11.11):
     * - Shortening requires God Settings approval and preserves legal holds + previews impacted records.
     * - Extending within range updates directly without destructive impact.
     */
    public function proposeRetentionChange(
        User $actor,
        string $category,
        int $proposedDays,
        string $reason,
        ?int $workspaceId = null
    ): array {
        $wsId = $workspaceId ?? $this->workspaceId();
        $meta = self::PRIVACY_CATEGORIES[$category] ?? null;
        if ($meta === null) {
            throw ValidationException::withMessages(['data_category' => 'Invalid privacy data category.']);
        }
        if ($proposedDays < $meta['min_days'] || $proposedDays > $meta['max_days']) {
            throw ValidationException::withMessages([
                'proposed_days' => "Retention for {$meta['label']} must stay between {$meta['min_days']} and {$meta['max_days']} days.",
            ]);
        }
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'A governance reason is required for retention changes.']);
        }

        $register = $this->privacyRegister($wsId);
        $currentDays = (int) $register[$category]['current_days'];
        $holdsPreserved = (int) $register[$category]['holds_count'];

        if ($proposedDays >= $currentDays) {
            WorkspaceSetting::query()->updateOrCreate(
                ['workspace_id' => $wsId, 'setting_key' => 'privacy_retention_'.$category.'_days'],
                ['value' => (string) $proposedDays, 'version' => 1, 'updated_by' => $actor->getKey()]
            );

            ActivityLogger::log(
                'privacy.retention.extended',
                "Extended {$category} retention from {$currentDays}d to {$proposedDays}d.",
                ['category' => $category, 'current_days' => $currentDays, 'proposed_days' => $proposedDays],
                $actor
            );

            return [
                'queued_for_god' => false,
                'proposal' => null,
                'affected_records_preview' => 0,
                'holds_preserved' => $holdsPreserved,
            ];
        }

        $affectedPreview = $this->countEligibleForShortenedRetention($category, $proposedDays, $wsId);

        $proposal = WorkspacePrivacyProposal::query()->create([
            'workspace_id' => $wsId,
            'proposal_id' => (string) Str::uuid(),
            'data_category' => $category,
            'current_days' => $currentDays,
            'proposed_days' => $proposedDays,
            'affected_records_preview' => $affectedPreview,
            'holds_preserved' => $holdsPreserved,
            'status' => 'pending_god_approval',
            'proposed_by' => $actor->getKey(),
            'reason' => Str::limit($cleanReason, 255, ''),
        ]);

        ActivityLogger::log(
            'privacy.retention.proposed',
            "Queued retention shortening proposal for {$category} ({$currentDays}d -> {$proposedDays}d) for God Settings approval.",
            [
                'proposal_id' => $proposal->proposal_id,
                'category' => $category,
                'affected_records_preview' => $affectedPreview,
                'holds_preserved' => $holdsPreserved,
            ],
            $actor
        );

        return [
            'queued_for_god' => true,
            'proposal' => $proposal,
            'affected_records_preview' => $affectedPreview,
            'holds_preserved' => $holdsPreserved,
        ];
    }

    /**
     * Connected services & safe disconnect (11.12).
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, WorkspaceConnection>
     */
    public function connections(?int $workspaceId = null)
    {
        $wsId = $workspaceId ?? $this->workspaceId();
        $this->ensureDefaultConnections($wsId);

        return WorkspaceConnection::query()
            ->where('workspace_id', $wsId)
            ->orderBy('id')
            ->get();
    }

    public function disconnectConnection(User $actor, int $connectionId, ?int $workspaceId = null): WorkspaceConnection
    {
        $wsId = $workspaceId ?? $this->workspaceId();

        return DB::transaction(function () use ($wsId, $actor, $connectionId): WorkspaceConnection {
            $connection = WorkspaceConnection::query()
                ->where('workspace_id', $wsId)
                ->lockForUpdate()
                ->findOrFail($connectionId);

            $connection->status = 'disconnected';
            $connection->disconnected_at = now();
            $connection->secret_encrypted = null;
            $connection->masked_secret = 'revoked';
            $connection->save();

            ActivityLogger::log(
                'settings.connection.disconnected',
                "Disconnected service {$connection->name} ({$connection->service_key}); pending syncs paused: {$connection->pending_sync_count}.",
                [
                    'connection_id' => $connection->id,
                    'service_key' => $connection->service_key,
                    'pending_sync_count' => $connection->pending_sync_count,
                ],
                $actor
            );

            return $connection;
        });
    }

    public function ensureDefaultConnections(int $wsId): void
    {
        if (! Schema::hasTable('workspace_connections')) {
            return;
        }
        if (WorkspaceConnection::query()->where('workspace_id', $wsId)->exists()) {
            return;
        }

        $defaults = [
            [
                'service_key' => 'stripe_ledger',
                'name' => 'Stripe Billing Sync',
                'purpose' => 'Synchronizes settled invoice payment receipts and payout status.',
                'account_identity' => 'acct_famewoven_prod',
                'permission_scope' => 'invoices:read,payments:read',
                'status' => 'connected',
                'masked_secret' => 'rk_live_••••84a2',
                'secret_encrypted' => Crypt::encryptString('placeholder-connection-token-stripe'),
                'pending_sync_count' => 3,
                'last_synced_at' => now()->subMinutes(12),
            ],
            [
                'service_key' => 'postmark_relay',
                'name' => 'Transactional Mail Relay',
                'purpose' => 'Delivers staff security alerts, password resets, and invoice dispatches.',
                'account_identity' => 'relay@famewoven.com',
                'permission_scope' => 'mail:send,bounces:read',
                'status' => 'connected',
                'masked_secret' => 'pm_srv_••••19c4',
                'secret_encrypted' => Crypt::encryptString('placeholder-connection-token-mail'),
                'pending_sync_count' => 0,
                'last_synced_at' => now()->subMinutes(4),
            ],
        ];

        foreach ($defaults as $row) {
            WorkspaceConnection::query()->firstOrCreate(
                ['workspace_id' => $wsId, 'service_key' => $row['service_key']],
                $row
            );
        }
    }

    private function validateSubmission(array $input, ?int $workspaceId = null): array
    {
        $normalized = [];
        $errors = [];

        foreach ($input as $key => $raw) {
            $meta = self::CATALOG[$key] ?? null;
            if ($meta === null) {
                continue;
            }
            $value = is_string($raw) ? trim($raw) : (is_numeric($raw) || is_bool($raw) ? (string) $raw : '');

            if (! empty($meta['locked_true'])) {
                $normalized[$key] = '1';
                continue;
            }

            switch ($meta['type']) {
                case 'string':
                    if ($value === '' && in_array($key, ['brand_display_name', 'org_legal_name', 'org_address', 'invoice_default_terms'], true)) {
                        $errors[$key] = "{$meta['label']} cannot be blank.";
                    } elseif (mb_strlen($value) > ($meta['max'] ?? 255)) {
                        $errors[$key] = "{$meta['label']} must not exceed {$meta['max']} characters.";
                    }
                    $normalized[$key] = $value;
                    break;

                case 'email':
                    if (! filter_var($value, FILTER_VALIDATE_EMAIL) || mb_strlen($value) > ($meta['max'] ?? 160)) {
                        $errors[$key] = "{$meta['label']} must be a valid email address.";
                    }
                    $normalized[$key] = strtolower($value);
                    break;

                case 'enum':
                    if (! in_array($value, $meta['options'], true)) {
                        $errors[$key] = "{$meta['label']} has an unsupported value.";
                    }
                    $normalized[$key] = $value;
                    break;

                case 'timezone':
                    if (! in_array($value, timezone_identifiers_list(), true)) {
                        $errors[$key] = "{$meta['label']} must be a valid IANA timezone.";
                    }
                    $normalized[$key] = $value;
                    break;

                case 'integer':
                    if (! preg_match('/^\d+$/', $value)) {
                        $errors[$key] = "{$meta['label']} must be a whole number.";
                        break;
                    }
                    $int = (int) $value;
                    if ($int < $meta['min'] || $int > $meta['max']) {
                        $errors[$key] = "{$meta['label']} must stay between {$meta['min']} and {$meta['max']}.";
                    }
                    $normalized[$key] = (string) $int;
                    break;

                case 'boolean':
                    $normalized[$key] = in_array(strtolower($value), ['1', 'true', 'on', 'yes'], true) ? '1' : '0';
                    break;

                case 'time':
                    if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value)) {
                        $errors[$key] = "{$meta['label']} must use 24-hour HH:MM format.";
                    }
                    $normalized[$key] = $value;
                    break;

                case 'starter_states':
                    $states = $this->parseStarterStates(is_array($raw) ? implode(',', $raw) : $value);
                    if ($states === []) {
                        $errors[$key] = 'At least one starter workflow state must remain enabled.';
                    }
                    $normalized[$key] = implode(',', $states);
                    break;
            }
        }

        // Cross-field checks
        $current = $this->values($workspaceId);
        $thousands = $normalized['number_thousands_separator'] ?? $current['number_thousands_separator'] ?? ',';
        $decimal = $normalized['number_decimal_separator'] ?? $current['number_decimal_separator'] ?? '.';
        if ($thousands === $decimal) {
            $errors['number_decimal_separator'] = 'Decimal separator must differ from thousands separator.';
        }

        $starterStates = $this->parseStarterStates($normalized['work_starter_states'] ?? $current['work_starter_states'] ?? 'backlog,todo,in_progress');
        $defaultStatus = $normalized['work_default_status'] ?? $current['work_default_status'] ?? 'backlog';
        if (! in_array($defaultStatus, $starterStates, true)) {
            $errors['work_default_status'] = 'Default new task status must belong to the enabled starter states.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $normalized;
    }

    private function parseStarterStates(string $csv): array
    {
        $allowed = ['backlog', 'todo', 'in_progress'];
        $parts = array_values(array_unique(array_filter(array_map('trim', explode(',', $csv)))));

        return array_values(array_intersect($allowed, $parts));
    }

    private function detectRetiredStarterStates(string $oldCsv, string $newCsv): array
    {
        return array_values(array_diff($this->parseStarterStates($oldCsv), $this->parseStarterStates($newCsv)));
    }

    private function countTasksInStates(int $wsId, array $states): int
    {
        if ($states === [] || ! Schema::hasTable('work_tasks') || ! Schema::hasTable('work_projects')) {
            return 0;
        }

        return (int) DB::table('work_tasks')
            ->join('work_projects', 'work_projects.id', '=', 'work_tasks.project_id')
            ->where('work_projects.workspace_id', $wsId)
            ->whereIn('work_tasks.status', $states)
            ->count();
    }

    private function remapRetiredTaskStates(int $wsId, array $retiredStates, array $map, array $allowedTargets): int
    {
        if ($retiredStates === [] || ! Schema::hasTable('work_tasks') || ! Schema::hasTable('work_projects')) {
            return 0;
        }

        $projectIds = DB::table('work_projects')->where('workspace_id', $wsId)->pluck('id');
        if ($projectIds->isEmpty()) {
            return 0;
        }

        $updated = 0;
        foreach ($retiredStates as $oldState) {
            $target = $map[$oldState] ?? ($allowedTargets[0] ?? 'todo');
            if (! in_array($target, $allowedTargets, true)) {
                continue;
            }
            $updated += DB::table('work_tasks')
                ->whereIn('project_id', $projectIds)
                ->where('status', $oldState)
                ->update(['status' => $target, 'updated_at' => now()->toDateTimeString()]);
        }

        return $updated;
    }

    private function buildHighImpactPreview(array $changedKeys, array $currentValues, array $proposedValues, int $affectedTasks): array
    {
        $preview = [];
        foreach ($changedKeys as $key) {
            $meta = self::CATALOG[$key] ?? null;
            if ($meta === null || empty($meta['high_impact'])) {
                continue;
            }
            $impactNote = $meta['effect'];
            if ($key === 'work_starter_states' && $affectedTasks > 0) {
                $impactNote .= " ({$affectedTasks} active task(s) will be remapped.)";
            }
            $preview[] = [
                'key' => $key,
                'label' => $meta['label'],
                'current_value' => $currentValues[$key] ?? '',
                'proposed_value' => $proposedValues[$key] ?? '',
                'impact' => $impactNote,
            ];
        }

        return $preview;
    }

    private function countCategoryRecords(string $category, int $wsId): int
    {
        return match ($category) {
            'traffic_events' => Schema::hasTable('visitor_traffic') ? (int) VisitorTraffic::query()->count() : 0,
            'activity_logs' => Schema::hasTable('activity_logs') ? (int) ActivityLog::query()->count() : 0,
            'invoice_records' => Schema::hasTable('invoices') ? (int) DB::table('invoices')->where('workspace_id', $wsId)->count() : 0,
            'work_archived_tasks' => Schema::hasTable('work_tasks') && Schema::hasTable('work_projects')
                ? (int) DB::table('work_tasks')
                    ->join('work_projects', 'work_projects.id', '=', 'work_tasks.project_id')
                    ->where('work_projects.workspace_id', $wsId)
                    ->whereIn('work_tasks.status', ['done', 'cancelled'])
                    ->count()
                : 0,
            default => 0,
        };
    }

    private function countCategoryHolds(string $category, int $wsId): int
    {
        return match ($category) {
            'traffic_events' => Schema::hasTable('analytics_rights_requests')
                ? (int) AnalyticsRightsRequest::query()->whereIn('status', ['pending', 'on_hold'])->count()
                : 0,
            'invoice_records' => Schema::hasTable('invoices')
                ? (int) DB::table('invoices')->where('workspace_id', $wsId)->whereIn('status', ['issued', 'partially_paid'])->count()
                : 0,
            'work_archived_tasks' => Schema::hasTable('work_tasks') && Schema::hasTable('work_projects')
                ? (int) DB::table('work_tasks')
                    ->join('work_projects', 'work_projects.id', '=', 'work_tasks.project_id')
                    ->where('work_projects.workspace_id', $wsId)
                    ->whereNotIn('work_tasks.status', ['done', 'cancelled'])
                    ->count()
                : 0,
            default => 0,
        };
    }

    private function countEligibleForShortenedRetention(string $category, int $proposedDays, int $wsId): int
    {
        $cutoff = now()->subDays($proposedDays);

        return match ($category) {
            'traffic_events' => Schema::hasTable('visitor_traffic')
                ? (int) VisitorTraffic::query()->where('created_at', '<', $cutoff)->count()
                : 0,
            'activity_logs' => Schema::hasTable('activity_logs')
                ? (int) ActivityLog::query()->where('created_at', '<', $cutoff)->count()
                : 0,
            'invoice_records' => Schema::hasTable('invoices')
                ? (int) DB::table('invoices')->where('workspace_id', $wsId)->where('created_at', '<', $cutoff)->whereNotIn('status', ['issued', 'partially_paid'])->count()
                : 0,
            'work_archived_tasks' => Schema::hasTable('work_tasks') && Schema::hasTable('work_projects')
                ? (int) DB::table('work_tasks')
                    ->join('work_projects', 'work_projects.id', '=', 'work_tasks.project_id')
                    ->where('work_projects.workspace_id', $wsId)
                    ->whereIn('work_tasks.status', ['done', 'cancelled'])
                    ->where('work_tasks.updated_at', '<', $cutoff)
                    ->count()
                : 0,
            default => 0,
        };
    }
}
