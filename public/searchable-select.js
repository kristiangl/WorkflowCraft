// Turns <select data-searchable> into a type-to-search field. The select stays in the form and keeps the value, so
// server code and other scripts work as before; scripts that set its value should dispatch "change" to update the text.
(() => {
    let count = 0;

    const enhance = select => {
        const id = `searchable-${++count}`;
        const placeholder = select.querySelector('option[value=""]');
        const wrap = document.createElement('div');
        wrap.className = 'combo';
        const input = document.createElement('input');
        input.type = 'text';
        input.id = id;
        input.autocomplete = 'off';
        input.spellcheck = false;
        input.placeholder = placeholder?.textContent.trim() || 'Type to search';
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-controls', `${id}-list`);
        const label = select.closest('label');
        const name = label ? [...label.childNodes].filter(node => node.nodeType === Node.TEXT_NODE).map(node => node.textContent).join(' ').trim() : '';
        if (name) input.setAttribute('aria-label', name);
        const list = document.createElement('ul');
        list.id = `${id}-list`;
        list.className = 'combo-list';
        list.setAttribute('role', 'listbox');
        list.hidden = true;
        if (name) list.setAttribute('aria-label', name);
        wrap.append(input, list);
        select.after(wrap);
        select.classList.add('combo-source');
        select.tabIndex = -1;
        select.setAttribute('aria-hidden', 'true');
        const required = select.required;
        select.required = false;
        select.addEventListener('focus', () => input.focus());

        let matches = [];
        let active = -1;

        const choices = () => [...select.options].filter(option => option.value !== '' && !option.hidden);
        const current = () => select.selectedOptions[0]?.value ? select.selectedOptions[0] : null;
        const sync = () => {
            input.value = current()?.textContent.trim() ?? '';
            input.setCustomValidity(required && !current() ? `Choose ${name ? `a ${name.toLowerCase()}` : 'an option'} from the list.` : '');
        };
        const close = () => {
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            active = -1;
        };
        const highlight = index => {
            active = index;
            [...list.children].forEach((item, i) => item.classList.toggle('active', i === index));
            const item = list.children[index];
            if (item) {
                input.setAttribute('aria-activedescendant', item.id);
                item.scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        };
        const render = query => {
            const terms = query.toLowerCase().split(/\s+/).filter(Boolean);
            matches = choices().filter(option => {
                const text = option.textContent.toLowerCase();
                return terms.every(term => text.includes(term));
            });
            list.replaceChildren(...matches.map((option, i) => {
                const item = document.createElement('li');
                item.id = `${id}-option-${i}`;
                item.className = 'combo-option';
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', String(option === current()));
                if (option.disabled) item.setAttribute('aria-disabled', 'true');
                item.textContent = option.textContent.trim();
                item.addEventListener('mousedown', event => {
                    event.preventDefault();
                    if (!option.disabled) choose(option);
                });
                return item;
            }));
            if (!matches.length) {
                const empty = document.createElement('li');
                empty.className = 'combo-empty';
                empty.textContent = 'No matches';
                list.append(empty);
            }
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            const first = matches.findIndex(option => !option.disabled);
            highlight(terms.length ? first : matches.indexOf(current()));
        };
        const choose = option => {
            const changed = select.value !== option.value;
            select.value = option.value;
            sync();
            close();
            if (changed) select.dispatchEvent(new Event('change', { bubbles: true }));
        };
        const settle = () => {
            // Leaving the field: keep an exact or single match, clear an emptied field, otherwise put back the last choice.
            const typed = input.value.trim().toLowerCase();
            const enabled = matches.filter(option => !option.disabled);
            const exact = enabled.find(option => option.textContent.trim().toLowerCase() === typed);
            if (!list.hidden && typed && (exact || enabled.length === 1)) {
                choose(exact ?? enabled[0]);
            } else if (!typed && current()) {
                select.value = '';
                sync();
                select.dispatchEvent(new Event('change', { bubbles: true }));
            } else {
                sync();
            }
            close();
        };
        const step = direction => {
            if (list.hidden) render('');
            if (!matches.length) return;
            let next = active;
            do {
                next = (next + direction + matches.length) % matches.length;
            } while (matches[next].disabled && next !== active);
            highlight(next);
        };

        input.addEventListener('focus', () => { input.select(); render(''); });
        input.addEventListener('click', () => { if (list.hidden) { input.select(); render(''); } });
        input.addEventListener('input', () => render(input.value));
        input.addEventListener('blur', settle);
        input.addEventListener('keydown', event => {
            if (event.key === 'ArrowDown') { event.preventDefault(); step(1); }
            else if (event.key === 'ArrowUp') { event.preventDefault(); step(-1); }
            else if (event.key === 'Enter' && !list.hidden) {
                event.preventDefault();
                const option = matches[active];
                if (option && !option.disabled) choose(option);
            } else if (event.key === 'Escape' && !list.hidden) {
                event.preventDefault();
                sync();
                close();
            }
        });
        select.addEventListener('change', sync);
        select.form?.addEventListener('reset', () => setTimeout(sync));
        new MutationObserver(() => { input.disabled = select.disabled; }).observe(select, { attributes: true, attributeFilter: ['disabled'] });
        input.disabled = select.disabled;
        sync();
    };

    document.querySelectorAll('select[data-searchable]').forEach(enhance);
})();
