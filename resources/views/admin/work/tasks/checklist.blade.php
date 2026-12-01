<section class="workspace-panel work-stack" aria-labelledby="work-checklist-heading" data-work-checklist>
  <h2 id="work-checklist-heading">Checklist</h2>
  <p data-work-checklist-progress>{{ $checklistProgress['done'] }} of {{ $checklistProgress['total'] }} checklist items complete</p>

  @if ($canEditChecklist)
    @unless (old('action'))
      @foreach (['checked', 'revision'] as $field)
        @error($field)
          <p class="work-error" role="alert">{{ $message }}</p>
        @enderror
      @endforeach
    @endunless
    <form class="work-stack" method="POST" action="{{ route('admin.work.tasks.checklist.store', ['task' => $task->id]) }}" data-work-checklist-create>
      @csrf
      <input type="hidden" name="submission_id" value="{{ \Illuminate\Support\Str::isUuid(old('submission_id')) ? old('submission_id') : $checklistSubmissionId }}">
      <div>
        <label class="workspace-label" for="work-checklist-title">New checklist item</label>
        <input class="workspace-field" id="work-checklist-title" type="text" name="title" maxlength="160" required
          value="{{ is_string(old('title')) ? old('title') : '' }}"
          @error('title') aria-invalid="true" aria-describedby="work-checklist-title-error" @enderror>
        @error('title')
          <p class="work-error" id="work-checklist-title-error" role="alert">{{ $message }}</p>
        @enderror
      </div>
      @error('submission_id')
        <p class="work-error" role="alert">{{ $message }}</p>
      @enderror
      <div class="work-actions">
        <button class="workspace-action" type="submit">Add checklist item</button>
      </div>
    </form>
  @endif

  @if ($checklist->isEmpty())
    <div class="workspace-empty">
      @if ($checklist->total() > 0)
        <p>This page has no checklist items.</p>
        <a class="work-link" href="{{ $checklist->url(1) }}">Return to the first page</a>
      @else
        <p>No checklist items yet.</p>
      @endif
    </div>
  @else
    <ul class="work-list" role="list">
      @foreach ($checklist as $item)
        <li class="work-row" data-work-checklist-row>
          <div>
            <h3 class="work-text">{{ $item->title }}</h3>
            <p class="work-muted">{{ $item->is_checked ? 'Complete' : 'Incomplete' }}</p>
          </div>
          @if ($canEditChecklist)
            <form class="work-actions" method="POST" action="{{ route('admin.work.tasks.checklist.update', ['task' => $task->id, 'item' => $item->id]) }}" data-work-checklist-update>
              @csrf
              @method('PATCH')
              <input type="hidden" name="revision" value="{{ $item->revision }}">
              <input type="hidden" name="checked" value="{{ $item->is_checked ? '0' : '1' }}">
              <button class="workspace-action" type="submit" aria-label="{{ $item->is_checked ? 'Mark incomplete' : 'Mark complete' }}: {{ $item->title }}">
                {{ $item->is_checked ? 'Mark incomplete' : 'Mark complete' }}
              </button>
            </form>
          @endif
        </li>
      @endforeach
    </ul>
    @include('admin.work.pagination', ['pages' => $checklist, 'label' => 'Checklist pages'])
  @endif
</section>
