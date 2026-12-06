/* Point 68: Hell / Dunkel. The choice lives in this browser (localStorage); without one the system setting decides.
 * Loads in <head>, so <html data-theme> is set before the page paints (no flash); every dark CSS rule hangs on
 * :root[data-theme="dark"]. The menu switch ([data-theme-toggle], above Abmelden) flips it; it shows the mode a click
 * leads to (moon + "Dunkel" in light mode, sun + "Hell" in dark mode – CSS picks one of the two, layout.css).
 */
(() => {
    const KEY = 'dochamster.theme';
    const HEADER = { light: '#f0eee6', dark: '#1a1a18' };   // the logo block's colour, for the phone's status bar
    const media = matchMedia('(prefers-color-scheme: dark)');

    const stored = () => {
        try {
            const v = localStorage.getItem(KEY);
            return v === 'light' || v === 'dark' ? v : null;
        } catch {
            return null;
        }
    };
    const current = () => stored() ?? (media.matches ? 'dark' : 'light');

    const label = (button, theme) => {
        const text = theme === 'dark' ? button.dataset.toLight : button.dataset.toDark;
        if (!text) return;
        button.dataset.tooltip = text;
        button.setAttribute('aria-label', text);
    };

    const apply = () => {
        const theme = current();
        document.documentElement.dataset.theme = theme;
        const meta = document.querySelector('meta[name="theme-color"]');
        if (meta) meta.content = HEADER[theme];
        document.querySelectorAll('[data-theme-toggle]').forEach(b => label(b, theme));
        document.dispatchEvent(new CustomEvent('theme:change', { detail: theme }));
    };

    apply();
    media.addEventListener('change', () => { if (stored() === null) apply(); });
    // Another tab switched: follow it.
    window.addEventListener('storage', e => { if (e.key === KEY) apply(); });
    document.addEventListener('DOMContentLoaded', apply);

    document.addEventListener('click', e => {
        if (!e.target.closest('[data-theme-toggle]')) return;
        const next = current() === 'dark' ? 'light' : 'dark';
        try {
            // Back to "follow the system" when the choice equals the system setting.
            if (next === (media.matches ? 'dark' : 'light')) localStorage.removeItem(KEY);
            else localStorage.setItem(KEY, next);
        } catch {
            /* storage blocked: the switch still works for this page */
        }
        if (stored() === null && next !== (media.matches ? 'dark' : 'light')) {
            document.documentElement.dataset.theme = next;
            return;
        }
        apply();
    });
})();
