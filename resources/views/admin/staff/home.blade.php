@extends('admin.layouts.app')

@section('title', 'Workspace')
@section('header_title', 'Workspace')
@section('content')
<div class="staff-panel">
  <h2>{{ auth()->user()->isAdmin() ? 'Admin' : (auth()->user()->staff_title ?: 'Staff') }}</h2>
  <p>Choose a page to open your work.</p>
  <div class="staff-links">
    @forelse ($staffLinks as $item)
      <a href="{{ route($item['route']) }}">{{ $item['title'] }} <span aria-hidden="true">&rarr;</span></a>
    @empty
      <p>No workspace pages are assigned yet. Ask your administrator for access.</p>
    @endforelse
  </div>
</div>
@endsection
