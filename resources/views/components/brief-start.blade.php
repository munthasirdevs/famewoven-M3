@csrf
<input type="hidden" name="submission_id" value="{{ \Illuminate\Support\Str::isUuid(old('submission_id')) ? old('submission_id') : (string) \Illuminate\Support\Str::uuid() }}">
<div id="{{ $prefix }}-errors" role="alert" @class(['brief-warning', 'hidden' => !$errors->any()])>
  @if ($errors->any()){{ implode(' ', $errors->all()) }}@endif
</div>
