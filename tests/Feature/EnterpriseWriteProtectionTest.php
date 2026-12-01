<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyPortalRequestForgery;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class EnterpriseWriteProtectionTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'https://workspace.example.test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => self::ORIGIN, 'app.trusted_origins' => []]);
        $this->app->bind(VerifyPortalRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyPortalRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });

        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($owner);
    }

    public function test_role_change_rejects_a_foreign_origin_and_accepts_the_approved_origin(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'active']);
        $url = self::ORIGIN.route('admin.users.update', $staff, false);
        $body = ['role' => User::ROLE_EDITOR, 'status' => 'active', '_token' => session()->token()];

        $this->patch($url, $body, ['Origin' => 'https://other.example.test', 'Sec-Fetch-Site' => 'cross-site'])->assertStatus(419);
        $this->assertSame(User::ROLE_VIEWER, $staff->staffRole());
        $this->assertDatabaseMissing('activity_logs', ['event' => 'admin.user_updated']);

        $this->patch($url, $body, ['Origin' => self::ORIGIN])->assertRedirect()->assertSessionDoesntHaveErrors();
        $this->assertSame(User::ROLE_EDITOR, $staff->staffRole());
        $this->assertDatabaseHas('activity_logs', ['event' => 'admin.user_updated']);
    }

    public function test_financial_draft_write_rejects_a_foreign_origin_and_accepts_the_approved_origin(): void
    {
        $draft = $this->post(self::ORIGIN.route('admin.invoice-drafts.store', absolute: false), [
            'creation_id' => (string) Str::uuid(), '_token' => session()->token(),
        ], ['Origin' => self::ORIGIN])->assertStatus(303);
        $id = basename(dirname(parse_url($draft->headers->get('Location'), PHP_URL_PATH)));
        $url = self::ORIGIN.route('admin.invoice-drafts.autosave', $id, false);
        $before = DB::table('invoice_drafts')->where('id', $id)->value('document');
        $body = [
            'save_id' => (string) Str::uuid(), 'base_revision' => 1,
            'draft' => ['customer_name' => 'Recorded customer', 'items' => []],
        ];
        $headers = ['X-CSRF-TOKEN' => session()->token()];

        $this->patchJson($url, $body, $headers + ['Origin' => 'https://other.example.test', 'Sec-Fetch-Site' => 'cross-site'])
            ->assertStatus(419);
        $this->assertDatabaseHas('invoice_drafts', ['id' => $id, 'revision' => 1]);
        $this->assertSame($before, DB::table('invoice_drafts')->where('id', $id)->value('document'));
        $this->assertDatabaseCount('invoice_draft_saves', 0);

        $this->patchJson($url, $body, $headers + ['Origin' => self::ORIGIN])->assertOk()->assertJsonPath('revision', 2);
        $this->assertDatabaseHas('invoice_draft_saves', ['draft_id' => $id, 'outcome' => 'saved']);
        $this->assertDatabaseCount('invoices', 0);
    }
}
