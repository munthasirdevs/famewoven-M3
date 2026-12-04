<?php

namespace App\Services;

use App\Models\User;
use App\Models\Workspace;
use App\Support\DocumentPdfGenerator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class DocumentService
{
    public const ROLES = ['owner', 'editor', 'commenter', 'viewer'];

    public const REVIEW_STATUSES = ['draft', 'in_review', 'approved', 'archived'];

    public const MAX_WORDS = 50000;

    public function listAccessible(User $actor, ?string $search = null, ?string $folderId = null): Paginator
    {
        $wsId = Workspace::defaultId();

        $query = DB::table('documents as d')
            ->leftJoin('document_shares as s', fn ($j) => $j->on('s.document_id', '=', 'd.id')->where('s.user_id', $actor->id)->whereNull('s.revoked_at'))
            ->where('d.workspace_id', $wsId)
            ->whereNull('d.deleted_at')
            ->where(function ($q) use ($actor): void {
                $q->where('d.owner_user_id', $actor->id)->orWhereNotNull('s.id');
            })
            ->select(['d.id', 'd.title', 'd.review_status', 'd.revision', 'd.word_count']);

        if ($folderId) {
            $query->where('d.folder_id', $folderId);
        }

        if ($search !== null && trim($search) !== '') {
            $like = '%'.trim($search).'%';
            $query->where(function ($q) use ($like): void {
                $q->where('d.title', 'like', $like)->orWhere('d.content_text', 'like', $like);
            });
        }

        return $query->orderByDesc('d.updated_at')->orderByDesc('d.id')->simplePaginate(25);
    }

    public function roleForUser(User $actor, string $documentId): ?stdClass
    {
        $doc = DB::table('documents')->where('workspace_id', Workspace::defaultId())->where('id', $documentId)
            ->whereNull('deleted_at')->first(['id', 'owner_user_id']);

        return $doc === null ? null : $this->roleForDocument($actor, $doc);
    }

    private function roleForDocument(User $actor, stdClass $doc): ?stdClass
    {
        if ((int) $doc->owner_user_id === (int) $actor->getKey()) {
            return (object) ['role' => 'owner', 'can_export' => true];
        }

        $now = now()->toDateTimeString();
        $share = DB::table('document_shares')
            ->where('document_id', $doc->id)
            ->where('user_id', $actor->getKey())
            ->whereNull('revoked_at')
            ->where(function ($q) use ($now): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->first();

        return $share ? (object) ['role' => $share->role, 'can_export' => (bool) $share->can_export] : null;
    }

    public function authorizeDocument(User $actor, string $documentId, array $allowedRoles = self::ROLES): stdClass
    {
        $doc = DB::table('documents')->where('workspace_id', Workspace::defaultId())->where('id', $documentId)->whereNull('deleted_at')->first();
        abort_if($doc === null, 404);

        $perm = $this->roleForDocument($actor, $doc);
        abort_unless($perm !== null && in_array($perm->role, $allowedRoles, true), 403, 'You do not have access to this document.');

        return $doc;
    }

    public function createFolder(User $actor, string $name, ?string $parentId = null): stdClass
    {
        $clean = trim($name);
        if ($clean === '') {
            throw ValidationException::withMessages(['name' => 'Folder name is required.']);
        }
        $id = (string) Str::uuid();
        $now = now()->toDateTimeString();
        DB::table('doc_folders')->insert([
            'id' => $id,
            'workspace_id' => Workspace::defaultId(),
            'parent_id' => $parentId,
            'name' => Str::limit($clean, 160, ''),
            'created_by_user_id' => $actor->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::table('doc_folders')->where('id', $id)->first();
    }

    public function createDocument(User $actor, string $title, string $htmlContent = '', ?string $folderId = null, ?int $linkedProjectId = null): stdClass
    {
        $cleanTitle = trim($title);
        if ($cleanTitle === '') {
            throw ValidationException::withMessages(['title' => 'Document title is required.']);
        }

        $sanitized = $this->sanitizeRichHtml($htmlContent);
        $plain = $this->htmlToPlainText($sanitized);
        $words = $this->countWords($plain);
        if ($words > self::MAX_WORDS) {
            abort(422, 'Document exceeds maximum limit of '.self::MAX_WORDS.' words.');
        }

        $id = (string) Str::uuid();
        $slug = Str::slug(Str::limit($cleanTitle, 80, '')).'-'.Str::lower(Str::random(6));
        $now = now()->toDateTimeString();

        return DB::transaction(function () use ($id, $slug, $actor, $cleanTitle, $sanitized, $plain, $words, $folderId, $linkedProjectId, $now): stdClass {
            DB::table('documents')->insert([
                'id' => $id,
                'workspace_id' => Workspace::defaultId(),
                'folder_id' => $folderId,
                'linked_project_id' => $linkedProjectId,
                'owner_user_id' => $actor->getKey(),
                'title' => Str::limit($cleanTitle, 200, ''),
                'slug' => $slug,
                'content_html' => $sanitized,
                'content_text' => $plain,
                'word_count' => $words,
                'review_status' => 'draft',
                'revision' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('document_shares')->insert([
                'document_id' => $id,
                'user_id' => $actor->getKey(),
                'role' => 'owner',
                'can_export' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('document_versions')->insert([
                'document_id' => $id,
                'revision' => 1,
                'summary' => 'Initial draft created',
                'content_html' => $sanitized,
                'content_text' => $plain,
                'actor_user_id' => $actor->getKey(),
                'created_at' => $now,
            ]);

            ActivityLogger::log('document.created', "Created document {$cleanTitle}.", ['document_id' => $id], $actor);

            return DB::table('documents')->where('id', $id)->first();
        });
    }

    public function duplicateDocument(User $actor, string $sourceId, string $newTitle): stdClass
    {
        $src = $this->authorizeDocument($actor, $sourceId, ['owner', 'editor', 'viewer']);

        // Duplicated doc gets fresh UUID, draft review status, and ZERO inherited shares (8.01)
        return $this->createDocument($actor, $newTitle, (string) ($src->content_html ?? ''), $src->folder_id, $src->linked_project_id);
    }

    public function acquireLease(User $actor, string $documentId, int $minutes = 15): stdClass
    {
        $this->authorizeDocument($actor, $documentId, ['owner', 'editor']);

        return DB::transaction(function () use ($actor, $documentId, $minutes): stdClass {
            $doc = DB::table('documents')->where('id', $documentId)->lockForUpdate()->firstOrFail();
            if ($doc->active_editor_user_id !== null
                && (int) $doc->active_editor_user_id !== (int) $actor->getKey()
                && $doc->lease_expires_at !== null
                && $doc->lease_expires_at > now()->toDateTimeString()) {
                abort(409, 'Another editor holds the active editing lease on this document.');
            }

            DB::table('documents')->where('id', $documentId)->update([
                'active_editor_user_id' => $actor->getKey(),
                'lease_expires_at' => now()->addMinutes($minutes)->toDateTimeString(),
                'updated_at' => now()->toDateTimeString(),
            ]);

            return DB::table('documents')->where('id', $documentId)->first();
        });
    }

    public function saveContent(User $actor, string $documentId, int $expectedRevision, string $htmlContent, ?string $title = null, string $summary = 'Edited document'): stdClass
    {
        $this->authorizeDocument($actor, $documentId, ['owner', 'editor']);

        $sanitized = $this->sanitizeRichHtml($htmlContent);
        $plain = $this->htmlToPlainText($sanitized);
        $words = $this->countWords($plain);
        if ($words > self::MAX_WORDS) {
            abort(422, 'Document exceeds maximum limit of '.self::MAX_WORDS.' words; existing revision preserved.');
        }

        return DB::transaction(function () use ($actor, $documentId, $expectedRevision, $sanitized, $plain, $words, $title, $summary): stdClass {
            $doc = DB::table('documents')->where('id', $documentId)->lockForUpdate()->firstOrFail();
            if ($doc->archived_at !== null) {
                abort(409, 'Archived documents are read-only; restore before editing.');
            }
            if ((int) $doc->revision !== $expectedRevision) {
                abort(409, 'Document revision conflict detected: another edit landed. Review diff before saving.');
            }
            if ($doc->active_editor_user_id !== null
                && (int) $doc->active_editor_user_id !== (int) $actor->getKey()
                && $doc->lease_expires_at !== null
                && $doc->lease_expires_at > now()->toDateTimeString()) {
                abort(409, 'Editing lease is held by another collaborator.');
            }

            $nextRevision = (int) $doc->revision + 1;
            $now = now()->toDateTimeString();

            // Modifying an approved document invalidates prior approval (8.08 & AC7)
            $reviewStatus = $doc->review_status === 'approved' ? 'draft' : $doc->review_status;
            $approvedBy = $doc->review_status === 'approved' ? null : $doc->approved_by_user_id;
            $approvedAt = $doc->review_status === 'approved' ? null : $doc->approved_at;
            $approvedRev = $doc->review_status === 'approved' ? null : $doc->approved_revision;

            DB::table('documents')->where('id', $doc->id)->update([
                'title' => $title !== null && trim($title) !== '' ? Str::limit(trim($title), 200, '') : $doc->title,
                'content_html' => $sanitized,
                'content_text' => $plain,
                'word_count' => $words,
                'review_status' => $reviewStatus,
                'approved_by_user_id' => $approvedBy,
                'approved_at' => $approvedAt,
                'approved_revision' => $approvedRev,
                'active_editor_user_id' => $actor->getKey(),
                'lease_expires_at' => now()->addMinutes(15)->toDateTimeString(),
                'revision' => $nextRevision,
                'updated_at' => $now,
            ]);

            // Mark anchored comments detached if their anchor quote disappears cleanly (8.06 & AC2)
            $openAnchored = DB::table('document_comments')
                ->where('document_id', $doc->id)
                ->whereNotNull('anchor_quote')
                ->where('anchor_quote', '!=', '')
                ->where('detached', false)
                ->get();
            foreach ($openAnchored as $comment) {
                if (! str_contains($plain, (string) $comment->anchor_quote)) {
                    DB::table('document_comments')->where('id', $comment->id)->update([
                        'detached' => true,
                        'updated_at' => $now,
                    ]);
                }
            }

            DB::table('document_versions')->insert([
                'document_id' => $doc->id,
                'revision' => $nextRevision,
                'summary' => Str::limit($summary, 255, ''),
                'content_html' => $sanitized,
                'content_text' => $plain,
                'actor_user_id' => $actor->getKey(),
                'created_at' => $now,
            ]);

            return DB::table('documents')->where('id', $doc->id)->first();
        });
    }

    public function setReviewStatus(User $actor, string $documentId, string $status): void
    {
        $doc = $this->authorizeDocument($actor, $documentId, ['owner', 'editor']);
        if (! in_array($status, self::REVIEW_STATUSES, true)) {
            throw ValidationException::withMessages(['review_status' => 'Invalid review status.']);
        }
        $now = now()->toDateTimeString();
        $updates = [
            'review_status' => $status,
            'archived_at' => $status === 'archived' ? $now : null,
            'updated_at' => $now,
        ];
        if ($status === 'approved') {
            $updates['approved_by_user_id'] = $actor->getKey();
            $updates['approved_at'] = $now;
            $updates['approved_revision'] = $doc->revision;
        }
        DB::table('documents')->where('id', $doc->id)->update($updates);
        ActivityLogger::log('document.review_status', "Set document {$doc->title} status to {$status}.", ['document_id' => $doc->id], $actor);
    }

    public function addComment(User $actor, string $documentId, string $body, ?string $anchorQuote = null, ?string $parentId = null): string
    {
        $doc = $this->authorizeDocument($actor, $documentId, ['owner', 'editor', 'commenter']);
        $cleanBody = trim($body);
        if ($cleanBody === '') {
            throw ValidationException::withMessages(['body' => 'Comment text is required.']);
        }

        $detached = false;
        if ($anchorQuote !== null && trim($anchorQuote) !== '') {
            $detached = ! str_contains((string) ($doc->content_text ?? ''), trim($anchorQuote));
        }

        $cleanParentId = $parentId !== null && trim($parentId) !== '' ? trim($parentId) : null;
        if ($cleanParentId !== null) {
            $parentExists = DB::table('document_comments')
                ->where('document_id', $doc->id)
                ->where('id', $cleanParentId)
                ->exists();
            abort_unless($parentExists, 404, 'Parent comment not found on this document.');
        }

        $id = (string) Str::uuid();
        $now = now()->toDateTimeString();
        DB::table('document_comments')->insert([
            'id' => $id,
            'document_id' => $doc->id,
            'parent_id' => $cleanParentId,
            'author_user_id' => $actor->getKey(),
            'anchor_quote' => $anchorQuote ? Str::limit(trim($anchorQuote), 300, '') : null,
            'body' => Str::limit($cleanBody, 2000, ''),
            'status' => 'open',
            'detached' => $detached,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }

    public function resolveComment(User $actor, string $documentId, string $commentId): void
    {
        $this->authorizeDocument($actor, $documentId, ['owner', 'editor', 'commenter']);
        DB::table('document_comments')
            ->where('document_id', $documentId)
            ->where('id', $commentId)
            ->update([
                'status' => 'resolved',
                'resolved_by_user_id' => $actor->getKey(),
                'resolved_at' => now()->toDateTimeString(),
                'updated_at' => now()->toDateTimeString(),
            ]);
    }

    public function restoreVersion(User $actor, string $documentId, int $versionId): stdClass
    {
        $doc = $this->authorizeDocument($actor, $documentId, ['owner', 'editor']);
        $version = DB::table('document_versions')->where('document_id', $documentId)->where('id', $versionId)->firstOrFail();

        return $this->saveContent($actor, $documentId, (int) $doc->revision, $version->content_html, null, "Restored content from v{$version->revision}");
    }

    public function shareWithUser(User $actor, string $documentId, int $targetUserId, string $role, bool $canExport = false, ?string $expiresAt = null): void
    {
        $this->authorizeDocument($actor, $documentId, ['owner']);
        if (! in_array($role, ['editor', 'commenter', 'viewer'], true)) {
            throw ValidationException::withMessages(['role' => 'Invalid share role.']);
        }
        $target = User::findOrFail($targetUserId);
        $now = now()->toDateTimeString();

        DB::table('document_shares')->updateOrInsert(
            ['document_id' => $documentId, 'user_id' => $target->id],
            [
                'role' => $role,
                'can_export' => $canExport,
                'expires_at' => $expiresAt,
                'revoked_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
    }

    public function createShareToken(User $actor, string $documentId, string $role = 'viewer', ?int $expiresHours = 72): string
    {
        $this->authorizeDocument($actor, $documentId, ['owner']);
        $token = Str::random(40);
        $now = now()->toDateTimeString();
        DB::table('document_shares')->insert([
            'document_id' => $documentId,
            'user_id' => null,
            'share_token' => $token,
            'role' => in_array($role, ['commenter', 'viewer'], true) ? $role : 'viewer',
            'can_export' => false,
            'expires_at' => $expiresHours ? now()->addHours($expiresHours)->toDateTimeString() : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $token;
    }

    public function revokeShare(User $actor, string $documentId, int $shareId): void
    {
        $this->authorizeDocument($actor, $documentId, ['owner']);
        DB::table('document_shares')->where('document_id', $documentId)->where('id', $shareId)->update([
            'revoked_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ]);
    }

    public function resolveByToken(string $token): stdClass
    {
        $now = now()->toDateTimeString();
        $share = DB::table('document_shares')
            ->where('share_token', $token)
            ->whereNull('revoked_at')
            ->first();

        abort_if($share === null, 404, 'Shared document link not found or revoked.');
        abort_if($share->expires_at !== null && $share->expires_at <= $now, 403, 'This share link has expired.');

        $doc = DB::table('documents')->where('id', $share->document_id)->whereNull('deleted_at')->first();
        abort_if($doc === null, 404);

        return $doc;
    }

    public function handoverDocuments(User $fromOwner, User $toSuccessor, User $actor): int
    {
        $now = now()->toDateTimeString();
        $docs = DB::table('documents')->where('owner_user_id', $fromOwner->id)->whereNull('deleted_at')->get();
        foreach ($docs as $d) {
            DB::table('documents')->where('id', $d->id)->update(['owner_user_id' => $toSuccessor->id, 'updated_at' => $now]);
            DB::table('document_shares')->updateOrInsert(
                ['document_id' => $d->id, 'user_id' => $toSuccessor->id],
                ['role' => 'owner', 'can_export' => true, 'revoked_at' => null, 'created_at' => $now, 'updated_at' => $now]
            );
        }
        ActivityLogger::log('document.handover', "Transferred {$docs->count()} documents from {$fromOwner->email} to {$toSuccessor->email}.", [], $actor);

        return $docs->count();
    }

    public function exportPdf(User $actor, string $documentId): string
    {
        $doc = $this->authorizeDocument($actor, $documentId, self::ROLES);
        $perm = $this->roleForUser($actor, $documentId);
        abort_unless($perm && $perm->can_export, 403, 'Export permission not granted for this document.');

        return DocumentPdfGenerator::render([
            'title' => $doc->title,
            'status' => $doc->review_status,
            'revision' => (int) $doc->revision,
            'body_text' => (string) ($doc->content_text ?? ''),
            'exported_at' => now()->toDateTimeString(),
        ]);
    }

    public function sanitizeRichHtml(string $html): string
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            return '';
        }

        $config = (new HtmlSanitizerConfig)
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->allowElement('a', ['href', 'title'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->allowElement('ol', ['start'])
            ->withMaxInputLength(500000);

        foreach (['p', 'br', 'h1', 'h2', 'h3', 'h4', 'strong', 'b', 'em', 'i', 'u', 'ul', 'li', 'blockquote', 'pre', 'code', 'table', 'thead', 'tbody', 'tr', 'th', 'td'] as $tag) {
            $config = $config->allowElement($tag);
        }

        return trim((new HtmlSanitizer($config))->sanitize($trimmed));
    }

    public function htmlToPlainText(string $html): string
    {
        $withNewlines = preg_replace('/<\/(?:p|h[1-6]|li|tr|blockquote)>/i', "\n", $html) ?? $html;

        return trim(html_entity_decode(strip_tags($withNewlines), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function countWords(string $plain): int
    {
        if (trim($plain) === '') {
            return 0;
        }

        return count(preg_split('/\s+/u', trim($plain), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }
}
