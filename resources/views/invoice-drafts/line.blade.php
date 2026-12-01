<li class="draft-line" data-draft-line @if ($item['id'] !== '') data-line-id="{{ $item['id'] }}" @endif>
  <fieldset class="draft-fieldset">
    <legend data-line-title>Line item {{ $number }}</legend>
    <div class="draft-stack">
      <label>
        <span class="workspace-label">Description</span>
        <textarea class="workspace-field draft-textarea" data-line-field="description" maxlength="1000" rows="2">{{ "\n".$item['description'] }}</textarea>
      </label>
      <div class="draft-grid">
        <label>
          <span class="workspace-label">Quantity</span>
          <input class="workspace-field" type="text" inputmode="decimal" data-line-field="quantity" maxlength="19" value="{{ $item['quantity'] }}" aria-describedby="draft-decimal-help">
        </label>
        <label>
          <span class="workspace-label">Unit</span>
          <input class="workspace-field" type="text" data-line-field="unit" maxlength="40" value="{{ $item['unit'] }}">
        </label>
        <label>
          <span class="workspace-label">Unit price</span>
          <input class="workspace-field" type="text" inputmode="decimal" data-line-field="unit_price" maxlength="19" value="{{ $item['unit_price'] }}" aria-describedby="draft-decimal-help">
        </label>
      </div>
    </div>
    <div class="draft-actions">
      <button class="workspace-action" type="button" data-line-action="duplicate">Duplicate</button>
      <button class="workspace-action" type="button" data-line-action="up">Move up</button>
      <button class="workspace-action" type="button" data-line-action="down">Move down</button>
      <button class="workspace-action" type="button" data-line-action="remove">Remove</button>
    </div>
  </fieldset>
</li>
