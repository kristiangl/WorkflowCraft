// Adds, removes, reorders and numbers the blocks and columns of the invoice layout builder.
const form = document.querySelector('[data-layout-form]');
const blocks = form.querySelector('[data-blocks]');

function number() {
    blocks.querySelectorAll(':scope > [data-block]').forEach((block, b) => {
        block.querySelectorAll('[name]').forEach(input => {
            if (!input.dataset.name) input.dataset.name = input.name.replace(/layout\[blocks\]\[[^\]]+\]/, 'layout[blocks][__B__]').replace(/\[columns\]\[\d+\]/, '[columns][__C__]');
        });
        block.querySelectorAll('[name]').forEach(input => {
            if (!input.closest('[data-column]')) input.name = input.dataset.name.replace('__B__', b);
        });
        block.querySelectorAll('[data-column]').forEach((column, c) => {
            column.querySelectorAll('[name]').forEach(input => { input.name = input.dataset.name.replace('__B__', b).replace('__C__', c); });
        });
    });
}

form.addEventListener('click', event => {
    const target = event.target;
    const block = target.closest('[data-block]');
    if (target.closest('[data-move]') && block) {
        const step = target.closest('[data-move]').dataset.move;
        if (step === '-1' && block.previousElementSibling) block.previousElementSibling.before(block);
        if (step === '1' && block.nextElementSibling) block.nextElementSibling.after(block);
    } else if (target.closest('[data-remove-block]') && block) {
        block.remove();
    } else if (target.closest('[data-remove-column]')) {
        target.closest('[data-column]').remove();
    } else if (target.closest('[data-add-column]')) {
        const kind = target.closest('[data-add-column]').dataset.addColumn;
        const column = form.querySelector(`[data-column-template="${kind}"]`).content.firstElementChild.cloneNode(true);
        const holder = block.querySelector(kind === 'table' ? '.layout-table-columns' : '.layout-columns');
        holder.append(column);
    } else if (target.closest('[data-add-block]')) {
        const type = form.querySelector('[data-new-block]').value;
        const fresh = form.querySelector(`[data-block-template="${type}"]`).content.firstElementChild.cloneNode(true);
        blocks.append(fresh);
        fresh.scrollIntoView({ block: 'nearest' });
    } else {
        return;
    }
    number();
});

form.addEventListener('submit', number);
number();

// Show the saved layout when the page opens.
const preview = document.createElement('button');
preview.type = 'submit';
preview.hidden = true;
preview.setAttribute('formaction', form.querySelector('[formaction]').getAttribute('formaction'));
preview.setAttribute('formtarget', 'layout-preview');
form.append(preview);
if (form.querySelector('select[name="invoice"] option')) preview.click();

// Refresh the preview shortly after each change, so it follows the edits.
let pending;
const refresh = () => { clearTimeout(pending); pending = setTimeout(() => { number(); preview.click(); }, 700); };
form.addEventListener('change', refresh);
form.addEventListener('input', refresh);
form.addEventListener('click', event => { if (event.target.closest('[data-move], [data-remove-block], [data-remove-column], [data-add-column], [data-add-block]')) refresh(); });
