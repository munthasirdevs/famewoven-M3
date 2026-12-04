<section class="workspace-panel work-stack work-ui-panel work-ui-project-availability" aria-labelledby="work-project-presence-heading" data-work-project-presence
  data-presence-url="{{ route('admin.work.presence.project', ['project' => $project->id]) }}">
  <div class="work-ui-panel-heading">
    <span class="work-ui-icon-tile">@include('admin.work.icon', ['icon' => 'person'])</span>
    <h2 id="work-project-presence-heading">Project availability</h2>
  </div>
  <p class="work-muted">These estimates use the latest connection check and interaction on a Work page.</p>
  <p role="status" data-work-presence-message>Unknown</p>
  <ul class="work-list" role="list" aria-label="Project contact availability" data-work-presence-contacts hidden></ul>
  <nav aria-label="Project contact pages" data-work-presence-pages hidden>
    <button class="workspace-action" type="button" data-work-presence-previous>Previous contacts</button>
    <button class="workspace-action" type="button" data-work-presence-next>Next contacts</button>
  </nav>
</section>
