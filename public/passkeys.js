document.querySelectorAll('[data-passkey]').forEach(form => {
    const button = form.querySelector('button');
    const status = form.querySelector('[data-passkey-status]');
    const registration = form.dataset.passkey === 'register';
    const parse = registration ? window.PublicKeyCredential?.parseCreationOptionsFromJSON
        : window.PublicKeyCredential?.parseRequestOptionsFromJSON;

    if (!window.isSecureContext || !parse || !window.PublicKeyCredential?.prototype.toJSON) {
        status.textContent = window.isSecureContext
            ? 'This browser does not support passkeys. Use a current version of Chrome, Edge, Safari or Firefox.'
            : 'Passkeys need a secure (HTTPS) connection with a valid certificate.';
        return;
    }
    button.disabled = false;

    // Browsers report several different failures with the same error names, so say what each usually means.
    function explain(error) {
        switch (error.name) {
            case 'NotAllowedError':
                return 'The passkey request was cancelled, timed out or refused by the browser. If you did not cancel it, check that this site’s security certificate is valid and current, then try again.';
            case 'SecurityError':
                return `The browser refused passkeys for ${location.hostname}. The site’s address must use HTTPS with a valid certificate and match the address WorkflowCraft was installed with (APP_URL).`;
            case 'InvalidStateError':
                return registration ? 'This device already has a passkey for your account.' : error.message;
            case 'AbortError':
                return 'The passkey request was interrupted. Try again.';
            case 'NotSupportedError':
                return 'This browser or device does not support the kind of passkey WorkflowCraft needs.';
            default:
                return error.message || 'The passkey request could not be completed.';
        }
    }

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
            else body.remember = document.querySelector('input[name="remember"]')?.checked ?? false;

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
            status.textContent = explain(error);
        } finally {
            button.disabled = false;
        }
    });
});
