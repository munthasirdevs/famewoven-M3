@extends('portals.shell')

@section('title', 'Link your Google account')
@section('content')
  <section class="portal-card">
    <h1>Choose your Google account</h1>
    <p>Link only a Google account you control.</p>
    <a id="choose-google" class="portal-button" href="{{ $url }}" rel="noreferrer">Continue to Google</a>
  </section>
@endsection
