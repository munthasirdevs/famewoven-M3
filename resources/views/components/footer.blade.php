<footer class="fw-footer">
  <div class="fw-foot-banner">
    <div class="fw-foot-light" aria-hidden="true">
      <svg viewBox="0 0 1200 240" preserveAspectRatio="none" focusable="false">
        <path d="M0 173 C210 68 309 225 535 146 S876 40 1200 108 V260 H0Z" fill="#87ad22"/>
      </svg>
      <svg viewBox="0 0 1200 240" preserveAspectRatio="none" focusable="false">
        <path d="M0 124 C288 80 355 221 594 155 S888 70 1200 177 V260 H0Z" fill="#d6fb4e"/>
      </svg>
      <svg viewBox="0 0 1200 240" preserveAspectRatio="none" focusable="false">
        <path d="M0 205 C273 155 392 247 671 196 S1007 105 1200 147 V260 H0Z" fill="#f2ffb5"/>
      </svg>
    </div>
    <div class="fw-foot-grid">
      <nav aria-label="Footer">
        @foreach (['home' => 'Home', 'work.index' => 'Case studies', 'services.index' => 'Services', 'contact' => 'Contact us'] as $key => $label)
          @if (\App\Support\PageAccess::visible($key))<a href="{{ route($key) }}">{{ $label }}</a>@endif
        @endforeach
      </nav>
      <div class="fw-foot-contact">
        <div class="fw-foot-social">
          <button type="button" class="fw-wave-toggle" hidden aria-label="Pause footer animation">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4h4v16H6zm8 0h4v16h-4z"/></svg>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3v18l15-9Z"/></svg>
          </button>
          <a href="https://wa.me/{{ \App\Support\SiteConfig::whatsappDigits() }}" aria-label="FameWoven on WhatsApp">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.7 14.93L2 22l5.21-1.31A10 10 0 1 0 12 2Z" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M8.1 6.9c-.54.05-1.46 1-1.46 2.37 0 1.52 1.41 3.48 2.73 4.72 1.59 1.51 3.82 2.7 5.34 2.55 1.01-.1 2.17-.9 2.3-1.95l.04-.73-2.89-1.41-.97 1.21c-.18.21-.36.22-.57.12a8.27 8.27 0 0 1-3.07-2.74c-.14-.24-.13-.39.06-.59l.8-1.04-1.07-2.48Z"/></svg>
          </a>
          <a href="https://x.com/famewoven" aria-label="FameWoven on X">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill-rule="evenodd" d="M2 3h6.2l5.06 6.75L19.12 3h2.26l-7.09 8.14L22 21h-6.2l-5.52-7.27L3.94 21H1.67l7.58-8.7L2 3Zm3.25 1.66L16.61 19.3h2.12L7.36 4.66Z"/></svg>
          </a>
          <a href="https://www.linkedin.com/company/famewoven" aria-label="FameWoven on LinkedIn">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill-rule="evenodd" d="M4 2h16a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2Zm1.2 7.47h2.95V19H5.2ZM6.68 4.8a1.72 1.72 0 1 0 0 3.44 1.72 1.72 0 1 0 0-3.44Zm3.4 4.67V19h2.94v-4.72c0-1.25.25-2.49 1.83-2.49s1.58 1.45 1.58 2.57V19h2.94v-5.24c0-2.57-.55-4.54-3.55-4.54-1.44 0-2.42.78-2.82 1.53h-.04V9.47Z"/></svg>
          </a>
        </div>
        <a href="mailto:{{ \App\Support\SiteConfig::contactEmail() }}">{{ \App\Support\SiteConfig::contactEmail() }}</a>
        @if ($phone = \App\Support\SiteConfig::contactPhone())
          <a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}">{{ $phone }}</a>
        @endif
        <p>Dhaka, Bangladesh</p>
      </div>
    </div>
    <svg class="fw-signature" viewBox="0 0 1040 160" aria-hidden="true" focusable="false">
      <defs>
        <linearGradient id="signature-light" x1="0" y1="0" x2="0.22" y2="1">
          <stop stop-color="#8cab52" stop-opacity=".12"/>
          <stop offset=".67" stop-color="#e3ff86" stop-opacity=".52"/>
          <stop offset="1" stop-color="#f1ffc0" stop-opacity=".15"/>
        </linearGradient>
      </defs>
      <text x="0" y="137" textLength="1040" lengthAdjust="spacingAndGlyphs" fill="url(#signature-light)">FameWoven</text>
    </svg>
  </div>
  <div class="fw-foot-legal">
    <span>© {{ now()->year }} FameWoven</span>
    <a id="cookie-page-link" href="{{ route('legal.cookies') }}">Cookie Preferences</a>
    <a href="{{ route('legal.privacy') }}">Privacy Policy</a>
    <a href="{{ route('legal.terms') }}">Terms of Service</a>
    @if (\App\Support\PageAccess::visible('newsletter.store'))
      <details class="fw-foot-subscribe">
        <summary>Newsletter</summary>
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
      </details>
    @endif
  </div>
</footer>
@push('scripts')
  <script defer src="{{ asset('js/footer-light.js') }}?v={{ filemtime(public_path('js/footer-light.js')) }}"></script>
@endpush
