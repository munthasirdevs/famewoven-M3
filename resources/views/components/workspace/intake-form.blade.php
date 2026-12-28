@props(['title', 'action', 'submit'])

@if (auth()->user()->canManageSubmissions())
  <details class="workspace-panel p-4 sm:p-5" @if ($errors->any()) open @endif>
    <summary class="cursor-pointer text-sm font-semibold text-[#D4F54F] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4">{{ $title }}</summary>
    <form method="POST" action="{{ $action }}" class="mt-4 space-y-4">
      @csrf
      {{ $slot }}
      <button type="submit" class="workspace-action">{{ $submit }}</button>
    </form>
  </details>
@endif
