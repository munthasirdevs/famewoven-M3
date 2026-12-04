@extends('admin.layouts.app')

@section('title', 'Access requests')
@section('header_title', 'Access requests')

@section('content')
  @php
    $rangeParameters = $dashboardDateRange?->destinationParameters() ?? [];
    $reviewParameters = $rangeParameters + ($portal ? ['portal' => $portal->value] : []);
    $historyRoute = match ($portal) {
      \App\Enums\Portal::Client => 'admin.strategy-calls.access',
      \App\Enums\Portal::Partner => 'admin.strategy-calls.partner-access',
      \App\Enums\Portal::Influencer => 'admin.creators.access',
      default => null,
    };
  @endphp
  @include('admin.partials.dashboard-record-range', ['dateRange' => $dashboardDateRange ?? null])
  <div class="space-y-6">
    <header class="flex flex-wrap items-center justify-between gap-4">
      <p class="text-sm text-[#9AA391]">
        @if ($portal)
          Review verified requests for {{ strtolower($portal->viewData()['label']) }} portal access.
        @else
          Review verified requests for influencer, business partner, and client access.
        @endif
      </p>
      @if ($historyRoute)
        <a class="workspace-action" href="{{ route($historyRoute, $rangeParameters) }}">Portal access history</a>
      @else
        <a class="text-sm font-semibold text-[#D4F54F] hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#D4F54F]"
          href="{{ route('admin.users.index') }}">Staff directory</a>
      @endif
    </header>

    @error('email')
      <p class="workspace-notice workspace-notice--error" role="alert">{{ $message }}</p>
    @enderror

    @if ($requests->isEmpty())
      <p class="glass rounded-2xl border border-white/10 p-6 text-sm text-[#F2F5EC]">
        {{ $dashboardDateRange ? 'No verified requests are waiting for review in this date range.' : 'No verified requests are waiting for review.' }}
      </p>
    @else
      <div class="glass overflow-hidden rounded-2xl border border-white/10">
        <div class="overflow-x-auto" role="region" aria-label="Access review requests" tabindex="0">
          <table class="workspace-table w-full text-left text-sm">
            <caption class="sr-only">Verified access requests pending review</caption>
            <thead class="border-b border-white/10 text-[#9AA391]">
              <tr>
                <th scope="col" class="px-5 py-4">Applicant</th>
                <th scope="col" class="px-5 py-4">Requested role</th>
                <th scope="col" class="px-5 py-4">Email verified</th>
                <th scope="col" class="px-5 py-4">Decision</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-white/10">
              @foreach ($requests as $accessRequest)
                <tr>
                  <th scope="row" class="px-5 py-4 align-top">
                    <span class="block font-semibold text-[#F2F5EC]">{{ $accessRequest->name }}</span>
                    <span class="block break-all font-normal text-[#9AA391]">{{ $accessRequest->email }}</span>
                  </th>
                  <td class="px-5 py-4 align-top text-[#F2F5EC]">{{ \Illuminate\Support\Str::headline($accessRequest->role) }}</td>
                  <td class="px-5 py-4 align-top text-[#9AA391]">
                    <time datetime="{{ $accessRequest->verified_at->toIso8601String() }}">{{ $accessRequest->verified_at->format('M j, Y · H:i T') }}</time>
                  </td>
                  <td class="px-5 py-4">
                    <div class="flex flex-wrap items-center gap-2">
                      <form method="POST" action="{{ route('admin.onboarding.approve', ['onboarding' => $accessRequest] + $reviewParameters) }}">
                        @csrf
                        <button type="submit" aria-label="Approve access for {{ $accessRequest->name }}"
                          class="rounded-full bg-[#D4F54F] px-4 py-2 font-semibold text-[#101210] hover:bg-[#F0FFB0] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#D4F54F]">Approve</button>
                      </form>
                      <form method="POST" action="{{ route('admin.onboarding.deny', ['onboarding' => $accessRequest] + $reviewParameters) }}">
                        @csrf
                        <button type="submit" aria-label="Deny access for {{ $accessRequest->name }}"
                          class="rounded-full border border-white/20 px-4 py-2 font-semibold text-[#F2F5EC] hover:border-white/50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#D4F54F]">Deny</button>
                      </form>
                    </div>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>

        @if ($requests->hasPages())
          <div class="border-t border-white/10 p-4">
            {{ $requests->links() }}
          </div>
        @endif
      </div>
    @endif
  </div>
@endsection
