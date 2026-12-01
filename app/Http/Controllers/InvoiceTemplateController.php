<?php

namespace App\Http\Controllers;

use App\Enums\Portal;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use App\Services\PortalSession;
use App\Support\InvoiceTemplates;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JsonException;
use Symfony\Component\HttpFoundation\Response;

class InvoiceTemplateController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'strict-origin'];

    public function __construct(private readonly PortalSession $sessions) {}

    public function index(Request $request): Response
    {
        return $this->inAdminPortal($request, function (): Response {
            $workspaceId = Workspace::defaultId();
            $templates = array_map(fn (string $layout): array => InvoiceTemplates::template($workspaceId, $layout, includeHistory: true), array_keys(InvoiceTemplates::LAYOUTS));

            return $this->view('index', ['templates' => $templates]);
        });
    }

    public function edit(Request $request, string $layout): Response
    {
        return $this->inAdminPortal($request, function (User $actor) use ($request, $layout): Response {
            $workspaceId = Workspace::defaultId();
            $template = InvoiceTemplates::template($workspaceId, $layout);
            $preview = $request->query('preview');
            $draft = is_string($preview) ? $this->candidate($request, $actor, $workspaceId, $layout, $preview) : null;

            return $this->view('edit', [
                'template' => $template,
                'baseRevision' => $template['revision'],
                'settings' => $draft['settings'] ?? $template['settings'],
            ]);
        });
    }

    public function storePreview(Request $request, string $layout): Response
    {
        return $this->inAdminPortal($request, function (User $actor) use ($request, $layout): Response {
            $this->ensureLayout($layout);
            $data = $this->validatePreview($request, $layout);
            $workspaceId = Workspace::defaultId();
            $base = (int) $data['base_revision'];
            if ($base !== InvoiceTemplates::version($workspaceId, $layout)) {
                throw ValidationException::withMessages([
                    'base_revision' => 'The template changed while you were editing. Review your settings against the current revision and preview again.',
                ])->redirectTo(route('admin.invoice-templates.edit', ['layout' => $layout]));
            }

            $preview = (string) Str::uuid();
            $settings = $data['settings'];
            $settings['terms'] ??= '';
            $settings['optional_fields'] ??= [];
            $request->session()->put($this->draftKey($layout), [
                'id' => $preview,
                'workspace_id' => $workspaceId,
                'actor_id' => $actor->getKey(),
                'auth_epoch' => (string) $actor->auth_epoch,
                'base_revision' => $base,
                'layout_version' => InvoiceTemplates::LAYOUT_VERSION,
                'settings' => $settings,
                'expires_at' => now()->addMinutes(20)->timestamp,
                'viewed' => false,
            ]);

            return redirect()->route('admin.invoice-templates.preview.show', ['layout' => $layout, 'preview' => $preview], 303)
                ->withHeaders(self::HEADERS);
        });
    }

    public function showPreview(Request $request, string $layout, string $preview): Response
    {
        return $this->inAdminPortal($request, function (User $actor) use ($request, $layout, $preview): Response {
            $this->ensureLayout($layout);
            $workspaceId = Workspace::defaultId();
            $published = $this->publishedPreview($actor, $workspaceId, $layout, $preview);
            if ($published !== null) {
                return $this->revisionRedirect($layout, $published);
            }

            $draft = $this->candidate($request, $actor, $workspaceId, $layout, $preview);
            abort_if($draft === null, 404, '', self::HEADERS);

            $response = $this->previewView($workspaceId, $layout, $draft);
            if ($request->isMethod('GET')) {
                $draft['viewed'] = true;
                $request->session()->put($this->draftKey($layout), $draft);
            }

            return $response;
        });
    }

    public function publish(Request $request, string $layout, string $preview): Response
    {
        return $this->inAdminPortal($request, function (User $actor) use ($request, $layout, $preview): Response {
            $this->ensureLayout($layout);
            if ($this->body($request) !== []) {
                throw ValidationException::withMessages(['settings' => 'Publish the saved preview without sending new settings.'])
                    ->redirectTo(route('admin.invoice-templates.preview.show', ['layout' => $layout, 'preview' => $preview]));
            }

            [$workspaceId, $revision, $conflict] = DB::transaction(function () use ($request, $actor, $layout, $preview): array {
                $workspaceId = (int) Workspace::query()->where('slug', Workspace::DEFAULT_SLUG)->lockForUpdate()->firstOrFail(['id'])->getKey();
                $current = User::query()->lockForUpdate()->find($actor->getKey());
                abort_unless($current?->isActive() && $current->auth_epoch === $actor->auth_epoch
                    && Gate::forUser($current)->allows('manage-invoice-templates'), 403, '', self::HEADERS);

                $published = $this->publishedPreview($current, $workspaceId, $layout, $preview);
                if ($published !== null) {
                    return [$workspaceId, $published, null];
                }

                $draft = $this->candidate($request, $current, $workspaceId, $layout, $preview);
                abort_if($draft === null, 404, '', self::HEADERS);
                abort_unless($draft['viewed'] === true, 409, 'Open the sample preview before publishing.', self::HEADERS);

                $latest = InvoiceTemplates::version($workspaceId, $layout);
                if ($latest !== $draft['base_revision']) {
                    return [$workspaceId, null, $draft];
                }

                $revision = $latest + 1;
                DB::table('invoice_template_revisions')->insert([
                    'workspace_id' => $workspaceId,
                    'layout' => $layout,
                    'revision' => $revision,
                    'layout_version' => $draft['layout_version'],
                    'settings' => json_encode($draft['settings'], JSON_THROW_ON_ERROR),
                    'preview_id' => $preview,
                    'created_by' => $current->getKey(),
                    'created_at' => now(),
                ]);
                ActivityLogger::log('invoice_template.published', 'Invoice template revision published', [
                    'workspace_id' => $workspaceId,
                    'layout' => $layout,
                    'revision' => $revision,
                ], $current);

                return [$workspaceId, $revision, null];
            }, attempts: 3);

            if ($conflict !== null) {
                return $this->previewView($workspaceId, $layout, $conflict, 409);
            }

            $key = $this->draftKey($layout);
            if ($request->session()->get($key.'.id') === $preview) {
                $request->session()->forget($key);
            }

            return $this->revisionRedirect($layout, $revision);
        });
    }

    public function showRevision(Request $request, string $layout, string $revision): Response
    {
        return $this->inAdminPortal($request, function () use ($layout, $revision): Response {
            $this->ensureLayout($layout);
            $number = filter_var($revision, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);
            abort_if($number === false, 404, '', self::HEADERS);

            $record = InvoiceTemplates::revisions(Workspace::defaultId(), $layout)->where('revision', $number)->first();
            abort_if($record === null, 404, '', self::HEADERS);
            $settings = InvoiceTemplates::settings($record);

            return $this->view('revision', [
                'template' => [
                    'layout' => $layout,
                    'name' => InvoiceTemplates::LAYOUTS[$layout]['name'],
                    'revision' => $number,
                    'settings' => $settings,
                ],
                'revision' => InvoiceTemplates::metadata($record),
                'settings' => $settings,
                'sample' => InvoiceTemplates::sample(),
            ]);
        });
    }

    private function inAdminPortal(Request $request, Closure $action): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $this->sessions->portal($request) === Portal::Admin, 403, '', self::HEADERS);

        try {
            return $action($actor);
        } catch (QueryException|JsonException $error) {
            Log::warning('Invoice template workspace unavailable.', ['failure_type' => $error::class]);

            return $this->view('unavailable', [], 503);
        }
    }

    private function candidate(Request $request, User $actor, int $workspaceId, string $layout, string $preview): ?array
    {
        $draft = $request->session()->get($this->draftKey($layout));
        if (! is_array($draft) || ($draft['id'] ?? null) !== $preview || ($draft['actor_id'] ?? null) !== $actor->getKey()
            || ($draft['workspace_id'] ?? null) !== $workspaceId || ($draft['auth_epoch'] ?? null) !== (string) $actor->auth_epoch
            || ($draft['layout_version'] ?? null) !== InvoiceTemplates::LAYOUT_VERSION
            || ($draft['expires_at'] ?? 0) <= now()->timestamp) {
            return null;
        }

        return $draft;
    }

    private function publishedPreview(User $actor, int $workspaceId, string $layout, string $preview): ?int
    {
        $revision = InvoiceTemplates::revisions($workspaceId, $layout)->where('preview_id', $preview)
            ->where('created_by', $actor->getKey())->value('revision');

        return $revision === null ? null : (int) $revision;
    }

    private function previewView(int $workspaceId, string $layout, array $draft, int $status = 200): Response
    {
        $template = InvoiceTemplates::template($workspaceId, $layout);

        return $this->view('preview', [
            'template' => $template,
            'settings' => $draft['settings'],
            'preview' => $draft['id'],
            'baseRevision' => $draft['base_revision'],
            'sample' => InvoiceTemplates::sample(),
            'publicationConflict' => $template['revision'] !== $draft['base_revision'],
        ], $status);
    }

    private function revisionRedirect(string $layout, int $revision): RedirectResponse
    {
        return redirect()->route('admin.invoice-templates.revisions.show', ['layout' => $layout, 'revision' => $revision], 303)
            ->withHeaders(self::HEADERS);
    }

    private function view(string $page, array $data, int $status = 200): Response
    {
        return response()->view('invoice-templates.'.$page, ['portal' => Portal::Admin] + $data, $status)
            ->withHeaders(self::HEADERS);
    }

    private function ensureLayout(string $layout): void
    {
        abort_unless(array_key_exists($layout, InvoiceTemplates::LAYOUTS), 404, '', self::HEADERS);
    }

    private function draftKey(string $layout): string
    {
        return 'invoice_template_previews.'.$layout;
    }

    private function body(Request $request): array
    {
        $body = $request->isJson() ? $request->json()->all() : $request->post();
        unset($body['_token']);

        return $body;
    }

    private function validatePreview(Request $request, string $layout): array
    {
        $body = $this->body($request);
        $validator = Validator::make($body, [
            'base_revision' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'settings' => ['required', 'array:labels,spacing,terms,optional_fields'],
            'settings.labels' => ['required', 'array:title,lines,terms'],
            'settings.labels.title' => ['required', 'string', 'max:60'],
            'settings.labels.lines' => ['required', 'string', 'max:60'],
            'settings.labels.terms' => ['required', 'string', 'max:60'],
            'settings.spacing' => ['required', 'string', Rule::in(InvoiceTemplates::SPACING)],
            'settings.terms' => ['present', 'nullable', 'string', 'max:1500'],
            'settings.optional_fields' => ['sometimes', 'array', 'list', 'max:3'],
            'settings.optional_fields.*' => ['required', 'string', 'distinct:strict', Rule::in(InvoiceTemplates::OPTIONAL_FIELDS)],
        ]);
        if (array_diff_key($body, ['base_revision' => true, 'settings' => true]) !== []) {
            $validator->after(fn ($result) => $result->errors()->add('settings', 'Submit only the template settings.'));
        }

        try {
            return $validator->validate();
        } catch (ValidationException $error) {
            throw $error->redirectTo(route('admin.invoice-templates.edit', ['layout' => $layout]));
        }
    }
}
