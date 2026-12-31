@php
  $milestones = [
    ['Our home', 'Dhaka', 'We work from Bangladesh with teams across North America, Europe and Asia.'],
    ['Our network', '500+', 'Vetted creators who speak to different communities on X.'],
    ['HeyGen', '24', 'Creators showed how to translate a video while keeping the speaker’s voice.'],
    ['Higgsfield', '38', 'Creators demonstrated camera controls in side-by-side video tests.'],
    ['ImagineArt', '2.4M', 'Organic views on creator demos of new image generation features.'],
    ['Flot.ai', '68K', 'Desktop signups from a campaign showing writing shortcuts in everyday apps.'],
    ['Our work', '30+', 'Campaigns executed with creators who show how a product works.'],
    ['Our reach', '18.4M+', 'Organic impressions across our campaigns.'],
  ];
@endphp
<div class="milestones-path" style="--milestone-count:{{ count($milestones) }}">
  <section class="milestones" aria-labelledby="milestones-title">
    <div class="about-section-heading">
      <p class="about-eyebrow">Company milestones</p>
      <h2 id="milestones-title">From Dhaka to a global audience.</h2>
    </div>
    <div class="milestones-scroll" id="story-timeline" tabindex="0" role="region" aria-label="FameWoven milestones">
      <div class="milestones-flow">
        <svg data-woven-ribbon="timeline" aria-hidden="true" focusable="false" fill="none"></svg>
        <ol>
          @foreach ($milestones as [$label, $value, $detail])
            <li><span>{{ $label }}</span><h3>{{ $value }}</h3><p>{{ $detail }}</p></li>
          @endforeach
        </ol>
      </div>
    </div>
  </section>
</div>
@push('scripts')
  <script defer src="{{ asset('js/milestones.js') }}?v={{ filemtime(public_path('js/milestones.js')) }}"></script>
@endpush
