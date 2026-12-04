@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Review draft conflict')
@section('header_title', 'Review draft conflict')

@include('invoice-drafts.styles')

@section('content')
  <div class="draft-workspace" data-invoice-draft-conflict data-portal-session-private>
    <x-billing-heading title="Review draft conflict" detail="Another save changed this draft. Review the saved version and the proposed changes."
      :back-url="route('admin.invoice-drafts.index')" back-label="Invoice drafts">
      <a class="workspace-action" href="{{ route('admin.invoice-drafts.edit', ['draft' => $draft->id]) }}">Open current draft</a>
    </x-billing-heading>

    <div class="draft-stack draft-compare">
      @include('invoice-drafts.snapshot', ['version' => 'winning', 'snapshot' => $conflict->winning_snapshot])
      @include('invoice-drafts.snapshot', ['version' => 'proposed', 'snapshot' => $conflict->proposed_snapshot])
    </div>

    <section class="workspace-panel draft-stack" aria-labelledby="draft-reopen-heading">
      <h2 id="draft-reopen-heading">Continue with the proposed version</h2>
      <p>Create a separate draft with the proposed details and line items.</p>
      <form class="draft-actions" method="POST" action="{{ route('admin.invoice-drafts.conflicts.reopen', ['draft' => $draft->id, 'save' => $conflict->save_id]) }}" data-invoice-draft-reopen>
        @csrf
        <button class="workspace-action workspace-action--primary" type="submit">Reopen a copy</button>
      </form>
    </section>
  </div>
@endsection
