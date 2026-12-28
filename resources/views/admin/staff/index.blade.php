@extends('admin.layouts.app')

@section('title', 'Staff Directory')
@section('header_title', 'Staff directory')

@section('content')
<div class="space-y-6 text-[#F2F5EC]">
  <div class="flex flex-wrap items-center justify-between gap-4 border-b border-white/10 pb-4">
    <div>
      <div class="text-[11px] font-mono uppercase tracking-[0.2em] text-[#D4F54F]">Manage access</div>
      <h2 class="text-2xl font-bold">Staff Directory</h2>
    </div>
    @if (\App\Support\PageAccess::visible('admin.staff.invite'))<a href="{{ route('admin.staff.invite') }}" class="px-5 py-2.5 rounded-full bg-[#D4F54F] text-[#080A07] font-mono text-xs font-bold uppercase">
      Invite Staff
    </a>@endif
  </div>

  <form method="GET" action="{{ route('admin.staff.index') }}" class="rounded-2xl bg-[#0E120C] border border-white/10 p-4 flex flex-wrap gap-3 items-end">
    <div>
      <label for="staff-filter-role" class="block text-xs font-mono text-[#9AA391] mb-1">Role</label>
      <select id="staff-filter-role" name="role" class="px-3 py-2 rounded-xl bg-[#080A07] border border-white/20 text-xs">
        <option value="">All Roles</option>
        @foreach ($roles as $key => $label)
          <option value="{{ $key }}" @selected(($filters['role'] ?? '') === $key)>{{ $label }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label for="staff-filter-state" class="block text-xs font-mono text-[#9AA391] mb-1">Account State</label>
      <select id="staff-filter-state" name="state" class="px-3 py-2 rounded-xl bg-[#080A07] border border-white/20 text-xs">
        <option value="">All States</option>
        @foreach (['active' => 'Active', 'suspended' => 'Suspended', 'invited' => 'Invited'] as $st => $stLabel)
          <option value="{{ $st }}" @selected(($filters['state'] ?? '') === $st)>{{ $stLabel }}</option>
        @endforeach
      </select>
    </div>
    <button type="submit" class="px-4 py-2 rounded-full border border-[#D4F54F]/50 text-[#D4F54F] font-mono text-xs">Apply Filters</button>
  </form>

  @if ($users->isEmpty())
    <p class="text-sm text-[#9AA391]">No staff members found matching filters.</p>
  @else
    <div class="rounded-2xl bg-[#0E120C] border border-white/10 overflow-x-auto">
      <table class="staff-directory w-full text-left text-xs border-collapse">
        <thead>
          <tr class="border-b border-white/15 text-[#9AA391] font-mono uppercase">
            <th class="p-4">Name</th>
            <th class="p-4">Role</th>
            <th class="p-4">Status</th>
            <th class="p-4">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-white/10">
          @foreach ($users as $member)
            <tr>
              <td class="p-4">
                <div class="font-semibold">{{ $member->name }}</div>
                <div class="text-[#9AA391]">{{ $member->email }}</div>
              </td>
              <td class="p-4 font-mono text-[#D4F54F]">{{ $member->staff_title ?: ($roles[$member->staffRole()] ?? 'Staff') }}</td>
              <td class="p-4 font-mono">{{ $member->accountStatus()?->value ?? 'inactive' }}</td>
              <td class="p-4 flex flex-wrap gap-2">
                @if (\App\Support\PageAccess::visible('admin.staff.access-review'))<a href="{{ route('admin.staff.access-review', $member->id) }}" class="px-3 py-1.5 rounded-full border border-white/20 text-[#F2F5EC]">Manage access</a>@endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    {{ $users->links() }}
  @endif
</div>
@endsection
