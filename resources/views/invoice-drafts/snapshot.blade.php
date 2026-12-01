@php
  $label = $version === 'winning' ? 'Saved revision '.$conflict->current_revision : 'Proposed version';
  $fields = [
      'Customer name' => $snapshot['customer_name'],
      'Project reference' => $snapshot['project_reference'],
      'Currency code' => $snapshot['currency'],
      'Layout' => \App\Support\InvoiceTemplates::LAYOUTS[$snapshot['layout']]['name'] ?? 'Standard',
      'Issue date' => $snapshot['issue_date'],
      'Due date' => $snapshot['due_date'],
  ];
@endphp

<article class="workspace-panel draft-stack" aria-labelledby="draft-version-{{ $version }}" data-draft-snapshot="{{ $version }}">
  <div>
    <h2 id="draft-version-{{ $version }}">{{ $label }}</h2>
    @if ($version === 'proposed')
      <p class="draft-muted">Based on revision {{ $conflict->base_revision }}.</p>
    @else
      <p class="draft-muted">The saved version when the conflict occurred.</p>
    @endif
  </div>

  <dl class="draft-facts">
    @foreach ($fields as $label => $value)
      <div>
        <dt>{{ $label }}</dt>
        <dd>{{ $value === '' ? 'Not entered' : $value }}</dd>
      </div>
    @endforeach
  </dl>
  <div>
    <h3>Terms</h3>
    <p class="draft-text">{{ $snapshot['terms'] === '' ? 'Not entered' : $snapshot['terms'] }}</p>
  </div>
  <div>
    <h3>Notes</h3>
    <p class="draft-text">{{ $snapshot['notes'] === '' ? 'Not entered' : $snapshot['notes'] }}</p>
  </div>
  <section aria-labelledby="draft-lines-{{ $version }}">
    <h3 id="draft-lines-{{ $version }}">Line items</h3>
    @if ($snapshot['items'] === [])
      <p class="draft-muted">No line items.</p>
    @else
      <ol class="draft-list draft-snapshot-lines" role="list">
        @foreach ($snapshot['items'] as $item)
          <li>
            <h4>Line item {{ $loop->iteration }}</h4>
            <dl class="draft-facts">
              <div>
                <dt>Description</dt>
                <dd class="draft-text">{{ $item['description'] === '' ? 'Not entered' : $item['description'] }}</dd>
              </div>
              <div>
                <dt>Quantity</dt>
                <dd>{{ $item['quantity'] === '' ? 'Not entered' : $item['quantity'] }}</dd>
              </div>
              <div>
                <dt>Unit price</dt>
                <dd>{{ $item['unit_price'] === '' ? 'Not entered' : $item['unit_price'] }}</dd>
              </div>
            </dl>
          </li>
        @endforeach
      </ol>
    @endif
  </section>
</article>
