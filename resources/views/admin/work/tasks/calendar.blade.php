<div class="work-stack" data-work-calendar>
  @foreach ($tasks->getCollection()->groupBy('due_calendar_date')->sortKeys() as $date => $entries)
    <section class="work-ui-calendar-day work-stack" data-work-calendar-date="{{ $date }}" aria-labelledby="work-day-{{ $date }}">
      <h3 id="work-day-{{ $date }}"><time datetime="{{ $date }}">{{ \Carbon\CarbonImmutable::parse($date, 'UTC')->format('l, M j') }}</time></h3>
      @include('admin.work.tasks.rows')
    </section>
  @endforeach
</div>
