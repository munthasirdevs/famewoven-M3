@extends('admin.layouts.app')

@php
  $portalLabel = $portal->viewData()['label'];
  $intake = $portal === \App\Enums\Portal::Influencer ? 'Creators' : 'Clients';
@endphp

@section('title', $portalLabel.' Portal Access Requests')
@section('header_title', $intake)

@section('content')
  @include('admin.partials.dashboard-record-range', ['dateRange' => $dashboardDateRange])
  <div class="space-y-6">
    @include('admin.intake.tabs')

    <header class="flex flex-wrap items-center justify-between gap-4">
      <h2 class="font-head text-2xl font-bold text-[#F2F5EC]">{{ $portalLabel }} portal access requests</h2>
      <a class="workspace-action" href="{{ route('admin.onboarding.index', ['portal' => $portal->value]) }}">Review verified requests</a>
    </header>

    <div class="workspace-panel overflow-hidden">
      <div class="overflow-x-auto" role="region" aria-label="{{ $portalLabel }} portal access request results" tabindex="0">
        <table class="workspace-table w-full text-left">
          <thead class="border-b border-white/10 text-[#9AA391]">
            <tr>
              <th scope="col" class="px-5 py-4">Applicant</th>
              <th scope="col" class="px-5 py-4">Status</th>
              <th scope="col" class="px-5 py-4">Requested</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-white/10">
            @forelse ($requests as $accessRequest)
              <tr>
                <th scope="row" class="px-5 py-4 text-[#F2F5EC]">
                  <span class="block font-semibold">{{ $accessRequest->name }}</span>
                  <span class="block break-all font-normal text-[#9AA391]">{{ $accessRequest->email }}</span>
                </th>
                <td class="px-5 py-4 text-[#F2F5EC]">
                  {{ match ($accessRequest->status) {
                    \App\Enums\OnboardingStatus::PendingVerification => $accessRequest->expires_at->isPast() ? 'Verification expired' : 'Pending verification',
                    \App\Enums\OnboardingStatus::PendingApproval => 'Awaiting review',
                    \App\Enums\OnboardingStatus::Accepted => 'Approved',
                    \App\Enums\OnboardingStatus::Denied => 'Denied',
                    \App\Enums\OnboardingStatus::Revoked => 'Revoked',
                  } }}
                </td>
                <td class="px-5 py-4 text-[#9AA391]">
                  <time datetime="{{ $accessRequest->created_at->toIso8601String() }}">{{ $accessRequest->created_at->format('M j, Y') }}</time>
                </td>
              </tr>
            @empty
              <tr><td class="workspace-empty" colspan="3">No {{ strtolower($portalLabel) }} portal access requests found.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      @if ($requests->hasPages())
        <div class="border-t border-white/10 p-4">{{ $requests->links() }}</div>
      @endif
    </div>
  </div>
@endsection
