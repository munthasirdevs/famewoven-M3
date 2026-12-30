<section class="about-container milestones" aria-labelledby="milestones-title">
  <div class="about-section-heading">
    <p class="about-eyebrow">Company milestones</p>
    <h2 id="milestones-title">From Dhaka to a global audience.</h2>
    <div class="milestones-controls">
      <button type="button" data-weave-toggle hidden>Pause motion</button>
      <button type="button" data-timeline-step="-1" aria-controls="story-timeline" aria-label="Previous milestone" disabled>←</button>
      <button type="button" data-timeline-step="1" aria-controls="story-timeline" aria-label="Next milestone">→</button>
    </div>
  </div>
  <div class="milestones-scroll" id="story-timeline" tabindex="0" role="region" aria-label="FameWoven milestones">
    <div class="milestones-flow">
      <svg data-woven-ribbon="timeline" aria-hidden="true" focusable="false" fill="none"></svg>
      <ol>
        <li><span>Our home</span><h3>Dhaka</h3><p>We work from Bangladesh with teams across North America, Europe and Asia.</p></li>
        <li><span>Our network</span><h3>500+</h3><p>Vetted creators who speak to different communities on X.</p></li>
        <li><span>Our work</span><h3>30+</h3><p>Campaigns executed with creators who show how a product works.</p></li>
        <li><span>Our reach</span><h3>18.4M+</h3><p>Organic impressions across our campaigns.</p></li>
      </ol>
    </div>
  </div>
</section>
@push('scripts')
  <script defer src="{{ asset('js/milestones.js') }}?v={{ filemtime(public_path('js/milestones.js')) }}"></script>
@endpush
