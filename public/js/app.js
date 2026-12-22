/* Shared behaviour for every page. Pages with more to do load their own file as well. */
window.CRM = (() => {
    'use strict';

    const csrf = () => document.querySelector('meta[name="csrf-token"]').content;

    /** Sends a request and returns the JSON answer. Throws an error with `status` and `data`. */
    async function request(url, method = 'GET', body = null) {
        const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' };
        if (body && !(body instanceof FormData)) {
            headers['Content-Type'] = 'application/json';
            body = JSON.stringify(body);
        }

        let response;
        try {
            response = await fetch(url, { method, headers, body, credentials: 'same-origin' });
        } catch {
            throw Object.assign(new Error('No connection. Check your internet and try again.'), { status: 0, data: {} });
        }

        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw Object.assign(new Error(messageFor(response.status, data)), { status: response.status, data });
        }
        return data;
    }

    function messageFor(status, data) {
        if (status === 401 || status === 419) return 'Your session has ended. Reload the page and log in again.';
        if (status === 429) return 'Too many requests. Wait a moment and try again.';
        if (status >= 500) return 'Something went wrong on the server. Please try again.';
        return data.message || 'That did not work. Please try again.';
    }

    function toast(message, type = 'success') {
        const element = document.createElement('div');
        element.className = `toast align-items-center border-0 text-bg-${type === 'error' ? 'danger' : 'dark'}`;
        element.setAttribute('role', type === 'error' ? 'alert' : 'status');
        element.innerHTML = '<div class="d-flex"><div class="toast-body"></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div>';
        element.querySelector('.toast-body').textContent = message;
        document.getElementById('toasts').append(element);
        element.addEventListener('hidden.bs.toast', () => element.remove());
        new bootstrap.Toast(element, { delay: type === 'error' ? 8000 : 4000 }).show();
    }

    /** Asks a question in a dialog. Resolves to true or false. */
    function confirm(message, action = 'Continue') {
        const element = document.getElementById('confirm-dialog');
        const button = element.querySelector('[data-confirm-yes]');
        element.querySelector('[data-confirm-message]').textContent = message;
        button.textContent = action;
        const modal = bootstrap.Modal.getOrCreateInstance(element);

        return new Promise((resolve) => {
            let answer = false;
            const yes = () => { answer = true; modal.hide(); };
            button.addEventListener('click', yes);
            element.addEventListener('hidden.bs.modal', () => {
                button.removeEventListener('click', yes);
                resolve(answer);
            }, { once: true });
            modal.show();
        });
    }

    function clearErrors(form) {
        form.querySelectorAll('.is-invalid').forEach((field) => field.classList.remove('is-invalid'));
        form.querySelectorAll('[data-error-for]').forEach((slot) => { slot.textContent = ''; });
    }

    /** Shows server validation messages beside their fields. */
    function showErrors(form, errors) {
        clearErrors(form);
        const unplaced = [];
        Object.entries(errors).forEach(([name, messages]) => {
            const slot = form.querySelector(`[data-error-for="${name}"]`);
            const field = form.querySelector(`[name="${name}"]`);
            if (!slot) { unplaced.push(messages[0]); return; }
            slot.textContent = messages[0];
            field?.classList.add('is-invalid');
            // The date picker shows a second field in place of the original one.
            field?._flatpickr?.altInput?.classList.add('is-invalid');
        });
        if (unplaced.length) toast(unplaced.join(' '), 'error');
        form.querySelector('.is-invalid:not([type=hidden])')?.focus();
    }

    function busy(element, on) {
        element.classList.toggle('is-loading', on);
        element.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    function datePickers(root = document) {
        root.querySelectorAll('[data-date], [data-datetime]').forEach((input) => {
            if (input._flatpickr) return;
            const withTime = input.hasAttribute('data-datetime');
            const label = input.id && root.querySelector(`label[for="${input.id}"]`);
            const picker = flatpickr(input, {
                altInput: true,
                altInputClass: input.className,
                altFormat: withTime ? 'd/m/Y, h:i K' : 'd/m/Y',
                dateFormat: withTime ? 'Y-m-d H:i' : 'Y-m-d',
                enableTime: withTime,
                defaultHour: 10,
                maxDate: input.dataset.max || null,
                static: Boolean(input.closest('.modal')),
            });
            const shown = picker.altInput || picker.mobileInput;
            if (label && shown) {
                shown.id = `${input.id}-shown`;
                label.htmlFor = shown.id;
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        datePickers();

        // Forms marked data-confirm ask before they are sent.
        document.addEventListener('submit', async (event) => {
            const form = event.target;
            if (!form.dataset.confirm || form.dataset.confirmed) return;
            event.preventDefault();
            if (await confirm(form.dataset.confirm, form.dataset.confirmAction)) {
                form.dataset.confirmed = '1';
                form.requestSubmit();
            }
        });

        // Ordinary forms cannot be sent twice by a double click.
        document.addEventListener('submit', (event) => {
            if (!event.defaultPrevented) setTimeout(() => busy(event.target, true));
        });
        window.addEventListener('pageshow', () => {
            document.querySelectorAll('form.is-loading').forEach((form) => busy(form, false));
        });

        document.querySelectorAll('[data-auto-submit]').forEach((field) => {
            field.addEventListener('change', () => field.form.requestSubmit());
        });
    });

    return { request, toast, confirm, showErrors, clearErrors, busy, datePickers };
})();
