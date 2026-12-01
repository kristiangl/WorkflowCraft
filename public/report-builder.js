// Column ordering, condition rows and the custom date range on the report builder.
const builder = document.querySelector('.report-builder');

builder.querySelector('[data-field-order]').addEventListener('click', event => {
    const button = event.target.closest('[data-move]');
    if (!button) return;
    const item = button.closest('li');
    if (button.dataset.move === '-1' && item.previousElementSibling) item.previousElementSibling.before(item);
    if (button.dataset.move === '1' && item.nextElementSibling) item.nextElementSibling.after(item);
    button.focus();
});

const criteria = builder.querySelector('[data-criteria]');
const template = criteria.querySelector('[data-template]');
template.remove();
template.removeAttribute('data-template');

function renumber() {
    criteria.querySelectorAll('[data-criteria-row]').forEach((row, index) => {
        row.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace(/criteria\[\d+\]/, `criteria[${index}]`); });
    });
}

builder.querySelector('[data-add-criteria]').addEventListener('click', () => {
    const row = template.cloneNode(true);
    row.querySelectorAll('input').forEach(input => { input.value = ''; });
    criteria.append(row);
    renumber();
    row.querySelector('select').focus();
});

criteria.addEventListener('click', event => {
    if (event.target.closest('[data-remove]')) {
        event.target.closest('[data-criteria-row]').remove();
        renumber();
    }
});

const preset = builder.querySelector('[data-preset]');
if (preset) {
    const toggle = () => builder.querySelectorAll('[data-custom-date]').forEach(label => { label.hidden = preset.value !== 'custom'; });
    preset.addEventListener('change', toggle);
    toggle();
}
