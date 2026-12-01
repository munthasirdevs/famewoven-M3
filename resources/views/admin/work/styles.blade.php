@once
  @if ($portal === \App\Enums\Portal::Admin)
    @include('admin.work.presence-script')
  @endif
  @push('styles')
    <style>
      .work-page, .work-stack { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1rem; }
      .work-page { gap: 1.25rem; }
      .work-page [hidden] { display: none; }
      .work-page :is(h2, h3, h4, p, dl) { margin: 0; overflow-wrap: anywhere; }
      .work-page h2 { font-size: 1.125rem; font-weight: 700; }
      .work-page :is(h3, h4) { font-size: 1rem; font-weight: 700; }
      .work-page a { overflow-wrap: anywhere; }
      .work-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr)); gap: .875rem; align-items: start; }
      .work-grid > * { min-inline-size: 0; }
      .work-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; }
      .work-page .workspace-action { min-inline-size: 0; max-inline-size: 100%; overflow-wrap: anywhere; white-space: normal; }
      .work-link { display: inline-flex; align-items: center; min-block-size: 2.75rem; color: var(--workspace-accent); text-decoration: underline; text-underline-offset: .2em; }
      .work-muted, .work-facts dt { color: var(--workspace-muted); font-size: .875rem; }
      .work-text { white-space: pre-wrap; overflow-wrap: anywhere; }
      .work-textarea { resize: vertical; }
      .work-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 10rem), 1fr)); gap: .75rem 1rem; }
      .work-facts dd { margin: 0; overflow-wrap: anywhere; }
      .work-list { padding: 0; margin: 0; list-style: none; }
      .work-row { display: grid; grid-template-columns: minmax(0, 1fr); gap: .5rem 1rem; padding-block: .875rem; border-block-start: 1px solid var(--workspace-line); }
      .work-row:last-child { padding-block-end: 0; }
      .work-row > div > .work-link { font-weight: 700; }
      .work-view-links [aria-current="page"] { border-color: var(--workspace-accent); color: var(--workspace-accent); }
      .work-checkbox { display: flex; align-items: center; gap: .5rem; min-block-size: 2.75rem; cursor: pointer; }
      .work-checkbox input { appearance: auto; flex: 0 0 auto; inline-size: 1.125rem; block-size: 1.125rem; accent-color: var(--workspace-accent); }
      .work-board { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: .875rem; align-items: start; }
      .work-board-column, .work-board-card { min-inline-size: 0; padding: .75rem; border: 1px solid var(--workspace-line); border-radius: .625rem; }
      .work-board-column { background: var(--workspace-raised); }
      .work-board-card { background: var(--workspace-surface); }
      .work-board-card form { padding-block-start: .625rem; border-block-start: 1px solid var(--workspace-line); }
      .work-board-card select { font-size: .875rem; }
      .work-calendar-picker { inline-size: min(100%, 18rem); min-inline-size: 0; }
      .work-calendar-picker .workspace-field { font-size: .875rem; }
      .work-calendar-picker-form { align-items: end; }
      .work-calendar-day { padding-block: .5rem; }
      .work-transition-details { border-block-start: 1px solid var(--workspace-line); }
      .work-transition-details summary { cursor: pointer; padding-block: .75rem; font-weight: 700; overflow-wrap: anywhere; }
      .work-transition-details form { padding-block-end: .5rem; }
      .work-error { color: var(--workspace-error); font-size: .875rem; }
      .work-errors { padding: .75rem; border: 1px solid var(--workspace-error); border-radius: .5rem; }
      .work-errors ul { margin: .375rem 0 0; padding-inline-start: 1.25rem; list-style: disc; overflow-wrap: anywhere; }
      .work-fieldset { min-inline-size: 0; margin: 0; padding: 0; border: 0; }
      .work-fieldset legend { margin-block-end: .5rem; font-weight: 700; }
      .work-warning { color: var(--workspace-error); }
      .work-warnings { display: grid; gap: .5rem; }
      .work-warnings:has(> p:empty + p:empty) { display: contents; }
      .work-warning:empty { block-size: 0; }
      @media (min-width: 48rem) {
        .work-row { grid-template-columns: minmax(0, 1fr) minmax(0, 1.3fr); align-items: start; }
      }
      @media (max-width: 30rem) {
        .work-page .workspace-panel, .work-page .workspace-field { padding-inline: clamp(.375rem, 3vw, 1rem); }
        .work-board-column, .work-board-card { padding-inline: clamp(.375rem, 3vw, .75rem); }
        .work-page .work-calendar-controls { padding-inline: .25rem; }
        .work-page .work-calendar-picker .workspace-field { padding-inline: .125rem; }
      }
    </style>
  @endpush
@endonce
