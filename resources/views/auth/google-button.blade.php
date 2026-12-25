@if (\App\Services\GoogleIdentity::enabled())
  <div class="google-login">
    <a href="{{ route('google.start', ['portal' => $portal['slug']]) }}" rel="nofollow">
      <svg aria-hidden="true" width="20" height="20" viewBox="0 0 18 18">
        <path fill="#4285F4" d="M17.64 9.205c0-.639-.057-1.252-.164-1.841H9v3.481h4.844a4.14 4.14 0 0 1-1.796 2.716v2.258h2.909c1.702-1.567 2.683-3.876 2.683-6.614z"/>
        <path fill="#34A853" d="M9 18c2.43 0 4.468-.806 5.957-2.181l-2.909-2.258c-.806.54-1.837.859-3.048.859-2.344 0-4.328-1.583-5.036-3.711H.957v2.332A9 9 0 0 0 9 18z"/>
        <path fill="#FBBC05" d="M3.964 10.709A5.41 5.41 0 0 1 3.682 9c0-.593.102-1.17.282-1.71V4.96H.957A8.996 8.996 0 0 0 0 9c0 1.452.348 2.827.957 4.041l3.007-2.332z"/>
        <path fill="#EA4335" d="M9 3.58c1.321 0 2.508.454 3.441 1.346l2.581-2.581C13.464.892 11.426 0 9 0A9 9 0 0 0 .957 4.96l3.007 2.33C4.672 5.163 6.656 3.58 9 3.58z"/>
      </svg>
      Sign in with Google
    </a>
    <p>First time? Sign in with your password and link Google in Account security.</p>
  </div>
@endif
