<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GodSettingPolicy;
use App\Models\Workspace;
use App\Services\GodSettingsService;
use App\Support\PageAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class GodModeController extends Controller
{
    public function index(Request $request)
    {
        return view('admin.god-mode', [
            'groups' => PageAccess::GROUPS,
            'states' => PageAccess::STATES,
            'policy' => $request->attributes->get('page_policy', []),
        ]);
    }

    public function update(Request $request, GodSettingsService $settings)
    {
        $keys = array_keys(array_merge(...array_values(PageAccess::GROUPS)));
        $input = $request->validate([
            'page' => ['required', 'string', Rule::in(['master', 'google', ...$keys])],
            'state' => ['required', 'string', Rule::in(in_array($request->input('page'), ['master', 'google'], true)
                ? ['on', 'off'] : array_keys(PageAccess::STATES))],
        ]);

        DB::transaction(function () use ($request, $settings, $input): void {
            Workspace::query()->where('slug', Workspace::DEFAULT_SLUG)->lockForUpdate()->firstOrFail();
            $row = GodSettingPolicy::where('policy_key', 'page_availability')->lockForUpdate()->first();
            $policy = json_decode($row?->value ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            if ($input['page'] === 'master') {
                $policy['enabled'] = $input['state'] === 'on';
            } elseif ($input['page'] === 'google') {
                // Authentication choices stay in force when page overrides are paused.
                $policy['google_sign_in'] = $input['state'] === 'on';
            } else {
                $policy['pages'][$input['page']] = $input['state'];
            }
            GodSettingPolicy::updateOrCreate(['policy_key' => 'page_availability'], [
                'category' => 'availability', 'value' => $settings->canonicalJson($policy),
                'version' => ($row?->version ?? 0) + 1, 'updated_by' => $request->user()->getKey(),
            ]);
            $settings->appendAuditEvent('availability.changed', 'availability', $request->user(), null, null,
                "Set {$input['page']} to {$input['state']}.", $input);
        });

        return redirect()->to(route('admin.god-mode.index').'#control-'.$input['page'])
            ->with('success', 'God Mode settings saved.');
    }
}
