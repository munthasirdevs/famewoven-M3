@extends('layouts.app')

@section('title', 'Creator Network & Talent Roster — Famewoven')
@section('description', 'Join our curated roster of 500+ vetted creators, or partner with authentic voices delivering high-converting campaign sprints.')

@section('schema')
<script type="application/ld+json">
  {
    "@@context": "https://schema.org",
    "@@graph": [{
        "@@type": "Organization",
        "@@id": "https://famewoven.com/#organization",
        "name": "Famewoven",
        "url": "https://famewoven.com/",
        "logo": {
          "@@type": "ImageObject",
          "@@id": "https://famewoven.com/#logo",
          "url": "{{ asset('images/namelogo.png') }}",
          "contentUrl": "{{ asset('images/namelogo.png') }}",
          "caption": "Famewoven Logo"
        },
        "description": "Famewoven is an elite creator marketing infrastructure agency that weaves AI, SaaS, and tech brands into creator culture with verifiable balance-sheet proof."
      },
      {
        "@@type": "CollectionPage",
        "@@id": "https://famewoven.com/creators#webpage",
        "url": "{{ route('creators') }}",
        "name": "Creator Network & Talent Roster — Famewoven",
        "isPartOf": {
          "@@type": "WebSite",
          "@@id": "https://famewoven.com/#website"
        },
        "description": "Access 500+ vetted creators on X for high-converting brand campaigns, or apply to join our creator network."
      }
    ]
  }
</script>
@endsection

