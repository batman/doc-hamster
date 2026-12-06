/* Points 68/70: Hell / Dunkel. The choice lives in this browser (localStorage); without one the system setting decides.
 * Loads in <head>, so <html data-theme> is set before the page paints (no flash); every dark CSS rule hangs on
 * :root[data-theme="dark"]. The small Umschalter at the foot of the menu ([data-theme-set="light|dark"]) picks it;
 * picking what the system says anyway goes back to following the system.
 */
(() => {
    const KEY = 'dochamster.theme';
    const HEADER = { light: '#f0eee6', dark: '#1a1a18' };   // the logo block's colour, for the phone's status bar
    const media = matchMedia('(prefers-color-scheme: dark)');
    let fallback = null;                                     // the choice when the browser blocks storage

    const system = () => (media.matches ? 'dark' : 'light');
    const stored = () => {
        try {
            const v = localStorage.getItem(KEY);
            return v === 'light' || v === 'dark' ? v : null;
        } catch {
            return fallback;
        }
    };
    const current = () => stored() ?? system();

    const apply = () => {
        const theme = current();
        document.documentElement.dataset.theme = theme;
        const meta = document.querySelector('meta[name="theme-color"]');
        if (meta) meta.content = HEADER[theme];
        document.querySelectorAll('[data-theme-set]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.themeSet === theme)));
        document.dispatchEvent(new CustomEvent('theme:change', { detail: theme }));
    };

    apply();
    media.addEventListener('change', () => { if (stored() === null) apply(); });
    // Another tab switched: follow it.
    window.addEventListener('storage', e => { if (e.key === KEY) apply(); });
    document.addEventListener('DOMContentLoaded', apply);

    document.addEventListener('click', e => {
        const button = e.target.closest('[data-theme-set]');
        if (!button) return;
        const pick = button.dataset.themeSet === 'dark' ? 'dark' : 'light';
        try {
            if (pick === system()) localStorage.removeItem(KEY);
            else localStorage.setItem(KEY, pick);
        } catch {
            fallback = pick;
        }
        apply();
    });
})();
