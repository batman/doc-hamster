(() => {
    // Menu badges: the numbers come again about once a minute while the page is visible.
    const setupBadges = () => {
        const side = document.querySelector('[data-badges]');
        if (!side) {
            return;
        }
        const show = counts => {
            document.querySelectorAll('[data-badge]').forEach(badge => {
                const count = counts[badge.dataset.badge] ?? 0;
                badge.textContent = count > 99 ? '99+' : String(count);
                badge.hidden = count === 0;
            });
            // A68: a folded menu group shows the sum of its entries' counts (data-badge-sum="key key").
            document.querySelectorAll('[data-badge-sum]').forEach(badge => {
                const count = badge.dataset.badgeSum.split(' ').reduce((sum, key) => sum + (counts[key] ?? 0), 0);
                badge.textContent = count > 99 ? '99+' : String(count);
                badge.hidden = count === 0;
            });
            side.querySelector('[data-badge-any]').hidden = Object.values(counts).every(count => !count);
        };
        let lastStamp = null;
        let mailBusy = false;
        const fetchMail = () => {
            if (mailBusy || !side.dataset.mailFetch) return;
            mailBusy = true;
            const body = new FormData();
            body.set('auto', '1');
            fetch(side.dataset.mailFetch, { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' } })
                .then(response => response.json().catch(() => ({})).then(data => {
                    if (response.ok && (data.documents ?? 0) > 0) {
                        window.DocHamster?.toast?.(data.message);
                        window.DocHamster?.emit('data:changed', document);
                        poll();
                    }
                }))
                .catch(() => { /* offline: the next poll tries again */ })
                .finally(() => { mailBusy = false; });
        };
        const poll = () => {
            if (document.hidden) {
                return;
            }
            fetch(side.dataset.badges, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then(response => {
                    // Point 39 (A100): the data stamp moved – something the windows show changed (core/window-refresh.js).
                    const stamp = response.headers.get('X-DocHamster-Stamp');
                    if (stamp && lastStamp !== null && stamp !== lastStamp) {
                        window.DocHamster?.emit('data:changed', document);
                    }
                    lastStamp = stamp ?? lastStamp;
                    // A143: no cron – the Mail-Eingang is due, so this page fetches it quietly (the server checks again).
                    if (response.headers.get('X-DocHamster-Mail-Due') === '1') fetchMail();
                    return response.ok ? response.json() : null;
                })
                .then(counts => counts && show(counts))
                .catch(() => { /* offline or logged out: keep what is shown */ });
        };
        setInterval(poll, 60000);
        setTimeout(poll, 10000); // point 39: the first stamp to compare with (not at once: the page itself loads first)
        // Point 149: a module that just changed what a badge counts asks for the numbers at once.
        if (window.DocHamster) {
            window.DocHamster.refreshBadges = poll;
        }
        document.addEventListener('visibilitychange', poll);
    };

    document.addEventListener('DOMContentLoaded', setupBadges);
})();
