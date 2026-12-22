/* Completing a next action, which always asks for the following one. */
(() => {
    'use strict';

    const dialog = document.getElementById('complete-dialog');
    const form = dialog.querySelector('form');
    const modal = new bootstrap.Modal(dialog);
    let url = null;

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-complete]');
        if (!button) return;

        url = button.dataset.complete;
        form.reset();
        CRM.clearErrors(form);
        form.querySelector('[data-datetime]')._flatpickr.clear();
        dialog.querySelector('#complete-title').textContent = `Complete: ${button.dataset.action}`;
        modal.show();
    });

    dialog.addEventListener('shown.bs.modal', () => form.elements.outcome.focus());

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        CRM.busy(form, true);
        try {
            await CRM.request(url, 'POST', Object.fromEntries(new FormData(form)));
            window.location.reload();
            return;
        } catch (error) {
            if (error.status === 422) CRM.showErrors(form, error.data.errors);
            else CRM.toast(error.message, 'error');
        }
        CRM.busy(form, false);
    });
})();
