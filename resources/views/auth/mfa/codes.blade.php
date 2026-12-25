@extends('portals.shell')

@section('title', 'Save your recovery codes')
@section('content')
  <header class="portal-heading">
    <h1>Save your recovery codes</h1>
    <p>{{ $description }} Each code works once. Keep these codes somewhere safe. You will only see them once.</p>
  </header>
  <section class="portal-card portal-form">
    <div>
      @foreach ($codes as $code)
        <div><code>{{ $code }}</code></div>
      @endforeach
    </div>
    <a class="portal-button" href="{{ route($portal->routeName('security')) }}">I saved my codes</a>
  </section>
@endsection
