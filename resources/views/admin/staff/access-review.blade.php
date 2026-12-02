@extends('admin.layouts.app')

@section('title', 'Staff Access Review')
@section('header_title', 'Access Review & Role Delta Preview')

@section('content')
<div class="space-y-6 text-[#F2F5EC]">
  <div class="flex items-center justify-between border-b border-white/10 pb-4">
    <div>
      <h2 class="text-xl font-bold">Access Review: {{ $user->name }}</h2>
      <p class="text-xs text-[#9AA391]">{{ $user->email }} — Status: {{ $user->accountStatus()?->value ?? 'inactive' }}</p>
    </div>
    <a href="{{ route('admin.staff.index') }}" class="text-xs font-mono text-[#D4F54F]">Back to directory</a>
  </div>

  @if (session('status'))
    <p role="status" class="rounded-xl bg-[#D4F54F]/15 border border-[#D4F54F]/40 px-4 py-2.5 text-xs">{{ session('status') }}</p>
  @endif

  <div class="rounded-2xl bg-[#0E120C] border border-white/10 p-5 space-y-2 text-xs">
    <div class="font-mono uppercase text-[#9AA391]">Current Roles &amp; Effective Permissions</div>
    <div>Roles: <strong class="text-[#D4F54F]">{{ implode(', ', $currentRoles) ?: 'None' }}</strong></div>
    <div>Permissions: <code>{{ implode(', ', array_keys(array_filter($effectivePermissions))) ?: 'None' }}</code></div>
  </div>

  <div class="rounded-2xl bg-[#0E120C] border border-white/10 p-5 space-y-4 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <div class="font-mono uppercase text-[#9AA391]">Active Device Sessions</div>
        <p class="text-[#9AA391] mt-1">Single-device policy {{ config('security.single_device_login', true) ? 'enabled' : 'disabled' }}. Terminating a session logs that device out immediately.</p>
      </div>
      @if(!empty($activeSessions))
      <form method="POST" action="{{ route('admin.staff.sessions.terminate-all', $user->id) }}">
        @csrf
        <button type="submit" class="px-4 py-2 rounded-full border border-red-400/40 text-red-200 font-mono hover:bg-red-500/15 transition-colors">
          Terminate All Sessions
        </button>
      </form>
      @endif
    </div>

    @if(empty($activeSessions))
      <p class="text-[#9AA391]">No active portal sessions recorded for this account.</p>
    @else
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="border-b border-white/10 text-[#9AA391] font-mono uppercase">
              <th class="py-2 pr-4">Portal</th>
              <th class="py-2 pr-4">Device / OS</th>
              <th class="py-2 pr-4">Browser</th>
              <th class="py-2 pr-4">IP / Country</th>
              <th class="py-2 pr-4">Login Time</th>
              <th class="py-2 pr-4">Last Activity</th>
              <th class="py-2 text-right">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-white/10">
            @foreach($activeSessions as $sess)
            <tr>
              <td class="py-2.5 pr-4 font-mono uppercase text-[#D4F54F]">{{ $sess['portal'] }}</td>
              <td class="py-2.5 pr-4">{{ $sess['device_name'] }} · {{ $sess['os'] }}</td>
              <td class="py-2.5 pr-4">{{ $sess['browser'] }}</td>
              <td class="py-2.5 pr-4 font-mono">{{ $sess['ip_address'] ?: 'Unavailable' }}@if(!empty($sess['country'])) ({{ $sess['country'] }})@endif</td>
              <td class="py-2.5 pr-4 font-mono text-[#9AA391]">{{ \Illuminate\Support\Carbon::createFromTimestamp((int) $sess['login_at'])->toDateTimeString() }}</td>
              <td class="py-2.5 pr-4 font-mono text-[#9AA391]">{{ \Illuminate\Support\Carbon::createFromTimestamp((int) $sess['last_activity_at'])->diffForHumans() }}</td>
              <td class="py-2.5 text-right">
                <form method="POST" action="{{ route('admin.staff.sessions.terminate', ['user' => $user->id, 'sessionRecord' => $sess['id']]) }}">
                  @csrf
                  <button type="submit" class="px-3 py-1 rounded-full bg-red-500/20 text-red-200 border border-red-400/30 font-mono hover:bg-red-500/30">
                    Terminate
                  </button>
                </form>
              </td>
            </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </div>

  <div class="grid gap-4 md:grid-cols-2">
    @foreach ($accessPreview as $preview)
      <div class="rounded-2xl bg-[#0E120C] border border-white/10 p-4 text-xs space-y-2">
        <div class="font-bold text-sm">Delta if granted: {{ $preview['displayName'] }} ({{ $preview['role'] }})</div>
        <ul class="list-disc pl-5 text-[#9AA391]">
          @foreach ($preview['sections'] as $sec)
            <li>{{ $sec }}</li>
          @endforeach
        </ul>
      </div>
    @endforeach
  </div>

  <form method="POST" action="{{ route('admin.staff.apply-role-changes', $user->id) }}" class="rounded-2xl bg-[#0E120C] border border-white/10 p-5 space-y-4">
    @csrf
    <div class="text-xs font-mono uppercase text-[#9AA391]">Update Assigned Roles</div>
    <div class="flex flex-wrap gap-3">
      @foreach ($allRoles as $roleKey => $label)
        <label class="inline-flex items-center gap-2 text-xs px-3 py-2 rounded-xl bg-[#080A07] border border-white/15">
          <input type="checkbox" name="roles[]" value="{{ $roleKey }}" @checked(in_array($roleKey, $currentRoles, true))>
          <span>{{ $label }}</span>
        </label>
      @endforeach
    </div>
    <input type="text" name="reason" required placeholder="Required justification for role change" class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/20 text-xs">
    <button type="submit" class="px-5 py-2 rounded-full bg-[#D4F54F] text-[#080A07] font-mono text-xs font-bold uppercase">Apply Role Changes</button>
  </form>

  <div class="grid gap-4 md:grid-cols-2">
    <form method="POST" action="{{ route('admin.staff.temporary-access', $user->id) }}" class="rounded-2xl bg-[#0E120C] border border-white/10 p-5 space-y-3 text-xs">
      @csrf
      <div class="font-mono uppercase text-[#9AA391]">Grant Time-Limited Temporary Access</div>
      <select name="role" class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/20">
        <option value="editor">Editor</option>
        <option value="viewer">Viewer</option>
        <option value="admin">Admin</option>
      </select>
      <input type="number" name="expires_hours" value="24" min="1" max="720" class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/20">
      <input type="text" name="reason" required placeholder="Temporary access reason" class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/20">
      <button type="submit" class="px-4 py-2 rounded-full border border-[#D4F54F]/50 text-[#D4F54F] font-mono">Grant Temporary Access</button>
    </form>

    <div class="rounded-2xl bg-[#0E120C] border border-white/10 p-5 space-y-3 text-xs">
      <div class="font-mono uppercase text-[#9AA391]">Revocation &amp; Safe Suspension</div>
      <form method="POST" action="{{ route('admin.staff.revoke', $user->id) }}" class="flex gap-2">
        @csrf
        <input type="text" name="reason" required placeholder="Revocation reason" class="flex-1 px-3 py-2 rounded-xl bg-[#080A07] border border-white/20">
        <button type="submit" class="px-4 py-2 rounded-full border border-red-400/40 text-red-200 font-mono">Revoke</button>
      </form>
      <form method="POST" action="{{ route('admin.staff.suspend', $user->id) }}" class="flex gap-2">
        @csrf
        <input type="text" name="reason" required placeholder="Suspension reason (reassigns active work)" class="flex-1 px-3 py-2 rounded-xl bg-[#080A07] border border-white/20">
        <button type="submit" class="px-4 py-2 rounded-full bg-red-500/80 text-white font-mono">Suspend</button>
      </form>
    </div>
  </div>
</div>
@endsection
