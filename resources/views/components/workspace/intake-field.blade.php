@props(['name', 'label', 'type' => 'text', 'required' => false, 'default' => ''])

@php
  $id = 'intake-'.$name;
  $value = old($name, $default);
  $value = is_scalar($value) ? (string) $value : '';
@endphp

<div>
  <label for="{{ $id }}" class="workspace-label">{{ $label }}</label>
  @if ($type === 'textarea')
    <textarea id="{{ $id }}" name="{{ $name }}" @required($required)
      @error($name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror
      {{ $attributes->class(['workspace-field w-full']) }}>{{ $value }}</textarea>
  @else
    <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ $value }}" @required($required)
      @error($name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror
      {{ $attributes->class(['workspace-field w-full']) }}>
  @endif
  @error($name)
    <p id="{{ $id }}-error" class="mt-1 text-sm text-red-300" role="alert">{{ $message }}</p>
  @enderror
</div>
