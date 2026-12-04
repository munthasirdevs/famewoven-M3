<header class="invoice-sheet-brand">
  <div class="invoice-sheet-brand-lockup">
    <span class="invoice-sheet-mark"><img src="{{ asset('images/icon.png') }}" alt="" width="44" height="44"></span>
    <div><strong>Famewoven</strong><p>where influence is woven</p></div>
  </div>
  <h2 id="{{ $sheetTitleId ?? 'invoice-sheet-title' }}">{{ $sheetTitle ?? 'Invoice' }}<span aria-hidden="true"></span></h2>
</header>
<div class="invoice-sheet-seller">
  <div>
    <strong data-invoice-required="seller">{{ $seller['org_legal_name'] ?? 'Famewoven' }}</strong>
    @if (filled($seller['org_address'] ?? null)) <span>{{ $seller['org_address'] }}</span> @endif
    @if (filled($seller['org_tax_id'] ?? null)) <span>Tax ID {{ $seller['org_tax_id'] }}</span> @endif
  </div>
  @if (filled($seller['support_email'] ?? null)) <span>{{ $seller['support_email'] }}</span> @endif
</div>
