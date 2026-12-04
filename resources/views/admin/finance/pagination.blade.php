@if ($pages->hasPages())
  <nav class="finance-actions finance-pagination" aria-label="{{ $pageLabel }} pages">
    @if ($pages->previousPageUrl())
      <a class="workspace-action" rel="prev" href="{{ $pages->previousPageUrl() }}">Previous</a>
    @endif
    <span class="finance-muted">Page {{ $pages->currentPage() }}</span>
    @if ($pages->nextPageUrl())
      <a class="workspace-action" rel="next" href="{{ $pages->nextPageUrl() }}">Next</a>
    @endif
  </nav>
@endif
