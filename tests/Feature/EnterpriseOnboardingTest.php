<?php

namespace Tests\Feature;

use App\Enums\OnboardingStatus;
use App\Models\OnboardingRequest;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\OnboardingLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EnterpriseOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'A sufficiently long identity password';

    public function test_public_admin_registration_is_unavailable(): void
    {
        $this->assertContains($this->get('/admin/register')->getStatusCode(), [404, 405]);
        $this->assertContains($this->post('/admin/register', [
            'name' => 'Uninvited staff member',
            'email' => 'uninvited@example.test',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->getStatusCode(), [404, 405]);

        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_expired_session_cannot_authorize_an_existing_identity_to_accept_an_invitation(): void
    {
        Notification::fake();
        $start = $this->freezeSecond();
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $client = User::factory()->create(['role' => 'client']);
        $url = $this->inviteStaff($administrator, $client->email);
        $invitation = OnboardingRequest::query()->sole();
        $invitation->update(['expires_at' => $start->copy()->addDays(8)]);
        $this->post('/admin/logout');
        $this->post('/client/login', ['email' => $client->email, 'password' => 'password'])->assertRedirect('/client');

        $this->travelTo($start->copy()->addDays(7));
        $this->from($url)->post($url)->assertRedirect()->assertSessionHasErrors('current_password');
        $this->assertGuest();
        $this->assertFalse($client->hasRole(User::ROLE_STAFF));
        $this->assertSame(OnboardingStatus::PendingVerification, $invitation->refresh()->status);
    }

    public function test_staff_role_is_granted_only_after_the_invited_address_is_verified(): void
    {
        Notification::fake();
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $email = 'invited.staff@example.test';
        $url = $this->inviteStaff($administrator, $email);

        $request = OnboardingRequest::query()->where('email', $email)->sole();
        $this->assertSame(OnboardingStatus::PendingVerification, $request->status);
        $this->assertSame(User::ROLE_STAFF, $request->role);
        $this->assertDatabaseMissing('users', ['email' => $email]);

        $this->post($url, $this->confirmation());
        $this->assertAuthenticatedAs($administrator);
        $this->assertSame(OnboardingStatus::PendingVerification, $request->refresh()->status);
        $this->assertDatabaseMissing('users', ['email' => $email]);

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->get($url)->assertOk();
        $this->post($url, $this->confirmation())->assertRedirect()->assertSessionDoesntHaveErrors();

        $staff = User::query()->where('email', $email)->sole();
        $this->assertNotNull($staff->email_verified_at);
        $this->assertSame(OnboardingStatus::Accepted, $request->refresh()->status);
        $this->assertSame($staff->id, $request->user_id);
        $this->assertSame([User::ROLE_STAFF], $staff->memberships()->pluck('role')->all());
        $this->assertSame(Workspace::defaultId(), $staff->memberships()->sole()->workspace_id);

        $this->post('/admin/login', ['email' => $email, 'password' => self::PASSWORD])->assertRedirect('/admin/dashboard');
        $this->assertAuthenticatedAs($staff);
    }

    #[DataProvider('privilegedStaffRoles')]
    public function test_staff_cannot_replace_a_live_privileged_invitation(string $role): void
    {
        Notification::fake();
        $superAdmin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $administrator = User::factory()->create(['role' => User::ROLE_STAFF, 'status' => 'active']);
        $email = 'privileged.invitation@example.test';
        $originalUrl = $this->inviteStaff($superAdmin, $email, $role);
        $invitation = OnboardingRequest::query()->where('email', $email)->sole();
        $tokenDigest = $invitation->getRawOriginal('token_digest');

        $this->actingAsWithMfa($administrator)->post('/admin/users', [
            'name' => 'Replacement invitee',
            'email' => $email,
            'role' => User::ROLE_STAFF,
        ])->assertForbidden();

        $this->assertSame($role, $invitation->refresh()->role);
        $this->assertSame($tokenDigest, $invitation->getRawOriginal('token_digest'));
        $this->assertSame(OnboardingStatus::PendingVerification, $invitation->status);
        Notification::assertSentOnDemandOnce(OnboardingLink::class);

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->get($originalUrl)->assertOk();
    }

    public static function privilegedStaffRoles(): array
    {
        return [
            'admin' => [User::ROLE_ADMIN],
        ];
    }

    public function test_sole_active_admin_cannot_demote_their_own_account(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $directory = route('admin.users.index');

        $this->actingAsWithMfa($superAdmin)->from($directory)->patch(route('admin.users.update', $superAdmin), [
            'role' => User::ROLE_STAFF,
            'status' => 'active',
        ])->assertRedirect($directory)->assertSessionHasErrors('role');

        $this->assertSame(
            [User::ROLE_ADMIN],
            $superAdmin->memberships()->where('workspace_id', Workspace::defaultId())->pluck('role')->all()
        );
    }

    public function test_expired_or_replaced_invitation_links_are_rejected_and_a_new_link_can_be_used_once(): void
    {
        Notification::fake();
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $email = 'replacement@example.test';
        $expiredUrl = $this->inviteStaff($administrator, $email);
        $expiresAt = OnboardingRequest::query()->where('email', $email)->sole()->expires_at;

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->travelTo($expiresAt->copy()->addSecond());
        $this->get($expiredUrl)->assertNotFound();
        $this->post($expiredUrl, $this->confirmation())->assertNotFound();

        $replacedUrl = $this->inviteStaff($administrator, $email);
        $newUrl = $this->inviteStaff($administrator, $email);
        $this->assertNotSame($expiredUrl, $replacedUrl);
        $this->assertNotSame($replacedUrl, $newUrl);
        $this->post('/admin/logout')->assertRedirect('/admin/login');

        $this->get($replacedUrl)->assertNotFound();
        $this->post($replacedUrl, $this->confirmation())->assertNotFound();
        $this->assertDatabaseMissing('users', ['email' => $email]);

        $this->get($newUrl)->assertOk();
        $this->post($newUrl, $this->confirmation())->assertRedirect()->assertSessionDoesntHaveErrors();
        $this->get($newUrl)->assertNotFound();
        $this->post($newUrl, $this->confirmation())->assertNotFound();
        $this->assertSame(1, User::query()->where('email', $email)->count());
    }

    public static function collaborationPortals(): array
    {
        return [
            'creator' => ['creator', 'influencer', ['handle' => '@demo', 'follower_count' => 600, 'preferred_contact' => 'Email', 'rate_thread' => '375.75']],
            'brand' => ['brand', 'client', ['company_name' => 'Example', 'phone' => '5550100', 'details' => 'Demo for designers']],
        ];
    }

    #[DataProvider('collaborationPortals')]
    public function test_collaboration_handoff_verification_approval_and_login(string $kind, string $portal, array $fields): void
    {
        Notification::fake();
        $email = $kind.'@example.test';
        $identity = ['email' => $email, 'name' => 'Example Name'];
        $payload = $identity + $fields + ['submission_id' => (string) \Illuminate\Support\Str::uuid()];
        $url = '/collaboration/'.$kind;
        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('next', route('portal.'.$portal.'.signup'));
        $this->post($url, $payload)->assertRedirect('/'.$portal.'/signup');
        $this->assertDatabaseCount($kind === 'brand' ? 'strategy_calls' : 'creator_applications', 1);
        $this->assertDatabaseMissing('users', ['email' => $email]);
        $this->get('/'.$portal.'/signup')->assertOk()->assertSee('value="'.$email.'"', false)
            ->assertSee('value="Example Name"', false)->assertHeader('Cache-Control', 'no-store, private');
        $this->post('/'.$portal.'/signup', $identity + ['role' => 'admin'])->assertRedirect()->assertSessionDoesntHaveErrors();
        $request = OnboardingRequest::query()->where('email', $email)->sole();
        $this->assertSame($portal, $request->role);
        $this->post($this->onboardingUrl($email), $this->confirmation())->assertRedirect('/'.$portal.'/login');
        $this->assertSame(OnboardingStatus::PendingApproval, $request->refresh()->status);
        $credentials = ['email' => $email, 'password' => self::PASSWORD];
        $this->post('/'.$portal.'/login', $credentials)->assertSessionHasErrors('email');
        $this->assertGuest();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($admin)->post("/admin/onboarding/{$request->id}/approve")
            ->assertRedirect()->assertSessionDoesntHaveErrors();
        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $other = $portal === 'client' ? 'influencer' : 'client';
        $this->post('/'.$other.'/login', $credentials)->assertSessionHasErrors('email');
        $this->post('/'.$portal.'/login', $credentials)->assertRedirect('/'.$portal);
        $dashboard = $this->get('/'.$portal)->assertOk();
        if ($kind === 'creator') {
            $dashboard->assertSee('Creator dashboard')->assertSee('@demo')->assertSee('375.75');
            $this->patch('/influencer/profile', array_merge($payload, ['rate_thread' => '914.28']))
                ->assertRedirect('/influencer');
            $this->assertDatabaseCount('creator_applications', 1);
            $this->assertDatabaseHas('creator_applications', ['email' => $email, 'rate_thread' => '914.28']);
        } else {
            $dashboard->assertDontSee('Creator dashboard');
        }
        $this->get('/admin/dashboard')->assertForbidden();
    }

    public function test_external_signup_derives_its_role_and_grants_access_only_after_approval(): void
    {
        Notification::fake();
        $email = 'new.partner@example.test';
        $credentials = ['email' => $email, 'password' => self::PASSWORD];

        $this->get('/partner/signup')->assertOk();
        $this->post('/partner/signup', [
            'name' => 'New business partner',
            'email' => $email,
            'role' => User::ROLE_ADMIN,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $request = OnboardingRequest::query()->where('email', $email)->sole();
        $this->assertSame('business_partner', $request->role);
        $this->post($this->onboardingUrl($email), $this->confirmation())
            ->assertRedirect()->assertSessionDoesntHaveErrors();

        $partner = User::query()->where('email', $email)->sole();
        $this->assertNotNull($partner->email_verified_at);
        $this->assertSame(OnboardingStatus::PendingApproval, $request->refresh()->status);
        $this->assertDatabaseMissing('workspace_memberships', ['user_id' => $partner->id]);
        $this->post('/partner/login', $credentials)->assertRedirect('/partner/login')->assertSessionHasErrors('email');
        $this->assertGuest();

        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $this->actingAsWithMfa($administrator)->post("/admin/onboarding/{$request->id}/approve")
            ->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertSame(OnboardingStatus::Accepted, $request->refresh()->status);
        $this->assertSame(['business_partner'], $partner->memberships()->pluck('role')->all());
        $this->assertSame(Workspace::defaultId(), $partner->memberships()->sole()->workspace_id);

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->post('/admin/login', $credentials)->assertRedirect('/admin/login')->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/partner/login', $credentials)->assertRedirect('/partner');
        $this->assertAuthenticatedAs($partner);
        $this->get('/partner')->assertOk();
        $this->get('/admin/dashboard')->assertForbidden();
    }

    public function test_verified_external_applicant_without_memberships_can_confirm_a_second_portal(): void
    {
        Notification::fake();
        $email = 'multiple.portals@example.test';

        $this->post('/client/signup', ['name' => 'External applicant', 'email' => $email])->assertRedirect();
        $clientUrl = $this->onboardingUrl($email);
        $this->post($clientUrl, $this->confirmation())->assertRedirect('/client/login');

        $user = User::query()->where('email', $email)->sole();
        $this->assertNotNull($user->email_verified_at);
        $clientRequest = OnboardingRequest::query()->where('email', $email)->where('purpose', 'client')->sole();
        $this->assertSame(OnboardingStatus::PendingApproval, $clientRequest->status);
        $this->assertSame($user->id, $clientRequest->user_id);
        $this->assertDatabaseMissing('workspace_memberships', ['user_id' => $user->id]);

        $this->post('/partner/signup', ['name' => 'External applicant', 'email' => $email])->assertRedirect();
        $partnerUrl = $this->onboardingUrl($email);
        $this->assertNotSame($clientUrl, $partnerUrl);
        $partnerRequest = OnboardingRequest::query()->where('email', $email)->where('purpose', 'partner')->sole();

        $this->from($partnerUrl)->post($partnerUrl, ['current_password' => 'An intentionally incorrect password'])
            ->assertRedirect()->assertSessionHasErrors('current_password');
        $this->assertSame(OnboardingStatus::PendingVerification, $partnerRequest->refresh()->status);

        $this->post($partnerUrl, ['current_password' => self::PASSWORD])
            ->assertRedirect('/partner/login')->assertSessionDoesntHaveErrors();

        $this->assertSame($user->id, User::query()->where('email', $email)->sole()->id);
        $this->assertSame($clientRequest->user_id, $partnerRequest->refresh()->user_id);
        $this->assertSame(OnboardingStatus::PendingApproval, $partnerRequest->status);
        $this->assertDatabaseMissing('workspace_memberships', ['user_id' => $user->id]);
        $this->assertGuest();
    }

    public function test_a_denied_application_that_reuses_the_same_request_and_second_becomes_unread_again(): void
    {
        $this->freezeSecond();
        Notification::fake();
        $email = 'returning.applicant@example.test';
        $application = ['name' => 'Returning applicant', 'email' => $email];

        $this->post('/client/signup', $application)->assertRedirect()->assertSessionDoesntHaveErrors();
        $firstUrl = $this->onboardingUrl($email);
        $this->post($firstUrl, $this->confirmation())->assertRedirect('/client/login');
        $request = OnboardingRequest::query()->where('email', $email)->sole();
        $initialVerification = $request->verified_at;
        $this->assertSame(1, (int) $request->review_generation);

        $reviewer = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $centre = route('admin.notifications.index');
        $this->actingAsWithMfa($reviewer)->get($centre)->assertOk()->assertViewHas('unreadCount', 1);
        $this->post(route('admin.notifications.read'))->assertRedirect($centre);
        $this->get($centre)->assertOk()->assertViewHas('unreadCount', 0);
        $this->post(route('admin.onboarding.deny', $request))->assertRedirect(route('admin.onboarding.index'));
        $this->get($centre)->assertOk()->assertViewHas('pendingCount', 0);
        $this->post('/admin/logout')->assertRedirect('/admin/login');

        $this->post('/client/signup', $application)->assertRedirect()->assertSessionDoesntHaveErrors();
        $newUrl = $this->onboardingUrl($email);
        $this->assertNotSame($firstUrl, $newUrl);
        $this->post($newUrl, ['current_password' => self::PASSWORD])->assertRedirect('/client/login');
        $request->refresh();
        $this->assertEquals($initialVerification, $request->verified_at);
        $this->assertSame(2, (int) $request->review_generation);
        $this->actingAsWithMfa($reviewer)->get($centre)->assertOk()
            ->assertViewHas('pendingCount', 1)->assertViewHas('unreadCount', 1);
    }

    private function inviteStaff(User $administrator, string $email, string $role = User::ROLE_STAFF): string
    {
        $this->actingAsWithMfa($administrator)->from('/admin/users')->post('/admin/users', [
            'name' => 'Invited staff member',
            'email' => $email,
            'role' => $role,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        return $this->onboardingUrl($email);
    }

    private function onboardingUrl(string $email): string
    {
        $notification = Notification::sent(
            new AnonymousNotifiable,
            OnboardingLink::class,
            static function (OnboardingLink $link, array $channels, AnonymousNotifiable $recipient) use ($email): bool {
                $mailRecipients = (array) $recipient->routeNotificationFor('mail');

                return in_array('mail', $channels, true)
                    && (in_array($email, $mailRecipients, true) || array_key_exists($email, $mailRecipients));
            }
        )->last();

        $this->assertInstanceOf(OnboardingLink::class, $notification);
        $this->assertStringStartsWith('/onboarding/', parse_url($notification->url, PHP_URL_PATH));

        return $notification->url;
    }

    private function confirmation(): array
    {
        return [
            'name' => 'Verified workspace member',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ];
    }
}
