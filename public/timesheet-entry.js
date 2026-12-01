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
        // Leave can be booked ahead; time only up to today.
        date.max = leave ? form.dataset.weekEnd : form.dataset.timeMax;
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
