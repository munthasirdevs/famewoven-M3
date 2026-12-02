@extends('admin.layouts.app')

@section('title', 'Login History & IP Security')
@section('header_title', 'IP Security & Login History')

@section('content')
<div class="space-y-6">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
      <div class="label-caps text-[#D4F54F] mb-1">Authentication Telemetry</div>
      <h2 class="font-head text-2xl font-bold text-[#F2F5EC]">Login Attempts &amp; IP Access Control</h2>
      <p class="text-xs text-[#9AA391] mt-1">Monitor login attempts by IP, device, browser, OS, country, and enforce IP blocklists or admin allowlists.</p>
    </div>
    <a href="{{ route('admin.logs.activity') }}" class="glass px-4 py-2 rounded-xl text-xs font-mono text-[#D4F54F] border border-white/10">Back to Activity Logs</a>
  </div>

  @if(session('status'))
    <div class="rounded-xl border border-[#D4F54F]/40 bg-[#D4F54F]/10 px-4 py-2.5 text-xs text-[#D4F54F]">{{ session('status') }}</div>
  @endif
  @if($errors->any())
    <div class="rounded-xl border border-red-500/40 bg-red-500/10 px-4 py-2.5 text-xs text-red-200">{{ $errors->first() }}</div>
  @endif

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <div class="glass p-5 rounded-2xl border border-white/10 space-y-4">
      <div class="font-mono text-xs uppercase text-[#D4F54F]">Add IP Rule</div>
      <form method="POST" action="{{ route('admin.security.ip-rules.store') }}" class="space-y-3 text-xs">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block text-[#9AA391] font-mono mb-1">IP / CIDR</label>
            <input type="text" name="ip_address" required placeholder="203.0.113.10 or 203.0.113.0/24" class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/15 text-[#F2F5EC]">
          </div>
          <div>
            <label class="block text-[#9AA391] font-mono mb-1">Action</label>
            <select name="rule_type" class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/15 text-[#F2F5EC]">
              <option value="block">Block IP</option>
              <option value="allow">Admin Allowlist</option>
            </select>
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block text-[#9AA391] font-mono mb-1">Scope</label>
            <select name="scope" class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/15 text-[#F2F5EC]">
              <option value="all">All Portals &amp; Routes</option>
              <option value="admin">Admin Portal</option>
            </select>
          </div>
          <div>
            <label class="block text-[#9AA391] font-mono mb-1">Expires (Hours, optional)</label>
            <input type="number" name="expires_hours" min="1" max="8760" placeholder="Permanent if blank" class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/15 text-[#F2F5EC]">
          </div>
        </div>
        <div>
          <label class="block text-[#9AA391] font-mono mb-1">Reason</label>
          <input type="text" name="reason" maxlength="255" placeholder="Credential stuffing source or office VPN CIDR" class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/15 text-[#F2F5EC]">
        </div>
        <button type="submit" class="px-5 py-2 rounded-full bg-[#D4F54F] text-[#080A07] font-mono font-bold uppercase">Save IP Rule</button>
      </form>
    </div>

    <div class="glass p-5 rounded-2xl border border-white/10 space-y-3 text-xs">
      <div class="font-mono uppercase text-[#9AA391]">Top Failed Sources (24h) &amp; Active Rules</div>
      @if($suspiciousIps->isNotEmpty())
        <div class="space-y-1.5">
          @foreach($suspiciousIps as $row)
            <div class="flex items-center justify-between border-b border-white/10 pb-1.5 font-mono">
              <span class="text-[#F2F5EC]">{{ $row->ip_address }}</span>
              <span class="text-amber-300">{{ $row->failure_count }} fails · {{ $row->distinct_emails }} acct(s)</span>
            </div>
          @endforeach
        </div>
      @else
        <p class="text-[#9AA391]">No failed login bursts detected in the last 24 hours.</p>
      @endif

      <div class="pt-2 space-y-1.5">
        @forelse($ipRules as $rule)
          <div class="flex items-center justify-between gap-2 border-b border-white/10 pb-1.5">
            <div>
              <span class="font-mono uppercase {{ $rule->rule_type === 'block' ? 'text-red-300' : 'text-[#D4F54F]' }}">[{{ $rule->rule_type }} / {{ $rule->scope }}]</span>
              <span class="font-mono text-[#F2F5EC]">{{ $rule->ip_address }}</span>
              @if($rule->reason)<span class="text-[#9AA391]">— {{ $rule->reason }}</span>@endif
            </div>
            <form method="POST" action="{{ route('admin.security.ip-rules.destroy', $rule->id) }}">
              @csrf
              @method('DELETE')
              <button type="submit" class="text-red-300 hover:underline font-mono">Remove</button>
            </form>
          </div>
        @empty
          <p class="text-[#9AA391]">No dynamic DB IP rules active.</p>
        @endforelse
      </div>
    </div>
  </div>

  <div class="glass rounded-3xl border border-white/10 overflow-hidden">
    <div class="p-4 border-b border-white/10 flex flex-wrap items-center justify-between gap-3">
      <form method="GET" action="{{ route('admin.logs.login-history') }}" class="flex flex-wrap items-center gap-2 text-xs">
        <select name="status" class="px-3 py-1.5 rounded-xl bg-[#080A07] border border-white/15 text-[#F2F5EC]">
          <option value="all">All Statuses</option>
          @foreach(['success', 'failure', 'blocked', 'mfa_pending'] as $st)
            <option value="{{ $st }}" @selected(request('status') === $st)>{{ strtoupper($st) }}</option>
          @endforeach
        </select>
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Search IP or email..." class="px-3 py-1.5 rounded-xl bg-[#080A07] border border-white/15 text-[#F2F5EC]">
        <button type="submit" class="px-3 py-1.5 rounded-xl bg-white/10 text-[#F2F5EC] font-mono">Filter</button>
      </form>
    </div>

    <div class="overflow-x-auto">
      <table class="workspace-table w-full text-left border-collapse text-xs">
        <thead>
          <tr class="border-b border-white/10 bg-white/[0.02] text-[#9AA391] font-mono uppercase">
            <th class="py-3 px-4">Time</th>
            <th class="py-3 px-4">Portal</th>
            <th class="py-3 px-4">Email</th>
            <th class="py-3 px-4">Status</th>
            <th class="py-3 px-4">IP / Country</th>
            <th class="py-3 px-4">Device / Browser / OS</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-white/[0.06]">
          @forelse($attempts as $attempt)
          <tr>
            <td class="py-3 px-4 font-mono text-[#9AA391]">{{ $attempt->created_at?->format('Y-m-d H:i:s') }}</td>
            <td class="py-3 px-4 font-mono uppercase text-[#D4F54F]">{{ $attempt->portal }}</td>
            <td class="py-3 px-4 font-mono text-[#F2F5EC]">{{ $attempt->email }}</td>
            <td class="py-3 px-4">
              <span class="px-2 py-0.5 rounded font-mono uppercase text-[10px] {{ $attempt->status === 'success' ? 'bg-[#D4F54F]/15 text-[#D4F54F]' : ($attempt->status === 'blocked' ? 'bg-red-500/20 text-red-300' : 'bg-amber-500/15 text-amber-300') }}">
                {{ $attempt->status }}
              </span>
              @if($attempt->failure_reason)<div class="text-[10px] text-[#9AA391] mt-0.5">{{ $attempt->failure_reason }}</div>@endif
            </td>
            <td class="py-3 px-4 font-mono">{{ $attempt->ip_address }}@if($attempt->country) ({{ $attempt->country }})@endif</td>
            <td class="py-3 px-4 text-[#9AA391]">{{ $attempt->device_name }} · {{ $attempt->browser }} · {{ $attempt->os }}</td>
          </tr>
          @empty
          <tr><td colspan="6" class="py-6 px-4 text-center text-[#9AA391]">No login attempts recorded yet.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @if($attempts->hasPages())
      <div class="p-4 border-t border-white/10">{{ $attempts->links() }}</div>
    @endif
  </div>
</div>
@endsection
