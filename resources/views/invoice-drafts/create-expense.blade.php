@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'New expense')
@section('header_title', 'New expense')

@section('content')
  <div class="finance-dashboard" data-portal-session-private>
    <x-billing-heading title="New expense" :back-url="route('admin.invoices.index', ['entry_type' => 'expense'])" back-label="Expense list" />
    @if ($errors->any())
      <ul class="workspace-notice workspace-notice--error finance-list" role="alert">
        @foreach ($errors->all() as $error)
          <li>{{ $error }}</li>
        @endforeach
      </ul>
    @endif
    @include('invoice-drafts.entry-options', ['entryType' => 'expense', 'paymentForm' => 'finance-expense-form'])
    @include('admin.finance.expense-entry', ['entryMode' => true])
  </div>
@endsection
