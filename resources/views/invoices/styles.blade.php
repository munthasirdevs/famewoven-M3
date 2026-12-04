@once
  @push('styles')
    <style>
      .invoice-workspace { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.25rem; }
      .invoice-payment-list { display: grid; gap: .5rem; }
      .invoice-payment-row, .invoice-lifecycle-form {
        display: grid;
        gap: .55rem;
        padding: .75rem;
        border: 1px solid var(--workspace-line);
        border-radius: .65rem;
        background: var(--workspace-raised);
        overflow-wrap: anywhere;
      }
      .invoice-payment-status {
        padding: .2rem .55rem;
        border: 1px solid var(--workspace-line);
        border-radius: 999px;
        color: var(--workspace-muted);
        font-size: .75rem;
      }
      .invoice-payment-row .invoice-actions > form .workspace-field { width: auto; max-width: 100%; }
      .invoice-lifecycle-form {
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr));
        align-items: end;
      }
      .invoice-lifecycle-form .workspace-field { background: var(--workspace-surface); }
      .invoice-register-disclosure { width: min(100%, 62rem); box-sizing: border-box; margin: 1.25rem auto 0; }
      .invoice-register-disclosure summary { font-weight: 700; }
      .invoice-register-disclosure[open] summary { margin-block-end: 1rem; }
      .invoice-workspace h2 { margin: 0; font-size: 1.125rem; font-weight: 700; }
      .invoice-workspace p { margin: 0; }
      .invoice-workspace a { overflow-wrap: anywhere; }
      .invoice-workspace .workspace-action { min-inline-size: 0; max-inline-size: 100%; white-space: normal; overflow-wrap: anywhere; }
      .invoice-filter, .invoice-details, .invoice-register { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1rem; }
      .invoice-filter-grid, .invoice-totals {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr));
        align-items: start;
        gap: .875rem;
      }
      .invoice-filter-grid > div { min-inline-size: 0; }
      .invoice-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; }
      .invoice-muted { color: var(--workspace-muted); font-size: .875rem; }
      .invoice-workspace .invoice-error { margin-top: .375rem; color: var(--workspace-error); font-size: .875rem; }
      .invoice-totals-list, .invoice-list { list-style: none; padding: 0; margin: 0; }
      .invoice-list { display: grid; grid-template-columns: minmax(0, 1fr); }
      .invoice-summary, .invoice-list-item {
        min-inline-size: 0;
        padding-block: 1rem;
        border-block-start: 1px solid var(--workspace-line);
      }
      .invoice-list-item { display: grid; grid-template-columns: minmax(0, 1fr); gap: .5rem 1rem; }
      .invoice-list-item:last-child { padding-block-end: 0; }
      .invoice-list-item h3 { margin: 0; font-size: 1rem; font-weight: 600; }
      .invoice-link {
        display: inline-flex;
        align-items: center;
        min-block-size: 2.75rem;
        color: var(--workspace-accent);
        text-decoration: underline;
        text-underline-offset: .2em;
      }
      .invoice-number { overflow-wrap: anywhere; }
      .invoice-facts {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr));
        gap: .75rem 1rem;
        margin: 0;
      }
      .invoice-facts dt { color: var(--workspace-muted); font-size: .875rem; }
      .invoice-facts dd { margin: 0; font-weight: 500; overflow-wrap: anywhere; }
      .invoice-summary h3 { margin: 0 0 .5rem; font-size: 1rem; font-weight: 700; }
      .invoice-summary p { margin-top: .5rem; }
      .invoice-money { font-variant-numeric: tabular-nums; }
      .invoice-workspace .invoice-error-summary { padding: .75rem; border: 1px solid var(--workspace-error); border-radius: .5rem; color: var(--workspace-error); }
      @media (min-width: 56rem) {
        .invoice-list-item { grid-template-columns: minmax(0, 10rem) minmax(0, 1fr); align-items: start; }
      }
      @media (max-width: 30rem) {
        .invoice-workspace .workspace-panel, .invoice-workspace .workspace-field { padding-inline: clamp(.375rem, 3vw, 1rem); }
      }
    </style>
  @endpush
@endonce
