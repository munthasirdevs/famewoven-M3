@extends('admin.layouts.app')

@section('header_title', 'Account settings')

@section('title', 'Profile & Security — Famewoven')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
  <!-- Left Column: Avatar, Profile Info, One-IP Lock, Password -->
  <div class="lg:col-span-2 space-y-5">
    @if ($errors->any())
      <div class="rounded-xl border border-red-500/35 bg-red-500/10 px-4 py-3 text-xs text-red-200" role="alert">
        <ul class="list-disc pl-4 space-y-1">
          @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
          @endforeach
        </ul>
      </div>
    @endif

    <!-- Profile Photo -->
    <section class="workspace-panel p-5">
      <div class="flex flex-wrap items-center justify-between gap-4 pb-4 mb-4 border-b border-white/5">
        <div class="flex items-center gap-3.5">
          @if ($user->avatarUrl())
            <img src="{{ $user->avatarUrl() }}" alt="{{ $user->name }}"
                 class="w-14 h-14 rounded-2xl object-cover border border-[#D4F54F]/35 bg-[#151b13]">
          @else
            <div class="w-14 h-14 rounded-2xl bg-[#D4F54F]/12 border border-[#D4F54F]/25 flex items-center justify-center text-[#D4F54F] font-bold text-base">
              {{ $user->initials() }}
            </div>
          @endif
          <div>
            <h2 class="text-sm font-semibold text-white font-['Space_Grotesk']">Profile Photo</h2>
            <p class="text-xs text-[#9AA391]">JPG, PNG, or WebP up to 2 MB. Shown in the sidebar and topbar.</p>
          </div>
        </div>
        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-mono border border-[#D4F54F]/25 bg-[#D4F54F]/10 text-[#D4F54F]">
          <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
          {{ strtoupper(str_replace('_', ' ', $staffRole ?: 'staff')) }}
        </span>
      </div>

      <div class="flex flex-wrap items-end justify-between gap-3">
        <form action="{{ route('admin.profile.avatar.update') }}" method="POST" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3 flex-1">
          @csrf
          <div class="min-w-0 flex-1">
            <label for="profile-avatar" class="workspace-label">Upload image</label>
            <input id="profile-avatar" type="file" name="avatar" accept="image/png,image/jpeg,image/webp" required
                   class="workspace-field w-full text-xs file:mr-3 file:py-1 file:px-3 file:rounded-lg file:border-0 file:bg-[#D4F54F] file:text-[#080A07] file:font-semibold file:text-xs">
          </div>
          <button type="submit" class="workspace-action workspace-action--primary">Upload Photo</button>
        </form>

        @if ($user->avatarUrl())
          <form action="{{ route('admin.profile.avatar.destroy') }}" method="POST">
            @csrf
            @method('DELETE')
            <button type="submit" class="workspace-action text-red-300 border-red-400/25 hover:border-red-400/50">Remove</button>
          </form>
        @endif
      </div>
    </section>

    <!-- Personal Details -->
    <section class="workspace-panel p-5">
      <div class="mb-4 pb-3 border-b border-white/5">
        <h2 class="text-sm font-semibold text-white font-['Space_Grotesk']">Personal Details</h2>
        <p class="text-xs text-[#9AA391]">Update your staff display name and sign-in email.</p>
      </div>

      <form action="{{ route('admin.profile.update') }}" method="POST" class="space-y-4">
        @csrf
        @method('PATCH')

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label for="profile-name" class="workspace-label">Display name</label>
            <input id="profile-name" type="text" name="name" value="{{ old('name', $user->name) }}" autocomplete="name" required
                   class="workspace-field w-full">
          </div>
          <div>
            <label for="profile-email" class="workspace-label">Email address</label>
            <input id="profile-email" type="email" name="email" value="{{ old('email', $user->email) }}" autocomplete="email" required
                   class="workspace-field w-full">
          </div>
        </div>

        <div class="flex justify-end">
          <button type="submit" class="workspace-action workspace-action--primary">Save Changes</button>
        </div>
      </form>
    </section>

    <!-- One-IP Login Security -->
    <section class="workspace-panel p-5" aria-labelledby="one-ip-heading">
      <div class="flex flex-wrap items-center justify-between gap-3 mb-4 pb-3 border-b border-white/5">
        <div>
          <h2 id="one-ip-heading" class="text-sm font-semibold text-white font-['Space_Grotesk']">One-IP Login Protection</h2>
          <p class="text-xs text-[#9AA391]">Sessions are bound to one IP per login. Optionally lock this account to a single trusted IP.</p>
        </div>
        <span class="px-2.5 py-1 rounded-full text-[11px] font-mono border {{ $user->allowed_login_ip ? 'border-[#D4F54F]/35 bg-[#D4F54F]/10 text-[#D4F54F]' : 'border-white/10 bg-white/[0.04] text-[#9AA391]' }}">
          {{ $user->allowed_login_ip ? 'Locked: ' . $user->allowed_login_ip : 'Any IP (Session Bound)' }}
        </span>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-end">
        <form action="{{ route('admin.profile.one-ip') }}" method="POST" class="space-y-3">
          @csrf
          @method('PATCH')
          <input type="hidden" name="action" value="lock_custom">
          <div>
            <label for="allowed-login-ip" class="workspace-label">Allowed IP / CIDR (Current: {{ $currentIp }})</label>
            <input id="allowed-login-ip" type="text" name="allowed_login_ip"
                   value="{{ old('allowed_login_ip', $user->allowed_login_ip ?? $currentIp) }}"
                   placeholder="{{ $currentIp }}" class="workspace-field w-full font-mono text-xs">
          </div>
          <div class="flex flex-wrap gap-2">
            <button type="submit" class="workspace-action workspace-action--primary">Save One-IP Lock</button>
            <button type="submit" name="action" value="lock_current" class="workspace-action">Lock to Current IP</button>
          </div>
        </form>

        @if ($user->allowed_login_ip)
          <form action="{{ route('admin.profile.one-ip') }}" method="POST" class="space-y-3">
            @csrf
            @method('PATCH')
            <input type="hidden" name="action" value="unlock">
            <div>
              <label for="unlock-ip-password" class="workspace-label">Confirm password to unlock IP restriction</label>
              <input id="unlock-ip-password" type="password" name="current_password" autocomplete="current-password" required
                     class="workspace-field w-full">
            </div>
            <button type="submit" class="workspace-action text-amber-300 border-amber-400/30">Unlock One-IP Restriction</button>
          </form>
        @endif
      </div>
    </section>

    <!-- Password Change -->
    <section class="workspace-panel p-5">
      <div class="mb-4 pb-3 border-b border-white/5">
        <h2 class="text-sm font-semibold text-white font-['Space_Grotesk']">Password</h2>
        <p class="text-xs text-[#9AA391]">Use a strong passphrase of at least 15 characters.</p>
      </div>

      <form action="{{ route('admin.profile.password') }}" method="POST" class="space-y-4">
        @csrf
        @method('PATCH')

        <div>
          <label for="profile-current-password" class="workspace-label">Current password</label>
          <input id="profile-current-password" type="password" name="current_password" autocomplete="current-password" required
                 class="workspace-field w-full">
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label for="profile-new-password" class="workspace-label">New password</label>
            <input id="profile-new-password" type="password" name="password" autocomplete="new-password" required minlength="15"
                   class="workspace-field w-full">
          </div>
          <div>
            <label for="profile-confirm-password" class="workspace-label">Confirm new password</label>
            <input id="profile-confirm-password" type="password" name="password_confirmation" autocomplete="new-password" required minlength="15"
                   class="workspace-field w-full">
          </div>
        </div>

        <div class="flex justify-end">
          <button type="submit" class="workspace-action">Update Password</button>
        </div>
      </form>
    </section>
  </div>

  <!-- Right Column: Session & Role Summary -->
  <div class="space-y-5">
    <section class="workspace-panel p-5">
      <h3 class="text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-3 pb-2 border-b border-white/5">Session &amp; Audit Info</h3>
      <a href="{{ route(\App\Enums\Portal::Admin->routeName('security')) }}"
         class="mb-3 inline-flex min-h-[40px] items-center text-xs font-semibold text-[#D4F54F] underline underline-offset-4">
        Account security &amp; active sessions &rarr;
      </a>

      <dl class="space-y-3 text-xs">
        <div>
          <dt class="text-white/40 mb-0.5">Account Role</dt>
          <dd class="text-white font-mono uppercase">{{ str_replace('_', ' ', $staffRole ?: 'staff') }}</dd>
        </div>
        <div>
          <dt class="text-white/40 mb-0.5">Status</dt>
          <dd class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-mono {{ $user->status === 'active' ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20' : 'bg-red-500/10 text-red-400 border border-red-500/20' }}">
            {{ ucfirst($user->status) }}
          </dd>
        </div>
        <div>
          <dt class="text-white/40 mb-0.5">Current Session IP</dt>
          <dd class="text-white font-mono">{{ $currentIp }}</dd>
        </div>
        <div>
          <dt class="text-white/40 mb-0.5">Last Known IP</dt>
          <dd class="text-white font-mono">{{ $user->last_login_ip ?? $currentIp }}</dd>
        </div>
        <div>
          <dt class="text-white/40 mb-0.5">One-IP Account Lock</dt>
          <dd class="text-white font-mono">{{ $user->allowed_login_ip ?? 'Not restricted (Session IP bound)' }}</dd>
        </div>
        <div>
          <dt class="text-white/40 mb-0.5">Member Since</dt>
          <dd class="text-white font-mono">{{ $user->created_at->format('M d, Y') }}</dd>
        </div>
      </dl>
    </section>

    <section class="workspace-panel p-5">
      <h3 class="text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-3 pb-2 border-b border-white/5">Role Permissions</h3>
      <ul class="space-y-2 text-xs">
        <li class="flex items-center gap-2 {{ $staffRole !== '' ? 'text-emerald-400' : 'text-white/30 line-through' }}">
          <span>&bull;</span><span>View Dashboard &amp; Inquiries</span>
        </li>
        <li class="flex items-center gap-2 {{ in_array($staffRole, ['super_admin', 'admin', 'editor'], true) ? 'text-emerald-400' : 'text-white/30 line-through' }}">
          <span>&bull;</span><span>Update Lead &amp; Creator Statuses</span>
        </li>
        <li class="flex items-center gap-2 {{ in_array($staffRole, ['super_admin', 'admin'], true) ? 'text-emerald-400' : 'text-white/30 line-through' }}">
          <span>&bull;</span><span>Export CSV Dossiers</span>
        </li>
        <li class="flex items-center gap-2 {{ in_array($staffRole, ['super_admin', 'admin'], true) ? 'text-emerald-400' : 'text-white/30 line-through' }}">
          <span>&bull;</span><span>System Logs &amp; IP Rules</span>
        </li>
        <li class="flex items-center gap-2 {{ in_array($staffRole, ['super_admin', 'admin'], true) ? 'text-emerald-400' : 'text-white/30 line-through' }}">
          <span>&bull;</span><span>Staff &amp; Role Administration</span>
        </li>
      </ul>
    </section>
  </div>
</div>
@endsection
