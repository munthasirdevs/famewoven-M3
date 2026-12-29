@if (\App\Support\PageAccess::visible('contact'))
  <section class="fw-block studio-end">
    <h2>What’s next for your product?</h2>
    <a class="fw-btn fw-lime" href="{{ route('contact') }}">Book a strategy call <span aria-hidden="true">↗</span></a>
  </section>
@endif
