<div id="{{ $section }}-filters" class="studio-filters" role="group" aria-label="Filter {{ $section }}" hidden>
  @foreach ($filters as $key=>$label)
    <button type="button" data-filter="{{ $key }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
  @endforeach
</div>
<span role="status" class="sr-only" data-count-label></span>
@push('page-scripts')
  <script defer src="{{ asset('js/catalog.js') }}?v={{ filemtime(public_path('js/catalog.js')) }}"></script>
@endpush
