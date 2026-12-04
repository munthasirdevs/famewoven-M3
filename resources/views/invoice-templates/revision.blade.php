@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', $template['name'].' revision '.$revision->revision)
@section('header_title', $template['name'].' revision '.$revision->revision)

@include('invoice-templates.styles')

@section('content')
  <div class="template-workspace" data-portal-session-private>
    @php
      $publishedAt = \Carbon\CarbonImmutable::parse($revision->created_at);
    @endphp
    <x-billing-heading :title="$template['name'].' revision '.$revision->revision"
      :back-url="route('admin.invoice-templates.index')" back-label="Invoice templates" />
    <div class="template-actions">
      <p class="template-muted">Published <time datetime="{{ $publishedAt->toIso8601String() }}">{{ $publishedAt->format('M j, Y H:i T') }}</time></p>
    </div>

    @include('invoice-templates.sample')
  </div>
@endsection
