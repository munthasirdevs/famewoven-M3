@extends('layouts.app')

@section('title', 'Book a Strategy Call — Famewoven | Creator Marketing Agency')
@section('description', 'Book a strategy call with Famewoven for custom creator marketing campaigns on X.')

@section('schema')
<script type="application/ld+json">
{
  "@@context": "https://schema.org",
  "@@graph": [
    {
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
      "@@type": "ContactPage",
      "@@id": "https://famewoven.com/contact#webpage",
      "url": "{{ route('contact') }}",
      "name": "Book a Strategy Call — Famewoven",
      "isPartOf": {
        "@@type": "WebSite",
        "@@id": "https://famewoven.com/#website"
      },
      "description": "Book a strategy call with Famewoven for custom creator marketing campaigns on X."
    }
  ]
}
</script>
@endsection

@section('content')
<div class="pt-36 pb-24 px-6 sm:px-10 lg:px-16 max-w-[1280px] mx-auto">
  
  <!-- Title -->
  <div class="max-w-3xl mb-16">
    <div class="label-caps text-[#D4F54F] mb-3">Initiate Partnership</div>
    <h1 class="font-head text-4xl sm:text-7xl font-bold tracking-tight text-[#F2F5EC] mb-4">
      Tell us what you want to move.
    </h1>
    <p class="text-xl text-[#9AA391]">
      Tell us your goal. You get a custom creator strategy and talent architecture within 48 hours.
    </p>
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

  <!-- Split Layout -->
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-12 items-start">
    
    <!-- Left Column: Strategy Intake Form -->
    <div class="lg:col-span-7">
      <div class="glass p-6 sm:p-12">
        
        <form id="strategy-call-form" action="{{ route('contact.store') }}" method="POST" class="space-y-6">
          @csrf
          <div id="strategy-call-errors" class="hidden p-4 rounded-xl bg-red-500/10 border border-red-500/30 text-red-400 text-xs"></div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
            <div>
              <label for="strategy-name" class="block label-caps text-[#9AA391] mb-2">Your Name</label>
              <input id="strategy-name" type="text" name="name" required value="{{ old('name') }}" placeholder="Safwan Ahmed"
                     class="w-full px-4 py-3 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
            </div>

            <div>
              <label for="strategy-company" class="block label-caps text-[#9AA391] mb-2">Company / Brand Name</label>
              <input id="strategy-company" type="text" name="company_name" required value="{{ old('company_name') }}" placeholder="Aura Goods Ltd"
                     class="w-full px-4 py-3 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
            <div>
              <label for="strategy-email" class="block label-caps text-[#9AA391] mb-2">Work Email</label>
              <input id="strategy-email" type="email" name="email" required value="{{ old('email') }}" placeholder="safwan@auragoods.com"
                     class="w-full px-4 py-3 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
            </div>

            <div>
              <label for="strategy-phone" class="block label-caps text-[#9AA391] mb-2">Phone / WhatsApp</label>
              <input id="strategy-phone" type="tel" name="phone" required value="{{ old('phone') }}" placeholder="{{ $sitePhone }}"
                     class="w-full px-4 py-3 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
            </div>
          </div>

          <!-- Goal Select -->
          <div>
            <label for="strategy-goal" class="block label-caps text-[#9AA391] mb-2">Primary Campaign Goal</label>
            <select id="strategy-goal" name="goal" required class="w-full px-4 py-3 bg-[#0E120C] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
              <option value="ecommerce-sales" {{ old('goal') == 'ecommerce-sales' ? 'selected' : '' }}>Drive Direct E-Commerce Revenue & Orders</option>
              <option value="new-launch" {{ old('goal') == 'new-launch' ? 'selected' : '' }}>Launch a New Collection, Product, or Menu</option>
              <option value="ugc-ads" {{ old('goal') == 'ugc-ads' ? 'selected' : '' }}>Produce UGC Video Assets for Paid Ad Testing</option>
              <option value="brand-awareness" {{ old('goal') == 'brand-awareness' ? 'selected' : '' }}>Saturate Market with Creator Social Proof</option>
              <option value="app-installs" {{ old('goal') == 'app-installs' ? 'selected' : '' }}>Acquire App Users / Qualified Signups</option>
            </select>
          </div>

          <!-- Budget Qualifier -->
          <div>
            <label for="strategy-budget" class="block label-caps text-[#9AA391] mb-2">Estimated Campaign Budget</label>
            <select id="strategy-budget" name="budget" required class="w-full px-4 py-3 bg-[#0E120C] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">
              <option value="50k-150k" {{ old('budget') == '50k-150k' ? 'selected' : '' }}>$50,000 - $150,000 (Targeted Pilot Sprint)</option>
              <option value="150k-350k" {{ old('budget') == '150k-350k' ? 'selected' : '' }}>$150,000 - $350,000 (Full Multi-Creator Launch)</option>
              <option value="350k-750k" {{ old('budget') == '350k-750k' ? 'selected' : '' }}>$350,000 - $750,000 (Omnichannel Scale & Ads)</option>
              <option value="750k+" {{ old('budget') == '750k+' ? 'selected' : '' }}>$750,000+ (Enterprise Quarterly Retainer)</option>
              <option value="not-sure" {{ old('budget') == 'not-sure' ? 'selected' : '' }}>Not sure yet (Help us recommend a tier)</option>
            </select>
          </div>

          <div>
            <label for="strategy-details" class="block label-caps text-[#9AA391] mb-2">Tell us about your product & target customer</label>
            <textarea id="strategy-details" name="details" rows="4" required placeholder="What are you selling, what is your current monthly revenue, and what would make this campaign a massive win?"
                      class="w-full px-4 py-3 bg-white/[0.04] border border-white/10 rounded-xl text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] outline-none">{{ old('details') }}</textarea>
          </div>

          <button type="submit" id="strategy-submit-btn" class="btn-swap glass glass--lime w-full py-4 rounded-xl text-center text-xs font-mono font-bold uppercase tracking-wider text-[#101210]">
            <span class="btn-text-wrap">
              <span class="btn-text-primary">Book a strategy call</span>
              <span class="btn-text-clone">Book a strategy call</span>
            </span>
          </button>
        </form>

        <!-- Success State -->
        <div id="strategy-call-success" class="hidden text-center py-12">
          <div class="w-20 h-20 rounded-full bg-[#D4F54F]/10 border border-[#D4F54F]/30 mx-auto flex items-center justify-center mb-6">
            <svg class="w-10 h-10" viewBox="0 0 48 48" fill="none">
              <path id="success-check-path" d="M 12 24 L 21 33 L 36 15" stroke="#D4F54F" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </div>
          <h2 class="font-head text-3xl font-bold text-[#F2F5EC] mb-3">Brief Received.</h2>
          <p class="text-sm text-[#9AA391] max-w-md mx-auto leading-relaxed mb-6">
            Our partners will review your product economics and reach out via WhatsApp and email within <span class="text-[#D4F54F] font-semibold">24 to 48 hours</span> with a customized campaign proposal.
          </p>
          <div id="strategy-call-ticket" class="label-caps text-xs text-[#9AA391]">Ticket: FW-STRATEGY-2026</div>
        </div>

      </div>
    </div>

    <!-- Right Column: What Happens Next & Direct Contacts -->
    <div class="lg:col-span-5 space-y-6">
      
      <!-- What Happens Next Glass Card -->
      <div class="glass p-6 sm:p-8">
        <div class="label-caps text-[#D4F54F] mb-4">What happens next</div>
        
        <div class="space-y-6">
          <div class="flex items-start gap-4">
            <div class="w-8 h-8 rounded-full bg-white/[0.05] border border-white/10 text-[#D4F54F] flex items-center justify-center font-mono font-bold text-xs flex-shrink-0">
              1
            </div>
            <div>
              <h3 class="text-sm font-bold text-[#F2F5EC]">48-Hour Review</h3>
              <p class="text-xs text-[#9AA391] mt-1">We evaluate your customer acquisition targets, competitor landscape, and category dynamics.</p>
            </div>
          </div>

          <div class="flex items-start gap-4">
            <div class="w-8 h-8 rounded-full bg-white/[0.05] border border-white/10 text-[#D4F54F] flex items-center justify-center font-mono font-bold text-xs flex-shrink-0">
              2
            </div>
            <div>
              <h3 class="text-sm font-bold text-[#F2F5EC]">30-Min Strategy Call</h3>
              <p class="text-xs text-[#9AA391] mt-1">We present initial creative hook angles, talent tier recommendations, and attribution mechanics.</p>
            </div>
          </div>

          <div class="flex items-start gap-4">
            <div class="w-8 h-8 rounded-full bg-white/[0.05] border border-white/10 text-[#D4F54F] flex items-center justify-center font-mono font-bold text-xs flex-shrink-0">
              3
            </div>
            <div>
              <h3 class="text-sm font-bold text-[#F2F5EC]">10-Day Execution Sprint</h3>
              <p class="text-xs text-[#9AA391] mt-1">Upon sign-off, we onboard vetted creators, shoot drafts, and launch with live dashboard tracking.</p>
            </div>
          </div>
        </div>
      </div>

      <!-- Direct Contact Glass Card -->
      <div class="glass p-6 sm:p-8">
        <div class="label-caps text-[#D4F54F] mb-3">Direct Reach</div>
        <p class="text-xs text-[#9AA391] mb-6">Prefer direct founder communication? Reach out directly via WhatsApp or email.</p>

        <div class="space-y-3 font-mono text-xs">
          <a href="mailto:{{ $siteEmail }}" class="flex items-center justify-between gap-3 min-h-[44px] p-3.5 rounded-xl bg-white/[0.03] hover:bg-white/[0.06] text-[#F2F5EC] hover:text-[#D4F54F] transition-colors">
            <span class="min-w-0 break-all">Email: {{ $siteEmail }}</span>
            <span class="shrink-0">↗</span>
          </a>

          <a href="https://wa.me/{{ $siteWhatsapp }}" target="_blank" rel="noopener noreferrer" class="flex items-center justify-between gap-3 min-h-[44px] p-3.5 rounded-xl bg-white/[0.03] hover:bg-white/[0.06] text-[#F2F5EC] hover:text-[#D4F54F] transition-colors">
            <span class="min-w-0 break-words">WhatsApp: {{ $sitePhone }}</span>
            <span class="shrink-0">↗</span>
          </a>

          <div class="p-3.5 rounded-xl bg-white/[0.02] text-[#9AA391] flex items-center justify-between">
            <span>Response Time</span>
            <span class="text-[#D4F54F]">{{ $siteResponseTime }}</span>
          </div>
        </div>
      </div>

    </div>

  </div>

