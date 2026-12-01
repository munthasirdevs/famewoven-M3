const passkey = document.querySelector('[data-mfa-passkey]');

if (passkey) {
  const button = passkey.querySelector('[data-mfa-start]');
  const status = passkey.querySelector('[data-mfa-status]');
  const Credential = window.PublicKeyCredential;
  const supported = window.isSecureContext && typeof Credential?.parseRequestOptionsFromJSON === 'function'
    && typeof Credential.prototype.toJSON === 'function' && typeof navigator.credentials?.get === 'function';

  if (supported) {
    button.hidden = false;
    button.addEventListener('click', handlePasskey);
  } else {
    status.textContent = 'Passkeys are unavailable here. Open this page in a current browser on a secure connection.';
  }

  async function requestJson(endpoint, data = {}) {
    const response = await fetch(endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      cache: 'no-store',
      redirect: 'error',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': passkey.dataset.csrf,
      },
      body: JSON.stringify(data),
    });

    if (!response.ok) {
      throw new Error('Passkey request failed', { cause: response.status });
    }

    return response.json();
  }

  async function handlePasskey() {
    if (button.disabled) return;
    button.disabled = true;
    status.textContent = 'Opening your passkey prompt…';

    try {
      const { options } = await requestJson(passkey.dataset.optionsUrl);
      // Use the WebAuthn Level 3 JSON conversion at both sides of the browser ceremony.
      const publicKey = Credential.parseRequestOptionsFromJSON(options);
      const credential = await navigator.credentials.get({ publicKey });
      if (!credential) throw new Error('No passkey response');

      status.textContent = 'Checking your passkey…';
      const result = await requestJson(passkey.dataset.credentialUrl, {
        credential: JSON.stringify(credential.toJSON()),
      });
      const destination = typeof result.redirect === 'string' && result.redirect.trim()
        ? new URL(result.redirect, window.location.origin)
        : null;
      if (!destination || destination.origin !== window.location.origin) throw new Error('Invalid return address');

      window.location.assign(destination.href);
    } catch (error) {
      if (error.name === 'NotAllowedError' || error.name === 'AbortError') {
        status.textContent = 'The passkey prompt ended. Try again when ready.';
      } else if (error.cause === 419 || error.cause === 401) {
        status.textContent = 'Your sign-in session expired. Reload this page to continue.';
      } else if (error.cause === 429) {
        status.textContent = 'Too many attempts. Wait a moment and try again.';
      } else {
        status.textContent = 'The passkey could not be confirmed. Try again.';
      }
      button.disabled = false;
      button.focus({ preventScroll: true });
    }
  }
}
