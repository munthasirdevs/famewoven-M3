<?php

namespace App\Services;

use App\Models\User;
use App\Models\Workspace;
use App\Support\SheetFormulaEngine;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use stdClass;
use Throwable;

class FormBuilderService
{
    public const FIELD_TYPES = [
        'short_text', 'long_text', 'email', 'number', 'date',
        'single_choice', 'multi_choice', 'dropdown', 'rating', 'yes_no',
    ];

    public const CHOICE_TYPES = ['single_choice', 'multi_choice', 'dropdown'];

    public const STATUSES = ['draft', 'scheduled', 'open', 'paused', 'closed', 'archived'];

    public function __construct(private readonly SheetService $sheets) {}

    public function listAccessible(User $actor): Paginator
    {
        $wsId = Workspace::defaultId();

        return DB::table('forms as f')
            ->leftJoin('form_collaborators as c', fn ($j) => $j->on('c.form_id', '=', 'f.id')->where('c.user_id', $actor->id)->whereNull('c.revoked_at'))
            ->where('f.workspace_id', $wsId)
            ->whereNull('f.deleted_at')
            ->where(function ($q) use ($actor): void {
                $q->where('f.owner_user_id', $actor->id)->orWhereNotNull('c.id');
            })
            ->select([
                'f.id', 'f.title', 'f.slug', 'f.status', 'f.audience', 'f.response_count',
                'f.owner_user_id', 'c.can_view_responses',
            ])
            ->orderByDesc('f.updated_at')
            ->orderByDesc('f.id')
            ->simplePaginate(25);
    }

    public function roleForUser(User $actor, string $formId): ?stdClass
    {
        $form = DB::table('forms')->where('workspace_id', Workspace::defaultId())->where('id', $formId)->whereNull('deleted_at')->first();
        if ($form === null) {
            return null;
        }
        if ((int) $form->owner_user_id === (int) $actor->getKey()) {
            return (object) ['role' => 'owner', 'can_view_responses' => true, 'can_export' => true];
        }

        $c = DB::table('form_collaborators')
            ->where('form_id', $formId)
            ->where('user_id', $actor->getKey())
            ->whereNull('revoked_at')
            ->first();

        return $c ? (object) [
            'role' => $c->role,
            'can_view_responses' => (bool) $c->can_view_responses,
            'can_export' => (bool) $c->can_export,
        ] : null;
    }

    public function authorizeForm(User $actor, string $formId, bool $requireResponseAccess = false, bool $requireExport = false): stdClass
    {
        $form = DB::table('forms')->where('workspace_id', Workspace::defaultId())->where('id', $formId)->whereNull('deleted_at')->first();
        abort_if($form === null, 404);

        $perm = $this->roleForUser($actor, $formId);
        abort_if($perm === null, 403, 'You do not have access to this form.');
        if ($requireResponseAccess && ! $perm->can_view_responses) {
            abort(403, 'Response viewing permission not granted.');
        }
        if ($requireExport && ! $perm->can_export) {
            abort(403, 'Export permission not granted.');
        }

        return $form;
    }

    public function createForm(User $actor, string $title, array $options = []): stdClass
    {
        return DB::transaction(fn () => $this->insertForm($actor, $title, $options));
    }

    private function insertForm(User $actor, string $title, array $options): stdClass
    {
        $clean = trim($title);
        if ($clean === '') {
            throw ValidationException::withMessages(['title' => 'Form title is required.']);
        }

        $wsId = Workspace::defaultId();
        $id = (string) Str::uuid();
        $slug = Str::slug(Str::limit($clean, 60, '')).'-'.Str::lower(Str::random(6));
        $now = now()->toDateTimeString();

        $linkedSheetId = $options['linked_sheet_id'] ?? null;
        if ($linkedSheetId !== null) {
            $this->sheets->authorizeWorkbook($actor, $linkedSheetId, ['owner']);
            $workbook = DB::table('sheet_workbooks')->where('id', $linkedSheetId)->lockForUpdate()->firstOrFail();
            if ($workbook->archived_at || $workbook->deleted_at) {
                throw ValidationException::withMessages(['linked_sheet_id' => 'Choose an active workbook.']);
            }
            if (DB::table('forms')->where('linked_sheet_id', $linkedSheetId)->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['linked_sheet_id' => 'This workbook already receives responses from another form.']);
            }
        } elseif ($options['create_linked_sheet'] ?? false) {
            $wb = $this->sheets->createWorkbook($actor, $clean.' Responses', 10000, [
                ['title' => 'Raw responses', 'tab_type' => 'raw_responses', 'is_protected' => true],
                ['title' => 'Working', 'tab_type' => 'working', 'is_protected' => false],
            ]);
            $linkedSheetId = $wb->id;
        }

