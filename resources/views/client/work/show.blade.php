@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Shared task')
@section('header_title', 'Shared task')

@include('admin.work.styles')

@section('content')
  <div class="work-page" data-client-work-task data-portal-session-private>
    <div class="work-actions">
      <a class="work-link" href="{{ route('portal.client.work.index') }}">Back to shared work</a>
    </div>
    @if (session()->has('workStatus'))
      <p class="workspace-panel" role="status" data-work-feedback>{{ session('workStatus') }}</p>
    @endif
    <section class="workspace-panel work-stack" aria-labelledby="client-shared-task-heading">
      <h2 id="client-shared-task-heading" class="work-text">{{ $sharedTask->client_title }}</h2>
      @if (filled($sharedTask->client_summary))
        <p class="work-text">{{ $sharedTask->client_summary }}</p>
      @endif
      <dl class="work-facts">
        <div>
          <dt>Status</dt>
          <dd>@include('admin.work.tasks.status', ['task' => $sharedTask])</dd>
        </div>
      </dl>
    </section>

    <section class="workspace-panel work-stack" aria-labelledby="client-shared-comments-heading" data-client-work-comments>
      <h2 id="client-shared-comments-heading">Shared comments</h2>
      @if ($sharedTask->archived_at === null)
      <form class="work-stack" method="POST" action="{{ route('portal.client.work.tasks.comments.store', ['task' => $sharedTask->task_id]) }}" data-client-work-comment-form>
        @csrf
        <input type="hidden" name="submission_id" value="{{ \Illuminate\Support\Str::isUuid(old('submission_id')) ? old('submission_id') : $commentSubmissionId }}">
        <div>
          <label class="workspace-label" for="client-work-comment">Comment to workspace team</label>
          <textarea class="workspace-field work-textarea" id="client-work-comment" name="body" maxlength="3000" rows="4" required
            @error('body') aria-invalid="true" aria-describedby="client-work-comment-error" @enderror>{{ is_string(old('body')) ? "\n".old('body') : '' }}</textarea>
          @error('body')
            <p class="work-error" id="client-work-comment-error" role="alert">{{ $message }}</p>
          @enderror
        </div>
        @error('submission_id')
          <p class="work-error" role="alert">{{ $message }}</p>
        @enderror
        <div class="work-actions">
          <button class="workspace-action" type="submit">Post comment</button>
        </div>
      </form>
      @else
        <p class="work-muted">This conversation is closed.</p>
      @endif

      @if ($comments->isEmpty())
        <div class="workspace-empty">
          @if ($comments->total() > 0)
            <p>This page has no comments.</p>
            <a class="work-link" href="{{ $comments->url(1) }}">Return to the first page</a>
          @else
            <p>No shared comments yet.</p>
          @endif
        </div>
      @else
        <ol class="work-list work-stack" role="list">
          @foreach ($comments as $comment)
            @php
              $postedAt = \Carbon\CarbonImmutable::parse($comment->created_at, 'UTC')->utc();
            @endphp
            <li class="work-stack" data-client-work-comment-row>
              <p class="work-muted">{{ (string) $comment->author_user_id === (string) $clientActorId ? 'You' : 'Workspace team' }} <time datetime="{{ $postedAt->toIso8601String() }}">{{ $postedAt->format('M j, Y H:i') }} UTC</time></p>
              <p class="work-text">{{ $comment->body }}</p>
            </li>
          @endforeach
        </ol>
        @include('admin.work.pagination', ['pages' => $comments, 'label' => 'Shared comment pages'])
      @endif
    </section>
  </div>
@endsection
