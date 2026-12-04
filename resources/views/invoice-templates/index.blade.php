@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Invoice templates')
@section('header_title', 'Invoice templates')

@include('invoice-templates.styles')

@section('content')
  <div class="template-workspace finance-billing" data-invoice-template-gallery data-portal-session-private>
    <x-billing-heading title="Invoice templates" detail="Published layouts and revision history."
      :back-url="auth()->user()->can('manage-invoice-drafts') ? route('admin.invoice-drafts.index') : route('admin.invoices.index')"
      :back-label="auth()->user()->can('manage-invoice-drafts') ? 'Drafts' : 'Invoices'">
      @can('manage-invoice-drafts')
        <a class="workspace-action workspace-action--primary" href="{{ route('admin.invoices.create') }}">New entry</a>
      @endcan
    </x-billing-heading>
    <ul class="template-grid template-collection" role="list" aria-label="Invoice layouts">
      @foreach ($templates as $template)
        <li class="workspace-panel template-stack" data-invoice-template="{{ $template['layout'] }}">
          <div>
            <h2>Famewoven invoice</h2>
            <p class="template-muted">The shared layout for light and dark invoices.</p>
          </div>

          <p>{{ $template['revision'] === 0 ? 'Default layout' : 'Current published revision '.$template['revision'] }}</p>
          <div class="template-actions">
            <a class="workspace-action" href="{{ route('admin.invoice-templates.edit', ['layout' => $template['layout']]) }}">Template settings</a>
          </div>

          @if ($template['history']->isNotEmpty())
            <details class="template-history">
              <summary>Published revisions</summary>
              <ul class="template-collection" role="list">
                @foreach ($template['history'] as $revision)
                  @php
                    $publishedAt = \Carbon\CarbonImmutable::parse($revision->created_at);
                  @endphp
                  <li>
                    <a class="template-link" href="{{ route('admin.invoice-templates.revisions.show', ['layout' => $template['layout'], 'revision' => $revision->revision]) }}"
                      aria-label="{{ $template['name'] }} revision {{ $revision->revision }}">Revision {{ $revision->revision }}</a>
                    <time class="template-muted" datetime="{{ $publishedAt->toIso8601String() }}">{{ $publishedAt->format('M j, Y') }}</time>
                  </li>
                @endforeach
              </ul>
            </details>
          @endif
        </li>
      @endforeach
    </ul>
  </div>
@endsection
