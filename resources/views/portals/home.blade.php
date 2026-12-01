@extends('layouts.workspace', ['workspacePortal' => \App\Enums\Portal::from($portal['slug'])])

@section('title', $portal['label'].' Workspace')
@section('header_title', $portal['label'].' workspace')

@section('content')
  <div class="workspace-panel">
    <p class="workspace-empty">No records have been shared with this account yet.</p>
  </div>
@endsection
