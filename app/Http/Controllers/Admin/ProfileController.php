<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\AuthAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        $user = Auth::user();

        return view('admin.profile', [
            'user' => $user,
            'staffRole' => $user->staffRole() ?? '',
            'currentIp' => (string) ($request->ip() ?: '127.0.0.1'),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
        ]);

        $user->fill([
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
        ]);
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }
        $user->save();

        ActivityLogger::log('admin.profile_update', "User {$user->name} updated their profile info");

        return back()->with('success', 'Profile details updated.');
    }

    public function updateAvatar(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $request->validate([
            'avatar' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $file = $request->file('avatar');
        $extension = strtolower($file->extension() ?: 'png');
        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $extension = 'png';
        }

        $filename = $user->getKey().'-'.Str::uuid().'.'.$extension;
        $storedPath = $file->storeAs('avatars', $filename, 'local');

        if (! is_string($storedPath) || $storedPath === '') {
            return back()->withErrors(['avatar' => 'Could not save the uploaded profile image.']);
        }

        $previousPath = $user->avatar_path;
        $user->forceFill(['avatar_path' => $storedPath])->save();

        if (is_string($previousPath) && $previousPath !== '' && $previousPath !== $storedPath) {
            Storage::disk('local')->delete($previousPath);
        }

        ActivityLogger::log('admin.profile_avatar_updated', "User {$user->name} updated their profile photo");

        return back()->with('success', 'Profile photo updated.');
    }

    public function destroyAvatar(): RedirectResponse
    {
        $user = Auth::user();
        $previousPath = $user->avatar_path;

        if (is_string($previousPath) && $previousPath !== '') {
            Storage::disk('local')->delete($previousPath);
        }

        $user->forceFill(['avatar_path' => null])->save();
        ActivityLogger::log('admin.profile_avatar_removed', "User {$user->name} removed their profile photo");

        return back()->with('success', 'Profile photo removed.');
    }

    public function showAvatar(User $user): StreamedResponse
    {
        $path = $user->avatar_path;
        abort_unless(is_string($path) && $path !== '' && str_starts_with($path, 'avatars/') && Storage::disk('local')->exists($path), 404);

        $mime = Storage::disk('local')->mimeType($path) ?: 'image/png';
        if (! str_starts_with($mime, 'image/')) {
            abort(404);
        }

        return Storage::disk('local')->response($path, null, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function updateOneIpLock(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $action = (string) $request->input('action', 'lock_current');

        if ($action === 'unlock') {
            $request->validate([
                'current_password' => ['required', 'current_password'],
            ]);

            $user->forceFill(['allowed_login_ip' => null])->save();
            ActivityLogger::log('admin.profile_one_ip_unlocked', "User {$user->name} unlocked single-IP login restriction.");

            return back()->with('success', 'Single-IP login lock removed.');
        }

        if ($action === 'lock_current') {
            $ip = trim((string) ($request->ip() ?: ''));
            if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
                return back()->withErrors(['allowed_login_ip' => 'Unable to detect a valid current IP address.']);
            }

            $user->forceFill(['allowed_login_ip' => $ip])->save();
            ActivityLogger::log('admin.profile_one_ip_locked', "User {$user->name} locked sign-in to {$ip}.");

            return back()->with('success', "Sign-in locked to your current IP ({$ip}).");
        }

        $validated = $request->validate([
            'allowed_login_ip' => ['required', 'string', 'max:64', function (string $attribute, mixed $value, \Closure $fail): void {
                $candidate = trim((string) $value);
                if (! $this->isValidIpOrCidr($candidate)) {
                    $fail('Enter a valid IPv4, IPv6, or CIDR address.');
                }
            }],
        ]);

        $boundIp = trim($validated['allowed_login_ip']);
        $currentIp = trim((string) ($request->ip() ?: ''));
        if ($currentIp !== '' && ! $this->matchesIpOrCidr($currentIp, $boundIp)) {
            return back()->withErrors(['allowed_login_ip' => "The specified IP ({$boundIp}) does not include your current IP ({$currentIp})."])->withInput();
        }

        $user->forceFill(['allowed_login_ip' => $boundIp])->save();
        ActivityLogger::log('admin.profile_one_ip_locked', "User {$user->name} locked sign-in to {$boundIp}.");

        return back()->with('success', "Sign-in locked to {$boundIp}.");
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'current_password' => 'required|current_password',
            'password' => ['required', 'string', 'max:255', 'confirmed', Password::min(15),
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (config('hashing.driver') === 'bcrypt' && is_string($value) && strlen($value) > 72) {
                        $fail('The password is too long for the configured password protection.');
                    }
                },
            ],
        ]);

        $user->getConnection()->transaction(function () use ($user, $validated): void {
            $user->update(['password' => Hash::make($validated['password'])]);
            AuthAudit::passwordChanged($user);
        });

        return back()->with('success', 'Password updated successfully.');
    }

    private function isValidIpOrCidr(string $value): bool
    {
        if (filter_var($value, FILTER_VALIDATE_IP) !== false) {
            return true;
        }

        if (! str_contains($value, '/')) {
            return false;
        }

        [$subnet, $prefix] = explode('/', $value, 2);
        if (! ctype_digit($prefix)) {
            return false;
        }

        $bits = (int) $prefix;
        if (filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return $bits >= 0 && $bits <= 32;
        }
        if (filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            return $bits >= 0 && $bits <= 128;
        }

        return false;
    }

    private function matchesIpOrCidr(string $ip, string $pattern): bool
    {
        if ($ip === $pattern) {
            return true;
        }

        try {
            return IpUtils::checkIp($ip, $pattern);
        } catch (\Throwable) {
            return false;
        }
    }
}
