@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', $template['name'].' revision '.$revision->revision)
@section('header_title', $template['name'].' revision '.$revision->revision)

@include('invoice-templates.styles')

@section('content')
  <div class="template-workspace" data-portal-session-private>
    @php
      $publishedAt = \Carbon\CarbonImmutable::parse($revision->created_at);
    @endphp
    <div class="template-actions">
      <a class="template-link" href="{{ route('admin.invoice-templates.index') }}">Back to invoice templates</a>
      <p class="template-muted">Published <time datetime="{{ $publishedAt->toIso8601String() }}">{{ $publishedAt->format('M j, Y H:i T') }}</time></p>
    </div>

    @include('invoice-templates.sample')
  </div>
@endsection
