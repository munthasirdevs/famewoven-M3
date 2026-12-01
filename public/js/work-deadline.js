(() => {
  const form = document.querySelector('[data-work-task-form]');
  if (!form) return;

  const { deadline_kind: kind, due_date: date, due_time: time, start_date: start, status, assignee_id: assignee } = form.elements;
  const dateControl = form.querySelector('[data-work-deadline-control="due_date"]');
  const timeControl = form.querySelector('[data-work-deadline-control="due_time"]');
  const scheduleWarning = form.querySelector('[data-work-schedule-warning]');
  const assignmentWarning = form.querySelector('[data-work-assignment-warning]');

  function setDeadlineControl(field, wrapper, visible) {
    field.disabled = !visible;
    field.required = visible;
    wrapper.hidden = !visible;
  }

  function showWarning(element, message) {
    if (element.textContent !== message) element.textContent = message;
  }

  function updateDeadlines() {
    const hasDate = kind.value === 'date' || kind.value === 'time';
    setDeadlineControl(date, dateControl, hasDate);
    setDeadlineControl(time, timeControl, kind.value === 'time');

    const dueBeforeStart = hasDate && date.value && start.value && date.value < start.value;
    showWarning(scheduleWarning, dueBeforeStart ? 'The deadline is earlier than the start date.' : '');

    const unassignedActive = (status.value === 'todo' || status.value === 'in_progress') && !assignee.value;
    showWarning(assignmentWarning, unassignedActive ? 'This active task is unassigned.' : '');
  }

  form.addEventListener('input', updateDeadlines);
  form.addEventListener('change', updateDeadlines);
  window.addEventListener('pageshow', updateDeadlines);
  updateDeadlines();
})();
