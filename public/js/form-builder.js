(() => {
  const editor = document.getElementById('question-editor');
  const questions = editor.querySelector('[data-questions]');
  const choiceTypes = editor.dataset.choices.split(',');
  function refresh() {
    [...questions.children].forEach((question, index) => {
      const options = question.querySelector('[data-options]');
      options.hidden = options.disabled = !choiceTypes.includes(question.querySelector('[data-type]').value);
      question.querySelectorAll('[name]').forEach(input => {
        input.name = input.name.replace(/^questions\[\d+\]/, 'questions[' + index + ']');
      });
      options.querySelectorAll('[data-option]').forEach((option, position) => {
        option.querySelectorAll('[name]').forEach(input => {
          input.name = input.name.replace(/\[options\]\[\d+\]/, '[options][' + position + ']');
        });
      });
      question.querySelector('[data-action="remove"]').disabled = questions.children.length === 1;
    });
  }
  editor.addEventListener('change', refresh);
  editor.addEventListener('click', event => {
    const button = event.target.closest('[data-action]');
    if (!button) return;
    const row = button.closest('[data-question]');
    switch (button.dataset.action) {
      case 'add':
        questions.append(editor.querySelector('template').content.cloneNode(true));
        questions.lastElementChild.querySelector('input:not([type="hidden"])').focus();
        break;
      case 'remove': row.remove(); break;
      case 'up': row.previousElementSibling?.before(row); break;
      case 'down': row.nextElementSibling?.after(row); break;
      case 'add-choice': {
        const option = row.querySelector('[data-option]').cloneNode(true);
        option.querySelectorAll('input').forEach(input => input.value = '');
        button.before(option);
        option.querySelector('input:not([type="hidden"])').focus();
        break;
      }
      case 'remove-choice': {
        const option = button.closest('[data-option]');
        if (row.querySelectorAll('[data-option]').length > 1) option.remove();
        else option.querySelectorAll('input').forEach(input => input.value = '');
      }
    }
    refresh();
  });
  refresh();
})();
