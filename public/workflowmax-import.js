document.querySelectorAll('[data-import-form]').forEach((form, index) => setUpImport(form, index));

function setUpImport(form, index) {
const fileInput = form.elements.archive ?? null;
const previewButton = form.querySelector('[type="submit"]');
const importButton = form.querySelector('[data-confirm]');
const refreshButton = form.querySelector('[data-refresh]');
const resyncButton = form.querySelector('[data-resync]');
const results = form.querySelector('[data-results]');
const historical = form.dataset.importMode === 'historical-time';
const api = form.dataset.importMode === 'api';
const labels = historical
    ? { ready: 'Ready', already_imported: 'Already imported', unmatched_staff: 'Unmatched staff', unmatched_task: 'Unmatched tasks' }
    : {
        staff: 'Staff', clients: 'Clients', client_addresses: 'Client addresses', contacts: 'Contacts', custom_fields: 'Custom fields',
        custom_values: 'Custom field values', tasks: 'Catalogue tasks', jobs: 'Jobs', job_tasks: 'Job tasks', job_staff: 'Job team places',
        allocations: 'Task allocations', notes: 'Job notes', invoices: 'Invoices', payments: 'Payments', expenses: 'Job costs',
        ...(api ? { time: 'Time entries', timesheets: 'Timesheets', time_invoiced: 'Linked to invoices' } : { time: 'Historical time' }),
    };
if (api) {
    delete labels.custom_fields;
    delete labels.custom_values;
}
const outcomes = { created: 'new', moved: 'moved from history', updated: 'filled in', matched: 'already here', history: 'kept as history', skipped: 'skipped' };
let downloaded = false;
let downloadSummary = '';
const statuses = {
    email: 'Matched by email', saved: 'Saved choice', chosen: 'Assigned', created: 'Will be created', unmatched: 'No match', skipped: 'Not imported',
};

// Staff choices the admin has changed, keyed by WorkflowMax staff ID: 'skip', 'create' or a member ID.
// Only these are sent; everyone else keeps their saved choice or email match.
const choices = new Map();
const selected = new Set();
// Rows changed since the last preview, so their status reads "changed" until the preview refreshes.
const pending = new Set();
let staff = [];
let members = [];
let showOnlyUnresolved = false;
let search = '';
let stale = false;

function describe(counts) {
    if (typeof counts === 'number') {
        return String(counts);
    }
    const parts = Object.entries(outcomes).filter(([key]) => counts?.[key]).map(([key, label]) => `${counts[key].toLocaleString()} ${label}`);
    return parts.length ? parts.join(' · ') : 'none';
}

function element(tag, properties = {}, ...children) {
    const node = Object.assign(document.createElement(tag), properties);
    node.append(...children);
    return node;
}

fileInput?.addEventListener('change', () => {
    results.textContent = '';
    importButton.hidden = true;
    choices.clear();
    selected.clear();
    pending.clear();
    staff = [];
    stale = false;
    previewButton.textContent = 'Preview archive';
});

function currentChoice(person) {
    if (choices.has(person.source_id)) {
        return choices.get(person.source_id);
    }
    if (person.action === 'create') {
        return 'create';
    }
    return person.user_id ? String(person.user_id) : 'skip';
}

function needsChoice(person) {
    return !choices.has(person.source_id) && (person.how === 'unmatched' || person.problem);
}

function memberLabel(id) {
    return members.find(member => String(member.id) === String(id))?.label ?? '';
}

function markStale() {
    stale = true;
    importButton.hidden = true;
    previewButton.textContent = 'Update preview';
    const notice = results.querySelector('[data-stale]');
    if (notice) {
        notice.hidden = false;
    }
}

function choose(person, value) {
    choices.set(person.source_id, value);
    pending.add(person.source_id);
    markStale();
}

function staffTable() {
    const wrapper = element('fieldset', { className: 'staff-map' });
    wrapper.append(
        element('legend', { textContent: `WorkflowMax staff (${staff.length.toLocaleString()})` }),
        element('p', { className: 'muted', textContent: 'Choose whose account each person’s time, team places and allocations belong to. New staff accounts sign in with “Forgot password”; people WorkflowMax lists as no longer working are added with access suspended. Choices are saved for later imports.' }),
    );

    const datalist = element('datalist', { id: `workflowmax-members-${index}` });
    for (const member of members) {
        datalist.append(element('option', { value: member.label }));
    }

    const unresolvedToggle = element('input', { type: 'checkbox', checked: showOnlyUnresolved });
    unresolvedToggle.addEventListener('change', () => {
        showOnlyUnresolved = unresolvedToggle.checked;
        renderRows();
    });
    const searchBox = element('input', { type: 'search', placeholder: 'Search staff', value: search });
    searchBox.addEventListener('input', () => {
        search = searchBox.value.trim().toLowerCase();
        renderRows();
    });
    const bulkAction = element('select', {},
        new Option('Create staff member', 'create'),
        new Option('Don’t import', 'skip'),
        new Option('Use the suggested match', 'reset'));
    const applyButton = element('button', { type: 'button', className: 'button subdued', textContent: 'Apply to selected' });
    applyButton.addEventListener('click', () => {
        for (const person of staff.filter(person => selected.has(person.source_id))) {
            bulkAction.value === 'reset' ? choices.delete(person.source_id) : choices.set(person.source_id, bulkAction.value);
            pending.add(person.source_id);
        }
        selected.clear();
        markStale();
        renderRows();
    });

    const toolbar = element('div', { className: 'actions staff-map-tools' },
        element('label', { className: 'check' }, unresolvedToggle, ' Only people needing a choice'),
        element('label', {}, element('span', { className: 'sr-only', textContent: 'Search staff' }), searchBox),
        element('label', {}, element('span', { className: 'sr-only', textContent: 'Bulk action' }), bulkAction),
        applyButton);

    const allBox = element('input', { type: 'checkbox', title: 'Select all shown' });
    const tbody = element('tbody');
    const table = element('div', { className: 'table-wrap' }, element('table', {},
        element('thead', {}, element('tr', {},
            element('th', { scope: 'col' }, allBox),
            element('th', { scope: 'col', textContent: 'WorkflowMax staff' }),
            element('th', { scope: 'col', textContent: 'Time entries' }),
            element('th', { scope: 'col', textContent: 'Status' }),
            element('th', { scope: 'col', textContent: 'Action' }))),
        tbody));
    const countLine = element('p', { className: 'muted' });

    function visible() {
        return staff.filter(person => (!showOnlyUnresolved || needsChoice(person))
            && (!search || `${person.name} ${person.email}`.toLowerCase().includes(search)));
    }

    function renderRows() {
        const rows = visible();
        tbody.replaceChildren(...rows.map(row));
        allBox.checked = rows.length > 0 && rows.every(person => selected.has(person.source_id));
        countLine.textContent = `Showing ${rows.length.toLocaleString()} of ${staff.length.toLocaleString()}. ${selected.size.toLocaleString()} selected.`;
    }

    allBox.addEventListener('change', () => {
        for (const person of visible()) {
            allBox.checked ? selected.add(person.source_id) : selected.delete(person.source_id);
        }
        renderRows();
    });

    function row(person) {
        const box = element('input', { type: 'checkbox', checked: selected.has(person.source_id), ariaLabel: `Select ${person.name}` });
        box.addEventListener('change', () => {
            box.checked ? selected.add(person.source_id) : selected.delete(person.source_id);
            countLine.textContent = countLine.textContent.replace(/\d[\d,]* selected/, `${selected.size.toLocaleString()} selected`);
        });

        const value = currentChoice(person);
        const action = element('select', { ariaLabel: `Action for ${person.name}` },
            new Option('Don’t import', 'skip'),
            new Option('Assign to member', 'assign'),
            new Option('Create staff member', 'create'));
        action.value = value === 'skip' || value === 'create' ? value : 'assign';
        const memberInput = element('input', {
            type: 'text', placeholder: 'Type a member’s name', value: action.value === 'assign' ? memberLabel(value) : '',
            ariaLabel: `Member for ${person.name}`, hidden: action.value !== 'assign',
        });
        memberInput.setAttribute('list', `workflowmax-members-${index}`);
        const problem = element('small', { className: 'staff-map-problem' });

        action.addEventListener('change', () => {
            memberInput.hidden = action.value !== 'assign';
            if (action.value === 'assign') {
                memberInput.focus();
                return;
            }
            choose(person, action.value);
        });
        memberInput.addEventListener('change', () => {
            const member = members.find(candidate => candidate.label === memberInput.value);
            problem.textContent = member ? '' : 'Choose a member from the list.';
            if (member) {
                choose(person, String(member.id));
            }
        });

        const status = pending.has(person.source_id) ? 'Changed – update the preview' : (statuses[person.how] ?? person.how);
        return element('tr', {},
            element('td', {}, box),
            element('td', {}, element('strong', { textContent: person.name }), element('br'), element('small', { textContent: person.email })),
            element('td', { textContent: person.entries.toLocaleString() }),
            element('td', {}, status, person.problem ? element('small', { className: 'staff-map-problem', textContent: person.problem }) : '',
                person.working === false ? element('small', { className: 'muted', textContent: 'No longer working' }) : ''),
            element('td', { className: 'staff-map-action' }, action, memberInput, problem));
    }

    renderRows();
    wrapper.append(datalist, toolbar, table, countLine);
    return wrapper;
}

async function failure(response) {
    const payload = await response.json().catch(() => ({}));
    return new Error(Object.values(payload.errors ?? {})[0]?.[0] ?? payload.message ?? 'The request could not be completed. Refresh the page and try again.');
}

// The API download runs as short steps so slow hosting doesn't cut it off; each step reports how far it got.
async function download(restart, progress) {
    for (let first = true; ; first = false) {
        const body = new FormData();
        body.append('_token', form.elements._token.value);
        if (restart && first) {
            body.append('restart', '1');
        }
        const response = await fetch(form.dataset.downloadUrl, { method: 'POST', headers: { Accept: 'application/json' }, body });
        if (!response.ok) {
            throw await failure(response);
        }
        const payload = await response.json();
        progress.textContent = payload.message;
        if (payload.done) {
            return payload.message;
        }
        if (payload.wait) {
            await new Promise(resolve => setTimeout(resolve, payload.wait * 1000));
        }
    }
}

// A resync downloads afresh, previews, and imports straight away unless a new WorkflowMax staff member needs a choice.
async function send(importing, restart = false, resync = false) {
    let continueResync = false;
    const body = new FormData(form);
    for (const [sourceId, value] of choices) {
        body.append(`staff[${sourceId}]`, value);
    }
    importButton.hidden = true;
    previewButton.disabled = true;
    if (refreshButton) {
        refreshButton.disabled = true;
    }
    if (resyncButton) {
        resyncButton.disabled = true;
    }
    if (fileInput) {
        fileInput.disabled = true;
    }
    const progress = element('p', { textContent: importing ? 'Importing records…' : (api ? 'Checking the download…' : 'Checking archive…') });
    results.prepend(progress);

    try {
        if (api && !importing && (!downloaded || restart)) {
            progress.textContent = 'Connecting to WorkflowMax…';
            downloadSummary = await download(restart, progress);
            downloaded = true;
            progress.textContent = 'Checking the download…';
        }
        const response = await fetch(importing ? form.dataset.importUrl : form.action, {
            method: 'POST',
            headers: { Accept: 'application/json' },
            body,
        });
        if (!response.ok) {
            throw await failure(response);
        }
        const payload = await response.json();

        if (importing) {
            window.location.assign(payload.redirect);
            return;
        }

        const list = element('dl', { className: 'setup-import-counts' });
        for (const [table, label] of Object.entries(labels)) {
            list.append(element('div', {}, element('dt', { textContent: label }), element('dd', { textContent: describe(payload.counts[table]) })));
        }
        const note = element('p', {
            textContent: api
                ? `${downloadSummary} Existing records are matched and only empty fields are filled in. Time goes onto timesheets linked to the invoices that billed it: timesheets before the switch-over date are approved, later ones stay editable.`
                : historical
                ? 'Only matched entries are imported. Historical time stays outside payroll, billing and approved job budgets.'
                : 'Existing records are matched and only empty fields are filled in. Historical time stays outside payroll, billing and approved job budgets.'
                    + (payload.deferred ? ` ${payload.deferred} unrecognised CSV files will be skipped.` : ''),
        });
        const staleNotice = element('p', { className: 'notice', hidden: true, textContent: 'Staff choices changed. Select “Update preview” to see the new counts before importing.' });
        staleNotice.dataset.stale = '';
        results.replaceChildren(staleNotice, note, list);

        pending.clear();
        if (!historical && payload.staff?.length) {
            staff = payload.staff;
            members = payload.members ?? [];
            results.append(staffTable());
        }
        if (payload.warnings?.length) {
            const warnings = element('ul');
            for (const warning of payload.warnings) {
                warnings.append(element('li', { textContent: warning }));
            }
            results.append(warnings);
        }
        if (!payload.can_import) {
            results.append(element('p', {
                textContent: historical
                    ? 'There are no new matched entries. Check member email addresses and job-task links.'
                    : 'Name the organisation before importing.',
            }));
        }
        stale = false;
        previewButton.textContent = 'Update preview';
        importButton.hidden = !payload.can_import;
        if (resync && payload.can_import) {
            if (staff.some(needsChoice)) {
                results.prepend(element('p', { className: 'notice', textContent: 'WorkflowMax has staff who need a choice. Choose for them below, then select “Update preview” and “Import records” to finish the resync.' }));
            } else {
                continueResync = true;
            }
        }
    } catch (error) {
        results.querySelector('[data-request-error]')?.remove();
        const message = element('p', { className: 'errors', textContent: error.message });
        message.dataset.requestError = '';
        results.prepend(message);
    } finally {
        progress.remove();
        previewButton.disabled = false;
        if (refreshButton) {
            refreshButton.disabled = false;
            refreshButton.hidden = !downloaded;
        }
        if (resyncButton) {
            resyncButton.disabled = false;
        }
        if (fileInput) {
            fileInput.disabled = false;
        }
    }
    if (continueResync) {
        await send(true);
    }
}

form.addEventListener('submit', event => {
    event.preventDefault();
    send(false);
});

importButton.addEventListener('click', () => {
    if (stale) {
        return;
    }
    send(true);
});

refreshButton?.addEventListener('click', () => send(false, true));
resyncButton?.addEventListener('click', () => send(false, true, true));
}
