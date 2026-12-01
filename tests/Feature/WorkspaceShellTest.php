<?php

namespace Tests\Feature;

use App\Enums\Portal;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WorkspaceShellTest extends TestCase
{
    use RefreshDatabase;

    private const NAV_LINKS = '//*[@id="workspace-navigation"]//nav//a';

    public static function staffRoles(): array
    {
        return [
            'super admin' => [User::ROLE_SUPER_ADMIN, true],
            'admin' => [User::ROLE_ADMIN, true],
            'editor' => [User::ROLE_EDITOR, false],
            'viewer' => [User::ROLE_VIEWER, false],
        ];
    }

    #[DataProvider('staffRoles')]
    public function test_staff_navigation_respects_workspace_permissions(string $role, bool $canManage): void
    {
        $staff = User::factory()->create(['role' => $role, 'status' => 'active']);
        $this->actingAsWithMfa($staff);

        $xpath = $this->assertWorkspaceShell($this->get(route('admin.dashboard')), Portal::Admin);

        foreach (['dashboard', 'strategy-calls.index', 'creators.index', 'subscribers.index', 'traffic.index', 'logs.activity', 'profile', 'security'] as $action) {
            $this->assertCount(1, $xpath->query(self::NAV_LINKS.'[@href="'.route("admin.{$action}").'"]'), $action);
        }

        foreach (['logs.system', 'users.index', 'onboarding.index'] as $action) {
            $this->assertCount($canManage ? 1 : 0, $xpath->query(self::NAV_LINKS.'[@href="'.route("admin.{$action}").'"]'), $action);
        }
        $this->assertCount($role === User::ROLE_SUPER_ADMIN ? 1 : 0, $xpath->query(self::NAV_LINKS.'[@href="'.route('admin.invoices.index').'"]'));

        $this->assertCount(1, $xpath->query(self::NAV_LINKS.'[@href="'.route('admin.dashboard').'" and @aria-current="page"]'));
        $refreshControls = '//ul[li/button[@data-dashboard-refresh-metrics] and li/a[@data-dashboard-refresh] and li/a[@data-dashboard-sign-in]]';
        $this->assertCount(1, $xpath->query($refreshControls));
        $this->assertCount(3, $xpath->query($refreshControls.'/li[*[@data-dashboard-refresh-metrics or @data-dashboard-refresh or @data-dashboard-sign-in]]'));
    }

    public static function externalPortals(): array
    {
        return [
            'influencer' => [Portal::Influencer, 'influencer'],
            'partner' => [Portal::Partner, 'business_partner'],
            'client' => [Portal::Client, 'client'],
        ];
    }

    #[DataProvider('externalPortals')]
    public function test_external_home_and_security_share_only_their_own_workspace_navigation(Portal $portal, string $role): void
    {
        $member = User::factory()->create(['role' => $role, 'status' => 'active']);
        $this->actingAsInPortal($member, $portal);
        $links = [route($portal->homeRoute()), route($portal->routeName('security'))];
        if ($portal === Portal::Client) {
            $links[] = route($portal->routeName('invoices.index'));
        }

        foreach ($links as $url) {
            $xpath = $this->assertWorkspaceShell($this->get($url), $portal);
            $navigation = $xpath->query(self::NAV_LINKS);
            $this->assertEqualsCanonicalizing($links, array_map(fn ($link) => $link->getAttribute('href'), iterator_to_array($navigation)));
            $this->assertCount(1, $xpath->query(self::NAV_LINKS.'[@href="'.$url.'" and @aria-current="page"]'));
            $this->assertCount(0, $xpath->query('//*[@data-workspace-shell]//a[starts-with(@href, "'.url('/admin').'/") or starts-with(@href, "/admin/")]'));
        }
    }

    public function test_strategy_call_list_has_a_labelled_search_and_keyboard_accessible_results(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_VIEWER, 'status' => 'active']);
        $this->actingAsInPortal($staff);

        $response = $this->get(route('admin.strategy-calls.index'))->assertOk()->assertSeeText('No strategy calls yet.');
        $xpath = $this->document($response);
        $searchForm = '//main//form[@action="'.route('admin.strategy-calls.index').'"]';
        $search = $searchForm.'//input[@name="search" and @type="search" and @id]';
        $this->assertCount(1, $xpath->query($search));
        $this->assertCount(1, $xpath->query($searchForm.'//label[@for='.$search.'/@id and normalize-space(.)]'));

        $table = '//main//*[@role="region" and @aria-label and @tabindex="0"]//table';
        $this->assertCount(1, $xpath->query($table));
        $this->assertCount(0, $xpath->query($table.'/thead//th[not(@scope="col")]'));
        $this->assertGreaterThan(0, $xpath->query($table.'/thead//th[@scope="col"]')->length);
    }

    public function test_guest_login_keeps_the_guest_layout(): void
    {
        foreach (Portal::cases() as $portal) {
            $response = $this->get(route($portal->routeName('login')))->assertOk();
            $xpath = $this->document($response);

            $this->assertCount(1, $xpath->query('//form[@data-portal-login and @action="'.route($portal->routeName('login.submit')).'"]'));
            $this->assertCount(0, $xpath->query('//*[@data-workspace-shell or @data-portal-session]'));
        }
    }

    private function assertWorkspaceShell(TestResponse $response, Portal $portal): DOMXPath
    {
        $xpath = $this->document($response->assertOk());
        $shell = '//*[@data-workspace-shell]';
        $this->assertCount(1, $xpath->query($shell));
        $this->assertCount(1, $xpath->query('//head/link[@rel="stylesheet" and @href="'.asset('css/workspace.css').'"]'));
        $navigation = $shell.'//*[@id="workspace-navigation"]/descendant-or-self::nav';
        $this->assertCount(1, $xpath->query($navigation));
        $this->assertGreaterThan(0, $xpath->query($navigation.'//ul')->length);
        $this->assertCount(0, $xpath->query($navigation.'//a[not(parent::li[parent::ul])]'));
        $this->assertCount(0, $xpath->query($navigation.'//ul[not(li)]'));
        $this->assertCount(0, $xpath->query($navigation.'//ul/*[not(self::li)]'));
        $this->assertCount(1, $xpath->query($shell.'//button[@type="button" and @aria-controls="workspace-navigation" and @aria-expanded and (@aria-label or normalize-space(.))]'));
        $this->assertCount(1, $xpath->query($shell.'//main[@id]'));
        $this->assertCount(1, $xpath->query('//a[@href=concat("#", '.$shell.'//main/@id) and normalize-space(.)]'));

        $logout = $shell.'//form[@action="'.route($portal->routeName('logout')).'" and translate(@method, "POST", "post")="post"]';
        $this->assertCount(1, $xpath->query($logout));
        $token = $xpath->query($logout.'//input[@type="hidden" and @name="_token"]/@value');
        $this->assertCount(1, $token);
        $this->assertSame(csrf_token(), $token->item(0)->nodeValue);

        $this->assertCount(1, $xpath->query('//dialog[@data-portal-session]'));
        $login = route($portal->routeName('login'));
        $this->assertCount(1, $xpath->query('//dialog[@data-portal-session and @data-sign-in-url="'.$login.'"]//a[@data-session-sign-in and @href="'.$login.'"]'));

        return $xpath;
    }

    private function document(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}
