<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreatorApplicationRequest;
use App\Models\CreatorApplication;
use App\Models\CreatorProfile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CreatorProfileController extends Controller
{
    public function update(CreatorApplicationRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->getKey());
            $profile = CreatorProfile::where('user_id', $user->id)->lockForUpdate()->first();
            $attributes = $request->applicationAttributes();
            if ($profile) {
                $profile->application()->lockForUpdate()->firstOrFail()->update($attributes);
            } else {
                // Older accounts can set up their profile without claiming a public submission by email.
                $application = CreatorApplication::create($attributes + ['submission_id' => (string) Str::uuid()]);
                CreatorProfile::create(['user_id' => $user->id, 'creator_application_id' => $application->id]);
            }
        });

        return redirect()->route('portal.influencer.home')->with('success', 'Your creator profile and rates have been saved.');
    }
}
