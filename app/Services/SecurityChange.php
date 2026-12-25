<?php

namespace App\Services;

use App\Enums\Portal;
use App\Models\User;
use App\Notifications\SecurityMethodChanged;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class SecurityChange
{
    public function __construct(
        private readonly PortalSession $sessions,
        private readonly MultiFactorSession $mfa,
        private readonly MultiFactorRecoveryCodes $codes,
    ) {}

    public static function binding(Request $request, Portal $portal): array
    {
        return [
            'user' => $request->user()?->getKey(),
            'epoch' => (string) $request->user()?->auth_epoch,
            'portal' => $portal->value,
            'browser' => hash('sha256', $request->session()->getId()),
            'record' => $request->session()->get('portal_session.record_id'),
        ];
    }

    /** @return list<string> Newly issued recovery codes are shown only in this response. */
    public function apply(Request $request, Portal $portal, string $description, Closure $change, bool $replaceCodes = false): array
    {
        $actor = $request->user();
        [$user, $newCodes, $enrolled] = DB::transaction(function () use ($request, $portal, $actor, $description, $change, $replaceCodes) {
            $user = User::lockForUpdate()->findOrFail($actor->getKey());
            abort_unless($user->auth_epoch === $actor->auth_epoch && $user->isActive()
                && $user->hasRole($portal->roles()) && $this->sessions->permitsPortal($request, $portal)
                && $this->sessions->state($request, $user) !== null, 403);

            $previous = $this->mfa->hasEnrollment($user);
            $change($user);
            $user->auth_epoch = Str::random(48);
            $user->save();
            $enrolled = $this->mfa->hasEnrollment($user);
            abort_if($previous && ! $enrolled, 409, 'Add another sign-in method before removing the last one.');
            $newCodes = $enrolled && (! $previous || $replaceCodes) ? $this->codes->issue($user) : [];
            AuthAudit::securityChange($user, $description);

            return [$user, $newCodes, $enrolled];
        });

        // Revoke pre-change sessions and pending challenges, retaining only this freshly confirmed browser.
        $actor->setRawAttributes($user->getAttributes(), true);
        $request->session()->forget(['security_change', 'google', 'mfa']);
        $request->session()->regenerate(true);
        $this->sessions->clearRememberCookie($request);
        $this->sessions->start($request, $actor, $portal, false, $enrolled);
        if ($enrolled) {
            $this->mfa->markVerified($request, $actor);
        }

        try {
            $actor->notify(new SecurityMethodChanged($description));
        } catch (Throwable $error) {
            Log::warning('Account security notification could not be delivered.', ['failure_type' => $error::class]);
        }

        return $newCodes;
    }
}
