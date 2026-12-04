@php
  $selectFilters = ['project' => ['Project', 'All projects', $projects]];
  if ($taskView !== 'mine') $selectFilters['assignee'] = ['Assignee', 'All assignees', ['unassigned' => 'Unassigned'] + $assignees];
  $selectFilters['status'] = ['Status', 'All statuses', $statuses];
  $selectFilters['priority'] = ['Priority', 'All priorities', $priorities];
@endphp

<section class="workspace-panel work-stack work-ui-filter-panel" aria-labelledby="work-filters-heading">
  <h2 id="work-filters-heading">Filter tasks</h2>
  <form class="work-stack" method="GET" action="{{ route('admin.work.tasks.index') }}" data-work-filters aria-labelledby="work-filters-heading">
    @foreach ($viewBase as $name => $value)
      <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    @if ($errors->any())
      <div class="work-errors work-error" role="alert">
        <ul>
          @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
          @endforeach
        </ul>
      </div>
    @endif
    <div class="work-grid">
      @foreach ($selectFilters as $filter => [$label, $any, $options])
        <div>
          <label class="workspace-label" for="work-filter-{{ $filter }}">{{ $label }}</label>
          <select class="workspace-field" id="work-filter-{{ $filter }}" name="{{ $filter }}">
            <option value="">{{ $any }}</option>
            @foreach ($options as $key => $option)
              <option value="{{ $key }}" @selected((string) ($taskFilters[$filter] ?? '') === (string) $key)>{{ $option }}</option>
            @endforeach
          </select>
        </div>
      @endforeach
      <div>
        <label class="workspace-label" for="work-filter-due-from">Due from</label>
        <input class="workspace-field" id="work-filter-due-from" name="due_from" type="date" value="{{ $taskFilters['due_from'] ?? '' }}">
      </div>
      <div>
        <label class="workspace-label" for="work-filter-due-to">Due through</label>
        <input class="workspace-field" id="work-filter-due-to" name="due_to" type="date" value="{{ $taskFilters['due_to'] ?? '' }}">
      </div>
      <div>
        <label class="workspace-label" for="work-filter-sort">Sort by</label>
        <select class="workspace-field" id="work-filter-sort" name="sort">
          <option value="created" @selected(($taskFilters['sort'] ?? 'created') === 'created')>Newest first</option>
          <option value="due" @selected(($taskFilters['sort'] ?? '') === 'due')>Due date first</option>
        </select>
      </div>
    </div>
    <label class="work-checkbox">
      <input type="checkbox" name="overdue" value="1" @checked(! empty($taskFilters['overdue']))>
      <span>Overdue only</span>
    </label>
    <div class="work-actions">
      <button class="workspace-action workspace-action--primary" type="submit">Apply filters</button>
      @if ($hasFilters || isset($taskFilters['sort']))
        <a class="work-link" href="{{ route('admin.work.tasks.index', $viewBase) }}">Clear filters</a>
      @endif
    </div>
  </form>

  <div class="work-actions">
    <form method="POST" action="{{ route('admin.work.tasks.filters') }}" data-work-save-filters>
      @csrf
      @foreach ($taskFilters as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
      @endforeach
      <button class="workspace-action" type="submit">Save current filters</button>
    </form>
    @if ($savedFilters !== null)
      <a class="work-link" href="{{ route('admin.work.tasks.index', $savedFilters) }}" data-work-apply-saved-filters>Apply saved filters</a>
    @endif
  </div>
</section>
