const form = document.querySelector('[data-import-form]');
const fileInput = form.elements.archive;
const previewButton = form.querySelector('[type="submit"]');
const importButton = form.querySelector('[data-confirm]');
const results = form.querySelector('[data-results]');
const historical = form.dataset.importMode === 'historical-time';
const labels = historical
    ? { ready: 'Ready', already_imported: 'Already imported', unmatched_staff: 'Unmatched staff', unmatched_task: 'Unmatched tasks' }
    : { clients: 'Clients', jobs: 'Jobs', tasks: 'Tasks', job_tasks: 'Task assignments' };

fileInput.addEventListener('change', () => {
    results.textContent = '';
    importButton.hidden = true;
});

async function send(importing) {
    const body = new FormData(form);
    importButton.hidden = true;
    previewButton.disabled = true;
    fileInput.disabled = true;
    results.textContent = importing ? 'Importing records…' : 'Checking archive…';

    try {
        const response = await fetch(importing ? form.dataset.importUrl : form.action, {
            method: 'POST',
            headers: { Accept: 'application/json' },
            body,
        });
        const payload = await response.json();
        if (!response.ok) {
            throw new Error(payload.errors?.archive?.[0] ?? 'The request could not be completed. Refresh the page and try again.');
        }

        if (importing) {
            window.location.assign(payload.redirect);
            return;
        }

        const list = document.createElement('dl');
        list.className = 'setup-import-counts';
        for (const [table, label] of Object.entries(labels)) {
            const group = document.createElement('div');
            const term = document.createElement('dt');
            const count = document.createElement('dd');
            term.textContent = label;
            count.textContent = payload.counts[table];
            group.append(term, count);
            list.append(group);
        }

        const note = document.createElement('p');
        note.textContent = historical
            ? 'Only matched entries are imported. Historical time stays outside payroll, billing and approved job budgets.'
            : payload.deferred + ' other CSV files will be skipped. Staff accounts, financial history and fields outside the supported mapping stay in the original export.';
        results.replaceChildren(list, note);
        if (!payload.can_import) {
            const reason = document.createElement('p');
            reason.textContent = historical
                ? 'There are no new matched entries. Check member email addresses and job-task links.'
                : 'Import is available once, before creating clients, jobs or tasks.';
            results.append(reason);
        }
        importButton.hidden = !payload.can_import;
    } catch (error) {
        results.textContent = error.message;
    } finally {
        previewButton.disabled = false;
        fileInput.disabled = false;
    }
}

form.addEventListener('submit', event => {
    event.preventDefault();
    send(false);
});

importButton.addEventListener('click', () => send(true));
