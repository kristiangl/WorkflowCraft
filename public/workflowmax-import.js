const form = document.querySelector('[data-import-form]');
const fileInput = form.elements.archive;
const previewButton = form.querySelector('[type="submit"]');
const importButton = form.querySelector('[data-confirm]');
const results = form.querySelector('[data-results]');
const historical = form.dataset.importMode === 'historical-time';
const labels = historical
    ? { ready: 'Ready', already_imported: 'Already imported', unmatched_staff: 'Unmatched staff', unmatched_task: 'Unmatched tasks' }
    : {
        staff: 'Staff', clients: 'Clients', client_addresses: 'Client addresses', contacts: 'Contacts', custom_fields: 'Custom fields',
        custom_values: 'Custom field values', tasks: 'Catalogue tasks', jobs: 'Jobs', job_tasks: 'Job tasks', job_staff: 'Job team places',
        allocations: 'Task allocations', notes: 'Job notes', invoices: 'Invoices', payments: 'Payments', expenses: 'Job costs', time: 'Historical time',
    };
const outcomes = { created: 'new', updated: 'filled in', matched: 'already here', skipped: 'skipped' };

function describe(counts) {
    if (typeof counts === 'number') {
        return String(counts);
    }
    const parts = Object.entries(outcomes).filter(([key]) => counts?.[key]).map(([key, label]) => `${counts[key].toLocaleString()} ${label}`);
    return parts.length ? parts.join(' · ') : 'none';
}

fileInput.addEventListener('change', () => {
    results.textContent = '';
    importButton.hidden = true;
});

// Lets the admin say which member each WorkflowMax staff member is. The selects sit inside the form,
// so every preview and the import send the current choices.
function staffChooser(staff, members) {
    const fieldset = document.createElement('fieldset');
    fieldset.className = 'form-stack staff-map';
    const legend = document.createElement('legend');
    legend.textContent = 'WorkflowMax staff';
    const help = document.createElement('p');
    help.textContent = 'Choose the member each person’s time, team places and allocations belong to. Choices are saved for later imports.';
    fieldset.append(legend, help);
    for (const person of staff) {
        const label = document.createElement('label');
        label.textContent = `${person.name} · ${person.email} · ${person.entries.toLocaleString()} time entries`;
        const select = document.createElement('select');
        select.name = `staff[${person.source_id}]`;
        const skip = new Option('Don’t import this person’s records', '');
        select.append(skip);
        for (const member of members) {
            select.append(new Option(member.label, String(member.id)));
        }
        select.value = person.user_id ? String(person.user_id) : '';
        select.addEventListener('change', () => send(false));
        label.append(select);
        fieldset.append(label);
    }
    return fieldset;
}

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
            count.textContent = describe(payload.counts[table]);
            group.append(term, count);
            list.append(group);
        }

        const note = document.createElement('p');
        note.textContent = historical
            ? 'Only matched entries are imported. Historical time stays outside payroll, billing and approved job budgets.'
            : 'Existing records are matched and only empty fields are filled in. Historical time stays outside payroll, billing and approved job budgets.'
                + (payload.deferred ? ` ${payload.deferred} unrecognised CSV files will be skipped.` : '');
        results.replaceChildren(list, note);
        if (!historical && payload.staff?.length) {
            results.append(staffChooser(payload.staff, payload.members ?? []));
        }
        if (payload.warnings?.length) {
            const warnings = document.createElement('ul');
            for (const warning of payload.warnings) {
                const item = document.createElement('li');
                item.textContent = warning;
                warnings.append(item);
            }
            results.append(warnings);
        }
        if (!payload.can_import) {
            const reason = document.createElement('p');
            reason.textContent = historical
                ? 'There are no new matched entries. Check member email addresses and job-task links.'
                : 'Name the organisation before importing.';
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
