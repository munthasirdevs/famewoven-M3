<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\OnboardingStatus;
use App\Enums\Portal;
use App\Models\CreatorApplication;
use App\Models\CreatorProfile;
use App\Models\OnboardingRequest;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\OnboardingLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class OnboardingService
{
    public function requestExternal(Portal $portal, string $email, string $name, ?string $submission = null): void
    {
        abort_if($portal === Portal::Admin, 404);

        $this->issue($portal->value, $portal->roles()[0], $email, $name, submission: $submission);
    }

    public function inviteStaff(User $issuer, string $email, string $name, string $role): bool
    {
        abort_unless($this->mayInviteStaff($issuer, $role), 403);

        return $this->issue('staff', $role, $email, $name, $issuer);
    }

    public function inviteFirstAdministrator(string $email): bool
    {
        return $this->issue('bootstrap', User::ROLE_ADMIN, $email, null);
    }

    public function mayInviteStaff(?User $issuer, string $role): bool
    {
        return $issuer?->isActive() && array_key_exists($role, User::roles())
            && $issuer->isAdmin();
    }

    public function liveRequest(string $token, bool $lock = false): OnboardingRequest
    {
        abort_unless(preg_match('/\A[a-f0-9]{64}\z/', $token) === 1, 404);

        $query = OnboardingRequest::query()
            ->where('workspace_id', Workspace::defaultId())
            ->where('token_digest', hash('sha256', $token))
            ->where('status', OnboardingStatus::PendingVerification->value)
            ->where('expires_at', '>', now());

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    public function matchingIdentity(string $email, bool $lock = false): ?User
    {
        $query = User::query()->whereRaw('LOWER(email) = ?', [$email])->limit(2);
        $matches = ($lock ? $query->lockForUpdate() : $query)->get();
        abort_if($matches->count() > 1, 409, 'Contact the workspace administrator to resolve this account.');

        return $matches->first();
    }

    public function mayVerifyWithPassword(User $user): bool
    {
        return $user->isActive()
            && ! $user->memberships()->inDefaultWorkspace()->exists()
            && ! $user->securityMethods()->whereNotNull('verified_at')->whereNull('revoked_at')->exists();
    }

    public function claim(string $token, ?User $authenticated, array $details): OnboardingRequest
    {
        return DB::transaction(function () use ($token, $authenticated, $details): OnboardingRequest {
            $this->lockWorkspace();
            $onboarding = $this->liveRequest($token, lock: true);
            $staffInvitation = in_array($onboarding->purpose, ['staff', 'bootstrap'], true);

            if ($onboarding->purpose === 'staff') {
                abort_unless($this->mayInviteStaff($onboarding->issuedBy, $onboarding->role), 404);
            } elseif ($onboarding->purpose === 'bootstrap') {
                abort_if(User::staff()->exists(), 404);
            }

            $user = $this->matchingIdentity($onboarding->email, lock: true);
            if ($user) {
                abort_unless($user->isActive() && (! $authenticated
                    || ($authenticated->is($user) && $authenticated->auth_epoch === $user->auth_epoch)), 403);
                if (! $authenticated) {
                    abort_unless($this->mayVerifyWithPassword($user), 403);
                    if (! Hash::check($details['current_password'] ?? '', $user->password)) {
                        throw ValidationException::withMessages(['current_password' => 'Enter the current password for this account.']);
                    }
                }
            } else {
                abort_if($authenticated, 403);
                abort_unless(isset($details['name'], $details['password']), 422);
                $user = new User([
                    'name' => $details['name'],
                    'email' => $onboarding->email,
                    'password' => $details['password'],
                    'status' => AccountStatus::Active->value,
                ]);
            }

            if (! $user->email_verified_at) {
                $user->email_verified_at = now();
                $user->save();
            }

            if ($staffInvitation) {
                if (! $user->isAdmin()) {
                    $user->grantWorkspaceRole($onboarding->role);
                    $user->forceFill(['role' => $onboarding->role])->save();
                }
            } elseif (array_key_exists('review_generation', $onboarding->getAttributes())) {
                // Renewed requests can reuse a row. Each verified queue entry needs a separate read state.
                $onboarding->review_generation = (int) $onboarding->review_generation + 1;
            }

            $onboarding->forceFill([
                'user_id' => $user->getKey(),
                'token_digest' => null,
                'status' => $staffInvitation ? OnboardingStatus::Accepted : OnboardingStatus::PendingApproval,
                'verified_at' => now(),
            ])->save();
            ActivityLogger::log('onboarding.verified', 'Onboarding email verified', ['id' => $onboarding->id], $user);

            return $onboarding;
        });
    }

    public function review(User $reviewer, OnboardingRequest $onboarding, bool $approve): void
    {
        DB::transaction(function () use ($reviewer, $onboarding, $approve): void {
            $workspace = $this->lockWorkspace();
            $reviewer = $reviewer->fresh();
            abort_unless($reviewer?->isActive() && $reviewer->isAdmin(), 403);

            $request = OnboardingRequest::query()
                ->where('workspace_id', $workspace->getKey())
                ->where('status', OnboardingStatus::PendingApproval->value)
                ->whereNotNull('verified_at')
                ->lockForUpdate()
                ->findOrFail($onboarding->getKey());
            $portal = Portal::tryFrom($request->purpose);
            abort_unless($portal && $portal !== Portal::Admin && $request->role === $portal->roles()[0], 404);

            if ($approve) {
                $user = $request->user()->lockForUpdate()->first();
                if (! $user?->isActive() || ! $user->email_verified_at || strtolower($user->email) !== $request->email) {
                    throw ValidationException::withMessages(['email' => 'This request needs fresh account verification.']);
                }
                $user->grantWorkspaceRole($request->role);
                if ($portal === Portal::Influencer && ! CreatorProfile::where('user_id', $user->id)->exists()) {
                    CreatorProfile::where('onboarding_request_id', $request->id)->whereNull('user_id')
                        ->update(['user_id' => $user->id]);
                }
            }

            $request->update([
                'status' => $approve ? OnboardingStatus::Accepted : OnboardingStatus::Denied,
                'reviewed_by_user_id' => $reviewer->getKey(),
                'reviewed_at' => now(),
            ]);
            ActivityLogger::log($approve ? 'onboarding.approved' : 'onboarding.denied', 'External request reviewed', ['id' => $request->id], $reviewer);
        });
    }

    private function issue(string $purpose, string $role, string $email, ?string $name, ?User $issuer = null, ?string $submission = null): bool
    {
        $email = strtolower(trim($email));
        $token = bin2hex(random_bytes(32));
        $onboarding = DB::transaction(function () use ($purpose, $role, $email, $name, $issuer, $token, $submission): ?OnboardingRequest {
            $workspace = $this->lockWorkspace();
            if ($purpose === 'staff') {
                $issuer = $issuer?->fresh();
                abort_unless($this->mayInviteStaff($issuer, $role), 403);
            }

            if ($purpose === 'bootstrap') {
                if (User::staff()->exists()) {
                    throw ValidationException::withMessages(['email' => 'This workspace already has staff memberships.']);
                }
                OnboardingRequest::query()->where('workspace_id', $workspace->getKey())
                    ->where('purpose', 'bootstrap')->where('email', '!=', $email)
                    ->where('status', OnboardingStatus::PendingVerification->value)
                    ->update(['status' => OnboardingStatus::Revoked->value, 'token_digest' => null]);
            }

            $current = OnboardingRequest::firstOrNew([
                'workspace_id' => $workspace->getKey(),
                'email' => $email,
                'purpose' => $purpose,
            ]);
            if ($purpose === 'staff' && $current->exists && $current->status === OnboardingStatus::PendingVerification
                && $current->expires_at->isFuture()) {
                abort_unless($this->mayInviteStaff($issuer, $current->role), 403);
            }

            $isExternal = ! in_array($purpose, ['staff', 'bootstrap'], true);
            if ($isExternal && $current->exists && (
                in_array($current->status, [OnboardingStatus::PendingApproval, OnboardingStatus::Accepted], true)
                || ($current->status === OnboardingStatus::PendingVerification && $current->expires_at->isFuture())
            )) {
                return null;
            }

            $current->forceFill([
                'name' => $name,
                'role' => $role,
                'status' => OnboardingStatus::PendingVerification,
                'user_id' => null,
                'issued_by_user_id' => $issuer?->getKey(),
                'reviewed_by_user_id' => null,
                'token_digest' => hash('sha256', $token),
                'expires_at' => now()->addHours((int) config($isExternal ? 'onboarding.external_hours' : 'onboarding.staff_hours')),
                'verified_at' => null,
                'reviewed_at' => null,
            ])->save();
            if ($purpose === Portal::Influencer->value) {
                // Reissued invitations cannot inherit a previous unapproved application.
                CreatorProfile::where('onboarding_request_id', $current->id)->whereNull('user_id')->delete();
                if ($submission) {
                    $application = CreatorApplication::where('submission_id', $submission)->lockForUpdate()->first();
                    if ($application && strtolower($application->email) === $email) {
                        CreatorProfile::firstOrCreate(['creator_application_id' => $application->id], [
                            'onboarding_request_id' => $current->id,
                        ]);
                    }
                }
            }
            ActivityLogger::log('onboarding.requested', 'Onboarding request saved', ['id' => $current->id, 'purpose' => $purpose], $issuer);

            return $current;
        });

        if ($onboarding === null) {
            return true;
        }

        return $this->deliver($onboarding, $token);
    }

    private function lockWorkspace(): Workspace
    {
        return Workspace::query()->where('slug', Workspace::DEFAULT_SLUG)->lockForUpdate()->firstOrFail();
    }

    private function deliver(OnboardingRequest $onboarding, string $token): bool
    {
        $mailer = config('mail.default');
        $transport = config("mail.mailers.{$mailer}.transport");
        if (! is_string($transport) || in_array($transport, ['log', 'failover', 'roundrobin'], true)) {
            $this->clearUndeliveredToken($onboarding, $token);

            return false;
        }

        $origin = rtrim((string) config('app.url'), '/');
        if (app()->isProduction() || config('app.force_https', false)) {
            $origin = preg_replace('/\Ahttp:/i', 'https:', $origin);
        }
        $link = $origin.route('onboarding.show', ['token' => $token], false);

        try {
            Notification::route('mail', $onboarding->email)->notify(new OnboardingLink($link));

            return true;
        } catch (TransportExceptionInterface) {
            $this->clearUndeliveredToken($onboarding, $token);
            Log::warning('An onboarding email could not be delivered.', ['request_id' => $onboarding->id]);

            return false;
        }
    }

    private function clearUndeliveredToken(OnboardingRequest $onboarding, string $token): void
    {
        OnboardingRequest::query()->whereKey($onboarding->id)->where('token_digest', hash('sha256', $token))
            ->update(['token_digest' => null, 'expires_at' => now()]);
    }
}
