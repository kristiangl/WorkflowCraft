// Lets people hide and show table columns. Choices are remembered in this browser only.
document.querySelectorAll('[data-columns]').forEach(panel => {
    const key = `workflowcraft.columns.${panel.dataset.columns}`;
    const boxes = [...panel.querySelectorAll('.column-picker input[type=checkbox]')];
    let hidden = [];
    try {
        hidden = JSON.parse(localStorage.getItem(key) ?? '[]');
    } catch {
        hidden = [];
    }

    function apply() {
        for (const box of boxes) {
            box.checked = !hidden.includes(box.value);
            panel.querySelectorAll(`[data-column="${box.value}"]`).forEach(cell => { cell.hidden = hidden.includes(box.value); });
        }
    }

    for (const box of boxes) {
        box.addEventListener('change', () => {
            hidden = boxes.filter(candidate => !candidate.checked).map(candidate => candidate.value);
            try {
                localStorage.setItem(key, JSON.stringify(hidden));
            } catch {
                // Private browsing: the choice lasts for this page only.
            }
            apply();
        });
    }
    apply();
});