</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('strategy-call-form');
  const successBox = document.getElementById('strategy-call-success');
  const ticketEl = document.getElementById('strategy-call-ticket');
  const errorBox = document.getElementById('strategy-call-errors');

  const escapeHtml = (str) => String(str).replace(/[&<>"']/g, m => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  }[m]));

  if (form) {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const submitBtn = document.getElementById('strategy-submit-btn');
      if (submitBtn) submitBtn.disabled = true;
      if (errorBox) {
        errorBox.classList.add('hidden');
        errorBox.textContent = '';
      }

      const formData = new FormData(form);

      try {
        const response = await fetch("{{ route('contact.store') }}", {
          method: 'POST',
          body: formData,
          headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
          }
        });

        if (response.ok) {
          const data = await response.json();
          if (ticketEl && data.ticket) {
            ticketEl.textContent = 'Ticket: ' + data.ticket;
          }
          form.classList.add('hidden');
          if (successBox) successBox.classList.remove('hidden');

          const checkPath = document.getElementById('success-check-path');
          if (checkPath && typeof gsap !== 'undefined') {
            const l = checkPath.getTotalLength();
            checkPath.style.strokeDasharray = l;
            checkPath.style.strokeDashoffset = l;
            gsap.to(checkPath, { strokeDashoffset: 0, duration: 0.8, ease: 'power2.out' });
          }
          return;
        }

        if (response.status === 422 && errorBox) {
          const payload = await response.json().catch(() => ({}));
          const messages = Object.values(payload.errors || {}).flat();
          errorBox.innerHTML = '<ul class="list-disc list-inside space-y-1">' +
            (messages.length ? messages : ['Please review the highlighted fields and try again.'])
              .map(msg => `<li>${escapeHtml(msg)}</li>`).join('') +
            '</ul>';
          errorBox.classList.remove('hidden');
          if (submitBtn) submitBtn.disabled = false;
          return;
        }

        if (response.status === 429 && errorBox) {
          errorBox.textContent = 'Too many requests in a short period. Please wait a minute and try again.';
          errorBox.classList.remove('hidden');
          if (submitBtn) submitBtn.disabled = false;
          return;
        }

        form.submit();
      } catch (err) {
        if (errorBox) {
          errorBox.textContent = 'Unable to reach the server. Please check your connection and try again.';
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

