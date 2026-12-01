@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Availability settings')
@section('header_title', 'Availability settings')

@include('admin.work.styles')

@php
  $selected = old('availability', $availability);
@endphp

@section('content')
  <div class="work-page" data-portal-session-private data-work-presence-settings>
    <div class="work-actions">
      <a class="work-link" href="{{ route('admin.work.index') }}">Back to projects</a>
    </div>
    @if (session()->has('workStatus'))
      <p class="workspace-panel" role="status" data-work-feedback>{{ session('workStatus') }}</p>
    @endif
    <section class="workspace-panel work-stack" aria-labelledby="work-self-availability-heading">
      <h2 id="work-self-availability-heading">Self-reported availability</h2>
      <p>Choose a status to share alongside your approximate connection status.</p>
      <form class="work-stack" method="POST" action="{{ route('admin.work.presence.save') }}" data-work-presence-settings-form>
        @csrf
        @method('PATCH')
        <div>
          <label class="workspace-label" for="work-manual-availability">Your availability</label>
          <select class="workspace-field" id="work-manual-availability" name="availability"
            @error('availability') aria-invalid="true" aria-describedby="work-availability-error" @enderror>
            <option value="" @selected(! is_string($selected) || ! array_key_exists($selected, $availabilityChoices))>No self-reported availability</option>
            @foreach ($availabilityChoices as $value => $label)
              <option value="{{ $value }}" @selected($selected === $value)>{{ $label }}</option>
            @endforeach
          </select>
          @error('availability')
            <p class="work-error" id="work-availability-error" role="alert">{{ $message }}</p>
          @enderror
        </div>
        <div class="work-actions">
          <button class="workspace-action" type="submit">Save availability</button>
        </div>
      </form>
    </section>
    <section class="workspace-panel work-stack" aria-labelledby="work-availability-information-heading">
      <h2 id="work-availability-information-heading">How availability is shown</h2>
      <p>Work keeps the latest connection check and interaction reported while a Work page is visible. The interaction signal shows whether you clicked, moved focus, or submitted a form since the last check.</p>
      <p>Project owners and administrators with project access can see your availability if you own the project or are assigned to or reviewing its active tasks.</p>
    </section>
  </div>
@endsection
