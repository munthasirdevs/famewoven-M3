@if ($pages->hasPages())
  <nav class="work-actions" aria-label="{{ $label }}">
    @if ($pages->previousPageUrl())
      <a class="workspace-action" href="{{ $pages->previousPageUrl() }}" rel="prev">Previous page</a>
    @endif
    <p class="work-muted">Page {{ $pages->currentPage() }} of {{ $pages->lastPage() }}</p>
    @if ($pages->nextPageUrl())
      <a class="workspace-action" href="{{ $pages->nextPageUrl() }}" rel="next">Next page</a>
    @endif
  </nav>
@endif
