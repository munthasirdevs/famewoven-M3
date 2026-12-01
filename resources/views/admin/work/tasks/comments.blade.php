<section class="workspace-panel work-stack" aria-labelledby="work-comments-heading" data-work-comments>
  <h2 id="work-comments-heading">Task comments</h2>

  @php
    $oldShare = old('client_share_id');
    $oldMention = old('mention_id');
  @endphp
  @if ($project->archived_at === null)
  <form class="work-stack" method="POST" action="{{ route('admin.work.tasks.comments.store', ['task' => $task->id]) }}" data-work-comment-form>
    @csrf
    <input type="hidden" name="submission_id" value="{{ \Illuminate\Support\Str::isUuid(old('submission_id')) ? old('submission_id') : $commentSubmissionId }}">
    <div>
      <label class="workspace-label" for="work-comment-body">Comment</label>
      <textarea class="workspace-field work-textarea" id="work-comment-body" name="body" maxlength="3000" rows="4" required
        @error('body') aria-invalid="true" aria-describedby="work-comment-body-error" @enderror>{{ is_string(old('body')) ? "\n".old('body') : '' }}</textarea>
      @error('body')
        <p class="work-error" id="work-comment-body-error" role="alert">{{ $message }}</p>
      @enderror
    </div>
    <div class="work-grid">
      <div>
        <label class="workspace-label" for="work-comment-visibility">Who can see this comment?</label>
        <select class="workspace-field" id="work-comment-visibility" name="client_share_id"
          @error('client_share_id') aria-invalid="true" aria-describedby="work-comment-share-error" @enderror>
          <option value="" @selected(! is_string($oldShare) || ! array_key_exists($oldShare, $clientShareChoices))>Internal only</option>
          @foreach ($clientShareChoices as $id => $clientName)
            <option value="{{ $id }}" @selected($oldShare === $id)>Share with {{ $clientName }}</option>
          @endforeach
        </select>
        @error('client_share_id')
          <p class="work-error" id="work-comment-share-error" role="alert">{{ $message }}</p>
        @enderror
      </div>
      @if ($mentionChoices !== [] || $errors->has('mention_id'))
        <div>
          <label class="workspace-label" for="work-comment-mention">Mention staff member (optional)</label>
          <select class="workspace-field" id="work-comment-mention" name="mention_id"
            aria-describedby="work-comment-mention-help{{ $errors->has('mention_id') ? ' work-comment-mention-error' : '' }}" @error('mention_id') aria-invalid="true" @enderror>
            <option value="">No mention</option>
            @foreach ($mentionChoices as $id => $name)
              <option value="{{ $id }}" @selected(is_scalar($oldMention) && (string) $oldMention === (string) $id)>{{ $name }}</option>
            @endforeach
          </select>
          <p class="work-muted" id="work-comment-mention-help">Mentions are available for internal comments.</p>
          @error('mention_id')
            <p class="work-error" id="work-comment-mention-error" role="alert">{{ $message }}</p>
          @enderror
        </div>
      @endif
    </div>
    @error('submission_id')
      <p class="work-error" role="alert">{{ $message }}</p>
    @enderror
    <div class="work-actions">
      <button class="workspace-action" type="submit">Post comment</button>
    </div>
  </form>
  @else
    <p class="work-muted">This conversation is closed while the project is archived.</p>
  @endif

  @if ($comments->isEmpty())
    <div class="workspace-empty">
      @if ($comments->total() > 0)
        <p>This page has no comments.</p>
        <a class="work-link" href="{{ $comments->url(1) }}">Return to the first page</a>
      @else
        <p>No comments yet.</p>
      @endif
    </div>
  @else
    <ol class="work-list work-stack" role="list">
      @foreach ($comments as $comment)
        @php
          $postedAt = \Carbon\CarbonImmutable::parse($comment->created_at, 'UTC')->utc();
        @endphp
        <li class="work-stack" data-work-comment-row>
          <div>
            <p><strong data-work-comment-visibility>{{ $comment->client_share_id === null ? 'Internal only' : (filled($comment->shared_client_name) ? 'Shared with '.$comment->shared_client_name : 'Former client share') }}</strong></p>
            <p class="work-muted">{{ $comment->author_name ?? 'Former workspace member' }} <time datetime="{{ $postedAt->toIso8601String() }}">{{ $postedAt->format('M j, Y H:i') }} UTC</time></p>
          </div>
          @if (filled($comment->mention_name))
            <p class="work-muted" data-work-comment-mention>Mentioned {{ $comment->mention_name }}</p>
          @endif
          <p class="work-text">{{ $comment->body }}</p>
        </li>
      @endforeach
    </ol>
    @include('admin.work.pagination', ['pages' => $comments, 'label' => 'Task comment pages'])
  @endif
</section>
