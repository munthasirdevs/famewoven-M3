<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\FormBuilderService;
use App\Services\SheetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class FormController extends Controller
{
    public function __construct(
        private readonly FormBuilderService $forms,
        private readonly SheetService $sheets,
    ) {}

    public function index(Request $request): View
    {
        return view('admin.forms.index', [
            'forms' => $this->forms->listAccessible($request->user()),
            'sheets' => $this->sheets->listAccessible($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'audience' => ['nullable', 'string', 'in:public,signed_in,invited,role'],
            'duplicate_policy' => ['nullable', 'string', 'in:allow,one_per_user,one_per_email'],
            'max_responses' => ['nullable', 'integer', 'min:1'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'create_linked_sheet' => ['nullable', 'boolean'],
            'linked_sheet_id' => ['nullable', 'uuid'],
            'create_work_task_on_submit' => ['nullable', 'boolean'],
            'linked_work_project_id' => ['nullable', 'uuid'],
        ]);

        $form = $this->forms->createForm($request->user(), $validated['title'], [
            'description' => $validated['description'] ?? null,
            'audience' => $validated['audience'] ?? 'public',
            'duplicate_policy' => $validated['duplicate_policy'] ?? 'allow',
            'max_responses' => $validated['max_responses'] ?? null,
            'timezone' => $validated['timezone'] ?? 'UTC',
            'create_linked_sheet' => (bool) ($validated['create_linked_sheet'] ?? true),
            'linked_sheet_id' => $validated['linked_sheet_id'] ?? null,
            'create_work_task_on_submit' => (bool) ($validated['create_work_task_on_submit'] ?? false),
            'linked_work_project_id' => $validated['linked_work_project_id'] ?? null,
        ]);

        return redirect()->route('admin.forms.edit', $form->id)
            ->with('status', 'Form draft created.');
    }

    public function edit(Request $request, string $form): View
    {
        $formRow = $this->forms->authorizeForm($request->user(), $form);
        $perm = $this->forms->roleForUser($request->user(), $form);
        $activeVersion = $formRow->active_version_id
            ? DB::table('form_versions')->where('id', $formRow->active_version_id)->first()
            : null;
        $questions = $activeVersion
            ? (json_decode($activeVersion->schema_json, true, 512, JSON_THROW_ON_ERROR)['questions'] ?? [])
            : [];
        $collaborators = DB::table('form_collaborators as c')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->where('c.form_id', $form)
            ->whereNull('c.revoked_at')
            ->select(['c.*', 'u.name', 'u.email'])
            ->get();

        return view('admin.forms.edit', [
            'form' => $formRow,
            'perm' => $perm,
            'questions' => $questions,
            'collaborators' => $collaborators,
            'staff' => User::where('status', 'active')->orderBy('name')->get(),
            'effectiveStatus' => $this->forms->resolveEffectiveStatus($formRow),
        ]);
    }

    public function publish(Request $request, string $form): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:draft,scheduled,open,paused,closed,archived'],
            'questions' => ['required', 'array', 'min:1'],
            'questions.*.question_id' => ['nullable', 'string', 'max:64'],
            'questions.*.type' => ['required', 'string'],
            'questions.*.label' => ['required', 'string', 'max:200'],
            'questions.*.required' => ['nullable', 'boolean'],
            'questions.*.options' => ['nullable', 'array'],
            'questions.*.condition' => ['nullable', 'array'],
            'audience' => ['nullable', 'string', 'in:public,signed_in,invited,role'],
            'allowed_roles' => ['nullable', 'array'],
            'invited_emails' => ['nullable', 'array'],
            'duplicate_policy' => ['nullable', 'string', 'in:allow,one_per_user,one_per_email'],
            'max_responses' => ['nullable', 'integer', 'min:1'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['nullable', 'date'],
            'timezone' => ['nullable', 'string', 'max:64'],
        ]);

        $settings = array_filter([
            'audience' => $validated['audience'] ?? null,
            'allowed_roles' => $validated['allowed_roles'] ?? null,
            'invited_emails' => $validated['invited_emails'] ?? null,
            'duplicate_policy' => $validated['duplicate_policy'] ?? null,
            'max_responses' => $validated['max_responses'] ?? null,
            'opens_at' => $validated['opens_at'] ?? null,
            'closes_at' => $validated['closes_at'] ?? null,
            'timezone' => $validated['timezone'] ?? null,
        ], fn ($v) => $v !== null);

        $this->forms->publishVersion($request->user(), $form, $validated['questions'], $validated['status'], $settings);

        return back()->with('status', 'Form version saved and published.');
    }

    public function clone(Request $request, string $form): RedirectResponse
    {
        $validated = $request->validate(['title' => ['required', 'string', 'max:160']]);
        $copy = $this->forms->cloneForm($request->user(), $form, $validated['title']);

        return redirect()->route('admin.forms.edit', $copy->id)
            ->with('status', 'Form cloned with isolated question IDs.');
    }

    public function responses(Request $request, string $form): View
    {
        $formRow = $this->forms->authorizeForm($request->user(), $form, true);
        $perm = $this->forms->roleForUser($request->user(), $form);
        $responses = DB::table('form_responses')
            ->where('form_id', $form)
            ->whereNull('deleted_at')
            ->orderByDesc('submitted_at')
            ->paginate(25);

        return view('admin.forms.responses', [
            'form' => $formRow,
            'perm' => $perm,
            'responses' => $responses,
        ]);
    }

    public function exportCsv(Request $request, string $form): Response
    {
        $csv = $this->forms->exportResponsesCsv($request->user(), $form);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="form-responses.csv"',
        ]);
    }

    public function retrySync(Request $request, string $form, string $response): RedirectResponse
    {
        $this->forms->authorizeForm($request->user(), $form, true);
        $ok = $this->forms->retrySheetSync($response, $form);

        return back()->with('status', $ok ? 'Response synced to linked sheet.' : 'Sheet sync still failing; durable copy remains safe.');
    }

    public function share(Request $request, string $form): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role' => ['required', 'string', 'in:editor,responder_viewer'],
            'can_view_responses' => ['nullable', 'boolean'],
            'can_export' => ['nullable', 'boolean'],
        ]);

        $this->forms->setCollaborator(
            $request->user(),
            $form,
            (int) $validated['user_id'],
            $validated['role'],
            (bool) ($validated['can_view_responses'] ?? false),
            (bool) ($validated['can_export'] ?? false)
        );

        return back()->with('status', 'Form collaborator saved.');
    }

    public function revokeShare(Request $request, string $form, int $user): RedirectResponse
    {
        $this->forms->revokeCollaborator($request->user(), $form, $user);

        return back()->with('status', 'Collaborator access revoked on form and linked sheet.');
    }

    public function deleteResponse(Request $request, string $form, string $response): RedirectResponse
    {
        $this->forms->softDeleteResponse($request->user(), $form, $response);

        return back()->with('status', 'Response archived for retention window.');
    }
}
