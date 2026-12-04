@php
  $paths = [
    'projects' => 'M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z',
    'board' => 'M4 5h16v14H4zM9 5v14m6-14v14',
    'list' => 'M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01',
    'calendar' => 'M4 6h16v14H4zM4 10h16M8 4v4m8-4v4',
    'person' => 'M20 20v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m12-12a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z',
    'bell' => 'M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0',
    'clock' => 'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0ZM12 7v5l3 2',
    'progress' => 'M4 19h16M7 15v-4m5 4V8m5 7V4',
    'arrow' => 'M5 12h14m-6-6 6 6-6 6',
    'chevron' => 'm6 9 6 6 6-6',
    'plus' => 'M12 5v14M5 12h14',
    'filter' => 'M4 7h16M7 12h10m-7 5h4',
  ];
@endphp
<svg class="work-ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
  <path d="{{ $paths[$icon] }}"/>
</svg>
