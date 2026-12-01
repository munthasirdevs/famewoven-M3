@if (session('success'))
  <p class="portal-notice" role="status">{{ session('success') }}</p>
@endif

@if (session('error'))
  <p class="portal-notice portal-notice--error" role="alert">{{ session('error') }}</p>
@endif

@if ($errors->any())
  <div class="portal-notice portal-notice--error" id="portal-errors" role="alert">
    <ul>
      @foreach ($errors->all() as $error)
        <li>{{ $error }}</li>
      @endforeach
    </ul>
  </div>
@endif
