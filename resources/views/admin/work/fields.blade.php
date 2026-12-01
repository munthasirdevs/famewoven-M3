@php
  $oldTitle = old('title');
  $oldDescription = old('description');
@endphp

@if ($errors->any())
  <div class="work-errors work-error" role="alert">
    <p>Review the form before submitting.</p>
    <ul>
      @foreach ($errors->all() as $error)
        <li>{{ $error }}</li>
      @endforeach
    </ul>
  </div>
@endif

<div>
  <label class="workspace-label" for="work-title">Title</label>
  <input class="workspace-field" id="work-title" name="title" type="text" required maxlength="160"
    value="{{ is_string($oldTitle) ? $oldTitle : '' }}"
    @error('title') aria-invalid="true" aria-describedby="work-title-error" @enderror>
  @error('title')
    <p id="work-title-error" class="work-error">{{ $message }}</p>
  @enderror
</div>

<div>
  <label class="workspace-label" for="work-description">Description (optional)</label>
  <textarea class="workspace-field work-textarea" id="work-description" name="description" rows="4" maxlength="2000"
    @error('description') aria-invalid="true" aria-describedby="work-description-error" @enderror>{{ is_string($oldDescription) ? "\n".$oldDescription : '' }}</textarea>
  @error('description')
    <p id="work-description-error" class="work-error">{{ $message }}</p>
  @enderror
</div>
