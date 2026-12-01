@php
  $actionLabels = [
      'archive' => 'Archive project', 'restore' => 'Restore project', 'pause' => 'Pause project', 'resume' => 'Resume project',
  ];
  $eventLabels = [
      'archive' => 'Project archived', 'restore' => 'Project restored', 'pause' => 'Project paused', 'resume' => 'Project resumed',
  ];
  $stateLabels = ['active' => 'Active', 'paused' => 'Paused', 'archived' => 'Archived'];
  $actions = match ($projectState) {
      'archived' => ['restore'],
      'paused' => ['resume'],
      default => ['pause'],
  };
  if ($canArchiveProject) {
      $actions[] = 'archive';
  }
@endphp

<section class="workspace-panel work-stack" aria-labelledby="work-project-lifecycle-heading" data-work-project-lifecycle>
  <h2 id="work-project-lifecycle-heading">Project state</h2>
  @if ($projectState !== 'archived' && ! $canArchiveProject)
    <p class="work-muted" data-work-project-archive-blocked>Finish or cancel active tasks before archiving this project.</p>
  @endif
  @foreach (['revision', 'action'] as $field)
    @error($field)
      <p class="work-error" role="alert">{{ $message }}</p>
    @enderror
  @endforeach
  @foreach ($actions as $action)
    @php
      $submitted = old('action') === $action;
      $reason = $submitted ? old('reason') : null;
      $reasonInput = 'work-project-'.$action.'-reason';
    @endphp
    <details class="work-transition-details" @if ($submitted) open @endif>
      <summary>{{ $actionLabels[$action] }}</summary>
      <form class="work-stack" method="POST" action="{{ route('admin.work.projects.lifecycle', ['project' => $project->id]) }}"
        data-work-project-lifecycle-form data-work-project-action="{{ $action }}">
        @csrf
        @method('PATCH')
        <input type="hidden" name="revision" value="{{ $project->revision }}">
        <input type="hidden" name="action" value="{{ $action }}">
        <div>
          <label class="workspace-label" for="{{ $reasonInput }}">Reason</label>
          <textarea class="workspace-field work-textarea" id="{{ $reasonInput }}" name="reason" maxlength="1000" rows="3" required
            @if ($submitted && $errors->has('reason')) aria-invalid="true" aria-describedby="{{ $reasonInput }}-error" @endif>{{ is_string($reason) ? "\n".$reason : '' }}</textarea>
          @if ($submitted && $errors->has('reason'))
            <p class="work-error" id="{{ $reasonInput }}-error" role="alert">{{ $errors->first('reason') }}</p>
          @endif
        </div>
        <div class="work-actions">
          <button class="workspace-action" type="submit">{{ $actionLabels[$action] }}</button>
        </div>
      </form>
    </details>
  @endforeach

  @if ($projectState === 'archived')
    <details class="work-transition-details">
      <summary>Permanent deletion (retention policy enforced)</summary>
      <form class="work-stack" method="POST" action="{{ route('admin.work.projects.purge', ['project' => $project->id]) }}">
        @csrf
        @method('DELETE')
        <input type="hidden" name="revision" value="{{ $project->revision }}">
        <div>
          <label class="workspace-label" for="work-project-purge-reason">Deletion reason</label>
          <textarea class="workspace-field work-textarea" id="work-project-purge-reason" name="reason" maxlength="1000" rows="2" required></textarea>
        </div>
        <div class="work-actions">
          <button class="workspace-action" type="submit">Permanently delete archived project</button>
        </div>
      </form>
    </details>
  @endif

  @if ($projectEvents !== null)
    <section class="work-stack" aria-labelledby="work-project-history-heading" data-work-project-history>
      <h3 id="work-project-history-heading">Project state history</h3>
      @if ($projectEvents->isEmpty())
        @if ($projectEvents->total() > 0)
          <div class="workspace-empty">
            <p>This page has no project state changes.</p>
            <a class="work-link" href="{{ $projectEvents->url(1) }}">Return to the first page</a>
          </div>
        @else
          <p class="work-muted">No project state changes recorded.</p>
        @endif
      @else
        <ol class="work-list" role="list">
          @foreach ($projectEvents as $event)
            @php
              $recordedAt = \Carbon\CarbonImmutable::parse($event->created_at, 'UTC')->utc();
            @endphp
            <li class="work-row" data-work-project-event data-work-project-event-action="{{ $event->action }}">
              <div>
                <h4>{{ $eventLabels[$event->action] ?? 'Project state changed' }}</h4>
                <p class="work-muted"><time datetime="{{ $recordedAt->toIso8601String() }}">{{ $recordedAt->format('Y-m-d H:i:s') }} UTC</time></p>
              </div>
              <dl class="work-facts">
                <div>
                  <dt>State change</dt>
                  <dd>{{ $stateLabels[$event->old_state] ?? 'Unavailable' }} to {{ $stateLabels[$event->new_state] ?? 'Unavailable' }}</dd>
                </div>
                <div>
                  <dt>Changed by</dt>
                  <dd>{{ $event->actor_name ?? 'Former staff member' }}</dd>
                </div>
                <div>
                  <dt>Reason</dt>
                  <dd class="work-text">{{ $event->reason }}</dd>
                </div>
              </dl>
            </li>
          @endforeach
        </ol>
        @include('admin.work.pagination', ['pages' => $projectEvents, 'label' => 'Project history pages'])
      @endif
    </section>
  @endif
</section>
