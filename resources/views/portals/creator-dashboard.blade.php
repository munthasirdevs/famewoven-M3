@php($formats = collect(['rate_dedicated_post', 'rate_thread', 'rate_quote_post', 'rate_repost'])->filter(fn ($field) => $creator?->{$field} !== null)->count())
<div class="creator-desk">
  <header class="creator-welcome">
    <div>
      <p>{{ $creator ? 'Creator profile' : 'Welcome to Famewoven' }}</p>
      <h2>{{ $creator?->name ?? auth()->user()->name }}</h2>
      @if ($creator)
        <p>{{ $creator->handle }} · {{ number_format($creator->follower_count) }} followers on X</p>
      @else
        <p>Set up your profile so our team can match you with campaigns.</p>
      @endif
    </div>
    <a href="#creator-rates" class="workspace-action">Edit rates <span aria-hidden="true">↓</span></a>
  </header>
  <dl class="creator-summary">
    <div><dt>Availability</dt><dd>{{ $creator?->availability ?: 'Not set' }}</dd></div>
    <div><dt>Formats priced</dt><dd>{{ $formats }} of 4</dd></div>
    <div><dt>Preferred contact</dt><dd>{{ $creator?->preferred_contact ?: 'Email' }}</dd></div>
  </dl>
  <form method="POST" action="{{ route('portal.influencer.profile') }}" class="creator-editor">
    @csrf
    @method('PATCH')
    @include('components.creator-brief', ['dashboard' => true])
    <div class="creator-save">
      <p>Only you and the Famewoven team can see your rates.</p>
      <button type="submit" class="workspace-action">Save profile and rates</button>
    </div>
  </form>
</div>
