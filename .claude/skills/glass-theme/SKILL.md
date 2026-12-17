---
name: glass-theme
description: Rules for styling UI in this portal so it works in both designs (Classic and the opt-in Liquid Glass skin) and both modes (light/dark). Use before adding or restyling any Blade view, CSS in resources/css, or colours/badges/buttons/modals.
---

# Styling for Classic + Liquid Glass

Read `docs/theme.md` for the full picture. The essentials:

- Two axes on `<html>`: `data-bs-theme="light|dark"` (mode) and `data-design="glass"` (design,
  absent = Classic). The pre-paint script is `resources/views/partials/theme-init.blade.php`;
  every standalone `<head>` must `@include` it.
- **Classic must not change.** Glass rules live only in `resources/css/glass.css`, every selector
  starts with `html[data-design="glass"]`.
- Prefer Bootstrap components and the app tokens (`--surface`, `--surface-2`, `--ink`, `--ink-2`,
  `--line`, `--brand`, `--brand-soft`): glass remaps them, so new markup is themed for free.
- Avoid hard-coded colours in Blade (`style="color:#…"`, `background:#…`). If one is unavoidable,
  add a scoped remap in `glass.css` with an `--lg-*` token.
- Status colour: use `text-bg-success|danger|warning|secondary` badges and `alert-*`; glass turns
  them into AA-contrast translucent pills. Never colour alone: add a word or icon.
- Text is at least 12px; hover styles only in `@media (hover: hover)`; touch targets 44px on
  `pointer: coarse`.
- Blur only on topbar, sidebar and modal content. Never add `backdrop-filter` to cards or rows:
  it makes the card the containing block of any fixed descendant (modals inside cards).
- `!important` only to beat a Bootstrap utility that is itself `!important`.

Check a change in a browser: use the `local-preview` skill, then compare glass light, glass dark and
classic for the page (computed styles for sidebar/topbar/card/modal, no horizontal scroll at 390px).
