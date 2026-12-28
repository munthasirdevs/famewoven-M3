@extends('admin.layouts.app')

@section('title', 'Finance System')
@section('header_title', 'Finance System')

@section('content')
  @php
    $section = $section ?? 'overview';
    $sections = [
      'overview' => ['Overview', 'Finance overview', 'Posted balances and recent ledger activity.'],
      'income' => ['Income', 'Income', 'Track earned revenue and posted income adjustments.'],
      'journals' => ['Journals', 'Journals', 'Record balanced entries and review posting activity.'],
      'expenses' => ['Expenses', 'Expenses', 'Track posted expenses and submit new costs.'],
      'pending' => ['Pending', 'Pending', 'Review expense approvals, outstanding invoices, and unmatched bank transactions.'],
      'periods' => ['Periods', 'Accounting periods', 'Review period status and manage ledger locks.'],
      'bank' => ['Bank reconciliation', 'Bank reconciliation', 'Import statement transactions and review their status.'],
      'reports' => ['Reports', 'Financial reports', 'Review and download the company’s financial statements.'],
    ];
    $sectionUrl = static fn (string $key): string => route('admin.finance.section', $key);
    $activeCurrency = $currency ?? request()->query('currency');
    $currencyQuery = is_string($activeCurrency) && $activeCurrency !== '' ? ['currency' => $activeCurrency] : [];
    $oldValue = static fn (string $name, string $default = ''): string => is_scalar(old($name)) ? (string) old($name) : $default;
  @endphp
  <div class="finance-dashboard" data-portal-session-private>
    <x-billing-heading :title="$sections[$section][1]" :detail="$sections[$section][2]">
      <x-billing-entry />
    </x-billing-heading>
    <nav class="finance-tabs finance-section-nav" aria-label="Finance sections">
      @foreach (array_keys($sections) as $key)
        @continue(! \App\Support\PageAccess::visible('admin.finance.section.'.$key))
        <a href="{{ $key === 'overview' ? route('admin.finance.index', $currencyQuery) : route('admin.finance.section', ['section' => $key, ...$currencyQuery]) }}"
          @if ($section === $key) aria-current="page" @endif>{{ $sections[$key][0] }}</a>
      @endforeach
    </nav>

    @if ($errors->any())
      <div class="workspace-notice workspace-notice--error" role="alert">
        <ul class="finance-list">
          @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
          @endforeach
        </ul>
      </div>
    @endif

    @if ($section === 'overview')
      @include('admin.finance.overview')
      @include('admin.finance.trend')
      @include('admin.finance.income-expenses')
    @else
      @include('admin.finance.sections.'.$section)
    @endif
  </div>
@endsection
