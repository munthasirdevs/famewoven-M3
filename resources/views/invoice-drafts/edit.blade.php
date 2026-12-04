@extends('layouts.workspace', ['workspacePortal' => $portal])

@php($editorTitle = $draft->id === null ? 'New invoice' : 'Edit invoice draft')
@section('title', $editorTitle)
@section('header_title', $editorTitle)

@section('content')
  <div class="draft-workspace">
    <x-billing-heading :title="$editorTitle"
      :back-url="$draft->id === null ? route('admin.invoices.index') : route('admin.invoice-drafts.index')"
      :back-label="$draft->id === null ? 'Invoices' : 'Drafts'" />
    @include('invoice-drafts.editor')
  </div>
@endsection
