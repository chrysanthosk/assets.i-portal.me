# Theme: Classic and Liquid Glass

The portal has two independent appearance settings:

| Axis | Where | Values | Stored |
|---|---|---|---|
| **Mode** | sun/moon button in the top bar | light, dark | `localStorage.theme` (per device) |
| **Design** | Profile > Appearance | Classic, Liquid Glass | `users.design` (per user) + `localStorage.design` |

Liquid Glass follows `docs/liquid-glass-design-system.md` (v2): translucent surfaces on a
cyan/aqua glow canvas, IBM Plex Sans (self-hosted), 16 px cards, 12 px controls, the cyan→aqua
primary button with dark text, and AA-contrast status colours in both modes.

## How it works

- `resources/views/partials/theme-init.blade.php` runs in every `<head>` before first paint. It
  sets `data-bs-theme` from `localStorage`, and `data-design="glass"` from the user's saved
  design (server value wins; it is also copied to `localStorage` so the login page matches).
  Users who never chose follow the device's `localStorage`.
- `resources/css/glass.css` is imported by `app.css`. Every selector starts with
  `html[data-design="glass"]`, so **Classic is unchanged**: remove the attribute and the page is
  exactly the original.
- The skin mostly **remaps tokens** (`--surface`, `--ink`, `--line`, `--brand`, `--bs-*`) onto
  `--lg-*` tokens; the dark block only changes `--lg-*` values. Components then restyle
  themselves: cards, buttons, inputs, tables, badges, alerts, dropdowns, modals, tabs, pagination.
- `resources/js/app.js` → `applyDesign()` and the Profile picker: changing the radio applies the
  design immediately and saves it with `POST /profile/design` (JSON). Without JS the form posts.

## Logo

`<x-brand-mark :size="18" />` renders the mark inline (colour = `currentColor`); put it in a
`.brand-mark` tile (`.brand-mark-lg` for 40 px). Classic tile: indigo to cyan with a white
glyph; glass: the cyan to aqua gradient with the dark on-accent glyph. Favicon, app icons
and the ICO come from `scripts/brand/generate-icons.py` (needs `rsvg-convert`); the
manifest is served by the `manifest` route so it carries the portal name.

## Rules for new markup

1. Use Bootstrap components and the app tokens; avoid hard-coded colours in Blade.
2. Status: `text-bg-*` badges and `alert-*`. Glass turns them into translucent pills.
3. Blur only on the topbar, the sidebar and modal content. Not on cards: a `backdrop-filter`
   makes an element the containing block of its fixed descendants (modals inside cards).
4. Dropdowns sit inside the blurred topbar (a backdrop root), so they use a near-opaque
   surface instead of a nested blur.
5. `!important` only against Bootstrap utilities that are themselves `!important`.
6. Text at least 12 px, hover only under `@media (hover: hover)`, 44 px targets on touch.

## Accessibility and fallbacks

`prefers-reduced-motion`, `prefers-reduced-transparency` (opaque surfaces, no blur),
`forced-colors` and browsers without `backdrop-filter` are all handled in `glass.css`. Under
768 px blur drops to 12 px, inputs are 16 px (no iOS zoom), and modals become bottom sheets
under 576 px.

## Not done (yet)

- No axe run on every page yet; the token pairs come from the spec's contrast table.
- Not checked on a physical phone; safe-area insets are set on the topbar.
- The Rent check landing page (`rent/confirm`, opened from email) stays light Classic.
