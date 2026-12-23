/* Moving deals between stages, by dragging on the board or with the "Move to" menu. */
(() => {
    'use strict';

    const OPEN = (stage) => stage !== 'Won' && stage !== 'Lost';
    const dialog = document.getElementById('move-dialog');
    const form = dialog.querySelector('form');
    const modal = new bootstrap.Modal(dialog);

    /** Which group of questions a move needs, if any. */
    function groupFor(from, to) {
        if (from === to) return null;
        if (!OPEN(to)) return to;
        return OPEN(from) ? null : 'reopen';
    }

    /** Saves a move, asking for details first if the stage needs them. Resolves to null if cancelled. */
    async function move(card, to, place = {}) {
        const from = card.dataset.stage;
        const send = (extra = {}) => CRM.request(card.dataset.url + window.location.search, 'POST', { ...place, ...extra, stage: to });
        const group = groupFor(from, to);
        if (!group) return send();

        form.reset();
        CRM.clearErrors(form);
        form.querySelectorAll('[data-group]').forEach((set) => {
            set.hidden = set.dataset.group !== group;
            set.disabled = set.hidden;
        });
        form.querySelectorAll('[data-date], [data-datetime]').forEach((input) => input._flatpickr.setDate(input.defaultValue || null));
        if (group === 'Won') form.elements.value.value = Number(card.dataset.value) || '';
        dialog.querySelector('#move-title').textContent = group === 'reopen'
            ? `Reopen ${card.dataset.title}`
            : `Mark ${card.dataset.title} as ${to.toLowerCase()}`;

        return new Promise((resolve, reject) => {
            let answer = null;
            let problem = null;

            const submit = async (event) => {
                event.preventDefault();
                CRM.busy(form, true);
                try {
                    answer = await send(Object.fromEntries(new FormData(form)));
                    modal.hide();
                } catch (error) {
                    if (error.status === 422) CRM.showErrors(form, error.data.errors);
                    else { problem = error; modal.hide(); }
                }
                CRM.busy(form, false);
            };

            form.addEventListener('submit', submit);
            dialog.addEventListener('hidden.bs.modal', () => {
                form.removeEventListener('submit', submit);
                if (problem) reject(problem);
                else resolve(answer);
            }, { once: true });
            dialog.addEventListener('shown.bs.modal', () => {
                form.querySelector('fieldset:not([hidden]) :is(input:not([type=hidden]), textarea)').focus();
            }, { once: true });
            modal.show();
        });
    }

    const board = document.querySelector('[data-board]');

    /** Shows the saved card and the new totals of the columns. */
    function update(card, answer) {
        const holder = document.createElement('template');
        holder.innerHTML = answer.card.trim();
        const fresh = holder.content.firstElementChild;
        card.replaceWith(fresh);

        Object.entries(answer.totals).forEach(([stage, total]) => {
            const column = board.querySelector(`[data-column="${stage}"]`);
            column.querySelector('[data-count]').textContent = total.count;
            column.querySelector('[data-total]').textContent = total.value;
        });
        return fresh;
    }

    /** Moves a card that is already in its new place on screen. `putBack` returns it if saving fails. */
    async function saveOnBoard(card, to, place, putBack) {
        CRM.busy(card, true);
        try {
            const answer = await move(card, to, place);
            CRM.busy(card, false);
            if (answer) return update(card, answer);
            putBack();
        } catch (error) {
            CRM.busy(card, false);
            putBack();
            CRM.toast(`${card.dataset.title} was not moved. ${error.message}`, 'error');
        }
        return card;
    }

    const cardId = (element) => element?.dataset.deal ?? null;

    if (board) {
        let home = null; // Where the dragged card came from.

        board.querySelectorAll('[data-cards]').forEach((list) => {
            Sortable.create(list, {
                group: 'deals',
                draggable: '.deal-card',
                filter: '.is-fixed, .dropdown',
                preventOnFilter: false,
                animation: 140,
                // On a touch screen, press and hold to pick up a card, so that swiping still scrolls.
                delay: 220,
                delayOnTouchOnly: true,
                touchStartThreshold: 6,
                scroll: true,
                bubbleScroll: true,
                scrollSensitivity: 80,
                ghostClass: 'is-ghost',
                chosenClass: 'is-chosen',
                onStart: ({ item, from }) => {
                    home = { list: from, next: item.nextElementSibling };
                    board.classList.add('is-dragging');
                },
                onEnd: ({ item, to, from, oldDraggableIndex, newDraggableIndex }) => {
                    board.classList.remove('is-dragging');
                    if (to === from && oldDraggableIndex === newDraggableIndex) return;

                    const { list, next } = home;
                    saveOnBoard(
                        item,
                        to.closest('[data-column]').dataset.column,
                        { after_id: cardId(item.previousElementSibling), before_id: cardId(item.nextElementSibling) },
                        () => list.insertBefore(item, next?.parentElement === list ? next : null),
                    );
                },
            });
        });
    }

    document.addEventListener('click', async (event) => {
        const choice = event.target.closest('[data-move-to]');
        if (!choice) return;
        const card = choice.closest('[data-deal]');
        const to = choice.dataset.moveTo;

        if (!board) {
            try {
                if (await move(card, to)) window.location.reload();
            } catch (error) {
                CRM.toast(error.message, 'error');
            }
            return;
        }

        const list = card.parentElement;
        const next = card.nextElementSibling;
        const target = board.querySelector(`[data-column="${to}"] [data-cards]`);
        const place = { before_id: cardId(target.firstElementChild) };
        target.prepend(card);
        const result = await saveOnBoard(card, to, place, () => list.insertBefore(card, next?.parentElement === list ? next : null));
        if (result !== card) {
            result.scrollIntoView({ block: 'nearest', inline: 'center' });
            result.querySelector('.move-button')?.focus();
        }
    });
})();
