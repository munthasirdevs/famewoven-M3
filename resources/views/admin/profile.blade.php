@extends('admin.layouts.app')

@section('header_title', 'Account settings')

@section('title', 'Admin Profile — Famewoven Command')

@section('header')
<div class="flex items-center justify-between">
    <div>
        <p class="text-xs uppercase tracking-widest text-[#D4F54F] font-mono mb-1">Account & Security</p>
        <h1 class="text-2xl font-bold font-['Space_Grotesk'] text-white">Staff Profile</h1>
    </div>
    <div class="flex items-center gap-2">
        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-mono font-medium border
            @if($staffRole === 'super_admin') bg-purple-500/10 text-purple-300 border-purple-500/20
            @elseif($staffRole === 'admin') bg-lime-500/10 text-[#D4F54F] border-lime-500/20
            @elseif($staffRole === 'editor') bg-blue-500/10 text-blue-300 border-blue-500/20
            @else bg-zinc-500/10 text-zinc-300 border-zinc-500/20 @endif">
            <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
            {{ strtoupper(str_replace('_', ' ', $staffRole)) }}
        </span>
    </div>
</div>
@endsection

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Left Column: Details & Password Form -->
    <div class="lg:col-span-2 space-y-6">
        <!-- Profile Info Form -->
        <div class="workspace-panel p-6">
            <div class="flex items-center gap-3 mb-6 pb-4 border-b border-white/5">
                <div class="w-10 h-10 rounded-xl bg-[#D4F54F]/10 border border-[#D4F54F]/20 flex items-center justify-center text-[#D4F54F] font-bold">
                    {{ strtoupper(substr($user->name, 0, 1)) }}
                </div>
                <div>
                    <h2 class="text-base font-semibold text-white font-['Space_Grotesk']">Personal Details</h2>
                    <p class="text-xs text-white/50">Update your public staff identity and communications address</p>
                </div>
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

                <div class="flex justify-end pt-2">
                    <button type="submit" class="workspace-action workspace-action--primary">
                        Save Changes
                    </button>
                </div>
            </form>
        </div>

        <!-- Password Change Form -->
        <div class="workspace-panel p-6">
            <div class="flex items-center gap-3 mb-6 pb-4 border-b border-white/5">
                <div class="w-10 h-10 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-400">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                    </svg>
                </div>
                <div>
                    <h2 class="text-base font-semibold text-white font-['Space_Grotesk']">Security & Password</h2>
                    <p class="text-xs text-white/50">Ensure your account uses a strong passphrase minimum 15 characters</p>
                </div>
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

                <div class="flex justify-end pt-2">
                    <button type="submit" class="workspace-action">
                        Update Password
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Right Column: Account Metadata & Role Permissions -->
    <div class="space-y-6">
        <!-- Account Telemetry -->
        <div class="bg-[#0E120C]/80 border border-white/5 rounded-2xl p-6 backdrop-blur-sm">
            <h3 class="text-xs font-mono uppercase tracking-wider text-white/60 mb-4 pb-2 border-b border-white/5">Session & Audit Info</h3>
            <a href="{{ route(\App\Enums\Portal::Admin->routeName('security')) }}"
                class="mb-3 inline-flex min-h-[44px] items-center text-sm font-semibold text-[#D4F54F] underline underline-offset-4 focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#D4F54F]">
                Account security
            </a>
            
            <dl class="space-y-3 text-xs">
                <div>
                    <dt class="text-white/40 mb-1">Account Role</dt>
                    <dd class="text-white font-mono uppercase tracking-wider text-xs">{{ str_replace('_', ' ', $staffRole) }}</dd>
                </div>
                <div>
                    <dt class="text-white/40 mb-1">Status</dt>
                    <dd class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-xs font-mono {{ $user->status === 'active' ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20' : 'bg-red-500/10 text-red-400 border border-red-500/20' }}">
                        {{ ucfirst($user->status) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-white/40 mb-1">Member Since</dt>
                    <dd class="text-white font-mono">{{ $user->created_at->format('M d, Y') }} ({{ $user->created_at->diffForHumans() }})</dd>
                </div>
                <div>
                    <dt class="text-white/40 mb-1">Last Authentication</dt>
                    <dd class="text-white font-mono">
                        {{ $user->last_login_at ? $user->last_login_at->format('Y-m-d H:i:s') : 'First session' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-white/40 mb-1">Last Known IP</dt>
                    <dd class="text-white font-mono text-xs">{{ $user->last_login_ip ?? '127.0.0.1' }}</dd>
                </div>
            </dl>
        </div>

        <!-- Role Permissions Matrix Card -->
        <div class="bg-[#0E120C]/80 border border-white/5 rounded-2xl p-6 backdrop-blur-sm">
            <h3 class="text-xs font-mono uppercase tracking-wider text-white/60 mb-3 pb-2 border-b border-white/5">Your Privileges</h3>
            <ul class="space-y-2 text-xs">
                <li class="flex items-center gap-2 {{ $staffRole !== '' ? 'text-emerald-400' : 'text-white/30 line-through' }}">
                    <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>View Dashboard & Inquiries</span>
                </li>
                <li class="flex items-center gap-2 {{ in_array($staffRole, ['super_admin', 'admin', 'editor'], true) ? 'text-emerald-400' : 'text-white/30 line-through' }}">
                    <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>Update Lead & Creator Statuses</span>
                </li>
                <li class="flex items-center gap-2 {{ in_array($staffRole, ['super_admin', 'admin'], true) ? 'text-emerald-400' : 'text-white/30 line-through' }}">
                    <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>Export CSV Dossiers</span>
                </li>
                <li class="flex items-center gap-2 {{ in_array($staffRole, ['super_admin', 'admin'], true) ? 'text-emerald-400' : 'text-white/30 line-through' }}">
                    <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>View & Clear System Logs</span>
                </li>
                <li class="flex items-center gap-2 {{ in_array($staffRole, ['super_admin', 'admin'], true) ? 'text-emerald-400' : 'text-white/30 line-through' }}">
                    <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>Staff & User Administration</span>
                </li>
            </ul>
        </div>
    </div>
</div>
@endsection
