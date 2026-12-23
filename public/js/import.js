/* The import pages: drag and drop upload, column matching and the progress bar. */
(() => {
    'use strict';

    const setProgress = (bar, percent) => {
        bar.setAttribute('aria-valuenow', percent);
        bar.firstElementChild.style.width = `${percent}%`;
    };

    /* Step 1: upload */
    const upload = document.querySelector('[data-upload]');
    if (upload) {
        const find = (name) => upload.querySelector(`[data-${name}]`);
        const input = upload.querySelector('input[type=file]');
        const zone = find('drop-zone');
        const maxMb = Number(upload.dataset.maxMb);
        let file = null;
        let sending = null;
        let depth = 0;

        const size = (bytes) => (bytes < 1048576 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1048576).toFixed(1)} MB`);

        const fail = (message) => {
            find('upload-error').textContent = message;
            find('upload-error').hidden = !message;
        };

        const choose = (chosen) => {
            fail('');
            file = null;
            if (chosen && !/\.(xlsx|xls|csv)$/i.test(chosen.name)) fail('Choose an Excel file (.xlsx or .xls) or a .csv file.');
            else if (chosen && chosen.size > maxMb * 1048576) fail(`The file is ${size(chosen.size)}. The limit is ${maxMb} MB.`);
            else file = chosen || null;

            zone.hidden = Boolean(file);
            find('file').hidden = !file;
            find('upload-button').disabled = !file;
            find('progress').hidden = true;
            find('file-state').textContent = '';
            if (file) {
                find('file-name').textContent = file.name;
                find('file-size').textContent = size(file.size);
            }
        };

        const reset = () => {
            sending?.abort();
            sending = null;
            input.value = '';
            choose(null);
        };

        input.addEventListener('change', () => choose(input.files[0]));
        find('remove').addEventListener('click', () => { reset(); input.focus(); });

        // A file dropped beside the zone must not replace the page.
        ['dragover', 'drop'].forEach((name) => window.addEventListener(name, (event) => event.preventDefault()));
        zone.addEventListener('dragenter', () => { depth += 1; zone.classList.add('is-over'); });
        zone.addEventListener('dragleave', () => { depth -= 1; if (depth <= 0) zone.classList.remove('is-over'); });
        zone.addEventListener('drop', (event) => {
            depth = 0;
            zone.classList.remove('is-over');
            if (event.dataTransfer.files.length > 1) fail('Drop one file at a time.');
            else if (event.dataTransfer.files.length) choose(event.dataTransfer.files[0]);
        });

        upload.addEventListener('submit', (event) => {
            event.preventDefault();
            if (!file || sending) return;
            fail('');

            const body = new FormData();
            body.append('file', file);
            const xhr = new XMLHttpRequest();
            sending = xhr;
            xhr.open('POST', upload.action);
            xhr.responseType = 'json';
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-CSRF-TOKEN', document.querySelector('meta[name="csrf-token"]').content);

            find('upload-button').disabled = true;
            find('progress').hidden = false;
            setProgress(find('progress'), 0);
            find('file-state').textContent = ', uploading';

            xhr.upload.addEventListener('progress', (progress) => {
                if (progress.lengthComputable) setProgress(find('progress'), Math.round((progress.loaded / progress.total) * 100));
            });
            xhr.upload.addEventListener('load', () => { find('file-state').textContent = ', checking the file'; });
            xhr.addEventListener('load', () => {
                if (xhr.status === 200 && xhr.response?.redirect) {
                    window.location.assign(xhr.response.redirect);
                    return;
                }
                const messages = {
                    401: 'Your session has ended. Reload the page and log in again.',
                    413: 'The file is larger than this server allows.',
                    419: 'Your session has ended. Reload the page and log in again.',
                    429: 'Too many uploads. Wait a minute and try again.',
                };
                finish(xhr.response?.errors?.file?.[0] || messages[xhr.status] || 'The upload did not work. Please try again.');
            });
            xhr.addEventListener('error', () => finish('No connection. Check your internet and try again.'));
            xhr.send(body);
        });

        const finish = (message) => {
            sending = null;
            find('progress').hidden = true;
            find('file-state').textContent = '';
            find('upload-button').disabled = false;
            fail(message);
        };
    }

    /* Step 2: match columns */
    const mapping = document.querySelector('[data-mapping]');
    if (mapping) {
        const selects = [...mapping.querySelectorAll('[data-field]')];
        const button = mapping.querySelector('button');
        const error = mapping.querySelector('[data-mapping-error]');

        const check = () => {
            const chosen = selects.map((select) => select.value).filter(Boolean);
            const repeated = selects.find((select) => select.value && chosen.filter((value) => value === select.value).length > 1);
            let message = '';
            if (repeated) message = `${repeated.selectedOptions[0].textContent} is matched to more than one column.`;
            else if (!chosen.includes('name')) message = 'Match a column to Name to continue.';
            else if (!chosen.includes('phone') && !chosen.includes('email')) message = 'Match a column to Phone or Email to continue.';
            error.textContent = message;
            button.disabled = message !== '';
        };

        selects.forEach((select) => select.addEventListener('change', check));
        if (!error.textContent.trim()) check();
    }

    /* Step 4: import in batches */
    const run = document.querySelector('[data-run]');
    if (run) {
        const status = run.querySelector('[data-run-status]');
        const bar = run.querySelector('[role=progressbar]');
        const retry = run.querySelector('[data-run-retry]');
        const wait = (ms) => new Promise((resolve) => { setTimeout(resolve, ms); });

        const start = async () => {
            retry.hidden = true;
            let failures = 0;

            while (true) {
                try {
                    const result = await CRM.request(run.dataset.run, 'POST');
                    failures = 0;
                    const percent = result.total ? Math.round((result.processed / result.total) * 100) : 100;
                    setProgress(bar, percent);
                    status.textContent = `${result.processed} of ${result.total} rows done. Created ${result.created}, updated ${result.updated}, skipped ${result.skipped}, failed ${result.failed}.`;
                    if (result.done) {
                        window.location.reload();
                        return;
                    }
                } catch (error) {
                    failures += 1;
                    // Sending a batch again is safe: finished rows are never saved twice.
                    if (failures > 3 || [401, 403, 404, 419].includes(error.status)) {
                        status.textContent = `The import has paused. ${error.message}`;
                        retry.hidden = false;
                        return;
                    }
                    await wait(1000 * failures);
                }
            }
        };

        retry.addEventListener('click', start);
        start();
    }
})();
