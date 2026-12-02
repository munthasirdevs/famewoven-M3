<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use App\Services\AuthAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function show()
    {
        $user = Auth::user();
        return view('admin.profile', ['user' => $user, 'staffRole' => $user->staffRole() ?? '']);
    }

    public function updateProfile(Request $request)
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

    public function updatePassword(Request $request)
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
}
