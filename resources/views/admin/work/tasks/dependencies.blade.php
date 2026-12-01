<section class="workspace-panel work-stack" aria-labelledby="work-dependencies-heading" data-work-dependencies>
  <h2 id="work-dependencies-heading">Dependencies</h2>

  <section class="work-stack" aria-labelledby="work-prerequisites-heading" data-work-prerequisites>
    <h3 id="work-prerequisites-heading">Prerequisites</h3>

    @if ($hiddenPrerequisiteWaiting)
      <p class="work-warning" data-work-dependency-hidden>An unfinished prerequisite is outside your task access.</p>
    @endif

    @if ($canManageDependencies && $dependencyChoices !== [])
      @php
        $oldPrerequisite = old('prerequisite_id');
      @endphp
      <form class="work-stack" method="POST" action="{{ route('admin.work.tasks.dependencies.store', ['task' => $task->id]) }}" data-work-dependency-form>
        @csrf
        <input type="hidden" name="revision" value="{{ $task->revision }}">
        <div>
          <label class="workspace-label" for="work-prerequisite">Prerequisite task</label>
          <select class="workspace-field" id="work-prerequisite" name="prerequisite_id" required
            @error('prerequisite_id') aria-invalid="true" aria-describedby="work-prerequisite-error" @enderror>
            <option value="">Select a task</option>
            @foreach ($dependencyChoices as $id => $label)
              <option value="{{ $id }}" @selected($oldPrerequisite === $id)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
        <div class="work-actions">
          <button class="workspace-action" type="submit">Add prerequisite</button>
        </div>
      </form>
    @elseif ($canManageDependencies)
      <p class="work-muted">No eligible tasks to add.</p>
    @endif
    @error('prerequisite_id')
      <p class="work-error" id="work-prerequisite-error" role="alert">{{ $message }}</p>
    @enderror

    @if ($prerequisites->isEmpty())
      <div class="workspace-empty">
        @if ($prerequisites->total() > 0)
          <p>This page has no prerequisites.</p>
          <a class="work-link" href="{{ $prerequisites->url(1) }}">Return to the first page</a>
        @else
          <p>No prerequisites to show.</p>
        @endif
      </div>
    @else
      <ul class="work-list" role="list">
        @foreach ($prerequisites as $prerequisite)
          <li class="work-row" data-work-prerequisite-row>
            <div>
              <h4><a class="work-link work-text" href="{{ route('admin.work.tasks.show', ['task' => $prerequisite->id]) }}">{{ $prerequisite->title }}</a></h4>
              <p class="work-muted work-text">{{ $prerequisite->project_title }}</p>
            </div>
            <div class="work-stack">
              <dl class="work-facts">
                <div>
                  <dt>Status</dt>
                  <dd>@include('admin.work.tasks.status', ['task' => $prerequisite])</dd>
                </div>
              </dl>
              @if ($prerequisite->planned_conflict)
                <p class="work-warning" data-work-dependency-conflict>Planned start conflicts with this unfinished prerequisite.</p>
              @endif
              @if ($canManageDependencies)
                <form class="work-actions" method="POST"
                  action="{{ route('admin.work.tasks.dependencies.destroy', ['task' => $task->id, 'prerequisite' => $prerequisite->id]) }}" data-work-dependency-remove>
                  @csrf
                  @method('DELETE')
                  <input type="hidden" name="revision" value="{{ $task->revision }}">
                  <button class="workspace-action" type="submit" aria-label="Remove prerequisite {{ $prerequisite->title }}">Remove prerequisite</button>
                </form>
              @endif
            </div>
          </li>
        @endforeach
      </ul>
      @include('admin.work.pagination', ['pages' => $prerequisites, 'label' => 'Prerequisite pages'])
    @endif
  </section>

  <section class="work-stack" aria-labelledby="work-dependents-heading" data-work-dependents>
    <h3 id="work-dependents-heading">Dependent tasks</h3>
    @if ($dependents->isEmpty())
      <div class="workspace-empty">
        @if ($dependents->total() > 0)
          <p>This page has no dependent tasks.</p>
          <a class="work-link" href="{{ $dependents->url(1) }}">Return to the first page</a>
        @else
          <p>No dependent tasks to show.</p>
        @endif
      </div>
    @else
      <ul class="work-list" role="list">
        @foreach ($dependents as $dependent)
          <li class="work-row" data-work-dependent-row>
            <div>
              <h4><a class="work-link work-text" href="{{ route('admin.work.tasks.show', ['task' => $dependent->id]) }}">{{ $dependent->title }}</a></h4>
              <p class="work-muted work-text">{{ $dependent->project_title }}</p>
            </div>
            <dl class="work-facts">
              <div>
                <dt>Status</dt>
                <dd>@include('admin.work.tasks.status', ['task' => $dependent])</dd>
              </div>
            </dl>
          </li>
        @endforeach
      </ul>
      @include('admin.work.pagination', ['pages' => $dependents, 'label' => 'Dependent task pages'])
    @endif
  </section>
</section>
