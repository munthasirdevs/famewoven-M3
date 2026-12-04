<footer class="invoice-sheet-footer">
  <span>{{ $seller['org_legal_name'] ?? 'Famewoven' }}</span>
  @if (filled($seller['support_email'] ?? null)) <span>{{ $seller['support_email'] }}</span> @endif
</footer>
