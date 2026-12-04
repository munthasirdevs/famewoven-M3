<label class="invoice-sheet-field">
  <span>{{ $label }}</span>
  @if (isset($rows))
    <textarea class="workspace-field" id="draft-{{ $name }}" name="{{ $name }}" data-draft-field="{{ $name }}"
      rows="{{ $rows }}" maxlength="{{ $max }}">{{ "\n".($document[$name] ?? '') }}</textarea>
  @else
    <input class="workspace-field" id="draft-{{ $name }}" type="{{ $type ?? 'text' }}" name="{{ $name }}" data-draft-field="{{ $name }}"
      value="{{ $value ?? $document[$name] ?? '' }}"
      @isset($max) maxlength="{{ $max }}" @endisset
      @if (isset($suggestion)) data-invoice-number-suggestion="{{ $suggestion }}" @endif
      @if (isset($decimal)) inputmode="decimal" @endif>
  @endif
</label>
