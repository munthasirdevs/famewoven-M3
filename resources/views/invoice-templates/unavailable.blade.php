@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Invoice templates unavailable')
@section('header_title', 'Invoice templates')

@include('invoice-templates.styles')

@section('content')
  <div class="template-workspace">
    <section class="workspace-panel template-stack" aria-labelledby="template-unavailable-heading">
      <h2 id="template-unavailable-heading">Invoice template unavailable</h2>
      <p class="template-muted">Return to the template list to try again or start a new preview.</p>
      <div class="template-actions">
        <a class="workspace-action" href="{{ route('admin.invoice-templates.index') }}">Back to invoice templates</a>
      </div>
    </section>
  </div>
@endsection
