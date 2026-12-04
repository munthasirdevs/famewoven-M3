@php
  $workspaceToasts = collect(session()->only(['success', 'status', 'workStatus', 'error']))
    ->filter(fn ($message) => is_string($message) && filled($message));
@endphp

@if ($workspaceToasts->isNotEmpty())
  <div class="workspace-toast-stack">
    @foreach ($workspaceToasts as $type => $message)
      <div @class(['workspace-notice', 'workspace-toast', 'workspace-notice--error' => $type === 'error']) data-workspace-toast>
        <span role="{{ $type === 'error' ? 'alert' : 'status' }}" @if ($type === 'workStatus') data-work-feedback @endif>{{ $message }}</span>
        <button class="workspace-notice-dismiss" type="button" aria-label="Dismiss message" hidden>×</button>
      </div>
    @endforeach
  </div>
  @push('scripts')
    <script src="{{ asset('js/workspace-toasts.js') }}" defer></script>
  @endpush
@endif
