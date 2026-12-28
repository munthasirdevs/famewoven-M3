@props(['creationId' => null])

@php
  $canInvoice = auth()->user()->can('view-staff-invoices') && \App\Support\PageAccess::visible('admin.invoices.index');
  $canDraft = auth()->user()->can('manage-invoice-drafts') && \App\Support\PageAccess::visible('admin.invoice-drafts.store');
  $canExpense = auth()->user()->can('access-finance') && \App\Support\PageAccess::visible('admin.finance.section.expenses');
  $canJournal = auth()->user()->can('access-finance') && \App\Support\PageAccess::visible('admin.finance.section.journals');
  $currency = request()->query('currency');
  $expenseScope = is_string($currency) && preg_match('/\A[A-Z]{3}\z/', $currency) ? ['currency' => $currency] : [];
  $expenseUrl = route('admin.finance.section', ['section' => 'expenses', ...$expenseScope]).'#finance-expense-entry';
@endphp

@if ($canDraft || $canExpense || $canJournal)
<details class="billing-entry finance-input" data-finance-disclosure data-billing-entry>
  <summary class="billing-entry-trigger">
    <span aria-hidden="true">+</span>
    New entry
  </summary>
  <div class="finance-input-menu billing-entry-menu">
    <button type="button" data-billing-entry-choice aria-haspopup="dialog" aria-controls="billing-entry-dialog">
      <strong>New entry</strong>
    </button>
    @if ($canInvoice)
    <a href="{{ route('admin.invoices.index', ['view' => 'register', 'entry_type' => 'income', 'payment' => 'pending']) }}">
      <strong>Pending invoices</strong>
    </a>
    @endif
  </div>
</details>

<dialog class="billing-dialog" id="billing-entry-dialog" aria-labelledby="billing-entry-title">
  <div class="billing-dialog-heading">
    <h2 id="billing-entry-title">What would you like to record?</h2>
    <form method="dialog">
      <button class="billing-dialog-close" type="submit" aria-label="Close new entry" autofocus>×</button>
    </form>
  </div>
  <div class="billing-entry-options">
    @if ($canDraft)
      <form method="POST" action="{{ route('admin.invoice-drafts.store') }}" data-invoice-draft-create>
        @csrf
        <input type="hidden" name="creation_id" value="{{ $creationId ?? \Illuminate\Support\Str::uuid() }}">
        <button class="billing-entry-option" type="submit">
          <strong>Income</strong>
          <small>Create a customer invoice</small>
        </button>
      </form>
    @elseif ($canJournal)
      <a class="billing-entry-option" href="{{ route('admin.finance.section', 'journals') }}#finance-journal-entry">
        <strong>Income</strong>
        <small>Post a revenue journal</small>
      </a>
    @endif
    @if ($canExpense)
    <a class="billing-entry-option" href="{{ $expenseUrl }}">
      <strong>Expense</strong>
      <small>Record a cost for approval</small>
    </a>
    @endif
  </div>
</dialog>
@endif
