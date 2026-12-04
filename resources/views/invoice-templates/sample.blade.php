@php
  $sampleSettings = $settings ?? $template['settings'];
  $sampleDocument = array_replace(\App\Support\InvoiceDrafts::DOCUMENT, [
      'customer_name' => $sample['customer'], 'customer_billing_address' => $sample['customer_address'],
      'issue_date' => $sample['issue_date'], 'due_date' => $sample['due_date'], 'currency' => $sample['currency'],
      'project_reference' => $sample['project_reference'], 'service_period' => $sample['service_period'],
      'notes' => $sample['notes'], 'terms' => $sampleSettings['terms'], 'items' => $sample['line_items'],
  ]);
@endphp
<p class="template-muted">Sample invoice using fictional billing details and amounts.</p>
@include('invoices.sheet', [
  'sheetMode' => 'sample',
  'sheetTitleId' => 'invoice-sample-title',
  'sheetSettings' => $sampleSettings,
  'invoiceNumber' => $sample['number'],
  'document' => $sampleDocument,
  'seller' => ['org_legal_name' => $sample['seller'], 'org_address' => $sample['seller_address']],
  'calculation' => array_intersect_key($sample, array_flip(['subtotal', 'discount', 'tax', 'total'])),
])
