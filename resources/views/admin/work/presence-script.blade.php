@push('scripts')
  <script src="{{ asset('js/work-presence.js') }}" defer data-work-presence-config
    data-heartbeat-url="{{ route('admin.work.presence.heartbeat') }}" data-heartbeat-seconds="{{ \App\Support\WorkPresence::interval() }}"></script>
@endpush
