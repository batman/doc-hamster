/* Point 65: "Per E-Mail senden" – [data-pick-mail] in the selection bar opens the dialog [data-mail-send] (layout) with the
 * picked documents; "Senden" posts them with the ticked contacts and toasts the answer. Delegated: the script runs in
 * the head, before the body exists. */
(() => {
    const DocHamster = window.DocHamster;
    let ids = [];

    const dialog = () => document.querySelector('[data-mail-send]');

    document.addEventListener('click', event => {
        const button = event.target.closest?.('[data-pick-mail]');
        const box = button && dialog();
        const docs = DocHamster?.docs;
        if (!box || !docs?.docsIn) {
            return;
        }
        ids = docs.docsIn(docs.scopeOf(button)).filter(row => row.classList.contains('is-selected')).map(row => row.dataset.doc);
        if (ids.length === 0) {
            return;
        }
        const form = box.querySelector('[data-mail-send-form]');
        form?.reset();
        const how = box.querySelector('[data-mail-send-how]');
        if (how) {
            // The same choice text as the server's trans_choice: "{1} … |[2,*] … :count …".
            const [one, many] = box.dataset.how.split('|').map(part => part.replace(/^\s*(\{1\}|\[2,\*\])\s*/, ''));
            how.textContent = (ids.length === 1 ? one : many ?? one).replace(':count', String(ids.length));
        }
        box.hidden = false;
        box.querySelector('input[type="checkbox"], a, button')?.focus();
    });

    document.addEventListener('submit', event => {
        const form = event.target.closest?.('[data-mail-send-form]');
        if (!form) {
            return;
        }
        event.preventDefault();
        const box = form.closest('[data-mail-send]');
        const body = new FormData(form);
        if (body.getAll('to[]').length === 0) {
            DocHamster.toast?.(box.dataset.pickOne, { error: true });
            return;
        }
        ids.forEach(id => body.append('ids[]', id));
        const button = form.querySelector('button[type="submit"]');
        button?.setAttribute('disabled', '');
        button?.classList.add('is-busy');
        fetch(form.action, { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(response => response.json().catch(() => ({})).then(data => {
                const text = data.message ?? Object.values(data.errors ?? {}).flat()[0] ?? box.dataset.failed;
                DocHamster.toast?.(text, { error: !response.ok });
                if (response.ok) {
                    box.hidden = true;
                    DocHamster.emit?.('data:changed', document);
                }
            }))
            .catch(() => DocHamster.toast?.(box.dataset.failed, { error: true }))
            .finally(() => {
                button?.removeAttribute('disabled');
                button?.classList.remove('is-busy');
            });
    });
})();
