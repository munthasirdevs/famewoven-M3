@props(['name', 'label', 'type' => 'text', 'options' => [], 'initial' => '', 'required' => false, 'wide' => false])
@php($value = old($name, $initial))
<label @class(['brief-field', 'brief-wide' => $wide])>
  <span>{{ $label }} @if (!$required)<small>Optional</small>@endif</span>
  @if ($type === 'select')
    <select name="{{ $name }}" @required($required) aria-describedby="error-{{ $name }}" {{ $attributes }}>
      @foreach($options as $key => $title)
        <option value="{{ $key }}" @selected($value === $key)>{{ $title }}</option>
      @endforeach
    </select>
  @elseif ($type === 'textarea')
    <textarea name="{{ $name }}" @required($required) aria-describedby="error-{{ $name }}" {{ $attributes }}>{{ is_string($value) ? $value : '' }}</textarea>
  @else
    <input name="{{ $name }}" type="{{ $type }}" value="{{ is_scalar($value) ? $value : '' }}" @required($required) aria-describedby="error-{{ $name }}" {{ $attributes }}>
  @endif
  <small data-field-error id="error-{{ $name }}">{{ $errors->first($name) }}</small>
</label>
