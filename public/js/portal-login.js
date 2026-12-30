const loginForm = document.querySelector('[data-portal-login]');

if (loginForm) {
  const password = loginForm.querySelector('#password');
  const toggle = loginForm.querySelector('[data-password-toggle]');
  const submitButton = loginForm.querySelector('[data-submit-button]');
  const submitLabel = submitButton.querySelector('[data-submit-label]') || submitButton;
  const status = document.querySelector('[data-login-status]');
  const buttonLabel = submitLabel.textContent;
  let submitting = false;

  const warning = loginForm.querySelector('[data-caps-warning]');
  if (warning) {
    const checkCaps = event => { warning.hidden = !event.getModifierState('CapsLock'); };
    password.addEventListener('keydown', checkCaps);
    password.addEventListener('keyup', checkCaps);
    password.addEventListener('blur', () => { warning.hidden = true; });
  }
  function reveal(show) {
    password.type = show ? 'text' : 'password';
    toggle.textContent = show ? 'Hide' : 'Show';
    toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
  }
  reveal(false);
  toggle.hidden = false;
  toggle.addEventListener('click', () => {
    reveal(password.type === 'password');
  });

  loginForm.addEventListener('submit', (event) => {
    if (event.defaultPrevented) return;
    if (submitting) {
      event.preventDefault();
      return;
    }

    submitting = true;
    loginForm.setAttribute('aria-busy', 'true');
    submitButton.disabled = true;
    submitLabel.textContent = 'Signing in…';
    status.textContent = 'Signing in. Please wait.';
  });

  window.addEventListener('pageshow', () => {
    submitting = false;
    loginForm.removeAttribute('aria-busy');
    submitButton.disabled = false;
    submitLabel.textContent = buttonLabel;
    status.textContent = '';
    reveal(false);
    if (warning) warning.hidden = true;
  });
}
