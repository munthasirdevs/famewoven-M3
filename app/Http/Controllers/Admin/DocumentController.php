<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Services\DocumentService;
use App\Support\DocumentPageLimit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DocumentController extends Controller
{
    public function __construct(private readonly DocumentService $docs) {}

    public function index(Request $request): View
    {
        $search = $request->query('q');
        $folderId = $request->query('folder');
        $search = is_string($search) ? $search : null;
        $folderId = is_string($folderId) ? $folderId : null;

        return view('admin.documents.index', [
            'documents' => $this->docs->listAccessible($request->user(), $search, $folderId)->withQueryString(),
            'folders' => DB::table('doc_folders')->where('workspace_id', Workspace::defaultId())->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']),
            'search' => $search,
        ]);
    }

    public function createFolder(Request $request): RedirectResponse
    {
        $validated = $request->validate(['name' => ['required', 'string', 'max:160']]);
        $this->docs->createFolder($request->user(), $validated['name']);

        return back()->with('status', 'Folder created.');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'content_html' => ['nullable', 'string'],
            'folder_id' => ['nullable', 'uuid'],
            'linked_project_id' => ['nullable', 'integer'],
        ]);

        $doc = $this->docs->createDocument(
            $request->user(),
            $validated['title'],
            $validated['content_html'] ?? '<p></p>',
            $validated['folder_id'] ?? null,
            $validated['linked_project_id'] ?? null
        );

        return redirect()->route('admin.documents.show', $doc->id)->with('status', 'Document created.');
    }

    public function show(Request $request, string $document): View
    {
        $doc = $this->docs->authorizeDocument($request->user(), $document);
        $perm = $this->docs->roleForUser($request->user(), $document);
        $comments = DB::table('document_comments as c')
            ->leftJoin('users as u', 'u.id', '=', 'c.author_user_id')
            ->where('c.document_id', $document)
            ->orderBy('c.created_at')
            ->select(['c.*', 'u.name as author_name'])
            ->get();
        $versions = DB::table('document_versions')->where('document_id', $document)
            ->orderByDesc('revision')->limit(25)->get(['id', 'revision', 'summary']);
        $shares = DB::table('document_shares as s')
            ->leftJoin('users as u', 'u.id', '=', 's.user_id')
            ->where('s.document_id', $document)
            ->whereNull('s.revoked_at')
            ->select(['s.*', 'u.name', 'u.email'])
            ->get();

        return view('admin.documents.show', [
            'doc' => $doc,
            'perm' => $perm,
            'comments' => $comments,
            'versions' => $versions,
            'shares' => $shares,
            'staff' => User::where('status', 'active')->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function acquireLease(Request $request, string $document): RedirectResponse
    {
        $this->docs->acquireLease($request->user(), $document);

        return back()->with('status', 'Editing lease acquired for 15 minutes.');
    }

    public function save(Request $request, string $document): RedirectResponse
    {
        $validated = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'title' => ['nullable', 'string', 'max:200'],
            'content_html' => ['required', 'string'],
            'summary' => ['nullable', 'string', 'max:255'],
        ]);

        $this->docs->saveContent(
            $request->user(),
            $document,
            (int) $validated['expected_revision'],
            $validated['content_html'],
            $validated['title'] ?? null,
            $validated['summary'] ?? 'Edited document'
        );

        return back()->with('status', 'Document saved cleanly.');
    }

    public function reviewStatus(Request $request, string $document): RedirectResponse
    {
        $validated = $request->validate(['review_status' => ['required', 'string', 'in:draft,in_review,approved,archived']]);
        $this->docs->setReviewStatus($request->user(), $document, $validated['review_status']);

        return back()->with('status', 'Document review state updated.');
    }

    public function duplicate(Request $request, string $document): RedirectResponse
    {
        $validated = $request->validate(['title' => ['required', 'string', 'max:200']]);
        $copy = $this->docs->duplicateDocument($request->user(), $document, $validated['title']);

        return redirect()->route('admin.documents.show', $copy->id)->with('status', 'Document duplicated with isolated shares.');
    }

    public function comment(Request $request, string $document): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'anchor_quote' => ['nullable', 'string', 'max:300'],
            'parent_id' => ['nullable', 'uuid'],
        ]);

        $this->docs->addComment($request->user(), $document, $validated['body'], $validated['anchor_quote'] ?? null, $validated['parent_id'] ?? null);

        return back()->with('status', 'Comment added.');
    }

    public function resolveComment(Request $request, string $document, string $comment): RedirectResponse
    {
        $this->docs->resolveComment($request->user(), $document, $comment);

        return back()->with('status', 'Comment thread resolved.');
    }

    public function restoreVersion(Request $request, string $document, int $version): RedirectResponse
    {
        $this->docs->restoreVersion($request->user(), $document, $version);

        return back()->with('status', 'Version restored cleanly (existing revocations preserved).');
    }

    public function share(Request $request, string $document): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role' => ['required', 'string', 'in:editor,commenter,viewer'],
            'can_export' => ['nullable', 'boolean'],
            'expires_at' => ['nullable', 'date'],
        ]);

        $this->docs->shareWithUser(
            $request->user(),
            $document,
            (int) $validated['user_id'],
            $validated['role'],
            (bool) ($validated['can_export'] ?? false),
            $validated['expires_at'] ?? null
        );

        return back()->with('status', 'Collaborator access saved.');
    }

    public function revokeShare(Request $request, string $document, int $share): RedirectResponse
    {
        $this->docs->revokeShare($request->user(), $document, $share);

        return back()->with('status', 'Share access revoked.');
    }

    public function exportPdf(Request $request, string $document): Response
    {
        try {
            $pdf = $this->docs->exportPdf($request->user(), $document);
        } catch (DocumentPageLimit $error) {
            return response($error->getMessage().' Split the document into shorter sections and try again.', 422);
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="document-export.pdf"',
        ]);
    }

    public function showShared(string $token): View
    {
        $doc = $this->docs->resolveByToken($token);

        return view('admin.documents.shared', ['doc' => $doc]);
    }
}
