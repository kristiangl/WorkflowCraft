document.querySelectorAll('[data-passkey]').forEach(form => {
    const button = form.querySelector('button');
    const status = form.querySelector('[data-passkey-status]');
    const registration = form.dataset.passkey === 'register';
    const parse = registration ? window.PublicKeyCredential?.parseCreationOptionsFromJSON
        : window.PublicKeyCredential?.parseRequestOptionsFromJSON;

    if (!window.isSecureContext || !parse || !window.PublicKeyCredential?.prototype.toJSON) {
        status.textContent = 'Passkeys require a compatible browser and a secure connection.';
        return;
    }
    button.disabled = false;

    async function readJson(response) {
        if (!response.ok) {
            const error = await response.json().catch(() => ({}));
            throw new Error(error.errors?.credential?.[0] ?? 'The passkey request could not be completed.');
        }
        return response.json();
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        button.disabled = true;
        status.textContent = '';

        try {
            const { options } = await readJson(await fetch(form.dataset.options, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            }));
            const publicKey = parse.call(window.PublicKeyCredential, options);
            const credential = await navigator.credentials[registration ? 'create' : 'get']({ publicKey });
            if (!credential) throw new Error('No passkey was selected.');
            const body = { credential: credential.toJSON() };
            if (registration) body.name = form.elements.name.value.trim();

            const response = await readJson(await fetch(form.action, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': form.elements._token.value,
                },
                body: JSON.stringify(body),
            }));
            window.location.assign(registration ? form.dataset.destination : response.redirect);
        } catch (error) {
            status.textContent = error.name === 'NotAllowedError' ? 'Passkey action cancelled or timed out.' : error.message;
        } finally {
            button.disabled = false;
        }
    });
});
