<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DocumentService;
use App\Support\DocumentPageLimit;
use App\Support\DocumentPdfGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_document_search_paginates_summaries_without_fetching_document_bodies(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $docs = app(DocumentService::class);

        for ($index = 1; $index <= 27; $index++) {
            $document = $docs->createDocument($owner, "Project document {$index}", '<p>Quarterly scope</p>');
            DB::table('documents')->where('id', $document->id)->update(['updated_at' => now()->addSeconds($index)]);
        }
        $docs->createDocument($owner, 'Unrelated document', '<p>Other material</p>');

        $this->actingAsWithMfa($owner)->get(route('admin.documents.index', ['q' => 'Quarterly']))
            ->assertOk()
            ->assertSee('Project document 27')
            ->assertDontSee('Project document 1</h3>', false)
            ->assertViewHas('documents', static fn ($page): bool => $page->count() === 25
                && $page->hasMorePages()
                && ! property_exists($page->items()[0], 'content_html'));

        $this->get(route('admin.documents.index', ['q' => 'Quarterly', 'page' => 2]))
            ->assertOk()
            ->assertSee('Project document 1</h3>', false)
            ->assertDontSee('Unrelated document')
            ->assertViewHas('documents', static fn ($page): bool => $page->count() === 2);
    }

    public function test_document_lifecycle_html_sanitization_pdf_white_page_and_word_cap(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $outsider = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);

        $this->actingAsWithMfa($owner)
            ->post(route('admin.documents.store'), [
                'title' => 'Q4 Architecture Brief',
                'content_html' => '<h2>Overview</h2><p>Exact compliance section for the quarterly review.</p><script>alert(1)</script><img src="https://evil.example/track.png">',
            ])
            ->assertRedirect();

        $doc = DB::table('documents')->first();
        // Sanitizer strips <script> and remote <img> trackers (8.04)
        $this->assertStringNotContainsString('<script>', $doc->content_html);
        $this->assertStringNotContainsString('<img', $doc->content_html);
        $this->assertStringContainsString('Exact compliance section for the quarterly review.', $doc->content_text);

        // Outsider cannot read private document by guessing UUID (8.03)
        $this->actingAsWithMfa($outsider)->get(route('admin.documents.show', $doc->id))->assertForbidden();

        // White-page PDF export has a PDF header and contains no dark UI background hex (8.10, AC5)
        $pdfRes = $this->actingAsWithMfa($owner)->get(route('admin.documents.export-pdf', $doc->id))->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdfRes->getContent());
        $this->assertStringNotContainsString('#080A07', $pdfRes->getContent());
        $this->assertStringContainsString('Inter', $pdfRes->getContent());
        $this->assertStringContainsString('/ToUnicode', $pdfRes->getContent());

        // Oversized document beyond 50,000 words rejected cleanly without altering existing document (8.11, AC6)
        $oversized = '<p>'.str_repeat('word ', DocumentService::MAX_WORDS + 100).'</p>';
        $this->actingAsWithMfa($owner)
            ->post(route('admin.documents.save', $doc->id), [
                'expected_revision' => 1,
                'content_html' => $oversized,
            ])
            ->assertStatus(422);
        $this->assertSame(1, (int) DB::table('documents')->where('id', $doc->id)->value('revision'));

        // Page limit guard in PDF generator rejects > 100 pages cleanly
        $this->expectException(DocumentPageLimit::class);
        DocumentPdfGenerator::render([
            'title' => 'Huge',
            'status' => 'draft',
            'revision' => 1,
            'body_text' => str_repeat("Line of prose content for testing page cap.\n", 5000),
            'exported_at' => '2026-12-01',
        ]);
    }

    public function test_anchored_comments_detach_approval_invalidates_lease_and_version_restore_keeps_revocation(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']);
        $service = app(DocumentService::class);

        $doc = $service->createDocument($owner, 'Contract Spec', '<p>Payment terms are Net 30 days cleanly.</p>');
        $service->shareWithUser($owner, $doc->id, $editor->id, 'editor', false);

        // Add anchored comment matching "Net 30 days"
        $commentId = $service->addComment($editor, $doc->id, 'Confirm legal clause', 'Net 30 days');
        $this->assertSame(0, (int) DB::table('document_comments')->where('id', $commentId)->value('detached'));

        // Mark document approved
        $service->setReviewStatus($owner, $doc->id, 'approved');
        $this->assertSame('approved', DB::table('documents')->where('id', $doc->id)->value('review_status'));

        // Acquire lease as owner -> editor blocked with 409 (8.07, AC4)
        $service->acquireLease($owner, $doc->id, 15);
        $this->actingAsWithMfa($editor)
            ->post(route('admin.documents.save', $doc->id), [
                'expected_revision' => 1,
                'content_html' => '<p>Conflict edit</p>',
            ])
            ->assertStatus(409);

        // Owner edits content removing "Net 30 days":
        // 1) Prior approval invalidates back to 'draft' (8.08, AC7)
        // 2) Anchored comment becomes detached = true (8.06, AC2)
        $service->saveContent($owner, $doc->id, 1, '<p>Updated terms are Net 15 days cleanly.</p>');
        $updatedDoc = DB::table('documents')->where('id', $doc->id)->first();
        $this->assertSame('draft', $updatedDoc->review_status);
        $this->assertNull($updatedDoc->approved_by_user_id);
        $this->assertSame(1, (int) DB::table('document_comments')->where('id', $commentId)->value('detached'));

        // Stale revision save rejected cleanly (409)
        $this->actingAsWithMfa($owner)
            ->post(route('admin.documents.save', $doc->id), [
                'expected_revision' => 1,
                'content_html' => '<p>Stale revision</p>',
            ])
            ->assertStatus(409);

        // Share token expiration enforced cleanly (8.03, AC1)
        $token = $service->createShareToken($owner, $doc->id, 'viewer', 24);
        $this->get(route('documents.shared', $token))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        DB::table('document_shares')->where('share_token', $token)->update(['expires_at' => now()->subMinute()->toDateTimeString()]);
        $this->get(route('documents.shared', $token))->assertForbidden();

        // Revoke editor share, then restore v1 -> editor stays revoked! (8.09, AC3)
        $shareRow = DB::table('document_shares')->where('document_id', $doc->id)->where('user_id', $editor->id)->first();
        $service->revokeShare($owner, $doc->id, $shareRow->id);
        $v1 = DB::table('document_versions')->where('document_id', $doc->id)->where('revision', 1)->first();
        $service->restoreVersion($owner, $doc->id, $v1->id);

        $this->actingAsWithMfa($editor)->get(route('admin.documents.show', $doc->id))->assertForbidden();

        // Safe handover transfers ownership on suspension (8.12, AC8)
        $successor = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $transferred = $service->handoverDocuments($owner, $successor, $owner);
        $this->assertSame(1, $transferred);
        $this->assertSame($successor->id, (int) DB::table('documents')->where('id', $doc->id)->value('owner_user_id'));
    }
}