        DB::table('forms')->insert([
            'id' => $id,
            'workspace_id' => $wsId,
            'owner_user_id' => $actor->getKey(),
            'linked_sheet_id' => $linkedSheetId,
            'linked_work_project_id' => $options['linked_work_project_id'] ?? null,
            'title' => Str::limit($clean, 160, ''),
            'slug' => $slug,
            'description' => $options['description'] ?? null,
            'status' => 'draft',
            'audience' => $options['audience'] ?? 'public',
            'allowed_roles_json' => isset($options['allowed_roles']) ? json_encode($options['allowed_roles'], JSON_THROW_ON_ERROR) : null,
            'invited_emails_json' => isset($options['invited_emails']) ? json_encode($options['invited_emails'], JSON_THROW_ON_ERROR) : null,
            'duplicate_policy' => $options['duplicate_policy'] ?? 'allow',
            'max_responses' => $options['max_responses'] ?? null,
            'timezone' => $options['timezone'] ?? 'UTC',
            'create_work_task_on_submit' => (bool) ($options['create_work_task_on_submit'] ?? false),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('form_collaborators')->insert([
            'form_id' => $id,
            'user_id' => $actor->getKey(),
            'role' => 'owner',
            'can_view_responses' => true,
            'can_export' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        ActivityLogger::log('form.created', "Created form {$clean}.", ['form_id' => $id], $actor);

        return DB::table('forms')->where('id', $id)->first();
    }

    public function publishVersion(User $actor, string $formId, array $questions, string $targetStatus = 'open', array $settings = []): stdClass
    {
        $form = $this->authorizeForm($actor, $formId);
        $perm = $this->roleForUser($actor, $formId);
        abort_unless(in_array($perm->role, ['owner', 'editor'], true), 403);

        $normalized = $this->normalizeAndValidateQuestions($questions);
        $this->assertNoCircularConditions($normalized);

        if (! in_array($targetStatus, self::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => 'Invalid form status.']);
        }

        $settings = $this->validateSchedule($form, $targetStatus, $settings);

        return DB::transaction(function () use ($form, $actor, $normalized, $targetStatus, $settings): stdClass {
            $nextVer = ((int) (DB::table('form_versions')->where('form_id', $form->id)->max('version_number') ?? 0)) + 1;
            $now = now()->toDateTimeString();

            $versionId = (int) DB::table('form_versions')->insertGetId([
                'form_id' => $form->id,
                'version_number' => $nextVer,
                'schema_json' => json_encode(['questions' => $normalized], JSON_THROW_ON_ERROR),
                'published_by_user_id' => $actor->getKey(),
                'published_at' => $now,
                'created_at' => $now,
            ]);

            $updates = [
                'active_version_id' => $versionId,
                'status' => $targetStatus,
                'updated_at' => $now,
            ];
            foreach (['audience', 'duplicate_policy', 'max_responses', 'opens_at', 'closes_at', 'timezone'] as $k) {
                if (array_key_exists($k, $settings)) {
                    $updates[$k] = $settings[$k];
                }
            }
            if (array_key_exists('allowed_roles', $settings)) {
                $updates['allowed_roles_json'] = json_encode($settings['allowed_roles'], JSON_THROW_ON_ERROR);
            }
            if (array_key_exists('invited_emails', $settings)) {
                $updates['invited_emails_json'] = json_encode($settings['invited_emails'], JSON_THROW_ON_ERROR);
            }

            DB::table('forms')->where('id', $form->id)->update($updates);

            if ($form->linked_sheet_id) {
                $this->ensureRawTabHeaders($form->linked_sheet_id, $this->responseColumns($form->id));
            }

            return DB::table('form_versions')->where('id', $versionId)->first();
        });
    }

    public function cloneForm(User $actor, string $sourceFormId, string $newTitle): stdClass
    {
        $src = $this->authorizeForm($actor, $sourceFormId);
        $copy = $this->createForm($actor, $newTitle, [
            'description' => $src->description,
            'audience' => $src->audience,
            'duplicate_policy' => $src->duplicate_policy,
            'max_responses' => $src->max_responses,
            'timezone' => $src->timezone,
        ]);

        if ($src->active_version_id) {
            $ver = DB::table('form_versions')->where('id', $src->active_version_id)->first();
            if ($ver) {
                $decoded = json_decode($ver->schema_json, true, 512, JSON_THROW_ON_ERROR);
                $oldToNewQ = [];
                $clonedQuestions = [];
                foreach ($decoded['questions'] ?? [] as $q) {
                    $newQId = 'q_'.Str::lower(Str::random(10));
                    $oldToNewQ[$q['question_id']] = $newQId;
                    $q['question_id'] = $newQId;
                    $q['options'] = array_map(fn ($opt) => [
                        'option_id' => 'opt_'.Str::lower(Str::random(8)),
                        'label' => $opt['label'],
                    ], $q['options'] ?? []);
                    $clonedQuestions[] = $q;
                }
                foreach ($clonedQuestions as &$q) {
                    if (! empty($q['condition']['question_id']) && isset($oldToNewQ[$q['condition']['question_id']])) {
                        $q['condition']['question_id'] = $oldToNewQ[$q['condition']['question_id']];
                    }
                }
                unset($q);
                $this->publishVersion($actor, $copy->id, $clonedQuestions, 'draft');
            }
        }

        return DB::table('forms')->where('id', $copy->id)->first();
    }

    // Existing forms store local wall times alongside their IANA timezone.
    private function validateSchedule(stdClass $form, string $status, array $settings): array
    {
        $schedule = $settings + [
            'timezone' => $form->timezone,
            'opens_at' => $form->opens_at,
            'closes_at' => $form->closes_at,
        ];
        $schedule['timezone'] ??= 'UTC';
        Validator::make($schedule, [
            'timezone' => ['required', 'timezone'],
            'opens_at' => [$status === 'scheduled' ? 'required' : 'nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s,Y-m-d H:i:s'],
            'closes_at' => ['nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s,Y-m-d H:i:s'],
        ])->validate();

        foreach (['opens_at', 'closes_at'] as $key) {
            if ($schedule[$key] === null) {
                continue;
            }
            $local = str_replace('T', ' ', $schedule[$key]);
            $stamp = CarbonImmutable::parse($local, $schedule['timezone'])->toDateTimeString();
            if (! str_starts_with($stamp, $local)) {
                throw ValidationException::withMessages([$key => 'Choose a valid local time in this timezone.']);
            }
            $schedule[$key] = $stamp;
        }
        if ($schedule['opens_at'] && $schedule['closes_at'] && $schedule['closes_at'] <= $schedule['opens_at']) {
            throw ValidationException::withMessages(['closes_at' => 'Closing time must be after opening time.']);
        }

        return $schedule;
    }

    public function resolveEffectiveStatus(stdClass $form): string
    {
        if (in_array($form->status, ['draft', 'paused', 'closed', 'archived'], true)) {
            return $form->status;
        }
        if ($form->max_responses !== null && (int) $form->response_count >= (int) $form->max_responses) {
            return 'closed';
        }
        if ($form->status === 'scheduled' && (! $form->opens_at || ! $form->timezone)) {
            return 'scheduled';
        }
        $tz = $form->timezone ?: 'UTC';
        if (! in_array($tz, timezone_identifiers_list(\DateTimeZone::ALL_WITH_BC), true)) {
            return 'paused';
        }
        $nowTz = CarbonImmutable::now($tz);

        if ($form->opens_at) {
            $opens = CarbonImmutable::parse($form->opens_at, $tz);
            if ($nowTz->lt($opens)) {
                return 'scheduled';
            }
        }
        if ($form->closes_at) {
            $closes = CarbonImmutable::parse($form->closes_at, $tz);
            if ($nowTz->gte($closes)) {
                return 'closed';
            }
        }

        return 'open';
    }

    public function submitResponse(stdClass $form, array $rawAnswers, string $submissionId, ?User $respondent = null, ?string $ip = null, array $antiSpam = []): array
    {
        if (! empty($antiSpam['website_hp'] ?? '')) {
            throw ValidationException::withMessages(['form' => 'Submission flagged by spam check.']);
        }

        if ($submissionId === '') {
            $submissionId = (string) Str::uuid();
        }

        $this->assertAudienceEligible($form, $respondent, $rawAnswers['_respondent_email'] ?? null);

        // Idempotent retry protection (6.07 & Acceptance 3)
        $existing = DB::table('form_responses')->where('form_id', $form->id)->where('submission_id', $submissionId)->first();
        if ($existing !== null) {
            return ['response' => $existing, 'duplicate_retry' => true];
        }

        $version = DB::table('form_versions')->where('id', $form->active_version_id)->first();
        if ($version === null) {
            abort(422, 'Form has no published version.');
        }

        abort_if($this->resolveEffectiveStatus($form) !== 'open', 409, 'This form is not accepting responses.');
        $schema = json_decode($version->schema_json, true, 512, JSON_THROW_ON_ERROR)['questions'] ?? [];
        $cleanedAnswers = $this->cleanAndValidateAnswers($schema, $rawAnswers);

        $respondentEmail = $respondent?->email ?? (isset($rawAnswers['_respondent_email']) ? strtolower(trim((string) $rawAnswers['_respondent_email'])) : null);

        $responseId = DB::transaction(function () use ($form, $version, $submissionId, $respondent, $respondentEmail, $cleanedAnswers, $ip): string {
            $lockedForm = DB::table('forms')->where('id', $form->id)->lockForUpdate()->firstOrFail();

            abort_if((int) $lockedForm->active_version_id !== (int) $version->id, 409, 'The form changed. Reload it to continue.');
            $effective = $this->resolveEffectiveStatus($lockedForm);
            if ($effective !== 'open') {
                abort(409, "Form is currently {$effective} and not accepting submissions.");
            }

            if ($lockedForm->duplicate_policy === 'one_per_user' && $respondent !== null) {
                $existsUser = DB::table('form_responses')
                    ->where('form_id', $lockedForm->id)
                    ->where('respondent_user_id', $respondent->id)
                    ->whereNull('deleted_at')
                    ->exists();
                if ($existsUser) {
                    abort(409, 'Only one response per user is allowed for this form.');
                }
            }

            if ($lockedForm->duplicate_policy === 'one_per_email' && $respondentEmail) {
                $existsEmail = DB::table('form_responses')
                    ->where('form_id', $lockedForm->id)
                    ->where('respondent_email', $respondentEmail)
                    ->whereNull('deleted_at')
                    ->exists();
                if ($existsEmail) {
                    abort(409, 'Only one response per email address is allowed for this form.');
                }
            }

            if ($lockedForm->max_responses !== null && (int) $lockedForm->response_count >= (int) $lockedForm->max_responses) {
                abort(409, 'Response capacity reached; no additional submissions accepted.');
            }

            $respId = (string) Str::uuid();
            $now = now()->toDateTimeString();

            DB::table('form_responses')->insert([
                'id' => $respId,
                'form_id' => $lockedForm->id,
                'form_version_id' => $version->id,
                'submission_id' => $submissionId,
                'respondent_user_id' => $respondent?->id,
                'respondent_email' => $respondentEmail,
                'answers_json' => json_encode($cleanedAnswers, JSON_THROW_ON_ERROR),
                'sheet_sync_status' => $lockedForm->linked_sheet_id ? 'pending' : 'not_linked',
                'sheet_sync_attempts' => 0,
                'submitted_ip_hash' => $ip ? hash('sha256', $ip.'|'.config('app.key')) : null,
                'submitted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('forms')->where('id', $lockedForm->id)->increment('response_count');

            return $respId;
        });

        // Durable persistence done above; now attempt downstream integrations safely (6.08, INT01, INT02, INT03)
        if ($form->linked_sheet_id) {
            $this->syncResponseToSheet($responseId, $cleanedAnswers);
        }

        if ($form->create_work_task_on_submit && $form->linked_work_project_id) {
            $this->createLinkedWorkTask($form, $responseId, $cleanedAnswers);
        }

        return [
            'response' => DB::table('form_responses')->where('id', $responseId)->first(),
            'duplicate_retry' => false,
        ];
    }

    public function retrySheetSync(string $responseId, ?string $expectedFormId = null): bool
    {
        $query = DB::table('form_responses')->where('id', $responseId);
        if ($expectedFormId !== null) {
            $query->where('form_id', $expectedFormId);
        }
        $resp = $query->firstOrFail();
        $answers = json_decode($resp->answers_json, true, 512, JSON_THROW_ON_ERROR) ?? [];

        return $this->syncResponseToSheet($responseId, $answers);
    }

    public function setCollaborator(User $actor, string $formId, int $userId, string $role, bool $canViewResponses, bool $canExport): void
    {
        $form = $this->authorizeForm($actor, $formId);
        $perm = $this->roleForUser($actor, $formId);
        abort_unless($perm->role === 'owner', 403);

        $target = User::findOrFail($userId);
        $now = now()->toDateTimeString();

        DB::table('form_collaborators')->updateOrInsert(
            ['form_id' => $form->id, 'user_id' => $target->id],
            [
                'role' => $role,
                'can_view_responses' => $canViewResponses,
                'can_export' => $canExport,
                'revoked_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
    }

    public function revokeCollaborator(User $actor, string $formId, int $userId): void
    {
        $form = $this->authorizeForm($actor, $formId);
        $perm = $this->roleForUser($actor, $formId);
        abort_unless($perm->role === 'owner', 403);

        DB::table('form_collaborators')
            ->where('form_id', $form->id)
            ->where('user_id', $userId)
            ->update(['revoked_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString()]);

        // Revoking a form collaborator immediately revokes linked sheet access as well (Acceptance Check 5)
        if ($form->linked_sheet_id) {
            DB::table('sheet_shares')
                ->where('workbook_id', $form->linked_sheet_id)
                ->where('user_id', $userId)
                ->update(['revoked_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString()]);
        }
    }

    public function exportResponsesCsv(User $actor, string $formId): string
    {
        $form = $this->authorizeForm($actor, $formId, true, true);
        $questions = $this->responseColumns($form->id);

        $responses = DB::table('form_responses')
            ->where('form_id', $form->id)
            ->whereNull('deleted_at')
            ->orderBy('submitted_at')
            ->get();

        $handle = fopen('php://temp', 'r+');
        $headers = array_merge(['Submission ID', 'Submitted At', 'Email'], array_map(fn ($q) => SheetFormulaEngine::sanitizeCsvExportValue($q['label']), $questions));
        fputcsv($handle, $headers, escape: '');

        foreach ($responses as $r) {
            $ans = json_decode($r->answers_json, true, 512, JSON_THROW_ON_ERROR);
            $row = [$r->submission_id, $r->submitted_at, $r->respondent_email ?? ''];
            foreach ($questions as $q) {
                $val = $ans[$q['question_id']] ?? '';
                if (is_array($val)) {
                    $val = implode('; ', $val);
                }
                $row[] = SheetFormulaEngine::sanitizeCsvExportValue((string) $val);
            }
            fputcsv($handle, $row, escape: '');
        }

        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        return $csv;
    }

    public function softDeleteResponse(User $actor, string $formId, string $responseId): void
    {
        $this->authorizeForm($actor, $formId, true);
        DB::table('form_responses')->where('form_id', $formId)->where('id', $responseId)->update([
            'deleted_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ]);
    }

    private function normalizeAndValidateQuestions(array $questions): array
    {
        $out = [];
        $ids = [];
        foreach ($questions as $q) {
            $type = $q['type'] ?? 'short_text';
            if (! in_array($type, self::FIELD_TYPES, true)) {
                throw ValidationException::withMessages(['questions' => "Unsupported field type: {$type}."]);
            }
            $qid = trim((string) ($q['question_id'] ?? ''));
            if ($qid === '') {
                $qid = 'q_'.Str::lower(Str::random(10));
            }
            if (! preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/', $qid) || isset($ids[$qid]) || $qid === '_respondent_email') {
                throw ValidationException::withMessages(['questions' => 'Each question must have a unique valid ID.']);
            }
            $ids[$qid] = true;
            $options = [];
            $choices = in_array($type, self::CHOICE_TYPES, true);
            foreach ($choices ? ($q['options'] ?? []) : [] as $opt) {
                $optLabel = is_array($opt) ? ($opt['label'] ?? '') : (string) $opt;
                $optId = is_array($opt) && ! empty($opt['option_id']) ? $opt['option_id'] : 'opt_'.Str::lower(Str::random(8));
                $optLabel = trim($optLabel);
                if ($optLabel === '') {
                    continue;
                }
                if (! is_string($optId) || ! preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/', $optId)
                    || in_array($optId, array_column($options, 'option_id'), true)
                    || in_array($optLabel, array_column($options, 'label'), true)) {
                    throw ValidationException::withMessages(['questions' => 'Each choice must have a unique label and valid ID.']);
                }
                $options[] = ['option_id' => $optId, 'label' => $optLabel];
            }
            if ($choices && ! $options) {
                throw ValidationException::withMessages(['questions' => 'Add at least one option for each choice question.']);
            }
            $out[] = [
                'question_id' => $qid,
                'type' => $type,
                'label' => Str::limit(trim((string) ($q['label'] ?? 'Question')), 200, ''),
                'required' => (bool) ($q['required'] ?? false),
                'options' => $options,
                'condition' => $q['condition'] ?? null,
            ];
        }

        return $out;
    }

    private function assertNoCircularConditions(array $questions): void
    {
        $deps = [];
        foreach ($questions as $q) {
            $cond = $q['condition'] ?? null;
            if (is_array($cond) && ! empty($cond['question_id'])) {
                $deps[$q['question_id']] = $cond['question_id'];
            }
        }

        foreach (array_keys($deps) as $start) {
            $visited = [$start => true];
            $curr = $deps[$start] ?? null;
            while ($curr !== null) {
                if (isset($visited[$curr])) {
                    throw ValidationException::withMessages(['questions' => "Circular conditional logic detected involving {$start}."]);
                }
                $visited[$curr] = true;
                $curr = $deps[$curr] ?? null;
            }
        }
    }

    private function assertAudienceEligible(stdClass $form, ?User $respondent, ?string $emailInput): void
    {
        if ($form->audience === 'signed_in' && $respondent === null) {
            abort(403, 'Sign-in is required to submit this form.');
        }
        if ($form->audience === 'role') {
            abort_if($respondent === null, 403, 'Role-restricted form requires sign-in.');
            $allowed = json_decode($form->allowed_roles_json ?: '[]', true) ?: [];
            abort_unless(in_array($respondent->staffRole(), $allowed, true), 403, 'Your role is not permitted to submit this form.');
        }
        if ($form->audience === 'invited') {
            $invited = array_map('strtolower', json_decode($form->invited_emails_json ?: '[]', true) ?: []);
            $email = strtolower((string) ($respondent?->email ?? $emailInput ?? ''));
            abort_unless($email !== '' && in_array($email, $invited, true), 403, 'This form is restricted to invited respondents.');
        }
    }

    private function cleanAndValidateAnswers(array $schema, array $rawAnswers): array
    {
        // Build index of question responses; multi-pass clear hidden conditional fields (6.03)
        $cleaned = [];
        foreach ($schema as $q) {
            $qid = $q['question_id'];
            if (array_key_exists($qid, $rawAnswers)) {
                $cleaned[$qid] = $rawAnswers[$qid];
            }
        }

        foreach ($schema as $q) {
            $qid = $q['question_id'];
            $visible = $this->isQuestionVisible($q, $cleaned);
            if (! $visible) {
                // Hidden conditional values MUST be cleared so stale hidden answers never persist (6.03)
                unset($cleaned[$qid]);
                continue;
            }
            $val = $cleaned[$qid] ?? null;
            $allowed = array_column($q['options'] ?? [], 'label');
            $rules = match ($q['type']) {
                'short_text', 'long_text' => ['string'],
                'email' => ['string', 'email'],
                'number' => ['numeric'],
                'date' => ['string', 'date_format:Y-m-d'],
                'dropdown', 'single_choice' => ['string', Rule::in($allowed)],
                'multi_choice' => ['array', 'list'],
                'rating' => ['integer', 'between:1,5'],
                'yes_no' => ['string', Rule::in(['Yes', 'No'])],
                default => throw ValidationException::withMessages(['form' => 'This form requires an update before it can accept responses.']),
            };
            $validation = [$qid => [$q['required'] ? 'required' : 'nullable', ...$rules]];
            if ($q['type'] === 'multi_choice') {
                $validation[$qid.'.*'] = ['string', 'distinct:strict', Rule::in($allowed)];
            }
            Validator::make([$qid => $val], $validation, [], [$qid => $q['label']])->validate();
        }

        return $cleaned;
    }

    private function isQuestionVisible(array $question, array $answers): bool
    {
        $cond = $question['condition'] ?? null;
        if (! is_array($cond) || empty($cond['question_id'])) {
            return true;
        }
        $parentVal = $answers[$cond['question_id']] ?? null;
        $targetVal = $cond['value'] ?? null;

        return is_array($parentVal) ? in_array($targetVal, $parentVal, true) : (string) $parentVal === (string) $targetVal;
    }

    // Keep the first column position for each ID, including questions retired in later versions.
    private function responseColumns(string $formId): array
    {
        $columns = [];
        foreach (DB::table('form_versions')->where('form_id', $formId)->orderBy('version_number')->cursor() as $version) {
            foreach (json_decode($version->schema_json, true, 512, JSON_THROW_ON_ERROR)['questions'] as $question) {
                $columns[$question['question_id']] = $question;
            }
        }

        return array_values($columns);
    }

    private function ensureRawTabHeaders(string $workbookId, array $questions): void
    {
        $tab = DB::table('sheet_tabs')->where('workbook_id', $workbookId)->where('tab_type', 'raw_responses')->first();
        $now = now()->toDateTimeString();
        $tabId = $tab->id ?? DB::table('sheet_tabs')->insertGetId([
            'workbook_id' => $workbookId, 'title' => 'Raw responses', 'sort_order' => 0,
            'tab_type' => 'raw_responses', 'is_protected' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $headers = ['Submission ID', 'Submitted At', ...array_column($questions, 'label')];
        foreach ($headers as $idx => $label) {
            DB::table('sheet_cells')->updateOrInsert([
                'tab_id' => $tabId, 'row_index' => 1, 'col_index' => $idx + 1,
            ], [
                'raw_value' => $label, 'value_type' => 'text', 'computed_value' => $label,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    private function syncResponseToSheet(string $responseId, array $cleanedAnswers): bool
    {
        $resp = DB::table('form_responses')->where('id', $responseId)->first();
        $form = $resp ? DB::table('forms')->where('id', $resp->form_id)->first() : null;
        if (! $resp || ! $form || ! $form->linked_sheet_id) {
            return false;
        }

        try {
            $wb = DB::table('sheet_workbooks')->where('id', $form->linked_sheet_id)->whereNull('deleted_at')->first();
            if ($wb === null) {
                throw new \RuntimeException('Linked sheet workbook no longer exists.');
            }

            $orderedValues = [$resp->submission_id, $resp->submitted_at];
            $qIds = ['submission_id', 'submitted_at'];
            foreach ($this->responseColumns($form->id) as $q) {
                $val = $cleanedAnswers[$q['question_id']] ?? '';
                $orderedValues[] = is_array($val) ? implode('; ', $val) : (string) $val;
                $qIds[] = $q['question_id'];
            }

            $rowIndex = $this->sheets->appendRawFormResponse($form->linked_sheet_id, $orderedValues, $resp->id, $qIds);
            DB::table('form_responses')->where('id', $resp->id)->update([
                'sheet_sync_status' => 'synced',
                'sheet_sync_attempts' => ((int) $resp->sheet_sync_attempts) + 1,
                'sheet_sync_error' => null,
                'sheet_row_index' => $rowIndex,
                'updated_at' => now()->toDateTimeString(),
            ]);

            return true;
        } catch (Throwable $e) {
            DB::table('form_responses')->where('id', $resp->id)->update([
                'sheet_sync_status' => 'failed',
                'sheet_sync_attempts' => ((int) $resp->sheet_sync_attempts) + 1,
                'sheet_sync_error' => Str::limit($e->getMessage(), 500, ''),
                'updated_at' => now()->toDateTimeString(),
            ]);

            return false;
        }
    }

    private function createLinkedWorkTask(stdClass $form, string $responseId, array $cleanedAnswers): void
    {
        $exists = DB::table('work_tasks')
            ->where('project_id', $form->linked_work_project_id)
            ->where('submission_id', $responseId)
            ->exists();
        if ($exists) {
            return;
        }

        $now = now()->toDateTimeString();
        $firstSnippet = '';
        foreach ($cleanedAnswers as $val) {
            if (is_string($val) && trim($val) !== '') {
                $firstSnippet = Str::limit(trim($val), 80, '');
                break;
            }
        }
        $title = Str::limit("Form '{$form->title}' intake: ".($firstSnippet !== '' ? $firstSnippet : substr($responseId, 0, 8)), 160, '');

        DB::table('work_tasks')->insert([
            'id' => (string) Str::uuid(),
            'project_id' => (string) $form->linked_work_project_id,
            'created_by' => $form->owner_user_id,
            'title' => $title,
            'status' => 'todo',
            'deadline_kind' => 'none',
            'submission_id' => $responseId,
            'request_hash' => hash('sha256', $responseId.'|'.$title),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
