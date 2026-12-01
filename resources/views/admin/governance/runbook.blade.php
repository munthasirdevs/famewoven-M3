@extends('admin.layouts.app')

@section('title', 'Operations, Quarantine & Recovery Runbook')

@section('content')
<div class="space-y-6">
    <div class="border-b border-[#1E241B] pb-4">
        <h1 class="text-2xl font-semibold text-[#F2F5EC]">Operations, Quarantine &amp; Recovery Runbook</h1>
        <p class="mt-1 text-sm text-[#9AA391]">Private file quarantine storage ({{ number_format($storageUsed / 1024, 1) }} KB / 512,000 KB), alert monitoring, backup verification, DPAs, and transparent presence disclosures.</p>
    </div>

    @if(session('status'))
        <div class="rounded-lg border border-[#D4F54F]/40 bg-[#141A10] px-4 py-2.5 text-sm text-[#D4F54F]">{{ session('status') }}</div>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-5 space-y-3">
            <h2 class="text-sm font-medium text-[#F2F5EC]">Backup &amp; Incident Preparation Checklist</h2>
            <p class="text-xs text-[#9AA391]">Daily encrypted snapshots cover database records, private storage binaries, RBAC rules, and verified SHA-256 table counts. Restores test first into an isolated staging environment with revoked links &amp; retention deletions re-applied.</p>
            <form method="POST" action="{{ route('admin.governance.backups.verify') }}" class="space-y-2">
                @csrf
                <input name="backup_label" type="text" required placeholder="Backup label (e.g. Daily-2026-12-01)" class="w-full rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-xs text-[#F2F5EC]">
                <input name="scope_summary" type="text" value="DB + Private Quarantine Files + RBAC" required class="w-full rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-xs text-[#F2F5EC]">
                <input name="storage_location" type="text" value="encrypted-offsite-vault/primary" required class="w-full rounded border border-[#262E22] bg-[#080A07] px-2.5 py-1.5 text-xs text-[#F2F5EC]">
                <label class="flex items-center gap-2 text-xs text-[#9AA391]">
                    <input type="checkbox" name="restore_tested" value="1"> Isolated Restore Verified
                </label>
                <button type="submit" class="rounded bg-[#D4F54F] px-3 py-1.5 text-xs font-semibold text-[#080A07]">Log Verification</button>
            </form>
        </div>

        <div class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-5 space-y-3">
            <h2 class="text-sm font-medium text-[#F2F5EC]">Privacy, Presence &amp; Retention Governance</h2>
            <ul class="space-y-1.5 text-xs text-[#9AA391]">
                <li>&bull; <strong>Presence Transparency:</strong> Tracks explicit active session heartbeat only — zero keystroke logging, camera capture, screenshots, or GPS tracking.</li>
                <li>&bull; <strong>Subprocessors &amp; Transfers:</strong> Hosting, email delivery, and payment verification providers operate under signed Data Processing Agreements; disconnects halt downstream feeds without data corruption.</li>
                <li>&bull; <strong>Exports Notice:</strong> Expiring links self-destruct after 24h; downloaded local files cannot be remotely erased from recipients' devices.</li>
                <li>&bull; Public policies: <a href="{{ route('legal.privacy') }}" class="text-[#D4F54F] underline">Privacy Notice</a> &middot; <a href="{{ route('legal.terms') }}" class="text-[#D4F54F] underline">Service Terms</a></li>
            </ul>
        </div>
    </div>

    <div class="rounded-xl border border-[#1E241B] bg-[#0E120C] p-5">
        <h2 class="text-sm font-medium text-[#F2F5EC] mb-2">Verified Backups &amp; Operational Alerts</h2>
        <div class="grid gap-4 lg:grid-cols-2 text-xs">
            <ul class="space-y-1.5">
                @foreach($backups as $b)
                    <li class="border-b border-[#1E241B] pb-1 text-[#F2F5EC]">{{ $b->backup_label }} &mdash; {{ $b->status }} ({{ substr($b->checksum_sha256, 0, 12) }}...)</li>
                @endforeach
            </ul>
            <ul class="space-y-1.5">
                @foreach($alerts as $a)
                    <li class="border-b border-[#1E241B] pb-1 text-[#F2F5EC]">[{{ strtoupper($a->severity) }}] {{ $a->title }} ({{ $a->status }})</li>
                @endforeach
            </ul>
        </div>
    </div>
</div>
@endsection
