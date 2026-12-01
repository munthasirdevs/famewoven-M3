@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Invoice templates')
@section('header_title', 'Invoice templates')

@include('invoice-templates.styles')

@section('content')
  <div class="template-workspace" data-invoice-template-gallery data-portal-session-private>
    <div class="template-actions">
      <a class="template-link" href="{{ route('admin.invoices.index') }}">Back to invoices</a>
    </div>

    <ul class="template-grid template-collection" role="list" aria-label="Invoice layouts">
      @foreach ($templates as $template)
        <li class="workspace-panel template-stack" data-invoice-template="{{ $template['layout'] }}">
          <div>
            <h2>{{ $template['name'] }}</h2>
            <p class="template-muted">
              @switch($template['layout'])
                @case('standard') Billing details followed by line items and totals. @break
                @case('detailed') More room for service descriptions and billing details. @break
                @case('compact') Condensed billing details and line items. @break
              @endswitch
            </p>
          </div>

          <p>{{ $template['revision'] === 0 ? 'Default layout' : 'Current published revision '.$template['revision'] }}</p>
          <div class="template-actions">
            <a class="workspace-action workspace-action--primary" href="{{ route('admin.invoice-templates.edit', ['layout' => $template['layout']]) }}">Edit {{ $template['name'] }}</a>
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
