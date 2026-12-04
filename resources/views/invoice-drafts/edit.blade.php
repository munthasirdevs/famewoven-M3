@extends('layouts.workspace', ['workspacePortal' => $portal])

@section('title', 'Edit invoice draft')
@section('header_title', 'Edit invoice draft')

@section('content')
  @include('invoice-drafts.editor')
@endsection