@section('content')
<div class="pt-36 pb-24 px-6 sm:px-10 lg:px-16 max-w-[1280px] mx-auto">

  <!-- Audience Toggle Switch (Creators 1st, Brands 2nd) -->
  <div class="flex justify-center mb-16">
    <div class="glass glass--pill p-1.5 flex items-center relative border border-white/10 w-full max-w-xs">
      <!-- Sliding Thumb -->
      <div id="audience-toggle-thumb" class="absolute left-1.5 top-1.5 bottom-1.5 w-[calc(50%-6px)] bg-[#D4F54F] rounded-full transition-transform duration-300 pointer-events-none"></div>

      <button id="toggle-creators" type="button" aria-pressed="true" class="w-1/2 min-h-[44px] py-2 flex items-center justify-center text-xs font-mono font-bold uppercase tracking-wider text-[#101210] relative z-10 transition-colors text-center focus:outline-none">
        For Creators
      </button>
      <button id="toggle-brands" type="button" aria-pressed="false" class="w-1/2 min-h-[44px] py-2 flex items-center justify-center text-xs font-mono font-bold uppercase tracking-wider text-[#9AA391] relative z-10 transition-colors text-center focus:outline-none">
        For Brands
      </button>
    </div>
  </div>

  @if ($errors->any())
  <div class="mb-8 p-4 rounded-xl bg-red-500/10 border border-red-500/30 text-red-400 text-sm">
    <ul class="list-disc list-inside space-y-1">
      @foreach ($errors->all() as $error)
      <li>{{ $error }}</li>
      @endforeach
    </ul>
  </div>
  @endif

  @if (session('success'))
  <div class="mb-8 p-4 rounded-xl bg-[#D4F54F]/10 border border-[#D4F54F]/30 text-[#D4F54F] text-sm">
    {{ session('success') }}
  </div>
  @endif

  <!-- VIEW A (1ST / DEFAULT): FOR CREATORS -->
  <div id="audience-creators-view" class="transition-opacity duration-300">
    <div class="max-w-3xl mb-16">
      <div class="label-caps text-[#D4F54F] mb-3">Creator Onboarding</div>
      <h1 class="font-head text-4xl sm:text-7xl font-bold tracking-tight text-[#F2F5EC] mb-4">
        Get paid to be you.
      </h1>
      <p class="text-xl text-[#9AA391] leading-relaxed">
        No ghosting brands. No delayed payments. Join Famewoven to work with top-tier brands on professional, high-paying campaign sprints.
      </p>
    </div>

    <!-- Interactive Creator Application Form -->
    <div class="glass p-6 sm:p-12 max-w-5xl mx-auto">
      <h2 class="font-head text-2xl sm:text-3xl font-bold text-[#F2F5EC] mb-2">Join the creator network</h2>
      <p class="text-xs text-[#9AA391] mb-8">We review applications within 4 business days. Tell us about your X presence and rates below.</p>

      <form id="creator-apply-form" action="{{ route('creators.store') }}" method="POST" class="space-y-8">
        @csrf
        <input type="hidden" name="platform" value="x">

        <div id="creator-form-inner" class="space-y-8">
          <div id="creator-form-errors" class="hidden p-4 rounded-xl bg-red-500/10 border border-red-500/30 text-red-400 text-xs"></div>

          <!-- 01 / Creator Profile -->
          <div class="space-y-5">
            <div class="pb-2 border-b border-white/10">
              <div class="font-mono text-xs text-[#D4F54F] uppercase tracking-wider">01 / Creator Profile</div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
              <div>
                <label for="creator-name" class="block label-caps text-[#9AA391] mb-2">
                  Your name or creator name <span class="text-[#D4F54F]">*</span>
                </label>
                <input id="creator-name" type="text" name="name" required value="{{ old('name') }}" placeholder="Alex Rivera"
                  class="w-full px-4 py-3 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
              </div>

              <div>
                <label for="creator-handle" class="block label-caps text-[#9AA391] mb-2">
                  X handle (e.g. @yourhandle) <span class="text-[#D4F54F]">*</span>
                </label>
                <input id="creator-handle" type="text" name="handle" required value="{{ old('handle') }}" placeholder="@yourhandle"
                  class="w-full px-4 py-3 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
              </div>

              <div>
                <label for="creator-profile-link" class="block label-caps text-[#9AA391] mb-2">
                  X profile link
                </label>
                <input id="creator-profile-link" type="url" name="profile_link" value="{{ old('profile_link') }}" placeholder="https://x.com/yourhandle"
                  class="w-full px-4 py-3 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
              </div>

              <div>
                <label for="creator-followers" class="block label-caps text-[#9AA391] mb-2">
                  X follower count (e.g. 12500, no commas or K) <span class="text-[#D4F54F]">*</span>
                </label>
                <input id="creator-followers" type="number" name="follower_count" required min="0" step="1" inputmode="numeric" value="{{ old('follower_count') }}" placeholder="12500"
                  class="w-full px-4 py-3 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
              </div>

              <div class="md:col-span-2">
                <span class="block label-caps text-[#9AA391] mb-3">What do you usually post about?</span>
                @php $oldTopics = old('topics', []); @endphp
                <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5 text-sm text-[#F2F5EC]">
                  @foreach (['AI', 'SaaS', 'Design and creative tools', 'Startups', 'Productivity'] as $topic)
                  <label class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl bg-white/[0.03] border border-white/10 hover:border-[#D4F54F]/40 cursor-pointer transition-colors">
                    <input type="checkbox" name="topics[]" value="{{ $topic }}" {{ in_array($topic, $oldTopics, true) ? 'checked' : '' }} class="accent-[#D4F54F] w-4 h-4 rounded">
                    <span>{{ $topic }}</span>
                  </label>
                  @endforeach

                  <label class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl bg-white/[0.03] border border-white/10 hover:border-[#D4F54F]/40 cursor-pointer transition-colors">
                    <input id="topic-other-checkbox" type="checkbox" name="topics[]" value="Other" {{ in_array('Other', $oldTopics, true) ? 'checked' : '' }} class="accent-[#D4F54F] w-4 h-4 rounded">
                    <span>Other:</span>
                  </label>
                </div>
                <input id="topic-other-input" type="text" name="topics_other" aria-label="Other content topics" value="{{ old('topics_other') }}" placeholder="Specify other topics..."
                  class="mt-3 w-full px-4 py-2.5 bg-white/[0.04] border border-white/10 rounded-xl text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
              </div>
            </div>
          </div>

          <!-- 02 / How we reach you -->
          <div class="space-y-5 pt-2">
            <div class="pb-2 border-b border-white/10">
              <div class="font-mono text-xs text-[#D4F54F] uppercase tracking-wider">02 / How we reach you</div>
              <p class="text-xs text-[#9AA391] mt-1">Tell us where you’d like to hear from us about a campaign.</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5 items-start">
              <div>
                <label for="creator-email" class="block label-caps text-[#9AA391] mb-2">
                  Best email for campaign inquiries <span class="text-[#D4F54F]">*</span>
                </label>
                <input id="creator-email" type="email" name="email" required value="{{ old('email') }}" placeholder="you@domain.com"
                  class="w-full px-4 py-3 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
              </div>

              <div>
                <label for="creator-alt-contact" class="block label-caps text-[#9AA391] mb-2">
                  Alternate contact details (only if different)
                </label>
                <input id="creator-alt-contact" type="text" name="alternate_contact" value="{{ old('alternate_contact') }}" placeholder="Telegram @handle, WhatsApp, or manager email"
                  class="w-full px-4 py-3 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
              </div>

              <div>
                <span class="block label-caps text-[#9AA391] mb-3">
                  Preferred contact method <span class="text-[#D4F54F]">*</span>
                </span>
                @php $oldContact = old('preferred_contact', 'Email'); @endphp
                <div class="grid grid-cols-1 gap-2.5 text-sm text-[#F2F5EC]">
                  @foreach (['Email', 'X DM', 'Other'] as $method)
                  <label class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl bg-white/[0.03] border border-white/10 hover:border-[#D4F54F]/40 cursor-pointer transition-colors">
                    <input type="radio" name="preferred_contact" value="{{ $method }}" required {{ $oldContact === $method ? 'checked' : '' }} class="accent-[#D4F54F] w-4 h-4">
                    <span>{{ $method === 'Other' ? 'Other:' : $method }}</span>
                  </label>
                  @endforeach
                </div>
                <input id="preferred-contact-other-input" type="text" name="preferred_contact_other" aria-label="Other preferred contact channel" value="{{ old('preferred_contact_other') }}" placeholder="If Other, specify channel (e.g. Telegram, WhatsApp)"
                  class="mt-3 w-full px-4 py-2.5 bg-white/[0.04] border border-white/10 rounded-xl text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
              </div>

              <div>
                <span class="block label-caps text-[#9AA391] mb-3">Campaign availability</span>
                @php $oldAvail = old('availability', 'Open now'); @endphp
                <div class="grid grid-cols-1 gap-2.5 text-sm text-[#F2F5EC]">
                  @foreach (['Open now', 'In the next month', 'Depends on the brief'] as $avail)
                  <label class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl bg-white/[0.03] border border-white/10 hover:border-[#D4F54F]/40 cursor-pointer transition-colors">
                    <input type="radio" name="availability" value="{{ $avail }}" {{ $oldAvail === $avail ? 'checked' : '' }} class="accent-[#D4F54F] w-4 h-4">
                    <span>{{ $avail }}</span>
                  </label>
                  @endforeach
                </div>
              </div>
            </div>
          </div>

          <!-- 03 / Formats and rates -->
          <div class="space-y-5 pt-2">
            <div class="pb-2 border-b border-white/10">
              <div class="font-mono text-xs text-[#D4F54F] uppercase tracking-wider">03 / Formats and rates</div>
              <p class="text-xs text-[#9AA391] mt-1">Rates are optional. Use one currency. Leave a format blank if you don’t offer it or price it by brief. Enter 0 only if it’s free.</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
              <div>
                <label for="creator-currency" class="block label-caps text-[#9AA391] mb-2">
                  Rate currency (use the same currency for all rates)
                </label>
                <input id="creator-currency" type="text" name="rate_currency" list="currency-options" value="{{ old('rate_currency', 'USD') }}" placeholder="USD"
                  class="w-full px-4 py-3 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
                <datalist id="currency-options">
                  <option value="USD">USD</option>
                  <option value="EUR">EUR</option>
                  <option value="GBP">GBP</option>
                  <option value="CAD">CAD</option>
                  <option value="AUD">AUD</option>
                  <option value="BDT">BDT</option>
                </datalist>
              </div>

              <div>
                <label for="rate-dedicated-post" class="block label-caps text-[#9AA391] mb-2">Dedicated X post rate</label>
                <input id="rate-dedicated-post" type="number" name="rate_dedicated_post" min="0" step="0.01" value="{{ old('rate_dedicated_post') }}" placeholder="e.g. 500"
                  class="w-full px-4 py-3 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
              </div>

              <div>
                <label for="rate-thread" class="block label-caps text-[#9AA391] mb-2">X thread rate</label>
                <input id="rate-thread" type="number" name="rate_thread" min="0" step="0.01" value="{{ old('rate_thread') }}" placeholder="e.g. 850"
                  class="w-full px-4 py-3 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
              </div>

              <div>
                <label for="rate-quote-post" class="block label-caps text-[#9AA391] mb-2">X quote post rate</label>
                <input id="rate-quote-post" type="number" name="rate_quote_post" min="0" step="0.01" value="{{ old('rate_quote_post') }}" placeholder="e.g. 250"
                  class="w-full px-4 py-3 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
              </div>

              <div>
                <label for="rate-repost" class="block label-caps text-[#9AA391] mb-2">X repost rate</label>
                <input id="rate-repost" type="number" name="rate_repost" min="0" step="0.01" value="{{ old('rate_repost') }}" placeholder="e.g. 150"
                  class="w-full px-4 py-3 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
              </div>

              <div>
                <label for="rate-notes" class="block label-caps text-[#9AA391] mb-2">
                  Packages, rate inclusions, or pricing by brief (e.g. thread length)
                </label>
                <textarea id="rate-notes" name="rate_notes" rows="2" placeholder="e.g. 5-post thread + quote repost bundle, link in bio for 48h, or custom sprint pricing"
                  class="w-full px-4 py-3 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">{{ old('rate_notes') }}</textarea>
              </div>
            </div>
          </div>

          <button type="submit" id="creator-submit-btn" class="btn-swap glass glass--lime w-full py-4 rounded-xl text-center text-xs font-mono font-bold uppercase tracking-wider text-[#101210]">
            <span class="btn-text-wrap"><span class="btn-text-primary">Submit creator application</span><span class="btn-text-clone">Submit creator application</span></span>
          </button>
        </div>

        <div id="creator-form-success" class="hidden text-center py-10">
          <div class="w-14 h-14 rounded-full bg-[#D4F54F]/20 text-[#D4F54F] flex items-center justify-center mx-auto mb-4 text-2xl font-bold">✓</div>
          <h3 class="font-head text-2xl font-bold text-[#F2F5EC] mb-2">Application Received</h3>
          <p class="text-xs text-[#9AA391] max-w-sm mx-auto">Our talent audit team will review your profile metrics and reach out via your preferred channel within 4 business days.</p>
        </div>
      </form>
    </div>

    <!-- 3 Creator Perks -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mt-16">
      <div class="glass p-7">
        <span class="font-mono text-xs text-[#D4F54F] block mb-2">01 / Prompt Payouts</span>
        <h3 class="font-head text-xl font-bold text-[#F2F5EC] mb-2">Guaranteed Escrow</h3>
        <p class="text-xs text-[#9AA391] leading-relaxed">Brand funds are secured in escrow before you shoot. You get paid immediately upon brief completion.</p>
      </div>

      <div class="glass p-7">
        <span class="font-mono text-xs text-[#D4F54F] block mb-2">02 / Clean Briefs</span>
        <h3 class="font-head text-xl font-bold text-[#F2F5EC] mb-2">Clear Expectations</h3>
        <p class="text-xs text-[#9AA391] leading-relaxed">No 15-page vague guidelines. You get sharp direct response talking points while retaining creative authenticity.</p>
      </div>

      <div class="glass p-7">
        <span class="font-mono text-xs text-[#D4F54F] block mb-2">03 / Long-Term Retainers</span>
        <h3 class="font-head text-xl font-bold text-[#F2F5EC] mb-2">Ambassador Contracts</h3>
        <p class="text-xs text-[#9AA391] leading-relaxed">High-converting creators graduate into lucrative 6-month brand ambassadorships and whitelisted ad royalties.</p>
      </div>
    </div>
  </div>

  <!-- VIEW B (2ND): FOR BRANDS -->
  <div id="audience-brands-view" class="hidden transition-opacity duration-300">
    <div class="max-w-3xl mb-16">
      <div class="label-caps text-[#D4F54F] mb-3">Vetted Network Architecture</div>
      <h2 class="font-head text-4xl sm:text-7xl font-bold tracking-tight text-[#F2F5EC] mb-4">
        Access 500+ creators vetted for real buying power.
      </h2>
      <p class="text-xl text-[#9AA391] leading-relaxed">
        We filter out bot rings, engagement pods, and fake impressions so your brand partners exclusively with trusted community voices.
      </p>
    </div>

    <!-- Categories Breakdown -->
    <h3 class="sr-only">Creator Roster Categories</h3>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 mb-20">
      <div class="glass glass--lift p-7">
        <div class="font-mono text-xs text-[#D4F54F] mb-2">95+ Creators</div>
        <h3 class="font-head text-2xl font-bold text-[#F2F5EC] mb-2">Fashion & Apparel</h3>
        <p class="text-xs text-[#9AA391]">OOTD stylists, streetwear curators, and modest wear influencers driving proven e-commerce checkouts.</p>
      </div>

      <div class="glass glass--lift p-7">
        <div class="font-mono text-xs text-[#D4F54F] mb-2">60+ Creators</div>
        <h3 class="font-head text-2xl font-bold text-[#F2F5EC] mb-2">Food & Beverage</h3>
        <p class="text-xs text-[#9AA391]">Culinary explorers, cloud kitchen reviewers, and recipe creators with high localized save rates.</p>
      </div>

      <div class="glass glass--lift p-7">
        <div class="font-mono text-xs text-[#D4F54F] mb-2">45+ Creators</div>
        <h3 class="font-head text-2xl font-bold text-[#F2F5EC] mb-2">Tech & Productivity</h3>
        <p class="text-xs text-[#9AA391]">Gadget reviewers, desk setup builders, and software educators testing apps and consumer hardware.</p>
      </div>

      <div class="glass glass--lift p-7">
        <div class="font-mono text-xs text-[#D4F54F] mb-2">80+ Creators</div>
        <h3 class="font-head text-2xl font-bold text-[#F2F5EC] mb-2">Lifestyle & Beauty</h3>
        <p class="text-xs text-[#9AA391]">Skincare enthusiasts, vloggers, and home decor creators with highly loyal female-majority audiences.</p>
      </div>

      <div class="glass glass--lift p-7">
        <div class="font-mono text-xs text-[#D4F54F] mb-2">40+ Creators</div>
        <h3 class="font-head text-2xl font-bold text-[#F2F5EC] mb-2">Founders & Business</h3>
        <p class="text-xs text-[#9AA391]">Fintech creators, career mentors, and startup builders driving B2B leads and financial app installs.</p>
      </div>

      <div class="glass glass--sub p-7 flex flex-col justify-between border-dashed border-white/20">
        <div>
          <div class="label-caps text-[#D4F54F] mb-2">Custom Sourcing</div>
          <h3 class="font-head text-xl font-bold text-[#F2F5EC] mb-2">Need a specific niche?</h3>
          <p class="text-xs text-[#9AA391]">Our talent intelligence team sources and vets custom creators matching your exact buyer persona.</p>
        </div>
        <a href="{{ route('contact') }}" class="mt-4 inline-flex items-center min-h-[44px] text-xs font-mono font-semibold text-[#D4F54F] hover:underline">Request Custom Cohort →</a>
      </div>
    </div>

    <!-- Brand Network Banner CTA -->
    <div class="glass glass--lime p-7 sm:p-14 rounded-3xl text-center">
      <h2 class="font-head text-3xl sm:text-5xl font-bold text-[#101210] mb-3">Book a curated creator shortlist.</h2>
      <p class="text-xs sm:text-sm text-[#101210]/80 mb-6 max-w-xl mx-auto">Tell us your product and target demographic. We deliver 10 pre-vetted creators in 48 hours.</p>
      <a href="{{ route('contact') }}" class="btn-swap inline-flex px-8 py-3.5 bg-[#101210] text-[#F2F5EC] rounded-full text-xs font-mono font-bold uppercase tracking-wider">
        <span class="btn-text-wrap"><span class="btn-text-primary">Request creator shortlist</span><span class="btn-text-clone">Request creator shortlist</span></span>
      </a>
    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
  document.addEventListener('DOMContentLoaded', () => {
    const toggleCreators = document.getElementById('toggle-creators');
    const toggleBrands = document.getElementById('toggle-brands');
    const thumb = document.getElementById('audience-toggle-thumb');
    const creatorsView = document.getElementById('audience-creators-view');
    const brandsView = document.getElementById('audience-brands-view');

    if (toggleCreators && toggleBrands && thumb && creatorsView && brandsView) {
      const activateCreators = () => {
        thumb.style.transform = 'translateX(0)';
        toggleCreators.classList.remove('text-[#9AA391]');
        toggleCreators.classList.add('text-[#101210]');
        toggleCreators.setAttribute('aria-pressed', 'true');
        toggleBrands.classList.remove('text-[#101210]');
        toggleBrands.classList.add('text-[#9AA391]');
        toggleBrands.setAttribute('aria-pressed', 'false');

        creatorsView.classList.remove('hidden');
        brandsView.classList.add('hidden');
      };

      const activateBrands = () => {
        thumb.style.transform = 'translateX(100%)';
        toggleBrands.classList.remove('text-[#9AA391]');
        toggleBrands.classList.add('text-[#101210]');
        toggleBrands.setAttribute('aria-pressed', 'true');
        toggleCreators.classList.remove('text-[#101210]');
        toggleCreators.classList.add('text-[#9AA391]');
        toggleCreators.setAttribute('aria-pressed', 'false');

        brandsView.classList.remove('hidden');
        creatorsView.classList.add('hidden');
      };

      toggleCreators.addEventListener('click', activateCreators);
      toggleBrands.addEventListener('click', activateBrands);
    }

    // Creator Form Submission
    const form = document.getElementById('creator-apply-form');
    const inner = document.getElementById('creator-form-inner');
    const successBox = document.getElementById('creator-form-success');
    const errorBox = document.getElementById('creator-form-errors');

    if (form) {
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const submitBtn = document.getElementById('creator-submit-btn');
        if (submitBtn) submitBtn.disabled = true;
        if (errorBox) {
          errorBox.classList.add('hidden');
          errorBox.innerHTML = '';
        }

        const formData = new FormData(form);

        try {
          const response = await fetch("{{ route('creators.store') }}", {
            method: 'POST',
            body: formData,
            headers: {
              'X-Requested-With': 'XMLHttpRequest',
              'Accept': 'application/json'
            }
          });

          if (response.ok) {
            if (inner) inner.classList.add('hidden');
            if (successBox) successBox.classList.remove('hidden');
            return;
          }

          if (response.status === 422 && errorBox) {
            const payload = await response.json().catch(() => ({}));
            const messages = Object.values(payload.errors || {}).flat();
            errorBox.innerHTML = '<ul class="list-disc list-inside space-y-1">' +
              (messages.length ? messages : ['Please check your application fields and try again.'])
                .map(msg => `<li>${msg.replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]))}</li>`).join('') +
              '</ul>';
            errorBox.classList.remove('hidden');
            if (submitBtn) submitBtn.disabled = false;
            return;
          }

          if (response.status === 429 && errorBox) {
            errorBox.textContent = 'Too many attempts in a short window. Please wait a minute and try again.';
            errorBox.classList.remove('hidden');
            if (submitBtn) submitBtn.disabled = false;
            return;
          }

          form.submit();
        } catch (err) {
          if (errorBox) {
            errorBox.textContent = 'Network error while submitting. Please check your connection and try again.';
            errorBox.classList.remove('hidden');
            if (submitBtn) submitBtn.disabled = false;
          } else {
            form.submit();
          }
        }
      });
    }
  });
</script>
@endpush