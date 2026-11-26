const form = document.querySelector('[data-update-form]');
const status = form.querySelector('[data-update-status]');
const button = form.querySelector('[type="submit"]');

async function post(url) {
    const response = await fetch(url, {
        method: 'POST',
        headers: { Accept: 'application/json' },
        body: new FormData(form),
    });
    let payload = {};
    try {
        payload = await response.json();
    } catch {
        // A non-JSON reply usually means the session or password confirmation expired.
    }
    if (!response.ok) {
        throw new Error(payload.message ?? payload.errors?.tag?.[0] ?? 'The request failed. Refresh the page and try again.');
    }
    return payload;
}

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    button.disabled = true;
    try {
        let state = { step: form.dataset.resume };
        if (!['downloaded', 'extracting', 'extracted'].includes(state.step)) {
            status.textContent = 'Downloading and verifying the release…';
            state = await post(form.dataset.download);
        }
        while (state.step !== 'extracted') {
            const percent = state.total ? Math.floor((state.next / state.total) * 100) : 0;
            status.textContent = `Preparing files… ${percent}%`;
            state = await post(form.dataset.extract);
        }
        status.textContent = 'Backing up the database and installing. Keep this page open…';
        const done = await post(form.dataset.install);
        status.textContent = 'Finishing the update…';
        window.location.assign(done.redirect);
    } catch (error) {
        status.textContent = error.message;
        button.disabled = false;
    }
});
