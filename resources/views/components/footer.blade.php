<footer class="fw-footer">
  <div>
    <div class="fw-foot-grid">
      <div class="fw-foot-brand">
        <a @if (\App\Support\PageAccess::visible('home')) href="{{ route('home') }}" @endif aria-label="Famewoven Home">
          <img src="{{ asset('images/namelogo.webp') }}" width="184" height="27" alt="Famewoven" loading="lazy">
        </a>
        <p>Creator campaigns for AI and SaaS teams.</p>
        <a href="mailto:{{ \App\Support\SiteConfig::contactEmail() }}">{{ \App\Support\SiteConfig::contactEmail() }}</a>
      </div>
      <nav aria-label="Footer">
        @foreach (['services.index' => 'Services', 'work.index' => 'Case studies', 'about' => 'About', 'insights' => 'Insights', 'creators' => 'Collaboration', 'contact' => 'Contact'] as $key => $label)
          @if (\App\Support\PageAccess::visible($key))<a href="{{ route($key) }}">{{ $label }}</a>@endif
        @endforeach
      </nav>
      @if (\App\Support\PageAccess::visible('newsletter.store'))
        <form action="{{ route('newsletter.store') }}" method="post" class="newsletter-form" id="footer-newsletter-form">
          @csrf
          <label for="footer-email">Campaign newsletter</label>
          <p>Get a campaign breakdown every two weeks.</p>
          <div>
            <input type="email" name="email" id="footer-email" autocomplete="email" placeholder="Your work email" required>
            <button type="submit">Subscribe</button>
          </div>
          <div class="newsletter-status" role="status"></div>
        </form>
      @endif
    </div>
    <svg class="fw-signature" viewBox="0 0 1040 157" aria-hidden="true" focusable="false">
      <text x="0" y="135" textLength="1040" lengthAdjust="spacingAndGlyphs">FameWoven</text>
    </svg>
    <div class="fw-foot-legal">
      <span>© {{ now()->year }} Famewoven</span>
      <a id="cookie-page-link" href="{{ route('legal.cookies') }}">Cookie Preferences</a>
      <a href="{{ route('legal.privacy') }}">Privacy Policy</a>
      <a href="{{ route('legal.terms') }}">Terms of Service</a>
    </div>
  </div>
</footer>
