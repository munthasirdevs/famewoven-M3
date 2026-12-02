@extends('admin.layouts.app')

@section('title', 'God Settings Re-Authentication')
@section('header_title', 'Owner Step-Up Verification')

@section('content')
<div class="max-w-lg mx-auto my-8 rounded-3xl bg-[#0E120C] border border-[#D4F54F]/30 p-5 sm:p-8 text-[#F2F5EC] space-y-6">
  <div>
    <div class="text-[11px] font-mono uppercase tracking-[0.2em] text-[#D4F54F]">God Settings Gate</div>
    <h2 class="font-head text-2xl font-bold text-[#F2F5EC] mt-1">Verify Owner Password</h2>
    <p class="text-sm text-[#9AA391] mt-1">Access to root platform security, secrets, succession, backups, and maintenance requires fresh password verification within the last 5 minutes.</p>
  </div>

  @if ($errors->any())
    <div role="alert" class="rounded-xl border border-red-400/40 bg-red-500/10 px-4 py-3 text-sm text-red-100">
      {{ $errors->first() }}
    </div>
  @endif

  <form method="POST" action="{{ route('admin.god-settings.reauth.verify') }}" class="space-y-4">
    @csrf
    <div>
      <label for="god-reauth-password" class="block text-xs font-mono uppercase tracking-wider text-[#9AA391] mb-1.5">Current Owner Password</label>
      <input id="god-reauth-password" type="password" name="password" required autofocus autocomplete="current-password"
             class="w-full px-4 py-2.5 rounded-xl bg-[#080A07] border border-white/20 text-sm text-[#F2F5EC] focus:border-[#D4F54F] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#D4F54F]">
    </div>
    <div class="flex flex-col items-stretch gap-3 pt-2 sm:flex-row sm:items-center sm:justify-between">
      <a href="{{ route('admin.dashboard') }}" class="inline-flex items-center min-h-[44px] text-xs font-mono text-[#9AA391] hover:text-[#F2F5EC]">Back to Dashboard</a>
      <button type="submit"
              class="w-full sm:w-auto px-6 py-2.5 rounded-full bg-[#D4F54F] text-[#080A07] font-mono text-xs font-bold uppercase tracking-wider hover:bg-[#E7FF7A] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#D4F54F]">
        Verify &amp; Unlock (5 min)
      </button>
    </div>
  </form>
</div>
@endsection
