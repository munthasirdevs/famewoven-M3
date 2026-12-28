@extends('admin.layouts.app')

@section('title', 'User accounts')
@section('header_title', 'Staff Governance & Roles')

@section('content')
@include('admin.partials.dashboard-record-range', ['dateRange' => $dashboardDateRange, 'dateRangeAppliesToRecords' => false])
<div class="space-y-8">

  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
      <div class="label-caps text-[#D4F54F] mb-1">Workspace access</div>
      <h2 class="font-head text-2xl font-bold text-[#F2F5EC]">Team accounts</h2>
      <p class="text-xs text-[#9AA391] mt-1">Manage Admin and Staff accounts. Assign staff pages in the staff directory.</p>
    </div>
    <div class="flex flex-wrap items-center gap-3">
      @if (\App\Support\PageAccess::visible('admin.onboarding.index'))<a href="{{ route('admin.onboarding.index') }}" class="px-5 py-2.5 rounded-full border border-white/20 text-[#F2F5EC] font-semibold text-sm hover:border-[#D4F54F] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#D4F54F]">
        Review access requests
      </a>@endif
      @if ($invitationRoles)
      <button type="button" onclick="document.getElementById('invite-staff-dialog').showModal()"
        class="px-5 py-2.5 rounded-full bg-[#D4F54F] text-[#101210] font-mono text-xs font-bold uppercase tracking-wider hover:bg-[#F0FFB0] transition-colors flex items-center gap-2 shadow-lg shadow-[#D4F54F]/20">
        Invite staff member
      </button>
      @endif
    </div>
  </div>

  @if ($activeOnly)
    <div class="workspace-panel flex flex-wrap items-center justify-between gap-3">
      <p>Showing active staff.</p>
      @if (\App\Support\PageAccess::visible('admin.users.index'))<a class="workspace-action" href="{{ route('admin.users.index', $dashboardDateRange?->destinationParameters() ?? []) }}">Show all staff</a>@endif
    </div>
  @endif

  @if (old('email') !== null && $errors->any())
    <ul class="list-disc space-y-1 rounded-xl border border-red-500/30 bg-red-500/10 py-3 pl-8 pr-4 text-sm text-red-200" role="alert">
      @foreach ($errors->all() as $error)
        <li>{{ $error }}</li>
      @endforeach
    </ul>
  @endif

  @if ($invitationRoles)
  <dialog id="invite-staff-dialog" aria-labelledby="invite-staff-title"
    class="glass p-6 sm:p-8 rounded-3xl max-w-lg w-[calc(100%-2rem)] border border-white/10 bg-[#0E120C] text-[#F2F5EC] backdrop:bg-black/80">
      <div class="flex items-center justify-between mb-6 pb-3 border-b border-white/10">
        <div>
          <h3 id="invite-staff-title" class="font-head text-xl font-bold text-[#F2F5EC]">Invite staff member</h3>
          <p class="mt-1 text-sm text-[#9AA391]">The recipient must verify their email to accept the invitation.</p>
        </div>
      </div>

      <form action="{{ route('admin.users.store') }}" method="POST" class="space-y-4">
        @csrf
        <div>
          <label for="invite-name" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-2">Full name</label>
          <input id="invite-name" type="text" name="name" value="{{ old('email') !== null && is_string(old('name')) ? old('name') : '' }}" autocomplete="name" maxlength="255" required autofocus
            class="w-full px-4 py-2.5 bg-white/[0.04] border border-white/20 rounded-xl text-sm text-[#F2F5EC] focus:border-[#D4F54F] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#D4F54F]">
        </div>

        <div>
          <label for="invite-email" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-2">Work email</label>
          <input id="invite-email" type="email" name="email" value="{{ is_string(old('email')) ? old('email') : '' }}" autocomplete="email" maxlength="255" required
            class="w-full px-4 py-2.5 bg-white/[0.04] border border-white/20 rounded-xl text-sm text-[#F2F5EC] focus:border-[#D4F54F] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#D4F54F]">
        </div>

        <div>
          <label for="invite-role" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-2">Staff role</label>
          <select id="invite-role" name="role" required class="w-full px-4 py-2.5 bg-white/[0.04] border border-white/20 rounded-xl text-sm text-[#F2F5EC] focus:border-[#D4F54F] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#D4F54F]">
            @foreach ($invitationRoles as $key => $label)
              <option value="{{ $key }}" @selected(old('email') !== null && old('role') === $key) class="bg-[#101210]">{{ $label }}</option>
            @endforeach
          </select>
        </div>

        <div class="pt-4 flex items-center justify-end gap-3">
          <button type="button" onclick="document.getElementById('invite-staff-dialog').close()"
            class="px-4 py-2 rounded-xl text-xs font-mono text-[#9AA391] hover:text-white">
            Cancel
          </button>
          <button type="submit"
            class="px-6 py-2.5 rounded-full bg-[#D4F54F] text-[#101210] font-mono text-xs font-bold uppercase tracking-wider hover:bg-[#F0FFB0] transition-colors">
            Send invitation
          </button>
        </div>
      </form>
  </dialog>
  @endif

  @if (request()->query('action') === 'invite')
    <script data-open-staff-invitation>
      document.getElementById('invite-staff-dialog')?.showModal();
    </script>
  @endif

  <!-- Users Table -->
  <div class="glass rounded-3xl border border-white/10 overflow-hidden">
    <div class="overflow-x-auto" role="region" aria-label="Workspace users" tabindex="0">
      <table class="user-directory workspace-table w-full text-left border-collapse text-xs">
        <thead>
          <tr class="border-b border-white/[0.08] bg-white/[0.02] text-[#9AA391] font-mono uppercase tracking-wider">
            <th class="py-4 px-6">Name & Email</th>
            <th class="py-4 px-6">Assigned Role</th>
            <th class="py-4 px-6">Status</th>
            <th class="py-4 px-6">Last Login</th>
            <th class="py-4 px-6">Created</th>
            <th class="py-4 px-6 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-white/[0.06]">
          @foreach($users as $u)
          @php
            $staffRole = $u->staffRole();
            $roleColor = match ($staffRole) {
                'admin' => 'bg-[#D4F54F]/20 text-[#D4F54F] border border-[#D4F54F]/30',
                default => 'bg-white/10 text-[#9AA391]',
            };
          @endphp
          <tr class="hover:bg-white/[0.02] transition-colors">
            <td class="py-4 px-6">
              <div class="font-head font-bold text-sm text-[#F2F5EC]">{{ $u->name }}</div>
              <div class="font-mono text-[#9AA391] mt-0.5">{{ $u->email }}</div>
            </td>
            <td class="py-4 px-6">
              <span class="px-2.5 py-1 rounded-full text-[10px] font-mono uppercase font-bold tracking-wider {{ $roleColor }}">
                {{ $roles[$staffRole] ?? 'Unassigned' }}
              </span>
            </td>
            <td class="py-4 px-6">
              <span class="px-2.5 py-1 rounded-full text-[10px] font-mono uppercase font-bold tracking-wider {{ $u->isActive() ? 'bg-[#D4F54F]/10 text-[#D4F54F]' : 'bg-red-500/10 text-red-400' }}">
                {{ $u->accountStatus()?->label() ?? 'Unknown status' }}
              </span>
            </td>
            <td class="py-4 px-6 font-mono text-[#9AA391]">
              @if($u->last_login_at)
              {{ $u->last_login_at->format('M d, Y · h:i A') }}<br>
              <span class="text-[10px]">IP: {{ $u->last_login_ip }}</span>
              @else
              <span class="text-white/20">Never</span>
              @endif
            </td>
            <td class="py-4 px-6 font-mono text-[#9AA391]">
              {{ $u->created_at?->format('M d, Y') ?? 'Unknown' }}
            </td>
            <td class="py-4 px-6 text-right">
              <div class="flex items-center justify-end gap-2">
                @if (\App\Support\PageAccess::visible('admin.staff.access-review'))<a href="{{ route('admin.staff.access-review', $u->id) }}"
                  class="px-2.5 py-1 rounded-lg bg-white/5 hover:bg-white/10 text-[#D4F54F] hover:text-[#F0FFB0] text-xs font-mono transition-colors">
                  Sessions
                </a>@endif
                <!-- Edit button toggle -->
                <button onclick="document.getElementById('edit-user-{{ $u->id }}').classList.toggle('hidden')"
                  class="px-2.5 py-1 rounded-lg bg-white/5 hover:bg-white/10 text-[#9AA391] hover:text-[#F2F5EC] text-xs font-mono transition-colors">
                  Edit Role
                </button>

                @if($u->id !== auth()->id())
                <!-- Delete user -->
                <form action="{{ route('admin.users.destroy', $u->id) }}" method="POST" onsubmit="return confirm('Remove staff access for this account? Accounts with no other access will be deleted.');">
                  @csrf
                  @method('DELETE')
                  <button type="submit" class="p-1.5 rounded-lg text-red-400/80 hover:text-red-400 hover:bg-red-500/10 transition-colors" title="Remove staff access" aria-label="Remove staff access">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                  </button>
                </form>
                @endif
              </div>

              <!-- Edit User Modal -->
              <div id="edit-user-{{ $u->id }}" class="hidden fixed inset-0 z-50 bg-black/80 grid place-items-center p-4 text-left">
                <div class="glass p-8 rounded-3xl max-w-md w-full border border-white/10 relative">
                  <div class="flex items-center justify-between mb-6 pb-3 border-b border-white/10">
                    <div>
                      <div class="label-caps text-[#D4F54F] mb-1">Modify User</div>
                      <h3 class="font-head text-xl font-bold text-[#F2F5EC]">{{ $u->name }}</h3>
                    </div>
                    <button onclick="document.getElementById('edit-user-{{ $u->id }}').classList.add('hidden')" class="text-[#9AA391] hover:text-white">✕</button>
                  </div>

                  <form action="{{ route('admin.users.update', $u->id) }}" method="POST" class="space-y-4">
                    @csrf
                    @method('PATCH')
                    
                    <div>
                      <label class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-2">Full Name</label>
                      <input type="text" name="name" value="{{ $u->name }}" required class="w-full px-4 py-2.5 bg-white/[0.04] border border-white/10 rounded-xl text-xs text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
                    </div>

                    <div>
                      <label class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-2">Role</label>
                      <select name="role" class="w-full px-4 py-2.5 bg-white/[0.04] border border-white/10 rounded-xl text-xs font-mono text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
                        @foreach($roles as $key => $label)
                        <option value="{{ $key }}" @selected($staffRole === $key) class="bg-[#101210]">{{ $label }}</option>
                        @endforeach
                      </select>
                    </div>

                    <div>
                      <label class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-2">Account Status</label>
                      <select name="status" class="w-full px-4 py-2.5 bg-white/[0.04] border border-white/10 rounded-xl text-xs font-mono text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
                        @foreach ($u->accountStatus()?->staffOptions() ?? [] as $status)
                          <option value="{{ $status->value }}" @selected($u->status === $status->value) class="bg-[#101210]">{{ $status->label() }}</option>
                        @endforeach
                      </select>
                    </div>

                    <div class="pt-4 flex items-center justify-end gap-3">
                      <button type="button" onclick="document.getElementById('edit-user-{{ $u->id }}').classList.add('hidden')"
                        class="px-4 py-2 rounded-xl text-xs font-mono text-[#9AA391] hover:text-white">
                        Cancel
                      </button>
                      <button type="submit"
                        class="px-6 py-2.5 rounded-full bg-[#D4F54F] text-[#101210] font-mono text-xs font-bold uppercase tracking-wider hover:bg-[#F0FFB0] transition-colors">
                        Save Changes
                      </button>
                    </div>
                  </form>
                </div>
              </div>
            </td>
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>

    @if($users->hasPages())
    <div class="p-4 border-t border-white/[0.08]">
      {{ $users->links() }}
    </div>
    @endif
  </div>

</div>
@endsection
