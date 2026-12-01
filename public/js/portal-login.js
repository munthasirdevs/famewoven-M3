const loginForm = document.querySelector('[data-portal-login]');

if (loginForm) {
  const password = loginForm.querySelector('#password');
  const toggle = loginForm.querySelector('[data-password-toggle]');
  const submitButton = loginForm.querySelector('[data-submit-button]');
  const status = document.querySelector('[data-login-status]');
  const buttonLabel = submitButton.textContent;
  let submitting = false;

  toggle.hidden = false;
  toggle.addEventListener('click', () => {
    const showPassword = password.type === 'password';
    password.type = showPassword ? 'text' : 'password';
    toggle.textContent = showPassword ? 'Hide password' : 'Show password';
  });

  loginForm.addEventListener('submit', (event) => {
    if (submitting) {
      event.preventDefault();
      return;
    }

    submitting = true;
    loginForm.setAttribute('aria-busy', 'true');
    submitButton.disabled = true;
    submitButton.textContent = 'Signing in…';
    status.textContent = 'Signing in. Please wait.';
  });

  window.addEventListener('pageshow', () => {
    submitting = false;
    loginForm.removeAttribute('aria-busy');
    submitButton.disabled = false;
    submitButton.textContent = buttonLabel;
    status.textContent = '';
    password.type = 'password';
    toggle.textContent = 'Show password';
  });
}
