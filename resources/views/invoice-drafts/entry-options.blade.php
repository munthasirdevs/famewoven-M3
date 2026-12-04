@php
  $paymentChoice = old('payment_state', request()->query('payment_state')) === 'paid' ? 'paid' : 'pending';
  $paymentQuery = $paymentChoice === 'paid' ? ['payment_state' => 'paid'] : [];
@endphp

<section class="workspace-panel billing-entry-options-bar" aria-label="Entry options" data-new-entry-options>
  <div>
    <span class="billing-filter-label">Entry type</span>
    <nav class="billing-entry-segments" aria-label="Entry type">
      @foreach (['income' => 'Income', 'expense' => 'Expense'] as $key => $label)
        @continue($key === 'income' && Gate::denies('manage-invoice-drafts'))
        @if ($entryType === $key)
          <span class="billing-entry-segment" aria-current="page">{{ $label }}</span>
        @else
          <a class="billing-entry-segment" data-billing-entry-type href="{{ route('admin.invoices.create', ['entry_type' => $key, ...$paymentQuery]) }}">{{ $label }}</a>
        @endif
      @endforeach
    </nav>
  </div>
  <fieldset>
    <legend class="billing-filter-label">Payment status</legend>
    <div class="billing-entry-segments">
      @foreach (['pending' => 'Pending', 'paid' => 'Paid'] as $value => $label)
        <label class="billing-entry-segment">
          <input class="sr-only" type="radio" name="payment_state" form="{{ $paymentForm }}" value="{{ $value }}" @checked($paymentChoice === $value)>
          <span>{{ $label }}</span>
        </label>
      @endforeach
    </div>
  </fieldset>
</section>
