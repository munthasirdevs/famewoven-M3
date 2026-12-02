@extends('admin.layouts.app')

@section('title', 'God Settings')
@section('header_title', 'Root System Governance (God Settings)')

@section('content')
<div class="space-y-8 text-[#F2F5EC]">

  <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-5 border-b border-white/10">
    <div>
      <div class="text-[11px] font-mono uppercase tracking-[0.2em] text-[#D4F54F]">Designated Owner Control Plane</div>
      <h2 class="font-head text-2xl font-bold text-[#F2F5EC] mt-1">God Settings</h2>
      <p class="text-sm text-[#9AA391] mt-1">
        @if ($ownersCount >= 2)
          Dual-Owner Governance active ({{ $ownersCount }} designated owners): proposals require a second owner's approval and immutable payload-hash lock.
        @else
          Sole-Owner Governance mode (1 designated owner): mutations require explicit acknowledgment and are sealed in the chained audit trail.
        @endif
      </p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
      <span class="px-3 py-1.5 rounded-full font-mono text-[11px] {{ $auditIntegrity['valid'] ? 'bg-[#D4F54F]/15 text-[#D4F54F] border border-[#D4F54F]/40' : 'bg-red-500/20 text-red-100 border border-red-400/60' }}">
        {{ $auditIntegrity['valid'] ? 'Audit Chain Verified ('.$auditIntegrity['total_events'].' events)' : 'AUDIT TAMPER DETECTED' }}
      </span>
      <a href="{{ route('admin.god-settings.audit.export') }}"
         class="px-4 py-1.5 rounded-full border border-white/20 text-xs font-mono text-[#F2F5EC] hover:border-[#D4F54F]">
        Export Audit CSV
      </a>
    </div>
  </div>

  @if (! $auditIntegrity['valid'])
    <div role="alert" class="rounded-2xl border-2 border-red-500 bg-red-500/15 px-6 py-4 text-sm text-red-100 space-y-1">
      <div class="font-mono text-xs uppercase font-bold text-red-200">TAMPER ALERT — Audit Chain Verification Failed</div>
      <p>{{ $auditIntegrity['reason'] }}</p>
    </div>
  @endif

  @if (session('success'))
    <div role="status" class="rounded-2xl border border-[#D4F54F]/40 bg-[#D4F54F]/10 px-5 py-3.5 text-sm text-[#F2F5EC]">
      {{ session('success') }}
    </div>
  @endif

  @if (session('error'))
    <div role="alert" class="rounded-2xl border border-red-400/40 bg-red-500/10 px-5 py-3.5 text-sm text-red-100">
      {{ session('error') }}
    </div>
  @endif

  @if ($errors->any())
    <div role="alert" class="rounded-2xl border border-red-400/40 bg-red-500/10 px-5 py-4 text-sm text-red-100">
      <ul class="list-disc pl-5 space-y-1">
        @foreach ($errors->all() as $error)
          <li>{{ $error }}</li>
        @endforeach
      </ul>
    </div>
  @endif

  {{-- Category 1: Platform Security & Auth Floor --}}
  <section id="platform-security" class="rounded-3xl bg-[#0E120C] border border-white/10 p-6 space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-white/10 pb-3">
      <div>
        <h3 class="text-lg font-bold">{{ $categories['platform_security']['title'] }}</h3>
        <p class="text-xs text-[#9AA391]">{{ $categories['platform_security']['description'] }}</p>
      </div>
      <span class="px-2.5 py-1 rounded bg-[#D4F54F]/15 text-[#D4F54F] font-mono text-[11px]">MFA Floor: {{ strtoupper($policies['mfa_enforcement_floor']) }} (Locked)</span>
    </div>
    <form method="POST" action="{{ route('admin.god-settings.propose') }}" class="grid gap-4 md:grid-cols-3">
      @csrf
      <input type="hidden" name="category" value="platform_security">
      <input type="hidden" name="change_type" value="policy_update">
      <input type="hidden" name="payload[mfa_enforcement_floor]" value="required">
      <div>
        <label for="god-password-min" class="block text-xs font-mono uppercase text-[#9AA391] mb-1">Password min length (&ge;12)</label>
        <input id="god-password-min" type="number" min="12" max="64" name="payload[password_min_length]" value="{{ $policies['password_min_length'] }}"
               class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
      </div>
      <div>
        <label for="god-session-max" class="block text-xs font-mono uppercase text-[#9AA391] mb-1">Session lifetime ceiling (15-1440 min)</label>
        <input id="god-session-max" type="number" min="15" max="1440" name="payload[max_session_lifetime_minutes]" value="{{ $policies['max_session_lifetime_minutes'] }}"
               class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
      </div>
      <div>
        <label for="god-lockout" class="block text-xs font-mono uppercase text-[#9AA391] mb-1">Lockout threshold (3-10)</label>
        <input id="god-lockout" type="number" min="3" max="10" name="payload[lockout_threshold]" value="{{ $policies['lockout_threshold'] }}"
               class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
      </div>
      <div class="md:col-span-2">
        <label for="god-sec-reason" class="block text-xs font-mono uppercase text-[#9AA391] mb-1">Governance reason</label>
        <input id="god-sec-reason" type="text" name="reason" required placeholder="Security policy update justification"
               class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
      </div>
      <div class="flex flex-col justify-end gap-2">
        @if ($ownersCount === 1)
          <label class="text-[11px] text-amber-200 flex items-center gap-1.5">
            <input type="checkbox" name="sole_owner_confirmed" value="1"> Acknowledge sole-owner execution
          </label>
        @endif
        <button type="submit" class="px-4 py-2 rounded-full bg-[#D4F54F] text-[#080A07] font-mono text-xs font-bold uppercase">
          Propose Security Floor Update
        </button>
      </div>
    </form>
  </section>

  {{-- Category 2: Secrets Rotation (Masked Only) --}}
  <section id="integrations-secrets" class="rounded-3xl bg-[#0E120C] border border-white/10 p-6 space-y-4">
    <div class="border-b border-white/10 pb-3">
      <h3 class="text-lg font-bold">{{ $categories['integrations_secrets']['title'] }}</h3>
      <p class="text-xs text-[#9AA391]">{{ $categories['integrations_secrets']['description'] }}</p>
    </div>
    <div class="grid gap-4 md:grid-cols-2">
      @foreach ($secrets as $secret)
        <div class="rounded-2xl bg-[#080A07] border border-white/15 p-4 space-y-3">
          <div class="flex items-center justify-between">
            <div>
              <div class="font-semibold text-sm">{{ $secret->label }}</div>
              <div class="text-xs font-mono text-[#D4F54F]">{{ $secret->masked_value }} (rot v{{ $secret->rotation_version }})</div>
            </div>
          </div>
          <form method="POST" action="{{ route('admin.god-settings.propose') }}" class="space-y-2">
            @csrf
            <input type="hidden" name="category" value="integrations_secrets">
            <input type="hidden" name="change_type" value="rotate_secret">
            <input type="hidden" name="payload[secret_key]" value="{{ $secret->secret_key }}">
            <input type="password" name="new_secret" required minlength="16" placeholder="New secret (&ge;16 chars, never logged)"
                   class="w-full px-3 py-2 rounded-lg bg-[#0E120C] border border-white/20 text-xs text-[#F2F5EC]">
            <input type="text" name="reason" required placeholder="Rotation reason"
                   class="w-full px-3 py-2 rounded-lg bg-[#0E120C] border border-white/20 text-xs text-[#F2F5EC]">
            @if ($ownersCount === 1)
              <label class="text-[11px] text-amber-200 flex items-center gap-1.5">
                <input type="checkbox" name="sole_owner_confirmed" value="1"> Acknowledge sole-owner rotation
              </label>
            @endif
            <button type="submit" class="px-4 py-1.5 rounded-full border border-[#D4F54F]/50 text-[#D4F54F] font-mono text-xs hover:bg-[#D4F54F]/15">
              Rotate Key
            </button>
          </form>
        </div>
      @endforeach
    </div>
  </section>

  {{-- Category 3: Scoped Maintenance & Feature Flags --}}
  <section id="feature-flags-maintenance" class="rounded-3xl bg-[#0E120C] border border-white/10 p-6 space-y-4">
    <div class="border-b border-white/10 pb-3">
      <h3 class="text-lg font-bold">{{ $categories['feature_flags_maintenance']['title'] }}</h3>
      <p class="text-xs text-[#9AA391]">{{ $categories['feature_flags_maintenance']['description'] }}</p>
    </div>
    <form method="POST" action="{{ route('admin.god-settings.propose') }}" class="grid gap-4 md:grid-cols-2">
      @csrf
      <input type="hidden" name="category" value="feature_flags_maintenance">
      <input type="hidden" name="change_type" value="policy_update">
      <div>
        <label for="god-maint-enabled" class="block text-xs font-mono uppercase text-[#9AA391] mb-1">Scoped Maintenance Mode</label>
        <select id="god-maint-enabled" name="payload[maintenance_enabled]" class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/20 text-sm">
          <option value="0" @selected($policies['maintenance_enabled'] === '0')>Disabled (Normal Operations)</option>
          <option value="1" @selected($policies['maintenance_enabled'] === '1')>Enabled (Scoped Hold)</option>
        </select>
      </div>
      <div>
        <label for="god-maint-scope" class="block text-xs font-mono uppercase text-[#9AA391] mb-1">Maintenance Scope</label>
        <select id="god-maint-scope" name="payload[maintenance_scope]" class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/20 text-sm">
          <option value="public" @selected($policies['maintenance_scope'] === 'public')>Public Marketing Routes Only</option>
          <option value="client_portal" @selected($policies['maintenance_scope'] === 'client_portal')>Client Portal Only</option>
          <option value="all_non_admin" @selected($policies['maintenance_scope'] === 'all_non_admin')>All Non-Admin Routes</option>
        </select>
      </div>
      <div>
        <label for="god-maint-msg" class="block text-xs font-mono uppercase text-[#9AA391] mb-1">Maintenance Banner Message</label>
        <input id="god-maint-msg" type="text" name="payload[maintenance_message]" value="{{ $policies['maintenance_message'] }}" maxlength="240"
               class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/20 text-sm">
      </div>
      <div>
        <label for="god-maint-reason" class="block text-xs font-mono uppercase text-[#9AA391] mb-1">Governance Reason</label>
        <input id="god-maint-reason" type="text" name="reason" required placeholder="Maintenance / flag toggle reason"
               class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/20 text-sm">
      </div>
      <div class="md:col-span-2 flex flex-wrap items-center justify-between gap-3">
        @if ($ownersCount === 1)
          <label class="text-[11px] text-amber-200 flex items-center gap-1.5">
            <input type="checkbox" name="sole_owner_confirmed" value="1"> Acknowledge sole-owner execution
          </label>
        @endif
        <button type="submit" class="px-5 py-2 rounded-full bg-[#D4F54F] text-[#080A07] font-mono text-xs font-bold uppercase">
          Propose Maintenance / Flags Change
        </button>
      </div>
    </form>
  </section>

  {{-- Category 4: Pending Retention Proposals from General Settings --}}
  <section id="retention-compliance" class="rounded-3xl bg-[#0E120C] border border-white/10 p-6 space-y-4">
    <div class="flex items-center justify-between border-b border-white/10 pb-3">
      <div>
        <h3 class="text-lg font-bold">{{ $categories['retention_compliance']['title'] }}</h3>
        <p class="text-xs text-[#9AA391]">{{ $categories['retention_compliance']['description'] }}</p>
      </div>
      <span class="px-2.5 py-1 rounded bg-[#D4F54F]/15 text-[#D4F54F] font-mono text-[11px]">Audit Logging Enforced (Locked)</span>
    </div>
    @if ($privacyProposals->isEmpty())
      <p class="text-xs text-[#9AA391]">No pending retention shortening proposals awaiting God approval.</p>
    @else
      <div class="space-y-3">
        @foreach ($privacyProposals as $p)
          <div class="rounded-xl bg-[#080A07] border border-white/15 p-4 flex flex-wrap items-center justify-between gap-4 text-xs">
            <div>
              <div class="font-bold text-[#F2F5EC]">{{ $p->data_category }}: {{ $p->current_days }}d &rarr; {{ $p->proposed_days }}d</div>
              <div class="text-[#9AA391]">Preview eligible: {{ $p->affected_records_preview }} | Holds preserved: {{ $p->holds_preserved }} — {{ $p->reason }}</div>
            </div>
            <form method="POST" action="{{ route('admin.god-settings.propose') }}" class="flex items-center gap-2">
              @csrf
              <input type="hidden" name="category" value="retention_compliance">
              <input type="hidden" name="change_type" value="approve_privacy_proposal">
              <input type="hidden" name="payload[workspace_privacy_proposal_id]" value="{{ $p->proposal_id }}">
              <input type="hidden" name="reason" value="Approve retention shortening proposal {{ $p->proposal_id }}">
              @if ($ownersCount === 1)
                <input type="hidden" name="sole_owner_confirmed" value="1">
              @endif
              <button type="submit" class="px-4 py-1.5 rounded-full bg-[#D4F54F] text-[#080A07] font-mono font-bold">
                Approve Shortening
              </button>
            </form>
          </div>
        @endforeach
      </div>
    @endif
  </section>

  {{-- Category 5: Backups & Isolated Restore Verification --}}
  <section id="backups-recovery" class="rounded-3xl bg-[#0E120C] border border-white/10 p-6 space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/10 pb-3">
      <div>
        <h3 class="text-lg font-bold">{{ $categories['backups_recovery']['title'] }}</h3>
        <p class="text-xs text-[#9AA391]">{{ $categories['backups_recovery']['description'] }}</p>
      </div>
      <form method="POST" action="{{ route('admin.god-settings.snapshots.store') }}" class="flex w-full min-w-0 flex-col items-stretch gap-2 sm:w-auto sm:flex-row sm:items-center">
        @csrf
        <input type="text" name="label" placeholder="Snapshot label" class="w-full min-w-0 px-3 py-1.5 rounded-xl bg-[#080A07] border border-white/20 text-xs">
        <button type="submit" class="w-full sm:w-auto px-4 py-1.5 rounded-full bg-[#D4F54F] text-[#080A07] font-mono text-xs font-bold">Capture Encrypted Snapshot</button>
      </form>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
      <div class="space-y-2">
        <div class="text-xs font-mono uppercase text-[#9AA391]">Captured Snapshots</div>
        @forelse ($snapshots as $snap)
          <div class="rounded-xl bg-[#080A07] border border-white/10 p-3 flex items-center justify-between gap-3 text-xs">
            <div>
              <div class="font-semibold">{{ $snap->label }}</div>
              <div class="text-[#9AA391] font-mono text-[10px]">{{ substr($snap->checksum_sha256, 0, 16) }}... | {{ $snap->invoice_count }} inv, {{ $snap->payment_count }} pay</div>
            </div>
            <form method="POST" action="{{ route('admin.god-settings.snapshots.dry-run', $snap->snapshot_id) }}">
              @csrf
              <button type="submit" class="px-3 py-1.5 rounded-full border border-[#D4F54F]/50 text-[#D4F54F] font-mono text-[11px]">Run Restore Dry-Run</button>
            </form>
          </div>
        @empty
          <p class="text-xs text-[#9AA391]">No backup snapshots captured yet.</p>
        @endforelse
      </div>
      <div class="space-y-2">
        <div class="text-xs font-mono uppercase text-[#9AA391]">Recent Restore Verification Dry-Runs</div>
        @forelse ($dryRuns as $run)
          <div class="rounded-xl bg-[#080A07] border border-white/10 p-3 text-xs space-y-1">
            <div class="flex items-center justify-between">
              <span class="font-mono {{ $run->passed ? 'text-[#D4F54F]' : 'text-red-300' }}">{{ $run->passed ? 'PASSED (0 duplicates)' : 'FAILED' }}</span>
              <span class="text-[#9AA391]">{{ optional($run->executed_at)->format('Y-m-d H:i') }}</span>
            </div>
            <p class="text-[#9AA391]">{{ $run->report_summary }}</p>
          </div>
        @empty
          <p class="text-xs text-[#9AA391]">No restore dry-runs executed yet.</p>
        @endforelse
      </div>
    </div>
  </section>

  {{-- Category 6: Owner Succession & Emergency Recovery --}}
  <section id="owner-succession" class="rounded-3xl bg-[#0E120C] border border-white/10 p-6 space-y-5">
    <div class="border-b border-white/10 pb-3">
      <h3 class="text-lg font-bold">{{ $categories['owner_succession_emergency']['title'] }}</h3>
      <p class="text-xs text-[#9AA391]">{{ $categories['owner_succession_emergency']['description'] }}</p>
    </div>
    <div class="grid gap-4 md:grid-cols-2">
      <div class="space-y-2">
        <div class="text-xs font-mono uppercase text-[#9AA391]">Active Designated Owners ({{ $ownersCount }})</div>
        @foreach ($owners as $owner)
          <div class="rounded-xl bg-[#080A07] border border-white/10 p-3 flex items-center justify-between text-xs">
            <div>
              <div class="font-semibold">{{ $owner->name }}</div>
              <div class="text-[#9AA391]">{{ $owner->email }}</div>
            </div>
            @if ($ownersCount > 1)
              <form method="POST" action="{{ route('admin.god-settings.propose') }}">
                @csrf
                <input type="hidden" name="category" value="owner_succession_emergency">
                <input type="hidden" name="change_type" value="owner_remove">
                <input type="hidden" name="payload[target_user_id]" value="{{ $owner->id }}">
                <input type="hidden" name="reason" value="Staged owner succession removal">
                <button type="submit" class="px-3 py-1 rounded-full border border-red-400/40 text-red-200 font-mono text-[11px]">Propose Removal</button>
              </form>
            @else
              <span class="px-2.5 py-1 rounded bg-white/10 font-mono text-[10px] text-[#9AA391]">Last Owner Protected</span>
            @endif
          </div>
        @endforeach
      </div>
      <div class="space-y-4">
        @if ($superAdminCandidates->isNotEmpty())
          <form method="POST" action="{{ route('admin.god-settings.propose') }}" class="rounded-xl bg-[#080A07] border border-white/10 p-4 space-y-2">
            @csrf
            <input type="hidden" name="category" value="owner_succession_emergency">
            <input type="hidden" name="change_type" value="owner_add">
            <div class="text-xs font-mono uppercase text-[#9AA391]">Promote Active Super Admin to Co-Owner</div>
            <select name="payload[target_user_id]" class="w-full px-3 py-2 rounded-lg bg-[#0E120C] border border-white/20 text-xs">
              @foreach ($superAdminCandidates as $cand)
                <option value="{{ $cand->id }}">{{ $cand->name }} ({{ $cand->email }})</option>
              @endforeach
            </select>
            <input type="text" name="reason" required placeholder="Succession reason" class="w-full px-3 py-2 rounded-lg bg-[#0E120C] border border-white/20 text-xs">
            @if ($ownersCount === 1)
              <input type="hidden" name="sole_owner_confirmed" value="1">
            @endif
            <button type="submit" class="px-4 py-1.5 rounded-full border border-[#D4F54F]/50 text-[#D4F54F] font-mono text-xs">Add Co-Owner</button>
          </form>
        @endif

        <form method="POST" action="{{ route('admin.god-settings.propose') }}" class="rounded-xl bg-[#080A07] border border-red-400/30 p-4 space-y-2">
          @csrf
          <input type="hidden" name="category" value="owner_succession_emergency">
          <input type="hidden" name="change_type" value="emergency_recover">
          <div class="text-xs font-mono uppercase text-red-200">Emergency Recovery Actions</div>
          <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="payload[revoke_non_owner_sessions]" value="1" checked> Revoke non-owner active sessions</label>
          <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="payload[rotate_signing_epoch]" value="1" checked> Advance auth signing epoch</label>
          <input type="text" name="reason" required placeholder="Incident reference / emergency justification" class="w-full px-3 py-2 rounded-lg bg-[#0E120C] border border-white/20 text-xs">
          @if ($ownersCount === 1)
            <label class="text-[11px] text-amber-200 flex items-center gap-1.5">
              <input type="checkbox" name="sole_owner_confirmed" value="1"> Confirm sole-owner emergency execution
            </label>
          @endif
          <button type="submit" class="px-4 py-1.5 rounded-full bg-red-500/80 text-white font-mono text-xs font-bold">Execute Emergency Containment</button>
        </form>
      </div>
    </div>
  </section>

  {{-- Proposal Queue (Two-Person Approval & Recoverable Failures) --}}
  <section id="god-proposals" class="rounded-3xl bg-[#0E120C] border border-white/10 p-6 space-y-4">
    <div class="border-b border-white/10 pb-3">
      <h3 class="text-lg font-bold">Change Proposals &amp; Hash-Locked Approval Queue</h3>
      <p class="text-xs text-[#9AA391]">Proposals lock their SHA-256 payload digest at submission and re-verify before execution.</p>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs border-collapse">
        <thead>
          <tr class="border-b border-white/15 text-[#9AA391] font-mono uppercase">
            <th class="py-2 pr-3">Summary</th>
            <th class="py-2 pr-3">Mode</th>
            <th class="py-2 pr-3">Status</th>
            <th class="py-2 pr-3">Payload Hash</th>
            <th class="py-2">Action</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-white/10">
          @forelse ($proposals as $prop)
            <tr>
              <td class="py-2.5 pr-3">
                <div class="font-medium">{{ $prop->summary }}</div>
                <div class="text-[#9AA391]">By {{ $prop->proposer?->name ?? 'Unknown' }} — {{ $prop->reason }}</div>
                @if ($prop->failure_reason)
                  <div class="text-red-300 mt-0.5">{{ $prop->failure_reason }}</div>
                @endif
              </td>
              <td class="py-2.5 pr-3 font-mono">{{ $prop->approval_mode }}</td>
              <td class="py-2.5 pr-3 font-mono text-[#D4F54F]">{{ $prop->status }}</td>
              <td class="py-2.5 pr-3 font-mono text-[#9AA391]">{{ substr($prop->proposal_hash, 0, 14) }}...</td>
              <td class="py-2.5">
                @if ($prop->status === 'pending_approval' && (int) $prop->proposed_by !== (int) auth()->id())
                  <form method="POST" action="{{ route('admin.god-settings.proposals.approve', $prop->proposal_id) }}">
                    @csrf
                    <button type="submit" class="px-3 py-1 rounded-full bg-[#D4F54F] text-[#080A07] font-mono font-bold">Approve &amp; Apply</button>
                  </form>
                @elseif (in_array($prop->status, ['approved', 'failed_recoverable'], true))
                  <form method="POST" action="{{ route('admin.god-settings.proposals.apply', $prop->proposal_id) }}">
                    @csrf
                    <button type="submit" class="px-3 py-1 rounded-full border border-[#D4F54F]/50 text-[#D4F54F] font-mono">{{ $prop->status === 'failed_recoverable' ? 'Retry Apply' : 'Apply' }}</button>
                  </form>
                @endif
              </td>
            </tr>
          @empty
            <tr><td colspan="5" class="py-4 text-[#9AA391]">No God change proposals logged yet.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

  {{-- Tamper-Evident Chained Audit Log --}}
  <section id="god-audit-chain" class="rounded-3xl bg-[#0E120C] border border-white/10 p-6 space-y-4">
    <div class="border-b border-white/10 pb-3">
      <h3 class="text-lg font-bold">Tamper-Evident Chained God Audit Trail</h3>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs border-collapse">
        <thead>
          <tr class="border-b border-white/15 text-[#9AA391] font-mono uppercase">
            <th class="py-2 pr-3">#</th>
            <th class="py-2 pr-3">Event</th>
            <th class="py-2 pr-3">Summary</th>
            <th class="py-2 pr-3">Actor</th>
            <th class="py-2">Entry Hash</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-white/10">
          @foreach ($auditEvents as $ev)
            <tr>
              <td class="py-2 pr-3 font-mono">{{ $ev->sequence_no }}</td>
              <td class="py-2 pr-3 font-mono text-[#D4F54F]">{{ $ev->event_type }}</td>
              <td class="py-2 pr-3">{{ $ev->summary }}</td>
              <td class="py-2 pr-3 text-[#9AA391]">{{ $ev->actor?->name ?? 'System' }}</td>
              <td class="py-2 font-mono text-[#9AA391]">{{ substr($ev->entry_hash, 0, 16) }}...</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </section>

</div>
@endsection
