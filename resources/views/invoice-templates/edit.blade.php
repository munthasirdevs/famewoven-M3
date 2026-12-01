@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Edit '.$template['name'])
@section('header_title', 'Edit '.$template['name'])

@include('invoice-templates.styles')

@php
  $labelFields = ['title' => 'Document title', 'lines' => 'Line items heading', 'terms' => 'Terms heading'];
  $spacingOptions = ['compact' => 'Tight', 'standard' => 'Balanced', 'roomy' => 'Spacious'];
  $optionalFields = ['project_reference' => 'Project reference', 'service_period' => 'Service period', 'notes' => 'Notes'];
  $submitted = old('settings');
  $includedFields = is_array($submitted) ? ($submitted['optional_fields'] ?? []) : $settings['optional_fields'];
  $spacing = old('settings.spacing', $settings['spacing']);
  $terms = old('settings.terms', $settings['terms']);
@endphp

@section('content')
  <div class="template-workspace" data-portal-session-private>
    <div class="template-actions">
      <a class="template-link" href="{{ route('admin.invoice-templates.index') }}">Back to invoice templates</a>
      <p class="template-muted">{{ $baseRevision === 0 ? 'Editing from the default layout' : 'Editing from published revision '.$baseRevision }}</p>
    </div>

    <form class="workspace-panel template-stack" method="POST" action="{{ route('admin.invoice-templates.preview.store', ['layout' => $template['layout']]) }}"
      aria-labelledby="template-design-heading" data-invoice-template-edit>
      @csrf
      <input type="hidden" name="base_revision" value="{{ $baseRevision }}">
      <h2 id="template-design-heading">Design settings</h2>

      @if ($errors->any())
        <div class="template-errors template-error" role="alert">
          <p>Review these settings before previewing.</p>
          <ul>
            @foreach ($errors->all() as $error)
              <li>{{ $error }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      <fieldset class="template-fieldset">
        <legend>Labels</legend>
        <div class="template-grid">
          @foreach ($labelFields as $field => $label)
            @php
              $labelValue = old('settings.labels.'.$field, $settings['labels'][$field]);
            @endphp
            <div>
              <label class="workspace-label" for="template-label-{{ $field }}">{{ $label }}</label>
              <input class="workspace-field" id="template-label-{{ $field }}" name="settings[labels][{{ $field }}]" type="text" required maxlength="60"
                value="{{ is_string($labelValue) ? $labelValue : '' }}"
                @error('settings.labels.'.$field) aria-invalid="true" aria-describedby="template-label-{{ $field }}-error" @enderror>
              @error('settings.labels.'.$field)
                <p class="template-error" id="template-label-{{ $field }}-error">{{ $message }}</p>
              @enderror
            </div>
          @endforeach
        </div>
      </fieldset>

      <div>
        <label class="workspace-label" for="template-spacing">Spacing</label>
        <select class="workspace-field" id="template-spacing" name="settings[spacing]" required
          @error('settings.spacing') aria-invalid="true" aria-describedby="template-spacing-error" @enderror>
          <option value="">Choose spacing</option>
          @foreach ($spacingOptions as $key => $name)
            <option value="{{ $key }}" @selected($spacing === $key)>{{ $name }}</option>
          @endforeach
        </select>
        @error('settings.spacing')
          <p class="template-error" id="template-spacing-error">{{ $message }}</p>
        @enderror
      </div>

      <div>
        <label class="workspace-label" for="template-terms">Terms text</label>
        <textarea class="workspace-field template-terms-input" id="template-terms" name="settings[terms]" rows="4" maxlength="1500"
          @error('settings.terms') aria-invalid="true" aria-describedby="template-terms-error" @enderror>{{ is_string($terms) ? $terms : '' }}</textarea>
        @error('settings.terms')
          <p class="template-error" id="template-terms-error">{{ $message }}</p>
        @enderror
      </div>

      <fieldset class="template-fieldset" aria-describedby="template-optional-help">
        <legend>Optional fields</legend>
        <p class="template-muted" id="template-optional-help">Required invoice fields and amounts appear in every layout.</p>
        @foreach ($optionalFields as $field => $label)
          <label class="template-check">
            <input type="checkbox" name="settings[optional_fields][]" value="{{ $field }}" @checked(is_array($includedFields) && in_array($field, $includedFields, true))>
            <span>{{ $label }}</span>
          </label>
        @endforeach
      </fieldset>

      <div class="template-actions">
        <button class="workspace-action workspace-action--primary" type="submit">Preview revision</button>
      </div>
    </form>
  </div>
@endsection
