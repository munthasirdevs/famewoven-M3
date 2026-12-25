@extends('legal.base')

@section('robots', 'noindex, follow')
@section('title', 'My Analytics Data — Famewoven')
@section('description', 'View or download first-party analytics records associated with this browser, or erase stored analytics data.')
@section('legal_heading', 'My Analytics Data')
@section('legal_summary', 'Review any first-party analytics records linked to this browser identifier, download a JSON copy, or erase them.')

@section('legal_body')
  @php
    $records = $analyticsData['events'] ?? [];
    $recordCount = (int) ($analyticsData['record_count'] ?? count($records));
    $downloadUrl = request()->getBaseUrl().route('privacy.analytics-data', ['download' => 1], false);
  @endphp

  <section class="legal-section">
    <span class="legal-section__number">01 / Browser summary</span>
    <h2>{{ $hasIdentifier ? 'Browser-linked analytics records.' : 'No active analytics identifier found.' }}</h2>
    <p class="legal-status">
      Status:
      <strong id="cookie-page-status">
        {{ $hasIdentifier ? $recordCount.' '.($recordCount === 1 ? 'record' : 'records').' found' : 'No active analytics identifier' }}
      </strong>
    </p>
    @if (! empty($analyticsData['message']))
      <p>{{ $analyticsData['message'] }}</p>
    @elseif ($recordCount === 0)
      <p>An analytics identifier is present for this browser, and no retained events match it right now.</p>
    @else
      <p>These first-party events were recorded for this browser while optional analytics was enabled.</p>
    @endif

    <div class="legal-actions" style="margin-top: 1.5rem;">
      <a href="{{ $downloadUrl }}" class="legal-button">Download JSON copy</a>
      <a href="{{ route('legal.cookies') }}" class="legal-button legal-button--quiet">Cookie preferences</a>
      <button type="button" id="cookie-page-erase" class="legal-button legal-button--quiet">Erase my analytics data</button>
    </div>
    <p id="cookie-page-feedback" class="legal-feedback" role="status" aria-live="polite"></p>
  </section>

  @if ($recordCount > 0)
  <section class="legal-section">
    <span class="legal-section__number">02 / Recorded events</span>
    <h2>Stored activity log.</h2>
    <div style="overflow-x: auto; margin-top: 1.25rem; border: 1px solid rgba(242, 245, 236, .16); border-radius: 10px; background: #111710;">
      <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: .82rem; min-width: 540px;">
        <thead>
          <tr style="border-bottom: 1px solid rgba(212, 245, 79, .24); background: #172015;">
            <th style="padding: .85rem 1rem; color: #D4F54F; font-family: 'JetBrains Mono', monospace; font-size: .7rem; text-transform: uppercase;">Time (UTC)</th>
            <th style="padding: .85rem 1rem; color: #D4F54F; font-family: 'JetBrains Mono', monospace; font-size: .7rem; text-transform: uppercase;">Type</th>
            <th style="padding: .85rem 1rem; color: #D4F54F; font-family: 'JetBrains Mono', monospace; font-size: .7rem; text-transform: uppercase;">Path</th>
            <th style="padding: .85rem 1rem; color: #D4F54F; font-family: 'JetBrains Mono', monospace; font-size: .7rem; text-transform: uppercase;">Source</th>
            <th style="padding: .85rem 1rem; color: #D4F54F; font-family: 'JetBrains Mono', monospace; font-size: .7rem; text-transform: uppercase;">Device</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($records as $event)
            <tr style="border-bottom: 1px solid rgba(242, 245, 236, .08);">
              <td style="padding: .8rem 1rem; color: #AAB6A2; font-family: 'JetBrains Mono', monospace; white-space: nowrap;">{{ $event['occurred_at'] ?? '—' }}</td>
              <td style="padding: .8rem 1rem; color: #F2F5EC;">{{ $event['event_type'] ?? '—' }}</td>
              <td style="padding: .8rem 1rem; color: #F2F5EC; font-family: 'JetBrains Mono', monospace;">{{ $event['path'] ?? '—' }}</td>
              <td style="padding: .8rem 1rem; color: #AAB6A2;">{{ $event['source_category'] ?? '—' }}</td>
              <td style="padding: .8rem 1rem; color: #AAB6A2;">{{ trim(($event['device_type'] ?? '').' '.($event['browser'] ?? '')) ?: '—' }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </section>
  @endif
@endsection
