for (const button of document.querySelectorAll('[data-passkey-action]')) {
  const form = button.form;
  const feedback = form.querySelector('[data-passkey-feedback]');

  async function post(endpoint, data) {
    const response = await fetch(endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      redirect: 'error',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': form.elements._token.value,
      },
      body: JSON.stringify(data),
    });
    if (!response.ok) throw new Error('Passkey request failed.');
    return response.json();
  }

  button.addEventListener('click', async () => {
    if (button.disabled || !form.reportValidity()) return;
    if (!window.isSecureContext || !window.PublicKeyCredential?.parseRequestOptionsFromJSON
      || !PublicKeyCredential.prototype.toJSON) {
      feedback.textContent = 'Use a current browser with a secure connection to use passkeys.';
      return;
    }

    button.disabled = true;
    try {
      let challenge;
      if (form.dataset.register) {
        feedback.textContent = 'Create a passkey on your device.';
        const publicKey = PublicKeyCredential.parseCreationOptionsFromJSON(JSON.parse(form.dataset.options));
        const created = await navigator.credentials.create({ publicKey });
        challenge = await post(form.dataset.register, { credential: JSON.stringify(created.toJSON()) });
      } else {
        challenge = await post(form.dataset.proof, { operation: form.elements.operation.value });
      }
      feedback.textContent = 'Use your passkey to confirm.';
      const publicKey = PublicKeyCredential.parseRequestOptionsFromJSON(challenge.options);
      const proof = await navigator.credentials.get({ publicKey });
      form.elements.credential.value = JSON.stringify(proof.toJSON());
      form.requestSubmit();
    } catch {
      feedback.textContent = 'Passkey confirmation did not finish. Restart the change from Account security.';
      button.disabled = false;
    }
  });
}
