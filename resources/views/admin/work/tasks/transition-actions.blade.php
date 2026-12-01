<section class="workspace-panel work-stack" aria-labelledby="work-task-actions-heading" data-work-task-actions>
  <h2 id="work-task-actions-heading">Available actions</h2>
  @if ($errors->any())
    <div class="work-errors work-error" role="alert">
      <p>Review the action before submitting.</p>
      <ul>
        @foreach ($errors->all() as $error)
          <li>{{ $error }}</li>
        @endforeach
      </ul>
    </div>
  @endif
  @foreach ($task->available_actions as $actionKey => $action)
    @if ($action['requires_reason'] || $action['requires_blocker'])
      <details class="work-transition-details" @if (old('action') === $actionKey) open @endif>
        <summary>{{ $action['label'] }}</summary>
        @include('admin.work.tasks.transition-form')
      </details>
    @else
      @include('admin.work.tasks.transition-form')
    @endif
  @endforeach
</section>
