@props(['title', 'detail' => null, 'backUrl' => null, 'backLabel' => null, 'preservePayment' => false])

<header class="billing-heading">
  <div class="billing-heading-copy">
    @if ($backUrl && $backLabel)
      <a class="billing-back" href="{{ $backUrl }}" @if ($preservePayment) data-billing-payment-link @endif><span aria-hidden="true">‹</span> {{ $backLabel }}</a>
    @endif
    <h2>{{ $title }}</h2>
    @if ($detail)
      <p>{{ $detail }}</p>
    @endif
  </div>
  @if ($slot->isNotEmpty())
    {{ $slot }}
  @endif
</header>
