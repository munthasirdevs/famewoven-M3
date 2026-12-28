@extends('admin.layouts.app')

@section('title', 'Staff Access Review')
@section('header_title', 'Staff access')

@section('content')
<div class="space-y-6 text-[#F2F5EC] staff-panel">
  <div class="flex flex-wrap gap-3 items-center justify-between border-b border-white/10 pb-4">
    <div>
      <h2 class="text-xl font-bold">Access Review: {{ $user->name }}</h2>
      <p class="text-xs text-[#9AA391]">{{ $user->email }} — Status: {{ $user->accountStatus()?->value ?? 'inactive' }}</p>
    </div>
    @if (\App\Support\PageAccess::visible('admin.staff.index'))<a href="{{ route('admin.staff.index') }}" class="text-xs font-mono text-[#D4F54F]">Back to directory</a>@endif
  </div>

  @if($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif
  @if($user->staffRole() === "staff")
    <form class="staff-edit" method="POST" action="{{ route('admin.staff.pages', $user) }}">
      @csrf @method("PATCH")
      <label for="staff-title">Job title</label>
      <input id="staff-title" type="text" name="staff_title" maxlength="80" value="{{ old('staff_title', $user->staff_title) }}" placeholder="CMO, COO or another title">
      <fieldset><legend>Page access</legend>
        <p>Only checked pages are available. Editing requires access to the related page. Reports require Clients, Creators, Subscribers and Traffic. Finance includes financial actions.</p>
        <div class="staff-options">
          @foreach ($options as $key => $label)
            <label><input type="checkbox" name="pages[]" value="{{ $key }}" @checked(in_array($key, old('pages', $user->staff_pages ?? []), true))> {{ $label }}</label>
          @endforeach
        </div>
      </fieldset>
      <button>Save staff access</button>
    </form>
  @else
    <p>Administrators can access all pages and control God Mode.</p>
  @endif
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
  @unless ($user->is(auth()->user()))
    <form method="POST" action="{{ route('admin.staff.apply-role-changes', $user) }}" class="staff-edit">
      @csrf
      <label for="staff-role">Account role</label>
      <select id="staff-role" name="roles[]">
        @foreach ($allRoles as $key => $label)
          <option value="{{ $key }}" @selected(in_array($key, $currentRoles, true))>{{ $label }}</option>
        @endforeach
      </select>
      <label for="change-reason">Reason for changing role</label>
      <input type="text" id="change-reason" name="reason" required maxlength="255">
      <button>Change role</button>
    </form>
    @foreach (($user->isSuspended() ? ['restore' => 'Restore account'] : ['suspend' => 'Suspend account', 'revoke' => 'Revoke access']) as $action => $label)
      <form class="staff-edit staff-danger" method="POST" action="{{ route('admin.staff.'.$action, $user) }}">
        @csrf
        @if ($action !== 'restore')
          <label for="reason-{{ $action }}">{{ $label }}</label>
          <input id="reason-{{ $action }}" type="text" name="reason" required maxlength="255" placeholder="Reason for this action">
        @endif
        <button>{{ $label }}</button>
      </form>
    @endforeach
  @endunless
</div>
@endsection
