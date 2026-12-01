@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Shared work')
@section('header_title', 'Shared work')

@section('content')
  <section class="workspace-panel" aria-labelledby="client-work-unavailable-title">
    <h2 id="client-work-unavailable-title">Shared work is temporarily unavailable</h2>
    <a class="workspace-action" href="{{ route('portal.client.work.index') }}">Retry loading shared work</a>
  </section>
@endsection
