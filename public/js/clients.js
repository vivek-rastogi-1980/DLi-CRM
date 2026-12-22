/* Selecting several clients on the list, for the admin. */
(() => {
    'use strict';

    const form = document.querySelector('[data-bulk]');
    if (!form) return;

    const all = document.querySelector('[data-check-all]');
    const boxes = [...document.querySelectorAll('[data-check]')];

    function refresh() {
        const count = boxes.filter((box) => box.checked).length;
        form.hidden = count === 0;
        form.classList.toggle('d-flex', count > 0);
        form.querySelector('[data-bulk-count]').textContent = count;
        all.checked = count === boxes.length;
        all.indeterminate = count > 0 && count < boxes.length;
    }

    all.addEventListener('change', () => {
        boxes.forEach((box) => { box.checked = all.checked; });
        refresh();
    });
    boxes.forEach((box) => box.addEventListener('change', refresh));
    refresh();
})();
