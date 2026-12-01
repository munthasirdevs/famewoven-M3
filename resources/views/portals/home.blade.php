@extends('portals.shell')

@section('title', $portal['label'].' Workspace')

@section('content')
  <header class="portal-heading">
    <h1>{{ $portal['label'] }} workspace</h1>
  </header>

  <div class="portal-card">
    @include('portals.notices')

    <p class="portal-empty">No records have been shared with this account yet.</p>

    <a class="portal-link" href="{{ route(\App\Enums\Portal::from($portal['slug'])->routeName('security')) }}">Account security</a>

    <form method="POST" action="{{ route($portal['logout']) }}">
      @csrf
      <button class="portal-button portal-button--secondary" type="submit">Sign out</button>
    </form>
  </div>
@endsection

@push('portal-dialogs')
  @include('portals.session', ['sessionSignInUrl' => route($portal['login'])])
@endpush
