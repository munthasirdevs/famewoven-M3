@extends('admin.layouts.app')

@section('title', 'Notifications')
@section('header_title', 'Notifications')

@section('content')
  <div data-notification-centre-state="{{ $notificationState }}" data-portal-session-private>
    @if ($notificationState === 'setup')
      <section class="workspace-panel" aria-labelledby="notification-setup-title">
        <h2 id="notification-setup-title" class="text-lg font-bold">Notification setup is incomplete.</h2>
        <p class="mt-2 text-sm text-[#AAB6A2]">Notifications need the workspace database update. You can still review access requests.</p>
        @if (\App\Support\PageAccess::visible('admin.onboarding.index'))<a class="workspace-action mt-4" href="{{ route('admin.onboarding.index') }}">Review access requests</a>@endif
      </section>
    @elseif ($notificationState === 'unavailable')
      <section class="workspace-panel" aria-labelledby="notification-unavailable-title">
        <h2 id="notification-unavailable-title" class="text-lg font-bold">Notifications are temporarily unavailable.</h2>
        @if (\App\Support\PageAccess::visible('admin.notifications.index'))<a class="workspace-action mt-4" href="{{ route('admin.notifications.index') }}">Try again</a>@endif
      </section>
    @elseif ($pendingCount === 0)
      <p class="workspace-panel workspace-empty">You have no notifications for access requests awaiting review.</p>
    @else
      <section class="workspace-panel grid gap-4" aria-labelledby="notification-group-title" data-notification-group>
        <div>
          <h2 id="notification-group-title" class="text-lg font-bold">Access requests awaiting review</h2>
          <p class="mt-2 text-sm text-[#AAB6A2]">
            {{ $pendingCount }} {{ \Illuminate\Support\Str::plural('request', $pendingCount) }} awaiting review
            <span aria-hidden="true">·</span> <span data-notification-unread>{{ $unreadCount ? $unreadCount.' unread' : 'All read' }}</span>
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
          @if (\App\Support\PageAccess::visible('admin.onboarding.index'))<a class="workspace-action workspace-action--primary" href="{{ route('admin.onboarding.index') }}">Review access requests</a>@endif
          @if ($unreadCount > 0)
            <form method="POST" action="{{ route('admin.notifications.read') }}" data-notification-mark-read>
              @csrf
              <button class="workspace-action" type="submit">Mark current requests as read</button>
            </form>
          @endif
        </div>
        <p class="text-sm text-[#FFB4AB]" role="status" data-notification-read-status hidden></p>
      </section>
    @endif

    @if (($workNoticesCount ?? 0) > 0)
      <section class="workspace-panel mt-4 grid gap-3" aria-labelledby="notification-work-title" data-notification-work>
        <h2 id="notification-work-title" class="text-lg font-bold">Task assignment &amp; deadline reminders</h2>
        <p class="text-sm text-[#AAB6A2]">{{ $workNoticesCount }} task reminder(s) queued for your active assignments.</p>
        <div>
          @if (\App\Support\PageAccess::visible('admin.work.notifications.index'))<a class="workspace-action" href="{{ route('admin.work.notifications.index') }}">Open task notifications</a>@endif
        </div>
      </section>
    @endif

    @if (! empty($financeAlerts) && (($financeAlerts['overdue_count'] ?? 0) > 0 || ($financeAlerts['failed_pdf_count'] ?? 0) > 0))
      <section class="workspace-panel mt-4 grid gap-3" aria-labelledby="notification-finance-title" data-notification-finance>
        <h2 id="notification-finance-title" class="text-lg font-bold">Invoice &amp; PDF alerts</h2>
        <p class="text-sm text-[#AAB6A2]">
          {{ $financeAlerts['overdue_count'] }} overdue invoice(s)
          @if ($financeAlerts['failed_pdf_count'] > 0)
            · {{ $financeAlerts['failed_pdf_count'] }} failed PDF generation(s)
          @endif
        </p>
        <div>
          @if (\App\Support\PageAccess::visible('admin.invoices.index'))<a class="workspace-action" href="{{ route('admin.invoices.index', ['state' => 'outstanding']) }}">Review outstanding invoices</a>@endif
        </div>
      </section>
    @endif
  </div>
@endsection

@if($notificationState === 'ready' && $unreadCount > 0)
  @push('scripts')
    <script src="{{ asset('js/dashboard-notifications.js') }}" defer></script>
  @endpush
@endif
