@php
  $editing = isset($dashboard) && $dashboard;
  $profile = $creator ?? null;
  $topics = $profile?->topics ?? [];
  $custom = collect($topics)->first(fn ($topic) => str_starts_with($topic, 'Other: '));
  $contact = $profile?->preferred_contact ?? 'Email';
  $otherContact = str_starts_with($contact, 'Other: ');
@endphp
<fieldset class="creator-section" id="creator-profile">
  <legend><span>01</span>Your creator profile</legend>
  <div class="brief-grid">
    <x-brief-field name="name" label="Your name or creator name" :initial="$profile?->name ?? ($editing ? auth()->user()->name : '')" autocomplete="name" required maxlength="255" />
    <x-brief-field name="handle" label="X handle" :initial="$profile?->handle" placeholder="@yourhandle" required maxlength="255" autocapitalize="none" />
    <x-brief-field name="profile_link" label="Profile link" type="url" :initial="$profile?->profile_link" placeholder="https://x.com/…" maxlength="500" />
    <x-brief-field name="follower_count" label="Followers on X" type="number" :initial="$profile?->follower_count" required min="0" max="1000000000" inputmode="numeric" />
    <fieldset class="brief-wide brief-topics">
      <legend>What do you post about? <small>Optional</small></legend>
      @foreach (['AI', 'SaaS', 'Design and creative tools', 'Startups', 'Productivity'] as $topic)
        <label><input type="checkbox" name="topics[]" value="{{ $topic }}" @checked(in_array($topic, (array) old('topics', session()->hasOldInput() ? [] : $topics), true))><span>{{ $topic }}</span></label>
      @endforeach
    </fieldset>
    <x-brief-field name="topics_other" label="Other topics" :initial="$custom ? substr($custom, 7) : ''" wide maxlength="255" placeholder="For example, developer tools" />
  </div>
</fieldset>
<fieldset class="creator-section" id="creator-contact">
  <legend><span>02</span>How we reach you</legend>
  <div class="brief-grid">
    @if ($editing)
      <div class="brief-field"><span>Account email</span><strong>{{ auth()->user()->email }}</strong></div>
    @else
      <x-brief-field name="email" label="Email address" type="email" autocomplete="email" required maxlength="255" />
    @endif
    <x-brief-field name="preferred_contact" label="Preferred contact" type="select" required :initial="$otherContact ? 'Other' : $contact" :options="['Email'=>'Email', 'X DM'=>'X direct message', 'Other'=>'Other']" />
    <x-brief-field name="preferred_contact_other" label="Other contact method" :initial="$otherContact ? substr($contact, 7) : ''" placeholder="For example, Telegram" maxlength="93" />
    <x-brief-field name="alternate_contact" label="Alternate contact" :initial="$profile?->alternate_contact" maxlength="255" />
    <x-brief-field name="availability" label="Availability" type="select" :initial="$profile?->availability" :options="[''=>'Choose availability','Open now'=>'Available now','In the next month'=>'Next month','Depends on the brief'=>'Depends on the brief']" />
  </div>
</fieldset>
<fieldset class="creator-section" id="creator-rates">
  <legend><span>03</span>Formats and rates</legend>
  <p id="creator-rate-help">Drag a slider or type an exact price. Leave it blank to quote per brief. Zero means free.</p>
  <div class="brief-grid">
    <x-brief-field name="rate_currency" label="Currency" :initial="$profile?->rate_currency ?? 'USD'" maxlength="20" wide />
    <div class="brief-wide rate-list">
      @foreach (['dedicated_post'=>'Dedicated post', 'thread'=>'Thread', 'quote_post'=>'Quote post', 'repost'=>'Repost'] as $key => $format)
        @php
          $field = 'rate_'.$key;
          $value = old($field, $profile?->{$field});
        @endphp
        <div class="rate-row" data-rate>
          <label for="{{ $field }}">{{ $format }}</label>
          <div class="rate-value">
            <span data-currency aria-hidden="true"></span>
            <input type="number" id="{{ $field }}" name="{{ $field }}" value="{{ is_numeric($value) ? $value : '' }}"
              min="0" max="9999999" step="0.01" inputmode="decimal" placeholder="Quote" aria-describedby="creator-rate-help error-{{ $field }}">
          </div>
          <input type="range" min="0" max="500" value="0" step="0.01" aria-label="Adjust {{ strtolower($format) }} rate" data-rate-slider hidden>
          <button type="button" data-clear-rate aria-label="Clear {{ strtolower($format) }} rate" hidden>Clear</button>
          <small data-field-error id="error-{{ $field }}">{{ $errors->first($field) }}</small>
        </div>
      @endforeach
    </div>
    <x-brief-field name="rate_notes" label="Packages or rate notes" :initial="$profile?->rate_notes" type="textarea" rows="3" maxlength="2000" wide />
  </div>
</fieldset>
@push('styles')
  <link rel="stylesheet" href="{{ asset('css/creator.css') }}?v={{ filemtime(public_path('css/creator.css')) }}">
@endpush
@push('scripts')
  <script defer src="{{ asset('js/creator-rates.js') }}?v={{ filemtime(public_path('js/creator-rates.js')) }}"></script>
@endpush
