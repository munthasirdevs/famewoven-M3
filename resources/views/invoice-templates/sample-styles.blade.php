@once
  @push('styles')
    <style>
      .template-paper {
        --sample-paper: #fafbf7;
        --sample-ink: #182019;
        --sample-muted: #435046;
        --sample-rule: #b6c2b4;
        --sample-tint: #e5ede3;
        --sample-gap: 1.25rem;
        --sample-row-gap: .625rem;
        min-inline-size: 0;
        inline-size: min(100%, 64rem);
        margin-inline: auto;
        padding: clamp(.625rem, 4vw, 2rem);
        border: 1px solid var(--sample-rule);
        border-radius: .75rem;
        background: var(--sample-paper);
        color: var(--sample-ink);
        color-scheme: light;
        overflow-wrap: anywhere;
      }
      .template-paper[data-invoice-spacing="compact"] { --sample-gap: .875rem; --sample-row-gap: .375rem; }
      .template-paper[data-invoice-spacing="roomy"] { --sample-gap: 1.75rem; --sample-row-gap: .875rem; }
      .template-paper .sample-header { display: flex; align-items: end; justify-content: space-between; flex-wrap: wrap; gap: .5rem 1rem; padding-block-end: var(--sample-row-gap); border-block-end: 2px solid var(--sample-ink); }
      .template-paper .sample-header h2 { font-size: 1.5rem; line-height: 1.2; }
      .sample-muted, .sample-facts dt { color: var(--sample-muted); font-size: .875rem; }
      .sample-label { font-size: .875rem; font-weight: 600; }
      .sample-body { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--sample-gap); margin-block-start: var(--sample-gap); }
      .sample-meta, .sample-parties, .sample-optional, .sample-line-values { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 8rem), 1fr)); gap: var(--sample-row-gap) 1rem; }
      .sample-facts dd { margin: 0; }
      .sample-parties { padding-block: var(--sample-row-gap); border-block: 1px solid var(--sample-rule); }
      .sample-parties h3 { margin-block-end: .25rem; }
      .sample-optional { padding: var(--sample-row-gap); background: var(--sample-tint); }
      .sample-line { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--sample-row-gap) 1rem; padding-block: var(--sample-row-gap); border-block-end: 1px solid var(--sample-rule); }
      .sample-line h4 { font-weight: 600; }
      .sample-line-values, .sample-totals dd { font-variant-numeric: tabular-nums; }
      .sample-totals { inline-size: min(100%, 25rem); justify-self: end; }
      .sample-totals .sample-facts > div { display: flex; justify-content: space-between; flex-wrap: wrap; gap: .25rem .75rem; padding-block: var(--sample-row-gap); }
      .sample-total { border-block-start: 2px solid var(--sample-ink); font-weight: 700; }
      .sample-total dt { color: var(--sample-ink); font-weight: inherit; }
      .sample-terms { border-block-start: 1px solid var(--sample-rule); padding-block-start: var(--sample-row-gap); }
      .sample-terms-value { white-space: pre-wrap; }

      .template-paper[data-invoice-layout="detailed"] .sample-header { border-block-end: 0; padding: var(--sample-row-gap); background: var(--sample-tint); }
      .template-paper[data-invoice-layout="detailed"] .sample-line { padding: var(--sample-row-gap); border: 1px solid var(--sample-rule); }
      .template-paper[data-invoice-layout="detailed"] .sample-line + .sample-line { margin-block-start: var(--sample-row-gap); }
      .template-paper[data-invoice-layout="compact"] .sample-header { align-items: center; border-block-end-width: 1px; }
      .template-paper[data-invoice-layout="compact"] .sample-parties { border-block-start: 0; padding-block-start: 0; }
      .template-paper[data-invoice-layout="compact"] .sample-totals .sample-facts { padding-inline: var(--sample-row-gap); background: var(--sample-tint); }

      @media (min-width: 46rem) {
        .template-paper[data-invoice-layout="standard"] .sample-line,
        .template-paper[data-invoice-layout="compact"] .sample-line { grid-template-columns: minmax(0, 1fr) minmax(0, 2fr); align-items: baseline; }
        .template-paper[data-invoice-layout="compact"] .sample-meta { display: flex; justify-content: space-between; flex-wrap: wrap; }
      }
      @media (min-width: 68rem) {
        .template-paper[data-invoice-layout="detailed"] .sample-body { grid-template-columns: minmax(0, 1fr) minmax(0, 2fr); align-items: start; }
        .template-paper[data-invoice-layout="detailed"] :is(.sample-meta, .sample-parties, .sample-optional) { grid-column: 1; }
        .template-paper[data-invoice-layout="detailed"] .sample-items { grid-area: 1 / 2 / span 3 / 3; }
        .template-paper[data-invoice-layout="detailed"] :is(.sample-totals, .sample-terms) { grid-column: 2; }
      }
    </style>
  @endpush
@endonce
