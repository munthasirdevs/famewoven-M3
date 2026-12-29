<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Support\PageAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PageAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_control_navigation_and_direct_page_requests_without_losing_recovery(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAsWithMfa($admin)->get('/admin/god-mode')->assertOk()->assertSee('Page availability');
        $save = function ($page, $state) use ($admin): void {
            $this->actingAsWithMfa($admin)->patch('/admin/god-mode', compact('page', 'state'))
                ->assertSessionHasNoErrors()->assertRedirect();
        };
        $save('services', 'hidden');
        $this->get('/services')->assertOk();
        $save('master', 'on');
        $this->get('/services')->assertNotFound();
        $this->get('/services/sponsored-x-posts')->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee('id="nav-services-trigger"', false)
            ->assertDontSee('href="'.route('services.index').'"', false);
        $this->get('/sitemap.xml')->assertDontSee('/services/');
        $save('contact', 'maintenance');
        $this->get('/contact')->assertStatus(503)->assertHeader('Retry-After', '300');
        $this->postJson('/contact')->assertStatus(503);
        $save('contact', 'upcoming');
        $this->get('/contact')->assertOk()->assertSee('Coming soon');
        $this->postJson('/contact')->assertStatus(409);
        $save('contact', 'disabled');
        $this->postJson('/contact')->assertForbidden();
        $save('clients', 'hidden');
        $this->get('/admin/clients')->assertNotFound();
        $this->get('/admin/god-mode')->assertOk()->assertSee('gm-active')->assertDontSee('href="'.route('admin.strategy-calls.index').'"', false);
        $this->patchJson('/admin/god-mode', ['page' => 'god-mode', 'state' => 'hidden'])->assertUnprocessable();
        $this->patchJson('/admin/god-mode', ['page' => 'home', 'state' => 'bad'])->assertUnprocessable();
        $save('staff', 'hidden');
        $this->get('/admin/staff')->assertNotFound();
        $this->get('/admin/staff/invite')->assertNotFound();
        $this->postJson('/admin/users')->assertNotFound();
        $save('reports', 'maintenance');
        $this->get('/admin/finance/reports')->assertStatus(503);
        $this->get('/admin/finance/reports/pdf')->assertStatus(503);
        $this->get('/admin/finance/income')->assertOk();
        $save('dashboard', 'hidden');
        $this->get('/admin/dashboard')->assertRedirect(route('admin.god-mode.index'));
        $this->get('/admin/god-mode')->assertOk();
        $save('master', 'off');
        $this->get('/services')->assertOk();
        $this->get('/contact')->assertOk();
        $this->assertDatabaseHas('god_audit_events', ['event_type' => 'availability.changed']);
    }

    public function test_staff_grants_are_individual_and_enforced_on_reads_search_and_writes(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $staff = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $other = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $this->assertEqualsCanonicalizing(['admin', 'staff'], array_keys(User::roles()));
        $this->actingAsWithMfa($admin)->get(route('admin.staff.access-review', $staff))->assertOk()->assertSee('Page access');
        $this->patch(route('admin.staff.pages', $staff), ['staff_title' => 'CMO', 'pages' => ['clients']])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->patchJson(route('admin.staff.pages', $staff), ['pages' => ['god-mode']])->assertUnprocessable();
        $this->patchJson(route('admin.staff.pages', $admin), ['pages' => ['clients']])->assertForbidden();
        $this->actingAsInPortal($staff->fresh())->get('/admin/dashboard')->assertOk()->assertSee('CMO')
            ->assertSee('Clients')->assertDontSee('God Mode')->assertDontSee('Subscribers');
        $this->get('/admin/clients')->assertOk();
        $this->postJson('/admin/clients')->assertForbidden();
        $this->get('/admin/creators')->assertForbidden();
        $this->get('/admin/traffic/snapshot')->assertForbidden();
        $this->postJson('/admin/dashboard/search', ['dashboard_query' => 'test'])->assertForbidden();
        $this->get('/admin/god-mode')->assertForbidden();
        $this->get('/admin/god-settings')->assertForbidden();
        $this->patchJson('/admin/god-mode', ['page' => 'master', 'state' => 'on'])->assertForbidden();
        $this->patchJson(route('admin.staff.pages', $staff), ['pages' => ['finance']])->assertForbidden();
        $this->actingAsInPortal($other)->get('/admin/clients')->assertForbidden();
        $this->actingAsWithMfa($admin)->patch(route('admin.staff.pages', $staff), ['staff_title' => 'COO'])->assertRedirect();
        $this->actingAsInPortal($staff->fresh())->get('/admin/clients')->assertForbidden();
        $this->get('/admin/dashboard')->assertOk()->assertSee('COO');
    }

    public function test_invoice_and_finance_permissions_are_independent_even_with_expense_query_parameters(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'status' => 'active', 'staff_pages' => ['invoices']]);
        $this->actingAsInPortal($staff)->get('/admin/invoices')->assertOk()->assertDontSee('entry_type=expense');
        $this->get('/admin/invoices?entry_type=expense')->assertForbidden();
        $this->get('/admin/invoices/create?entry_type=expense')->assertForbidden();
        $this->get('/admin/finance')->assertForbidden();
        $staff->forceFill(['staff_pages' => ['finance']])->save();
        $this->actingAsWithMfa($staff)->get('/admin/finance')->assertOk();
        $this->get('/admin/invoices')->assertForbidden();
    }

    public function test_admin_routes_are_switchable_apart_from_access_and_recovery(): void
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();
            if (! str_starts_with((string) $name, 'admin.') || \Illuminate\Support\Str::is([
                'admin.home', 'admin.login*', 'admin.logout', 'admin.security', 'admin.security.revoke*',
                'admin.god-mode.*', 'admin.god-settings.*',
            ], $name)) {
                continue;
            }
            $this->assertNotNull(PageAccess::key($name), $name);
        }
    }

    public function test_retired_modules_have_no_routes_or_tables(): void
    {
        foreach (['sheets', 'forms', 'documents'] as $module) {
            $this->assertFalse(Route::has("admin.{$module}.index"));
            $this->get("/admin/{$module}")->assertNotFound();
        }
        foreach (['sheet_workbooks', 'sheet_cells', 'forms', 'form_responses', 'documents', 'document_versions'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $this->assertFalse(Route::has('forms.public.submit'));
    }

    public function test_upgrade_removes_only_retired_attachments_and_preserves_finance_and_work_files(): void
    {
        $disk = Storage::fake('local');
        $workspace = Workspace::defaultId();
        $paths = [];
        foreach (['document', 'form_response', 'sheet', 'work_task', 'invoice', 'finance_expense'] as $type) {
            $id = (string) Str::uuid();
            $paths[$type] = "quarantine/{$workspace}/{$id}.bin";
            $disk->put($paths[$type], 'example');
            DB::table('workspace_files')->insert([
                'id' => $id, 'workspace_id' => $workspace, 'entity_type' => $type, 'entity_id' => '123',
                'original_name' => 'sample.txt', 'stored_path' => $paths[$type], 'extension' => 'txt',
                'byte_size' => 7, 'declared_mime' => 'text/plain', 'detected_mime' => 'text/plain',
                'sha256_hash' => hash('sha256', 'example'),
            ]);
        }
        $migration = require database_path('migrations/2026_12_28_000001_remove_retired_workspace_modules.php');
        $migration->up();
        $migration->up();
        $this->assertDatabaseCount('workspace_files', 3);
        foreach (['document', 'form_response', 'sheet'] as $type) {
            $disk->assertMissing($paths[$type]);
        }
        foreach (['work_task', 'invoice', 'finance_expense'] as $type) {
            $disk->assertExists($paths[$type]);
        }
    }

    public function test_every_switch_targets_a_registered_route(): void
    {
        $keys = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => PageAccess::key($route->getName()));
        $finance = Route::getRoutes()->getByName('admin.finance.section');
        foreach (explode('|', trim($finance->wheres['section'], '()')) as $section) {
            $keys->push(PageAccess::key('admin.finance.section.'.$section));
        }
        foreach (PageAccess::GROUPS as $group) {
            foreach (array_keys($group) as $key) {
                $this->assertTrue($keys->contains($key), "No route for {$key}");
            }
        }
    }
}
