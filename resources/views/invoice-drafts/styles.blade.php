@once
  @push('styles')
    <style>
      .draft-workspace, .draft-stack { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1rem; }
      .draft-workspace { gap: 1.25rem; }
      .draft-workspace [hidden] { display: none; }
      .draft-workspace :is(h2, h3, h4, p, dl) { margin: 0; overflow-wrap: anywhere; }
      .draft-workspace h2 { font-size: 1.125rem; font-weight: 700; }
      .draft-workspace :is(h3, h4) { font-size: 1rem; font-weight: 700; }
      .draft-workspace a { overflow-wrap: anywhere; }
      .draft-workspace .workspace-action { min-inline-size: 0; max-inline-size: 100%; overflow-wrap: anywhere; white-space: normal; }
      .draft-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: .875rem; align-items: start; }
      .draft-grid > * { min-inline-size: 0; }
      .draft-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; }
      .draft-actions > form { min-inline-size: 0; }
      .draft-muted { color: var(--workspace-muted); font-size: .875rem; }
      .draft-workspace .draft-link { display: inline-flex; align-items: center; min-block-size: 2.75rem; color: var(--workspace-accent); text-decoration: underline; text-underline-offset: .2em; }
      .draft-list { padding: 0; margin: 0; list-style: none; }
      .draft-list-row { display: grid; grid-template-columns: minmax(0, 1fr); gap: .5rem 1rem; align-items: center; padding-block: .75rem; border-block-start: 1px solid var(--workspace-line); }
      .draft-fieldset { min-inline-size: 0; margin: 0; padding: 0; border: 0; }
      .draft-fieldset legend { margin-block-end: .5rem; font-weight: 700; }
      .draft-line { padding-block: 1rem; border-block-start: 1px solid var(--workspace-line); }
      .draft-line .draft-actions { margin-block-start: .75rem; }
      .draft-feedback { min-block-size: 1.5rem; font-weight: 700; }
      [data-draft-state="failed"], [data-draft-state="conflict"], .draft-validation { color: var(--workspace-error); }
      .draft-validation { padding: .75rem; border: 1px solid var(--workspace-error); border-radius: .5rem; }
      .draft-validation ul { margin: 0; padding-inline-start: 1.25rem; list-style: disc; overflow-wrap: anywhere; }
      .draft-text { white-space: pre-wrap; overflow-wrap: anywhere; }
      .draft-textarea { resize: vertical; }
      [data-draft-field="currency"] { text-transform: uppercase; }
      .draft-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr)); gap: .75rem 1rem; }
      .draft-facts dt { color: var(--workspace-muted); font-size: .875rem; }
      .draft-facts dd { margin: 0; overflow-wrap: anywhere; }
      .draft-snapshot-lines > li { padding-block: .75rem; border-block-start: 1px solid var(--workspace-line); }
      .draft-snapshot-lines h4 { margin-block-end: .5rem; }
      .draft-workspace .draft-preview-paper {
        --sample-paper: var(--workspace-surface);
        --sample-ink: var(--workspace-text);
        --sample-muted: var(--workspace-muted);
        --sample-rule: var(--workspace-control-line);
        --sample-tint: var(--workspace-raised);
        color-scheme: dark;
      }
      .draft-preview-status { color: var(--workspace-accent); }
      .draft-preview-paper .sample-total { padding-block-start: var(--sample-row-gap); }
      .draft-preview-paper .draft-preview-customer { display: grid; gap: var(--sample-row-gap); margin-block-start: var(--sample-row-gap); }
      @media (min-width: 46rem) {
        .draft-list-row { grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr); }
        .draft-compare { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; gap: 1rem; }
      }
      @media (max-width: 30rem) {
        .draft-workspace .workspace-panel, .draft-workspace .workspace-field { padding-inline: clamp(.375rem, 3vw, 1rem); }
      }
    </style>
  @endpush
@endonce
