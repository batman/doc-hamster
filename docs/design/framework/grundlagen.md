# UI framework – Grundlagen

Colours and surfaces, pills, badges, links, tooltips, icons. Part of the UI framework: read the core rules in [`../FRAMEWORK.md`](../FRAMEWORK.md) first. Live samples: `/design/styleguide-grundlagen.html`.

## Colours and surfaces

Tokens on `:root` in `css/core/base.css`, light and dark follow the system setting.

| Token | Use |
|-------|-----|
| `--primary` `#ff7622` | Main buttons, active marks, icons in heads. **Filled orange is only ever a button.** |
| `--primary-hover` | Main button on hover |
| `--primary-ink` | Orange text and links on the page background |
| `--secondary` | The dark block behind logo and menu button |
| `--bg`, `--surface` | Page and slightly darker surfaces (menu, strips, rows) |
| `--text`, `--muted`, `--border` | Text, quieter text, lines |
| `--danger`, `--ok`, `--error` | Delete buttons, success, errors |
| `--shadow` | One soft dark shadow for everything that floats: tooltips, menus, dialogs, toasts |
| `--button-shadow` | The shadow under buttons |

Sticky notes keep their own 20 colours (`.note-*`); they are not app colours.

## Logo (point 67)

**One mark everywhere, only the colours change.** The mark is the app tile: a dark rounded square (corner radius 99 of 512) with a white "H" (Nunito Black, 40 % size, centred). The top-right corner is folded over along a line at 42° (184 of 512 from the corner): the orange flap (`#ff7b00`, slight curl gradient) is the mirrored original corner, so it has the same rounding, lies above the H and casts a soft shadow (point 85). The wordmark is "docHamster" ("doc" in the ink colour, "Hamster" orange to brown) in Nunito ExtraBold – rounded (SIL OFL 1.1), turned into outlines, so no font is loaded. First design by ChatGPT (2026-12-06), reworked and drawn as vectors.

| File | Use |
|------|-----|
| `public/img/logo.svg` | Mark + wordmark on dark ground (the dark logo block); tile `#3d3d3a`, ink white |
| `public/img/logo-on-light.svg` | The same on light ground (the light logo block); tile `#30302e`, ink near-black, "Hamster" orange to brown |
| `public/img/logo-mark.svg` | The mark alone |
| `public/favicon.svg`, `favicon.ico`, `img/app-icon-*.png`, `img/apple-touch-icon.png` | The mark; the maskable and the iPhone icon put it on full-bleed `#262624` |

`<x-logo />` draws both logos; CSS shows the one for the current theme (point 69). PNG copies of the two logos (`img/logo.png`, `img/logo-on-light.png`) are for places that cannot show SVG (e-mail). Never redraw a variant by hand: change the mark once and derive every file from it. The styleguide page Grundlagen shows the logo and the icons large.

## Light and dark (point 68)

`<html data-theme="light|dark">` decides the look; `js/core/theme.js` (first script in `<head>`, so nothing flashes) sets it from the person's choice in this browser, else from the system setting. **Every dark rule hangs on `:root[data-theme="dark"]`** – never `@media (prefers-color-scheme: dark)`. The switch is the small Umschalter in the menu foot `nav-foot` (listen.md). The logo block follows the theme: light block with a line below it in light mode, dark block in dark mode (`--header-bg`, `--header-text`, `--header-line`, layout.css).

## Building blocks

- **Links** – never underlined, except inside running text (`p`, `.card-text`, hints) – and even there only in rare cases. Lists, heads, menus and tabs never show a link look.
- **Pill (task 110)** – `<span class="pill">`: the one small round label for states and counts, not clickable. Quiet framed by default ("Vorschau", OCR state, the count in a tab); `pill-ok` green ("installiert"), `pill-new` orange tint ("verfügbar"; also the count of the active tab). Replaces `.tag-outline` and `.tab-count`. `pill-warning` orange (e.g. "unsicher"); in the log (point 115, batch 16) `pill-hint` yellow marks a "Hinweis" (harmless, no badge) and `pill-error` red a "Kritisch" entry (something failed for the person; only these count for the log badge).
- **Count badge** – `<span class="badge">3</span>`: a round number. Orange; on an `icon-button` it sits on the top right corner (filter count). `badge badge-alert` red, for new things in the main menu (A8–A11). Replaces `.nav-badge`.
- **Tooltip** – `data-tooltip="…"`, to the right with `.tooltip-right`. Tooltips lie **above everything** (one layer on the page, drawn by app.js), so cards, columns and windows never cover or cut them; below the element, above it when there is no room. Mouse and keyboard only. A CSS rule that sets the element's `::after` to `display: none` still switches its tooltip off.
- **Icons** – Tabler 3.49.0 outline, `<x-icon name="…" />`, files in `resources/icons/tabler/`.
