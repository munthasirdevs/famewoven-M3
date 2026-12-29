@php
  $rates = config('launch');
  $count = $rates['creators'][1];
  $initialCost = $rates['per_creator'] * $count;
@endphp
<section id="pricing" class="fw-block fw-price" aria-labelledby="pricing-title">
  <div class="fw-row" data-reveal>
    <div>
      <p class="fw-eyebrow">Services and pricing</p>
      <h2 id="pricing-title">Plan your AI launch</h2>
    </div>
    <a class="fw-link" href="{{ route('services.index') }}">See all services <span aria-hidden="true">↗</span></a>
  </div>
  <form id="launch-planner" method="get" @if($contactVisible) action="{{ route('contact') }}" @endif
        data-rate="{{ $rates['per_creator'] }}" data-discount="{{ $rates['monthly_discount_percent'] }}"
        data-counts="{{ json_encode($rates['creators']) }}">
    <div class="fw-builder">
      <fieldset class="fw-frequency">
        <legend class="sr-only">Campaign frequency</legend>
        <label><input type="radio" name="plan" value="once" checked>One launch</label>
        <label><input type="radio" name="plan" value="monthly">Monthly plan <span>Save {{ $rates['monthly_discount_percent'] }}%</span></label>
      </fieldset>
      @foreach (['formats' => 'Content', 'timelines' => 'Timeline'] as $key => $legend)
        @if ($key === 'timelines')
          <div class="fw-distribution">
            <label for="distribution">Launch distribution</label>
            <output for="distribution" id="creator-count">{{ $count }} creators</output>
            <input id="distribution" type="range" min="0" max="{{ count($rates['creators']) - 1 }}" step="1" value="1" aria-valuetext="{{ $count }} creators">
            <div class="fw-ticks" aria-hidden="true">
              @foreach ($rates['creators'] as $amount)<span>{{ $amount }}</span>@endforeach
            </div>
            <input type="hidden" name="creators" value="{{ $count }}">
            <p>One sponsored post per creator. The monthly discount applies to distribution.</p>
          </div>
        @endif
        <fieldset class="fw-picks">
          <legend>{{ $legend }}</legend>
          <div>
            @foreach ($rates[$key] as $id => $option)
              <label>
                <input type="radio" name="{{ $key === 'formats' ? 'format' : 'timeline' }}" value="{{ $id }}"
                       data-cost="{{ $option['price'] }}" @checked($loop->first)>
                <strong>{{ $option['label'] }}</strong>
                <small>{{ $option['description'] }}</small>
                <span>{{ $option['price'] ? '$'.number_format($option['price']) : 'Included' }}</span>
              </label>
            @endforeach
          </div>
        </fieldset>
      @endforeach
    </div>
    <aside class="fw-total" aria-label="Estimated cost">
      <p class="fw-eyebrow">Your estimate in USD</p>
      <div aria-live="polite" aria-atomic="true">
        <strong id="estimate-total">${{ number_format($initialCost) }}</strong>
        <span id="estimate-period">per launch</span>
      </div>
      <div class="fw-cost-bar" aria-hidden="true"><i></i><i></i><i></i></div>
      <dl>
        <div><dt>Content</dt><dd id="cost-format">$0</dd></div>
        <div><dt>Distribution</dt><dd id="cost-distribution">${{ number_format($initialCost) }}</dd></div>
        <div><dt>Timeline</dt><dd id="cost-timeline">$0</dd></div>
        <div hidden><dt>Monthly savings</dt><dd id="cost-savings"></dd></div>
      </dl>
      <p>Use this estimate to plan your budget. We’ll confirm the creators, timing and final price before you commit.</p>
      @if ($contactVisible)
        <button type="submit" class="fw-btn fw-lime">Request a quote <span aria-hidden="true">↗</span></button>
      @endif
    </aside>
  </form>
  <noscript><p>Enable JavaScript to adjust the estimate online or contact the team for a quote.</p></noscript>
</section>
