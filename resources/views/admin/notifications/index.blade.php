@extends('admin.layouts.app')

@section('title', 'Notifications')
@section('header_title', 'Notifications')

@section('content')
  <div data-notification-centre-state="{{ $notificationState }}" data-portal-session-private>
    @if ($notificationState === 'setup')
      <section class="workspace-panel" aria-labelledby="notification-setup-title">
        <h2 id="notification-setup-title" class="text-lg font-bold">Notification setup is incomplete.</h2>
        <p class="mt-2 text-sm text-[#AAB6A2]">Notifications need the workspace database update. You can still review access requests.</p>
        <a class="workspace-action mt-4" href="{{ route('admin.onboarding.index') }}">Review access requests</a>
      </section>
    @elseif ($notificationState === 'unavailable')
      <section class="workspace-panel" aria-labelledby="notification-unavailable-title">
        <h2 id="notification-unavailable-title" class="text-lg font-bold">Notifications are temporarily unavailable.</h2>
        <a class="workspace-action mt-4" href="{{ route('admin.notifications.index') }}">Try again</a>
      </section>
    @elseif ($pendingCount === 0)
      <p class="workspace-panel workspace-empty">You have no notifications for access requests awaiting review.</p>
    @else
      <section class="workspace-panel grid gap-4" aria-labelledby="notification-group-title" data-notification-group>
        <div>
          <h2 id="notification-group-title" class="text-lg font-bold">Access requests awaiting review</h2>
          <p class="mt-2 text-sm text-[#AAB6A2]">
            {{ $pendingCount }} {{ \Illuminate\Support\Str::plural('request', $pendingCount) }} awaiting review
            <span aria-hidden="true">·</span> {{ $unreadCount ? $unreadCount.' unread' : 'All read' }}
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
          <a class="workspace-action workspace-action--primary" href="{{ route('admin.onboarding.index') }}">Review access requests</a>
          @if ($unreadCount > 0)
            <form method="POST" action="{{ route('admin.notifications.read') }}">
              @csrf
              <button class="workspace-action" type="submit">Mark current requests as read</button>
            </form>
          @endif
        </div>
      </section>
    @endif
  </div>
@endsection
