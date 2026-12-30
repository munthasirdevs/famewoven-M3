<section id="launch-inquiry" class="fw-inquiry" aria-labelledby="inquiry-heading">
  <div class="fw-inquiry-intro">
    <p class="fw-eyebrow">Campaign inquiry</p>
    <h2 id="inquiry-heading">Tell us about <em>your next launch.</em></h2>
    <ul>
      <li>Find creators who reach your audience on X.</li>
      <li>Choose the right mix of posts and threads.</li>
      <li>Review a quote before you commit.</li>
    </ul>
    <div class="fw-inquiry-contact">
      <p>Prefer a conversation?</p>
      <a class="fw-link" href="https://wa.me/{{ \App\Support\SiteConfig::whatsappDigits() }}">Chat on WhatsApp <span aria-hidden="true">↗</span></a>
      <a href="mailto:{{ \App\Support\SiteConfig::contactEmail() }}">{{ \App\Support\SiteConfig::contactEmail() }}</a>
    </div>
  </div>
  <div class="fw-inquiry-body">
    <form action="{{ route('contact.store') }}" id="strategy-call-form" method="POST">
      @include('components.brief-start', ['prefix' => 'strategy-call'])
      <div class="brief-grid">
        <x-brief-field name="name" label="Full name" placeholder="Your name" autocomplete="name" maxlength="255" required />
        <x-brief-field name="company_name" label="Brand or company" placeholder="Company name" autocomplete="organization" maxlength="255" required />
        <x-brief-field name="email" label="Work email" type="email" placeholder="you@company.com" autocomplete="email" maxlength="255" required />
        <x-brief-field name="phone" label="Phone or WhatsApp" type="tel" placeholder="Include country code" autocomplete="tel" maxlength="50" required />
        <fieldset class="fw-inquiry-budget brief-wide">
          <legend>Campaign budget in USD</legend>
          <div>
            @foreach (\App\Http\Requests\StrategyInquiryRequest::BUDGETS as $amount)
              <label>
                <input type="radio" name="budget" value="{{ $amount }}" required @checked(old('budget') === $amount) aria-describedby="error-budget">
                <span>{{ $amount === 'Not Sure Yet' ? 'Not sure yet' : $amount }}</span>
              </label>
            @endforeach
          </div>
          <small data-field-error id="error-budget">{{ $errors->first('budget') }}</small>
        </fieldset>
        <x-brief-field name="goal" label="Main goal" type="select" wide required :options="\App\Http\Requests\StrategyInquiryRequest::GOALS" initial="new-launch" />
        <x-brief-field name="details" label="Project details" type="textarea" placeholder="What are you building, who is it for and when do you want to launch?" rows="3" wide required />
      </div>
      <div class="fw-inquiry-submit">
        <button type="submit" class="fw-btn fw-lime">Send inquiry <span aria-hidden="true">↗</span></button>
        <a href="{{ route('legal.privacy') }}">Privacy policy</a>
      </div>
    </form>
    <div role="status" id="strategy-call-success" class="brief-sent hidden">
      <h3>Inquiry received</h3>
      <p>We’ll review your brief and email you about the next step.</p>
      <p id="strategy-call-ticket"></p>
    </div>
  </div>
</section>
@push('scripts')
  <script defer src="{{ asset('js/inquiry.js') }}?v={{ filemtime(public_path('js/inquiry.js')) }}"></script>
@endpush
