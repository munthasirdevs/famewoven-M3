@extends('admin.layouts.app')

@section('title', 'General Settings')
@section('header_title', 'Workspace General Settings')

@section('content')
@php
  $starterValue = old('settings.work_starter_states', $pendingInputs['work_starter_states'] ?? $snapshot['work_starter_states']['value']);
  $starterArray = is_array($starterValue)
      ? $starterValue
      : array_filter(array_map('trim', explode(',', (string) $starterValue)));
  $val = static function (string $key) use ($pendingInputs, $snapshot) {
      $oldKey = 'settings.'.$key;
      if (old($oldKey) !== null) {
          return (string) old($oldKey);
      }
      if (array_key_exists($key, $pendingInputs)) {
          return is_array($pendingInputs[$key]) ? implode(',', $pendingInputs[$key]) : (string) $pendingInputs[$key];
      }
      return (string) ($snapshot[$key]['value'] ?? '');
  };
@endphp

<div class="space-y-8 text-[#F2F5EC]">

  <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-5 border-b border-white/10">
    <div>
      <div class="text-[11px] font-mono uppercase tracking-[0.2em] text-[#D4F54F]">Workspace Policy &amp; Configuration</div>
      <h2 class="font-head text-2xl font-bold text-[#F2F5EC] mt-1">General Settings Register</h2>
      <p class="text-sm text-[#9AA391] mt-1">Manage workspace identity, invoice defaults, formatting, workflow policies, quiet hours, privacy holds, and integrations with full revision audit.</p>
    </div>
    <div id="unsaved-banner" hidden class="px-4 py-2 rounded-full bg-amber-400/15 border border-amber-400/40 text-amber-200 text-xs font-mono">
      Unsaved changes pending
    </div>
  </div>

  {{-- Jump Navigation --}}
  <nav aria-label="Settings sections" class="flex flex-wrap gap-2">
    @foreach ($sections as $sectionKey => $sectionMeta)
      <a href="#section-{{ $sectionKey }}"
         class="px-3.5 py-1.5 rounded-full bg-[#0E120C] border border-white/15 text-xs font-mono text-[#F2F5EC] hover:border-[#D4F54F] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#D4F54F]">
        {{ $sectionMeta['title'] }}
      </a>
    @endforeach
    <a href="#revision-history"
       class="px-3.5 py-1.5 rounded-full bg-[#0E120C] border border-white/15 text-xs font-mono text-[#D4F54F] hover:border-[#D4F54F] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#D4F54F]">
      Revision History
    </a>
  </nav>

  @if (session('success'))
    <div role="status" class="rounded-2xl border border-[#D4F54F]/40 bg-[#D4F54F]/10 px-5 py-3.5 text-sm text-[#F2F5EC]">
      {{ session('success') }}
    </div>
  @endif

  @if ($errors->any())
    <div role="alert" class="rounded-2xl border border-red-400/40 bg-red-500/10 px-5 py-4 text-sm text-red-100">
      <div class="font-semibold mb-1">Please fix the validation errors below (saved settings remain unchanged):</div>
      <ul class="list-disc pl-5 space-y-1">
        @foreach ($errors->all() as $error)
          <li>{{ $error }}</li>
        @endforeach
      </ul>
    </div>
  @endif

  {{-- Conflict Resolution Panel (409) --}}
  @if (!empty($conflicts))
    <section aria-labelledby="conflict-heading" class="rounded-2xl border border-amber-400/50 bg-amber-500/10 p-6 space-y-4">
      <div>
        <span class="inline-block px-2.5 py-0.5 rounded bg-amber-400/20 text-amber-200 font-mono text-[11px] uppercase">409 Conflict Detected</span>
        <h3 id="conflict-heading" class="text-lg font-bold text-[#F2F5EC] mt-2">Another administrator updated one or more settings while you were editing.</h3>
        <p class="text-sm text-[#9AA391]">Conflicting fields were NOT overwritten. Non-conflicting edits you entered are preserved in the form below. Review current values and submit again if you intend to override.</p>
      </div>
      <div class="grid gap-3 md:grid-cols-2">
        @foreach ($conflicts as $c)
          <div class="rounded-xl bg-[#080A07] border border-white/15 p-4 text-xs space-y-1.5">
            <div class="font-semibold text-[#D4F54F]">{{ $c['label'] }} ({{ $c['key'] }})</div>
            <div class="text-[#9AA391]">Loaded v{{ $c['base_version'] }} vs Current v{{ $c['current_version'] }}</div>
            <div><span class="text-[#9AA391]">Current saved value:</span> <code class="text-[#F2F5EC]">{{ $c['current_value'] }}</code></div>
            <div><span class="text-[#9AA391]">Your proposed value:</span> <code class="text-amber-200">{{ $c['proposed_value'] }}</code></div>
          </div>
        @endforeach
      </div>
    </section>
  @endif

  {{-- High-Impact Confirmation Preview --}}
  @if (!empty($highImpactPreview))
    <section aria-labelledby="high-impact-heading" class="rounded-2xl border border-[#D4F54F]/50 bg-[#0E120C] p-6 space-y-4">
      <div>
        <span class="inline-block px-2.5 py-0.5 rounded bg-[#D4F54F]/20 text-[#D4F54F] font-mono text-[11px] uppercase">High-Impact Change Preview</span>
        <h3 id="high-impact-heading" class="text-lg font-bold text-[#F2F5EC] mt-2">Review downstream effects before applying</h3>
        @if (($remappedTasksCount ?? 0) > 0)
          <p class="text-sm text-amber-200 mt-1">{{ $remappedTasksCount }} open task(s) will be remapped according to your replacement status map.</p>
        @endif
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs border-collapse">
          <thead>
            <tr class="border-b border-white/15 text-[#9AA391] font-mono uppercase">
              <th class="py-2 pr-4">Setting</th>
              <th class="py-2 pr-4">Current</th>
              <th class="py-2 pr-4">Proposed</th>
              <th class="py-2">Impact Scope</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-white/10">
            @foreach ($highImpactPreview as $item)
              <tr>
                <td class="py-2.5 pr-4 font-medium text-[#F2F5EC]">{{ $item['label'] }}</td>
                <td class="py-2.5 pr-4 text-[#9AA391]">{{ $item['current_value'] }}</td>
                <td class="py-2.5 pr-4 text-[#D4F54F]">{{ $item['proposed_value'] }}</td>
                <td class="py-2.5 text-[#F2F5EC]">{{ $item['impact'] }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <form method="POST" action="{{ route('admin.settings.update') }}" class="flex flex-wrap items-center gap-3 pt-2">
        @csrf
        @method('PATCH')
        <input type="hidden" name="confirm_high_impact" value="1">
        <input type="hidden" name="reason" value="{{ $pendingReason }}">
        @foreach ($pendingInputs as $k => $v)
          @if (is_array($v))
            @foreach ($v as $sub)
              <input type="hidden" name="settings[{{ $k }}][]" value="{{ $sub }}">
            @endforeach
          @else
            <input type="hidden" name="settings[{{ $k }}]" value="{{ $v }}">
          @endif
        @endforeach
        @foreach (($pendingExpectedVersions ?: []) as $k => $ver)
          <input type="hidden" name="expected_versions[{{ $k }}]" value="{{ $ver }}">
        @endforeach
        @foreach (($pendingStatusReplacementMap ?: []) as $oldStatus => $targetStatus)
          <input type="hidden" name="status_replacement_map[{{ $oldStatus }}]" value="{{ $targetStatus }}">
        @endforeach
        <button type="submit"
                class="px-5 py-2.5 rounded-full bg-[#D4F54F] text-[#080A07] font-mono text-xs font-bold uppercase tracking-wider hover:bg-[#E7FF7A] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#D4F54F]">
          Confirm &amp; Apply Changes
        </button>
        <a href="{{ route('admin.settings.index') }}"
           class="px-4 py-2 rounded-full border border-white/20 text-xs font-mono text-[#9AA391] hover:text-[#F2F5EC]">
          Cancel Preview
        </a>
      </form>
    </section>
  @endif

  {{-- Main Configuration Form --}}
  <form id="general-settings-form" method="POST" action="{{ route('admin.settings.update') }}" class="space-y-8" data-unsaved-warning>
    @csrf
    @method('PATCH')

    @foreach ($snapshot as $key => $entry)
      <input type="hidden" name="expected_versions[{{ $key }}]" value="{{ $entry['version'] }}">
    @endforeach

    {{-- Section 1: Workspace Identity --}}
    <section id="section-identity" class="rounded-3xl bg-[#0E120C] border border-white/10 p-6 space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-white/10 pb-3">
        <div>
          <h3 class="text-lg font-bold text-[#F2F5EC]">{{ $sections['identity']['title'] }}</h3>
          <p class="text-xs text-[#9AA391]">{{ $sections['identity']['description'] }}</p>
        </div>
        <span class="text-[11px] font-mono text-[#9AA391]">v{{ $snapshot['brand_display_name']['version'] }}</span>
      </div>
      <div class="grid gap-5 md:grid-cols-2">
        <div>
          <label for="setting-brand_display_name" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Workspace display name</label>
          <input id="setting-brand_display_name" type="text" name="settings[brand_display_name]" value="{{ $val('brand_display_name') }}" maxlength="120" required
                 class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC] focus:border-[#D4F54F] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#D4F54F]">
          <p class="text-[11px] text-[#9AA391] mt-1">{{ $catalog['brand_display_name']['effect'] }}</p>
        </div>
        <div>
          <label for="setting-support_email" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Operations support email</label>
          <input id="setting-support_email" type="email" name="settings[support_email]" value="{{ $val('support_email') }}" maxlength="160" required
                 class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC] focus:border-[#D4F54F] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#D4F54F]">
          <p class="text-[11px] text-[#9AA391] mt-1">{{ $catalog['support_email']['effect'] }}</p>
        </div>
        <div class="md:col-span-2">
          <label for="setting-brand_tagline" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Workspace tagline</label>
          <input id="setting-brand_tagline" type="text" name="settings[brand_tagline]" value="{{ $val('brand_tagline') }}" maxlength="160"
                 class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC] focus:border-[#D4F54F] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#D4F54F]">
        </div>
      </div>
    </section>

    {{-- Section 2: Organization & Invoice Defaults --}}
    <section id="section-organization" class="rounded-3xl bg-[#0E120C] border border-white/10 p-6 space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-white/10 pb-3">
        <div>
          <h3 class="text-lg font-bold text-[#F2F5EC]">{{ $sections['organization']['title'] }}</h3>
          <p class="text-xs text-[#9AA391]">{{ $sections['organization']['description'] }}</p>
        </div>
        <span class="px-2.5 py-1 rounded bg-[#D4F54F]/15 text-[#D4F54F] font-mono text-[11px]">Issued invoices stay frozen</span>
      </div>
      <div class="grid gap-5 md:grid-cols-2">
        <div>
          <label for="setting-org_legal_name" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Legal entity name</label>
          <input id="setting-org_legal_name" type="text" name="settings[org_legal_name]" value="{{ $val('org_legal_name') }}" maxlength="160" required
                 class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC] focus:border-[#D4F54F]">
        </div>
        <div>
          <label for="setting-org_tax_id" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Tax / VAT registration ID</label>
          <input id="setting-org_tax_id" type="text" name="settings[org_tax_id]" value="{{ $val('org_tax_id') }}" maxlength="80"
                 class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC] focus:border-[#D4F54F]">
        </div>
        <div class="md:col-span-2">
          <label for="setting-org_address" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Organization billing address</label>
          <textarea id="setting-org_address" name="settings[org_address]" rows="2" maxlength="400" required
                    class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC] focus:border-[#D4F54F]">{{ $val('org_address') }}</textarea>
        </div>
        <div>
          <label for="setting-invoice_default_currency" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Default invoice currency</label>
          <select id="setting-invoice_default_currency" name="settings[invoice_default_currency]"
                  class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC] focus:border-[#D4F54F]">
            @foreach ($catalog['invoice_default_currency']['options'] as $opt)
              <option value="{{ $opt }}" @selected($val('invoice_default_currency') === $opt)>{{ $opt }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label for="setting-invoice_default_due_days" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Default invoice due days</label>
          <input id="setting-invoice_default_due_days" type="number" min="1" max="180" name="settings[invoice_default_due_days]" value="{{ $val('invoice_default_due_days') }}"
                 class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC] focus:border-[#D4F54F]">
        </div>
        <div>
          <label for="setting-invoice_default_terms" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Default payment terms</label>
          <input id="setting-invoice_default_terms" type="text" name="settings[invoice_default_terms]" value="{{ $val('invoice_default_terms') }}" maxlength="500" required
                 class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC] focus:border-[#D4F54F]">
        </div>
        <div>
          <label for="setting-invoice_footer_text" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Default invoice footer</label>
          <input id="setting-invoice_footer_text" type="text" name="settings[invoice_footer_text]" value="{{ $val('invoice_footer_text') }}" maxlength="400"
                 class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC] focus:border-[#D4F54F]">
        </div>
      </div>
    </section>

    {{-- Section 3: Locale, Timezone & Number Formatting --}}
    <section id="section-locale" class="rounded-3xl bg-[#0E120C] border border-white/10 p-6 space-y-5">
      <div class="border-b border-white/10 pb-3">
        <h3 class="text-lg font-bold text-[#F2F5EC]">{{ $sections['locale']['title'] }}</h3>
        <p class="text-xs text-[#9AA391]">{{ $sections['locale']['description'] }}</p>
      </div>
      <div class="grid gap-5 md:grid-cols-3">
        <div>
          <label for="setting-workspace_timezone" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Timezone</label>
          <select id="setting-workspace_timezone" name="settings[workspace_timezone]" data-format-input
                  class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
            @foreach (['UTC', 'America/New_York', 'America/Los_Angeles', 'Europe/London', 'Europe/Berlin', 'Asia/Dhaka', 'Asia/Tokyo'] as $tz)
              <option value="{{ $tz }}" @selected($val('workspace_timezone') === $tz)>{{ $tz }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label for="setting-date_format" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Date format</label>
          <select id="setting-date_format" name="settings[date_format]" data-format-input
                  class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
            @foreach ($catalog['date_format']['options'] as $opt)
              <option value="{{ $opt }}" @selected($val('date_format') === $opt)>{{ $opt }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label for="setting-locale_code" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Locale</label>
          <select id="setting-locale_code" name="settings[locale_code]"
                  class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
            @foreach ($catalog['locale_code']['options'] as $opt)
              <option value="{{ $opt }}" @selected($val('locale_code') === $opt)>{{ $opt }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label for="setting-number_thousands_separator" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Thousands separator</label>
          <select id="setting-number_thousands_separator" name="settings[number_thousands_separator]" data-format-input
                  class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
            <option value="," @selected($val('number_thousands_separator') === ',')>Comma (,)</option>
            <option value="." @selected($val('number_thousands_separator') === '.')>Dot (.)</option>
            <option value=" " @selected($val('number_thousands_separator') === ' ')>Space ( )</option>
          </select>
        </div>
        <div>
          <label for="setting-number_decimal_separator" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Decimal separator</label>
          <select id="setting-number_decimal_separator" name="settings[number_decimal_separator]" data-format-input
                  class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
            <option value="." @selected($val('number_decimal_separator') === '.')>Dot (.)</option>
            <option value="," @selected($val('number_decimal_separator') === ',')>Comma (,)</option>
          </select>
        </div>
        <div class="rounded-2xl bg-[#080A07] border border-[#D4F54F]/30 p-3.5 text-xs space-y-1">
          <div class="font-mono text-[#D4F54F] uppercase text-[10px]">Live Formatting Preview</div>
          <div>Stored raw DB figure: <code class="text-[#F2F5EC]">{{ $formattingPreview['raw_number'] }}</code></div>
          <div>Rendered display: <strong id="preview-number" class="text-[#F2F5EC]">{{ $formattingPreview['formatted_number'] }}</strong></div>
          <div>Timestamp (<span id="preview-tz">{{ $formattingPreview['timezone'] }}</span>): <strong id="preview-date" class="text-[#F2F5EC]">{{ $formattingPreview['local_sample'] }}</strong></div>
        </div>
      </div>
    </section>

    {{-- Section 4: Workflow Defaults --}}
    <section id="section-workflow" class="rounded-3xl bg-[#0E120C] border border-white/10 p-6 space-y-5">
      <div class="border-b border-white/10 pb-3">
        <h3 class="text-lg font-bold text-[#F2F5EC]">{{ $sections['workflow']['title'] }}</h3>
        <p class="text-xs text-[#9AA391]">{{ $sections['workflow']['description'] }}</p>
      </div>
      <div class="grid gap-5 md:grid-cols-2">
        <div>
          <span class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-2">Enabled starter states</span>
          <div class="flex flex-wrap gap-3">
            @foreach (['backlog' => 'Backlog', 'todo' => 'To do', 'in_progress' => 'In progress'] as $stateKey => $stateLabel)
              <label class="inline-flex items-center gap-2 px-3 py-2 rounded-xl bg-[#080A07] border border-white/15 text-xs cursor-pointer">
                <input type="checkbox" name="settings[work_starter_states][]" value="{{ $stateKey }}" @checked(in_array($stateKey, $starterArray, true))>
                <span>{{ $stateLabel }}</span>
              </label>
            @endforeach
          </div>
        </div>
        <div>
          <label for="setting-work_default_status" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Default initial status</label>
          <select id="setting-work_default_status" name="settings[work_default_status]"
                  class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
            @foreach (['backlog' => 'Backlog', 'todo' => 'To do', 'in_progress' => 'In progress'] as $stateKey => $stateLabel)
              <option value="{{ $stateKey }}" @selected($val('work_default_status') === $stateKey)>{{ $stateLabel }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label for="setting-work_auto_archive_days" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Auto-archive completed tasks (days)</label>
          <input id="setting-work_auto_archive_days" type="number" min="7" max="365" name="settings[work_auto_archive_days]" value="{{ $val('work_auto_archive_days') }}"
                 class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
        </div>
        <div class="flex items-center gap-3 pt-4">
          <input type="hidden" name="settings[work_require_review]" value="0">
          <input id="setting-work_require_review" type="checkbox" name="settings[work_require_review]" value="1" @checked($val('work_require_review') === '1')>
          <label for="setting-work_require_review" class="text-sm text-[#F2F5EC]">Require peer review before task completion by default</label>
        </div>
      </div>
      <div class="rounded-2xl bg-[#080A07] border border-white/10 p-4">
        <div class="text-xs font-mono uppercase text-[#9AA391] mb-2">Retired starter state replacement mapping (applies to open tasks if you uncheck a starter state)</div>
        <div class="grid gap-3 md:grid-cols-3">
          @foreach (['backlog' => 'If retiring Backlog', 'todo' => 'If retiring To do', 'in_progress' => 'If retiring In progress'] as $oldKey => $label)
            <div>
              <label for="replace-{{ $oldKey }}" class="block text-[11px] text-[#9AA391] mb-1">{{ $label }}</label>
              <select id="replace-{{ $oldKey }}" name="status_replacement_map[{{ $oldKey }}]"
                      class="w-full px-3 py-2 rounded-lg bg-[#0E120C] border border-white/15 text-xs text-[#F2F5EC]">
                <option value="">-- No replacement --</option>
                @foreach (['backlog' => 'Backlog', 'todo' => 'To do', 'in_progress' => 'In progress'] as $targetKey => $targetLabel)
                  @if ($targetKey !== $oldKey)
                    <option value="{{ $targetKey }}" @selected(($pendingStatusReplacementMap[$oldKey] ?? '') === $targetKey)>Map to {{ $targetLabel }}</option>
                  @endif
                @endforeach
              </select>
            </div>
          @endforeach
        </div>
      </div>
    </section>

    {{-- Section 5: Notifications & Quiet Hours --}}
    <section id="section-notifications" class="rounded-3xl bg-[#0E120C] border border-white/10 p-6 space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-white/10 pb-3">
        <div>
          <h3 class="text-lg font-bold text-[#F2F5EC]">{{ $sections['notifications']['title'] }}</h3>
          <p class="text-xs text-[#9AA391]">{{ $sections['notifications']['description'] }}</p>
        </div>
        <span class="px-2.5 py-1 rounded bg-[#D4F54F]/15 text-[#D4F54F] font-mono text-[11px]">Critical security alerts always bypass quiet hours</span>
      </div>
      <div class="grid gap-5 md:grid-cols-3">
        <div>
          <label for="setting-digest_frequency" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Digest frequency</label>
          <select id="setting-digest_frequency" name="settings[digest_frequency]"
                  class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
            @foreach ($catalog['digest_frequency']['options'] as $opt)
              <option value="{{ $opt }}" @selected($val('digest_frequency') === $opt)>{{ ucfirst($opt) }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label for="setting-quiet_hours_start" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Quiet hours start</label>
          <input id="setting-quiet_hours_start" type="text" name="settings[quiet_hours_start]" value="{{ $val('quiet_hours_start') }}" placeholder="22:00"
                 class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
        </div>
        <div>
          <label for="setting-quiet_hours_end" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Quiet hours end</label>
          <input id="setting-quiet_hours_end" type="text" name="settings[quiet_hours_end]" value="{{ $val('quiet_hours_end') }}" placeholder="07:00"
                 class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
        </div>
        <div>
          <label for="setting-task_reminder_lead_hours" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Task reminder lead (hours)</label>
          <input id="setting-task_reminder_lead_hours" type="number" min="1" max="168" name="settings[task_reminder_lead_hours]" value="{{ $val('task_reminder_lead_hours') }}"
                 class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
        </div>
        <div>
          <label for="setting-invoice_overdue_reminder_days" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Invoice overdue escalation (days)</label>
          <input id="setting-invoice_overdue_reminder_days" type="number" min="1" max="60" name="settings[invoice_overdue_reminder_days]" value="{{ $val('invoice_overdue_reminder_days') }}"
                 class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
        </div>
        <div class="flex items-center gap-3 pt-4">
          <input type="hidden" name="settings[quiet_hours_enabled]" value="0">
          <input id="setting-quiet_hours_enabled" type="checkbox" name="settings[quiet_hours_enabled]" value="1" @checked($val('quiet_hours_enabled') === '1')>
          <label for="setting-quiet_hours_enabled" class="text-sm text-[#F2F5EC]">Enforce quiet hours for routine alerts</label>
        </div>
      </div>
      <div class="rounded-xl bg-[#080A07] border border-white/10 p-3 text-xs text-[#9AA391] flex flex-wrap gap-4">
        <span>Routine digest status now: <strong class="text-[#F2F5EC]">{{ $routineNotificationNow['deliver_now'] ? 'Delivering' : 'Deferred (Quiet Hours)' }}</strong> — {{ $routineNotificationNow['reason'] }}</span>
        <span>Critical security alerts: <strong class="text-[#D4F54F]">Always Active</strong></span>
      </div>
    </section>

    {{-- Section 6: Limits --}}
    <section id="section-limits" class="rounded-3xl bg-[#0E120C] border border-white/10 p-6 space-y-5">
      <div class="border-b border-white/10 pb-3">
        <h3 class="text-lg font-bold text-[#F2F5EC]">{{ $sections['limits']['title'] }}</h3>
        <p class="text-xs text-[#9AA391]">{{ $sections['limits']['description'] }}</p>
      </div>
      <div class="grid gap-5 md:grid-cols-3">
        <div>
          <label for="setting-max_export_rows" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Max export rows (100 - 50,000)</label>
          <input id="setting-max_export_rows" type="number" min="100" max="50000" name="settings[max_export_rows]" value="{{ $val('max_export_rows') }}"
                 class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
        </div>
        <div>
          <label for="setting-max_upload_mb" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Max upload MB (1 - 100)</label>
          <input id="setting-max_upload_mb" type="number" min="1" max="100" name="settings[max_upload_mb]" value="{{ $val('max_upload_mb') }}"
                 class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
        </div>
        <div>
          <label for="setting-session_timeout_minutes" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Idle session limit (15 - 1,440 min)</label>
          <input id="setting-session_timeout_minutes" type="number" min="15" max="1440" name="settings[session_timeout_minutes]" value="{{ $val('session_timeout_minutes') }}"
                 class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC]">
        </div>
      </div>
    </section>

    <div class="sticky bottom-4 z-10 rounded-2xl bg-[#0E120C]/95 backdrop-blur border border-[#D4F54F]/30 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-2xl">
      <div class="flex-1">
        <label for="settings-change-reason" class="sr-only">Change reason</label>
        <input id="settings-change-reason" type="text" name="reason" value="{{ old('reason', $pendingReason) }}" maxlength="255"
               placeholder="Audit note (e.g., Q4 workspace terms update)"
               class="w-full px-4 py-2 rounded-xl bg-[#080A07] border border-white/20 text-xs text-[#F2F5EC]">
      </div>
      <button type="submit"
              class="px-6 py-2.5 rounded-full bg-[#D4F54F] text-[#080A07] font-mono text-xs font-bold uppercase tracking-wider hover:bg-[#E7FF7A] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#D4F54F]">
        Save General Settings
      </button>
    </div>
  </form>

  {{-- Section 7: Privacy Register & Shortening Proposals --}}
  <section id="section-privacy" class="rounded-3xl bg-[#0E120C] border border-white/10 p-6 space-y-5">
    <div id="privacy-register" class="border-b border-white/10 pb-3">
      <h3 class="text-lg font-bold text-[#F2F5EC]">{{ $sections['privacy']['title'] }}</h3>
      <p class="text-xs text-[#9AA391]">{{ $sections['privacy']['description'] }}</p>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs border-collapse">
        <thead>
          <tr class="border-b border-white/15 text-[#9AA391] font-mono uppercase">
            <th class="py-2 pr-4">Category</th>
            <th class="py-2 pr-4">Basis</th>
            <th class="py-2 pr-4">Current Window</th>
            <th class="py-2 pr-4">Records</th>
            <th class="py-2 pr-4">Legal / Active Holds</th>
            <th class="py-2">Propose Adjustment</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-white/10">
          @foreach ($privacyRegister as $catKey => $row)
            <tr>
              <td class="py-3 pr-4 font-medium text-[#F2F5EC]">{{ $row['label'] }}</td>
              <td class="py-3 pr-4 text-[#9AA391]">{{ $row['basis'] }}</td>
              <td class="py-3 pr-4 text-[#D4F54F] font-mono">{{ $row['current_days'] }}d (min {{ $row['min_days'] }}d)</td>
              <td class="py-3 pr-4">{{ $row['total_records'] }}</td>
              <td class="py-3 pr-4">{{ $row['holds_count'] }} preserved</td>
              <td class="py-3">
                <form method="POST" action="{{ route('admin.settings.privacy.propose') }}" class="flex flex-wrap items-center gap-2">
                  @csrf
                  <input type="hidden" name="data_category" value="{{ $catKey }}">
                  <input type="number" name="proposed_days" value="{{ $row['current_days'] }}" min="{{ $row['min_days'] }}" max="{{ $row['max_days'] }}" aria-label="Proposed days for {{ $row['label'] }}"
                         class="w-20 px-2.5 py-1.5 rounded-lg bg-[#080A07] border border-white/20 text-xs text-[#F2F5EC]">
                  <input type="text" name="reason" required placeholder="Governance reason" aria-label="Reason for {{ $row['label'] }}"
                         class="w-40 px-2.5 py-1.5 rounded-lg bg-[#080A07] border border-white/20 text-xs text-[#F2F5EC]">
                  <button type="submit"
                          class="px-3 py-1.5 rounded-full border border-[#D4F54F]/50 text-[#D4F54F] font-mono text-[11px] hover:bg-[#D4F54F]/15">
                    Submit
                  </button>
                </form>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>

    @if ($privacyProposals->isNotEmpty())
      <div class="space-y-2 pt-2">
        <div class="text-xs font-mono uppercase text-[#9AA391]">Recent Privacy Retention Proposals</div>
        <div class="grid gap-2 md:grid-cols-2">
          @foreach ($privacyProposals as $proposal)
            <div class="rounded-xl bg-[#080A07] border border-white/10 p-3 text-xs space-y-1">
              <div class="flex items-center justify-between">
                <span class="font-medium text-[#F2F5EC]">{{ $proposal->data_category }}: {{ $proposal->current_days }}d &rarr; {{ $proposal->proposed_days }}d</span>
                <span class="px-2 py-0.5 rounded bg-white/10 font-mono text-[10px] text-[#D4F54F]">{{ $proposal->status }}</span>
              </div>
              <div class="text-[#9AA391]">Previewed eligible records: {{ $proposal->affected_records_preview }} | Holds preserved: {{ $proposal->holds_preserved }}</div>
              <div class="text-[#9AA391]">Reason: {{ $proposal->reason }}</div>
            </div>
          @endforeach
        </div>
      </div>
    @endif
  </section>

  {{-- Section 8: Connected Services --}}
  <section id="section-connections" class="rounded-3xl bg-[#0E120C] border border-white/10 p-6 space-y-5">
    <div id="connected-services" class="border-b border-white/10 pb-3">
      <h3 class="text-lg font-bold text-[#F2F5EC]">{{ $sections['connections']['title'] }}</h3>
      <p class="text-xs text-[#9AA391]">{{ $sections['connections']['description'] }}</p>
    </div>
    <div class="grid gap-4 md:grid-cols-2">
      @foreach ($connections as $conn)
        <div class="rounded-2xl bg-[#080A07] border border-white/15 p-5 space-y-3">
          <div class="flex items-start justify-between gap-3">
            <div>
              <h4 class="font-bold text-sm text-[#F2F5EC]">{{ $conn->name }}</h4>
              <p class="text-xs text-[#9AA391] mt-0.5">{{ $conn->purpose }}</p>
            </div>
            <span class="px-2.5 py-0.5 rounded-full font-mono text-[10px] uppercase {{ $conn->status === 'connected' ? 'bg-[#D4F54F]/15 text-[#D4F54F]' : 'bg-white/10 text-[#9AA391]' }}">
              {{ $conn->status }}
            </span>
          </div>
          <dl class="text-xs space-y-1 text-[#9AA391]">
            <div>Account: <span class="text-[#F2F5EC]">{{ $conn->account_identity }}</span></div>
            <div>Scope: <span class="text-[#F2F5EC]">{{ $conn->permission_scope }}</span></div>
            <div>Credential: <code class="text-[#D4F54F]">{{ $conn->masked_secret }}</code></div>
            <div>Pending syncs: <strong class="text-[#F2F5EC]">{{ $conn->pending_sync_count }}</strong></div>
          </dl>
          @if ($conn->status === 'connected')
            <form method="POST" action="{{ route('admin.settings.connections.disconnect', $conn->id) }}">
              @csrf
              <button type="submit"
                      class="px-4 py-2 rounded-full border border-red-400/40 text-red-200 font-mono text-[11px] hover:bg-red-500/15">
                Disconnect Service
              </button>
            </form>
          @else
            <div class="text-xs text-amber-200">Syncing stopped safely on {{ optional($conn->disconnected_at)->format('Y-m-d H:i') }}. Pending sync queue paused ({{ $conn->pending_sync_count }}).</div>
          @endif
        </div>
      @endforeach
    </div>
  </section>

  {{-- Section 9: Revision History & Safe Rollback --}}
  <section id="revision-history" class="rounded-3xl bg-[#0E120C] border border-white/10 p-6 space-y-4">
    <div class="border-b border-white/10 pb-3">
      <h3 class="text-lg font-bold text-[#F2F5EC]">Settings Revision History &amp; Rollback</h3>
      <p class="text-xs text-[#9AA391]">Every General Settings mutation is versioned with actor, timestamp, and reason. Roll back any key cleanly.</p>
    </div>
    @if ($revisions->isEmpty())
      <p class="text-xs text-[#9AA391]">No setting revisions recorded yet.</p>
    @else
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs border-collapse">
          <thead>
            <tr class="border-b border-white/15 text-[#9AA391] font-mono uppercase">
              <th class="py-2 pr-3">Setting</th>
              <th class="py-2 pr-3">Ver</th>
              <th class="py-2 pr-3">Old &rarr; New</th>
              <th class="py-2 pr-3">Actor &amp; Reason</th>
              <th class="py-2 pr-3">Effective</th>
              <th class="py-2">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-white/10">
            @foreach ($revisions as $rev)
              <tr>
                <td class="py-2.5 pr-3 font-mono text-[#D4F54F]">{{ $rev->setting_key }}</td>
                <td class="py-2.5 pr-3 font-mono">v{{ $rev->version }}</td>
                <td class="py-2.5 pr-3">
                  <span class="text-[#9AA391]">{{ \Illuminate\Support\Str::limit((string) $rev->old_value, 32) }}</span>
                  &rarr;
                  <span class="text-[#F2F5EC]">{{ \Illuminate\Support\Str::limit((string) $rev->new_value, 32) }}</span>
                </td>
                <td class="py-2.5 pr-3 text-[#9AA391]">
                  {{ $rev->actor?->name ?? 'System' }} — {{ $rev->reason }}
                  @if ($rev->is_rollback)
                    <span class="ml-1 px-1.5 py-0.5 rounded bg-white/10 text-[10px]">Rollback</span>
                  @endif
                </td>
                <td class="py-2.5 pr-3 font-mono text-[#9AA391]">{{ optional($rev->effective_at)->format('Y-m-d H:i') }}</td>
                <td class="py-2.5">
                  <form method="POST" action="{{ route('admin.settings.rollback', $rev->revision_id) }}">
                    @csrf
                    <button type="submit"
                            class="px-3 py-1 rounded-full border border-white/20 text-[#F2F5EC] font-mono text-[11px] hover:border-[#D4F54F]">
                      Restore pre-v{{ $rev->version }}
                    </button>
                  </form>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>

</div>

@push('scripts')
<script>
(() => {
  const form = document.querySelector('form[data-unsaved-warning]');
  const banner = document.getElementById('unsaved-banner');
  let dirty = false;

  if (form && banner) {
    form.addEventListener('input', () => {
      dirty = true;
      banner.hidden = false;
    });
    form.addEventListener('change', () => {
      dirty = true;
      banner.hidden = false;
    });
    form.addEventListener('submit', () => {
      dirty = false;
    });
    window.addEventListener('beforeunload', (e) => {
      if (dirty) {
        e.preventDefault();
        e.returnValue = '';
      }
    });
  }

  const thousandsSel = document.getElementById('setting-number_thousands_separator');
  const decimalSel = document.getElementById('setting-number_decimal_separator');
  const tzSel = document.getElementById('setting-workspace_timezone');
  const previewNum = document.getElementById('preview-number');
  const previewTz = document.getElementById('preview-tz');

  const refreshPreview = () => {
    if (!thousandsSel || !decimalSel || !previewNum) return;
    const t = thousandsSel.value;
    const d = decimalSel.value;
    previewNum.textContent = '1' + t + '250' + d + '00';
    if (tzSel && previewTz) previewTz.textContent = tzSel.value;
  };

  document.querySelectorAll('[data-format-input]').forEach((el) => {
    el.addEventListener('change', refreshPreview);
  });
})();
</script>
@endpush
@endsection
