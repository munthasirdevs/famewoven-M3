<section class="workspace-panel work-stack" aria-labelledby="work-task-shares-heading" data-work-task-shares>
  <h2 id="work-task-shares-heading">Client sharing</h2>
  <p class="work-muted">Clients see the shared title, summary, status, and comments posted to their share.</p>

  @if ($clientChoices !== [])
    @php
      $oldClient = old('client_user_id');
    @endphp
    <form class="work-stack" method="POST" action="{{ route('admin.work.tasks.shares.store', ['task' => $task->id]) }}" data-work-share-form>
      @csrf
      <input type="hidden" name="revision" value="{{ $task->revision }}">
      <div>
        <label class="workspace-label" for="work-share-client">Client</label>
        <select class="workspace-field" id="work-share-client" name="client_user_id" required
          @error('client_user_id') aria-invalid="true" aria-describedby="work-share-client-error" @enderror>
          <option value="">Select a client</option>
          @foreach ($clientChoices as $id => $name)
            <option value="{{ $id }}" @selected(is_scalar($oldClient) && (string) $oldClient === (string) $id)>{{ $name }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label class="workspace-label" for="work-share-title">Title visible to the client</label>
        <input class="workspace-field" id="work-share-title" type="text" name="client_title" maxlength="160" required
          value="{{ is_string(old('client_title')) ? old('client_title') : '' }}"
          @error('client_title') aria-invalid="true" aria-describedby="work-share-title-error" @enderror>
        @error('client_title')
          <p class="work-error" id="work-share-title-error" role="alert">{{ $message }}</p>
        @enderror
      </div>
      <div>
        <label class="workspace-label" for="work-share-summary">Summary visible to the client (optional)</label>
        <textarea class="workspace-field work-textarea" id="work-share-summary" name="client_summary" maxlength="3000" rows="4"
          @error('client_summary') aria-invalid="true" aria-describedby="work-share-summary-error" @enderror>{{ is_string(old('client_summary')) ? "\n".old('client_summary') : '' }}</textarea>
        @error('client_summary')
          <p class="work-error" id="work-share-summary-error" role="alert">{{ $message }}</p>
        @enderror
      </div>
      <div class="work-actions">
        <button class="workspace-action" type="submit">Share task</button>
      </div>
    </form>
  @else
    <p class="work-muted">No eligible clients to add.</p>
  @endif
  @error('client_user_id')
    <p class="work-error" id="work-share-client-error" role="alert">{{ $message }}</p>
  @enderror

  @if (count($shares) > 0)
    <ul class="work-list" role="list">
      @foreach ($shares as $share)
        <li class="work-row" data-work-share-row>
          <div>
            <h3 class="work-text">{{ $share->client_name }}</h3>
            <p class="work-muted work-text">{{ $share->client_title }}</p>
            @if (filled($share->client_summary))
              <p class="work-text">{{ $share->client_summary }}</p>
            @endif
          </div>
          <form class="work-actions" method="POST" action="{{ route('admin.work.tasks.shares.destroy', ['task' => $task->id, 'share' => $share->id]) }}" data-work-share-revoke>
            @csrf
            @method('DELETE')
            <input type="hidden" name="revision" value="{{ $task->revision }}">
            <button class="workspace-action" type="submit" aria-label="Revoke access for {{ $share->client_name }}">Revoke access</button>
          </form>
        </li>
      @endforeach
    </ul>
  @else
    <p class="workspace-empty">No active client shares.</p>
  @endif
</section>
