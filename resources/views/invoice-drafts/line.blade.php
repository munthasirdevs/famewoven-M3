<li class="invoice-editor-line" data-draft-line @if ($item['id'] !== '') data-line-id="{{ $item['id'] }}" @endif>
  <fieldset class="draft-fieldset">
    <legend class="sr-only" data-line-title>Line item {{ $number }}</legend>
    <div class="invoice-editor-line-fields">
      <label class="invoice-sheet-field">
        <span>Description</span>
        <textarea class="workspace-field" data-line-field="description" maxlength="1000" rows="2">{{ "\n".$item['description'] }}</textarea>
      </label>
      <label class="invoice-sheet-field">
        <span>Qty</span>
        <input class="workspace-field" type="text" inputmode="decimal" data-line-field="quantity" maxlength="19" value="{{ $item['quantity'] }}">
      </label>
      <label class="invoice-sheet-field">
        <span>Unit</span>
        <input class="workspace-field" type="text" data-line-field="unit" maxlength="40" value="{{ $item['unit'] }}">
      </label>
      <label class="invoice-sheet-field">
        <span>Rate</span>
        <input class="workspace-field" type="text" inputmode="decimal" data-line-field="unit_price" maxlength="19" value="{{ $item['unit_price'] }}">
      </label>
      <div class="invoice-sheet-field invoice-editor-amount">
        <span>Amount</span>
        <output data-invoice-line-amount>{{ $lineAmount ?? '—' }}</output>
      </div>
    </div>
    <div class="draft-actions invoice-editor-line-actions">
      <button class="workspace-action" type="button" data-line-action="duplicate">Duplicate</button>
      <button class="workspace-action" type="button" data-line-action="up">Move up</button>
      <button class="workspace-action" type="button" data-line-action="down">Move down</button>
      <button class="workspace-action" type="button" data-line-action="remove">Remove</button>
    </div>
  </fieldset>
</li>
