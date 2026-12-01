@once
  @push('styles')
    <style>
      .template-workspace { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.25rem; }
      .template-workspace :is(h2, h3, h4, p, dl) { margin: 0; }
      .template-workspace h2 { font-size: 1.25rem; font-weight: 700; }
      .template-workspace h3 { font-size: 1.0625rem; font-weight: 700; }
      .template-workspace :is(a, h2, h3, h4, p, dd) { overflow-wrap: anywhere; }
      .template-workspace .workspace-action { min-inline-size: 0; max-inline-size: 100%; white-space: normal; }
      .template-stack { display: grid; grid-template-columns: minmax(0, 1fr); gap: .875rem; }
      .template-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: 1rem; align-items: start; }
      .template-grid > * { min-inline-size: 0; }
      .template-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; }
      .template-actions form { min-inline-size: 0; }
      .template-muted { color: var(--workspace-muted); font-size: .875rem; }
      .template-error { color: var(--workspace-error); font-size: .875rem; }
      .template-errors { padding: .75rem; border: 1px solid var(--workspace-error); border-radius: .5rem; }
      .template-errors ul { margin: .375rem 0 0; padding-inline-start: 1.25rem; list-style: disc; }
      .template-workspace .template-link { display: inline-flex; align-items: center; min-block-size: 2.75rem; color: var(--workspace-accent); text-decoration: underline; text-underline-offset: .2em; }
      .template-collection { margin: 0; padding: 0; list-style: none; }
      .template-history { border-block-start: 1px solid var(--workspace-line); padding-block-start: .5rem; }
      .template-history summary { cursor: pointer; padding-block: .625rem; font-weight: 600; }
      .template-history li { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem .75rem; }
      .template-fieldset { min-inline-size: 0; margin: 0; padding: 0; border: 0; }
      .template-fieldset legend { margin-block-end: .5rem; font-weight: 700; }
      .template-check { display: flex; align-items: start; gap: .5rem; padding-block: .625rem; min-block-size: 2.75rem; cursor: pointer; }
      .template-check input { appearance: auto; inline-size: 1.125rem; block-size: 1.125rem; flex: 0 0 auto; margin-block-start: .125rem; accent-color: var(--workspace-accent); }
      .template-check span { overflow-wrap: anywhere; }
      .template-terms-input { resize: vertical; }
      @media (max-width: 30rem) {
        .template-workspace .workspace-panel, .template-workspace .workspace-field { padding-inline: clamp(.375rem, 3vw, 1rem); }
      }
    </style>
  @endpush
@endonce
