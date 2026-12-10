// Timesheet entry: pick a job, then one of its tasks; or pick Leave and a leave type.
document.querySelectorAll('[data-entry-form]').forEach(form => {
    const job = form.querySelector('[data-job]');
    const task = form.querySelector('[data-task]');
    const date = form.elements.entry_date;
    const submit = form.querySelector('[data-submit]');
    const adding = !form.querySelector('input[name="_method"]');

    const update = () => {
        const leave = job.value === 'leave';
        form.querySelectorAll('[data-time-only]').forEach(field => { field.hidden = leave; });
        form.querySelectorAll('[data-leave-only]').forEach(field => { field.hidden = !leave; });
        form.querySelectorAll('[data-time-only] select, [data-time-only] textarea').forEach(input => { input.disabled = leave; });
        form.querySelectorAll('[data-leave-only] select').forEach(input => { input.disabled = !leave; });
        // Any date can be chosen; the entry goes on the timesheet covering it. Leave can be booked ahead, and so can time
        // when the organisation allows future time.
        date.max = leave ? '' : form.dataset.timeMax;
        if (adding) submit.textContent = leave ? 'Request leave' : 'Add entry';

        task.querySelectorAll('optgroup').forEach(group => {
            const match = group.dataset.job === job.value;
            group.hidden = !match;
            group.disabled = !match;
        });
        const chosen = task.selectedOptions[0];
        if (chosen && chosen.value && chosen.parentElement.dataset.job !== job.value) task.value = '';
        // With one open task on the job, choose it.
        const open = [...task.querySelectorAll(`optgroup[data-job="${CSS.escape(job.value)}"] option:not([disabled])`)];
        if (!task.value && open.length === 1) task.value = open[0].value;
    };
    job.addEventListener('change', update);
    update();
});

// Calendar events: clicking one previews it in the Add form, ready to add.
const addForm = document.querySelector('[data-entry-form] input[name="calendar_event"]')?.form;
if (addForm) {
    const banner = addForm.querySelector('[data-calendar-preview]');
    const clear = () => {
        addForm.elements.calendar_event.value = '';
        banner.hidden = true;
        document.querySelectorAll('.calendar-event.selected').forEach(button => button.classList.remove('selected'));
    };
    addForm.querySelector('[data-calendar-clear]').addEventListener('click', () => { clear(); addForm.reset(); addForm.elements.job_id.dispatchEvent(new Event('change')); });
    document.querySelectorAll('[data-calendar-event]').forEach(button => button.addEventListener('click', () => {
        const event = JSON.parse(button.dataset.calendarEvent);
        clear();
        button.classList.add('selected');
        const fields = addForm.elements;
        fields.job_id.value = event.job ?? '';
        fields.job_id.dispatchEvent(new Event('change'));
        if (event.task) fields.job_task_id.value = event.task;
        fields.entry_date.value = event.date;
        fields.hours.value = event.hours;
        fields.notes.value = event.notes;
        fields.calendar_event.value = event.key;
        banner.querySelector('[data-calendar-title]').textContent = event.title;
        banner.hidden = false;
        addForm.closest('section').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        (event.job ? (event.task ? addForm.querySelector('[data-submit]') : fields.job_task_id) : fields.job_id).focus({ preventScroll: true });
    }));
}
