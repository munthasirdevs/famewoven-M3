<section class="workspace-panel work-stack work-ui-panel" aria-labelledby="work-shortcuts-heading">
  <div class="work-ui-panel-heading">
    <span class="work-ui-icon-tile">@include('admin.work.icon', ['icon' => 'board'])</span>
    <h2 id="work-shortcuts-heading">Task views</h2>
  </div>
  <ul class="work-list work-ui-list" role="list">
    @foreach ([
      ['person', 'My work', 'Tasks assigned to you', route('admin.work.tasks.index', ['view' => 'mine'])],
      ['calendar', 'Deadline calendar', 'Browse scheduled tasks', route('admin.work.tasks.index', ['view' => 'calendar'])],
      ['bell', 'Work notifications', 'Review task updates', route('admin.work.notifications.index')],
    ] as [$icon, $label, $description, $url])
      <li>
        <a class="work-ui-list-item work-ui-shortcut" href="{{ $url }}" @if ($icon === 'bell') data-work-notifications-link @endif>
          <span class="work-ui-icon-tile">@include('admin.work.icon', ['icon' => $icon])</span>
          <span><strong>{{ $label }}</strong><small>{{ $description }}</small></span>
          @include('admin.work.icon', ['icon' => 'arrow'])
        </a>
      </li>
    @endforeach
  </ul>
</section>
