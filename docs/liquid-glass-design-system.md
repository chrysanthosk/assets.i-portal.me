# LIQUID-GLASS-DESIGN-SYSTEM.md

> **Apple Liquid Glass: dual-mode, opt-in skin specification (v2)**
> Applicable to any enterprise portal, admin panel, SOC dashboard or cloud console.
> Written to be dropped into an **existing** app as a selectable theme (for example Settings > Theme > "Classic" or "Liquid Glass") without restructuring layouts, routes, data or permissions.
> Stack assumed: Tailwind CSS v4 (CSS-first config), React / Vue / Svelte / vanilla. Works with any CSS.

**Supersedes**
- `generic_apple_liquid_glass_design_system_spec_dual_mode.md` (v1, dual mode, light/dark tokens)
- `generic_apple_liquid_glass_design_system_specification.md` (v0, dark only: badges, sync dot, layout template carried over)
- `DESIGN.md` "Liquid Specular Brutalism" (radii, ghost primary button, heading font carried over)

---

## 0. Decision log (read first)

| Topic | Decision | Reason |
|---|---|---|
| Base spec | v1 dual-mode tokens | Only version with real light-mode tokens |
| Selector | Design axis `data-design="glass"` + mode axis `.dark` class (also accepts `[data-theme]`) | Independent axes; existing apps already use `.dark`; removing the attribute restores the old look exactly |
| Default mode | Saved preference, then `prefers-color-scheme`, then light | v1 made dark the `:root` default |
| `light:` Tailwind variant | **Does not exist. Never use it.** | Was used in v1 toggle snippet |
| Radii | **Cronzy's:** cards 16px (`1rem`), controls 12px (`0.75rem`), sheets/modals 16px, pills full | Decided 2026-11-11 so apps using this spec match Cronzy Watch. The 8/4/12 set from DESIGN.md is a valid alternative: change the three `--lg-radius-*` tokens |
| Body font | **IBM Plex Sans, self-hosted** (400/600/700, system stack as fallback). Mono only for code, IPs, hashes, IDs | Matches Cronzy; DESIGN.md's monospace body hurts readability in dense tables |
| Heading font | System stack by default. A self-hosted face is optional (Cronzy ships **IBM Plex Sans**; Space Grotesk also fine). **Self-hosted only** | No third-party font CDNs (CSP `font-src 'self'`, privacy, offline) |
| Pre-paint script | Prefer an **external** `/theme-init.js` over an inline script | Cronzy's CSP is `script-src 'self'` with no nonce plumbing; an external file needs no `unsafe-inline` |
| Mode options | Light / Dark / **System** (three-way) | Cronzy's proven control; System follows `prefers-color-scheme` |
| Legacy pages | Remap old `bg-white` / `dark:bg-*` / `border-*` utilities to glass tokens centrally under the scope | Cronzy did this so older pages follow the design with no edits (Appendix B) |
| Primary button | Cyan-to-aqua gradient (`#00b4d8` to `#00e5bf`) with dark text `#05131f` in **both** modes, plus a ghost variant | Cronzy's primary; dark text passes 7.6:1 to 11.6:1 |
| Card hover | Border and shadow change only. **No transform lift** on cards | Lift breaks cards containing forms, tables, dropdowns |
| Icons | SVG icon components. **No emoji** in UI | Emoji render inconsistently and are not accessible |
| Light/dark overrides | Token-driven. **No `!important` override sheets** | The Stitch demo used `html.light-mode` + `!important`; not portable |
| Layout extras | Command bar, bottom dock, 3-column HUD are **optional extensions** | Core spec is a skin; it must not force a layout rebuild |

---

## 1. Design philosophy

Liquid Glass translates VisionOS / macOS translucency into enterprise web UI. Unlike flat dark mode or naive glassmorphism it relies on:

1. **Calibrated translucency**: backdrop blur plus alpha-tinted surfaces, never blur alone.
2. **Specular rim lighting**: 1px edge plus a top inset highlight that simulates a lit bevel.
3. **Atmospheric canvas**: soft radial light pools instead of a flat fill.
4. **Luminescent but accessible accents**: status colours that stay AA-legible as text on glass.
5. **Dual mode**: Dark Specular (deep navy, mint/cyan accents) and Crystalline Light (frosted ice, slate text).

Hard rules:
- Readability beats effect. If a token fails contrast, the token is wrong, not the rule.
- Blur is a budget (section 10), not a decoration.
- The skin changes **appearance only**. It never changes information architecture, behaviour, data, routes or permissions.

---

## 2. Theming mechanism

### 2.1 Two independent axes

| Axis | Attribute | Values | Owner |
|---|---|---|---|
| Design | `data-design` on `<html>` | `glass` (absent = app's existing look) | Settings > Theme |
| Mode | `.dark` class on `<html>` (also accepts `data-theme="dark"`) | dark / light | Existing mode toggle |

Every selector in this spec is scoped under `[data-design="glass"]`. Removing the attribute must restore the original look exactly (verified in section 13).

### 2.2 Mode resolution order
1. Saved user preference (server profile, if available)
2. `localStorage`
3. `prefers-color-scheme`
4. Light

### 2.3 Pre-paint script (no flash)
Place in `<head>` before the stylesheet. `localStorage` throws when storage is blocked, so always wrap it.

```html
<script>
  (function () {
    var root = document.documentElement;
    var design = '', mode = null;
    try { design = localStorage.getItem('design') || ''; mode = localStorage.getItem('theme'); } catch (e) {}
    // If the server knows the user's saved choice, inject it here and prefer it over localStorage.
    var system = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    var theme = mode === 'dark' || mode === 'light' ? mode : system;
    root.classList.toggle('dark', theme === 'dark');
    if (design === 'glass') root.setAttribute('data-design', 'glass');
  })();
</script>
```

With a Content-Security-Policy, either add the nonce to this inline script, or (simpler, and what Cronzy does) serve the same code as an external file `<script src="/theme-init.js"></script>` so `script-src 'self'` needs no `unsafe-inline`. Also set `document.documentElement.style.colorScheme` to `dark` or `light` so native controls and scrollbars match. Without JavaScript the page falls back to the light mode of the existing design.

### 2.4 Tailwind v4 notes
- Class-based dark mode: `@custom-variant dark (&:is(.dark *));`
- Tailwind v4 palette values are CSS variables (`--color-gray-800`, ...). Do **not** override palette variables globally to retheme; target semantic classes/components under `[data-design="glass"]` instead.
- There is no `light:` variant. Light styles are the base; `dark:` adds the dark mode.
- If the skin must beat existing utilities, raise specificity by selector (`[data-design="glass"] .card`) or use `@layer components`. Do not use `!important`.

### 2.5 Toggle control (design picker)
Use a radio group (or buttons with `aria-pressed`), icon components, and visible labels:

```html
<fieldset class="lg-seg" role="radiogroup" aria-label="Design">
  <label><input type="radio" name="design" value="classic"> Classic</label>
  <label><input type="radio" name="design" value="glass"> Liquid Glass</label>
</fieldset>
```

```javascript
function setDesign(value) {
  var root = document.documentElement;
  if (value === 'glass') root.setAttribute('data-design', 'glass');
  else root.removeAttribute('data-design');
  try { localStorage.setItem('design', value === 'glass' ? 'glass' : ''); } catch (e) {}
  // Persist to the user profile when signed in.
}
```

---

## 3. Design tokens

All tokens live under `[data-design="glass"]`. Light is the base; dark overrides under `.dark`.
Colour tokens are **colour-only** so they work in `border-color`, `background`, `box-shadow`. Shorthands are composed in components.

### 3.1 Light mode (Crystalline Light Glass), base

```css
[data-design="glass"] {
  /* Canvas */
  --lg-canvas-base: #f1f5f9;
  --lg-canvas-deep: #e2e8f0;
  --lg-canvas-glow: #e0e7ff;
  --lg-canvas-bg: radial-gradient(900px 480px at 15% -10%, rgba(0,229,191,.14), transparent 60%),
                  radial-gradient(800px 420px at 95% 5%, rgba(14,165,233,.12), transparent 60%),
                  radial-gradient(ellipse at top, #ffffff 0%, #eef4f8 45%, #e2ebf2 100%);   /* aqua/cyan glow as in Cronzy */

  /* Glass surfaces */
  --lg-surface-primary: rgba(255, 255, 255, 0.72);
  --lg-surface-elevated: rgba(255, 255, 255, 0.88);
  --lg-surface-subtle: rgba(255, 255, 255, 0.50);
  --lg-surface-sidebar: rgba(248, 250, 252, 0.82);
  --lg-surface-nav: rgba(255, 255, 255, 0.90);
  --lg-surface-inset: rgba(15, 23, 42, 0.05);
  --lg-surface-modal: rgba(255, 255, 255, 0.94);
  --lg-surface-opaque: #ffffff;               /* fallback without backdrop-filter */
  --lg-scrim: rgba(15, 23, 42, 0.40);

  /* Edges. Light cards need a visible edge, not white-on-white. */
  --lg-edge: rgba(15, 23, 42, 0.10);
  --lg-edge-strong: rgba(15, 23, 42, 0.18);
  --lg-edge-hover: rgba(3, 105, 161, 0.45);
  --lg-rim: inset 0 1px 0 0 rgba(255, 255, 255, 0.95);   /* box-shadow value */

  /* Shadows & glows */
  --lg-shadow-card: 0 10px 30px 0 rgba(15, 23, 42, 0.07), 0 1px 3px 0 rgba(15, 23, 42, 0.05);
  --lg-shadow-elevated: 0 20px 40px 0 rgba(15, 23, 42, 0.12), 0 1px 3px 0 rgba(15, 23, 42, 0.06);
  --lg-glow-accent: 0 0 24px rgba(3, 105, 161, 0.15);

  /* Accents (all >= 4.5:1 as text on glass; see section 4) */
  --lg-accent: #0369a1;
  --lg-accent-alt: #0f766e;
  --lg-gradient-primary: linear-gradient(135deg, #00b4d8 0%, #00e5bf 100%);   /* same in both modes (Cronzy) */
  --lg-gradient-danger: linear-gradient(135deg, #be123c 0%, #e11d48 100%);
  --lg-on-accent: #05131f;   /* dark text on the gradient in both modes */

  /* Status */
  --lg-critical: #be123c;  --lg-critical-bg: rgba(190, 18, 60, 0.09);  --lg-critical-edge: rgba(190, 18, 60, 0.35);
  --lg-warning:  #b45309;  --lg-warning-bg:  rgba(180, 83, 9, 0.09);   --lg-warning-edge:  rgba(180, 83, 9, 0.35);
  --lg-info:     #0369a1;  --lg-info-bg:     rgba(3, 105, 161, 0.08);  --lg-info-edge:     rgba(3, 105, 161, 0.30);
  --lg-success:  #047857;  --lg-success-bg:  rgba(4, 120, 87, 0.09);   --lg-success-edge:  rgba(4, 120, 87, 0.30);

  /* Text */
  --lg-text-primary: #0f172a;
  --lg-text-secondary: #475569;
  --lg-text-tertiary: #566479;
  --lg-text-disabled: #94a3b8;               /* not for essential text */

  /* Controls */
  --lg-input-bg: rgba(255, 255, 255, 0.85);
  --lg-input-border: rgba(71, 85, 105, 0.70);   /* >= 3:1 against the surface */
  --lg-input-placeholder: #64748b;
  --lg-focus-ring: #0369a1;
  --lg-selection: rgba(3, 105, 161, 0.22);
  --lg-row-hover: rgba(15, 23, 42, 0.04);
  --lg-row-stripe: rgba(15, 23, 42, 0.025);
  --lg-btn-glass-bg: rgba(255, 255, 255, 0.80);
  --lg-btn-glass-bg-hover: rgba(255, 255, 255, 1);

  /* Chart series (8, distinct in both modes; use with shape/label redundancy) */
  --lg-chart-1: #0369a1; --lg-chart-2: #0f766e; --lg-chart-3: #7c3aed; --lg-chart-4: #b45309;
  --lg-chart-5: #be123c; --lg-chart-6: #4d7c0f; --lg-chart-7: #475569; --lg-chart-8: #c2410c;
  --lg-chart-grid: rgba(15, 23, 42, 0.10);
  --lg-chart-axis: #475569;
}
```

### 3.2 Dark mode (Dark Specular), override

```css
[data-design="glass"]:is(.dark, [data-theme="dark"]) {
  --lg-canvas-base: #0a101d;
  --lg-canvas-deep: #080c14;
  --lg-canvas-glow: #112338;
  --lg-canvas-bg: radial-gradient(900px 480px at 15% -10%, rgba(0,229,191,.10), transparent 60%),
                  radial-gradient(800px 420px at 95% 5%, rgba(14,165,233,.10), transparent 60%),
                  radial-gradient(ellipse at top, #112338 0%, #0a101d 60%, #080c14 100%);

  --lg-surface-primary: rgba(18, 30, 49, 0.65);
  --lg-surface-elevated: rgba(24, 40, 64, 0.78);
  --lg-surface-subtle: rgba(15, 25, 42, 0.45);
  --lg-surface-sidebar: rgba(13, 23, 38, 0.75);
  --lg-surface-nav: rgba(15, 25, 42, 0.85);
  --lg-surface-inset: rgba(0, 0, 0, 0.35);
  --lg-surface-modal: rgba(10, 16, 29, 0.90);
  --lg-surface-opaque: #0f192a;
  --lg-scrim: rgba(2, 6, 15, 0.65);

  --lg-edge: rgba(255, 255, 255, 0.10);
  --lg-edge-strong: rgba(255, 255, 255, 0.18);
  --lg-edge-hover: rgba(56, 189, 248, 0.40);
  --lg-rim: inset 0 1px 0 0 rgba(255, 255, 255, 0.12);

  --lg-shadow-card: 0 8px 32px 0 rgba(0, 0, 0, 0.37);
  --lg-shadow-elevated: 0 16px 48px 0 rgba(0, 0, 0, 0.50);
  --lg-glow-accent: 0 0 24px rgba(0, 180, 216, 0.18);

  --lg-accent: #38bdf8;
  --lg-accent-alt: #00e5bf;
  --lg-gradient-danger: linear-gradient(135deg, #f43f5e 0%, #fb7185 100%);

  --lg-critical: #fb7185;  --lg-critical-bg: rgba(244, 63, 94, 0.14);  --lg-critical-edge: rgba(244, 63, 94, 0.40);
  --lg-warning:  #fbbf24;  --lg-warning-bg:  rgba(251, 191, 36, 0.14); --lg-warning-edge:  rgba(251, 191, 36, 0.35);
  --lg-info:     #38bdf8;  --lg-info-bg:     rgba(56, 189, 248, 0.12); --lg-info-edge:     rgba(56, 189, 248, 0.30);
  --lg-success:  #34d399;  --lg-success-bg:  rgba(16, 185, 129, 0.14); --lg-success-edge:  rgba(16, 185, 129, 0.30);

  --lg-text-primary: #f8fafc;
  --lg-text-secondary: #a3b1c6;
  --lg-text-tertiary: #8794a8;
  --lg-text-disabled: #64748b;

  --lg-input-bg: rgba(10, 16, 29, 0.75);
  --lg-input-border: rgba(148, 163, 184, 0.65);
  --lg-input-placeholder: #8794a8;
  --lg-focus-ring: #38bdf8;
  --lg-selection: rgba(56, 189, 248, 0.30);
  --lg-row-hover: rgba(255, 255, 255, 0.05);
  --lg-row-stripe: rgba(255, 255, 255, 0.025);
  --lg-btn-glass-bg: rgba(255, 255, 255, 0.06);
  --lg-btn-glass-bg-hover: rgba(255, 255, 255, 0.12);

  --lg-chart-1: #38bdf8; --lg-chart-2: #00e5bf; --lg-chart-3: #a78bfa; --lg-chart-4: #fbbf24;
  --lg-chart-5: #fb7185; --lg-chart-6: #a3e635; --lg-chart-7: #94a3b8; --lg-chart-8: #fb923c;
  --lg-chart-grid: rgba(255, 255, 255, 0.10);
  --lg-chart-axis: #a3b1c6;
}
```

### 3.3 Shared scales (both modes)

```css
[data-design="glass"] {
  /* Fonts. System by default. Self-host any web font. */
  --lg-font-sans: "IBM Plex Sans", ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;   /* self-hosted */
  --lg-font-display: var(--lg-font-sans);          /* optional: "Space Grotesk", var(--lg-font-sans) */
  --lg-font-mono: ui-monospace, "SF Mono", "JetBrains Mono", Menlo, Consolas, monospace;

  /* Radius */
  --lg-radius-control: 0.75rem;   /* buttons, inputs, chips (Cronzy rounded-xl) */
  --lg-radius-card: 1rem;         /* cards (Cronzy rounded-2xl) */
  --lg-radius-sheet: 1rem;        /* modals, bottom sheets, popovers */
  --lg-radius-pill: 9999px;

  /* Type scale (px / line-height) */
  --lg-text-xs: 0.75rem;   /* 12 / 16 */
  --lg-text-sm: 0.8125rem; /* 13 / 20 */
  --lg-text-base: 0.9375rem; /* 15 / 24 */
  --lg-text-lg: 1.125rem;  /* 18 / 24 */
  --lg-text-xl: 1.375rem;  /* 22 / 28 */
  --lg-text-2xl: 2rem;     /* 32 / 40 */
  /* Minimum text size anywhere: 12px. 10-11px labels are not allowed. */

  /* Spacing (4px base) */
  --lg-space-1: 0.25rem; --lg-space-2: 0.5rem; --lg-space-3: 0.75rem;
  --lg-space-4: 1rem;    --lg-space-6: 1.5rem; --lg-space-10: 2.5rem;

  /* Z-index layers */
  --lg-z-sticky: 30; --lg-z-nav: 40; --lg-z-scrim: 50; --lg-z-modal: 60; --lg-z-toast: 70;

  /* Motion */
  --lg-ease: cubic-bezier(0.16, 1, 0.3, 1);
  --lg-dur-fast: 120ms; --lg-dur: 200ms; --lg-dur-slow: 320ms;

  /* Blur budget */
  --lg-blur-card: 16px; --lg-blur-nav: 24px; --lg-blur-modal: 24px;
}
@media (max-width: 767px) {
  [data-design="glass"] { --lg-blur-card: 0px; --lg-blur-nav: 12px; --lg-blur-modal: 12px; }
}
```

---

## 4. Contrast table (WCAG 2.2 AA)

Computed ratios (relative luminance method). Surface = glass surface composited over the canvas.
Targets: **4.5:1** for text, **3:1** for UI component boundaries and focus indicators. Re-verify with axe on real pages; blur over busy content changes the effective surface.

| Mode | Token | Hex | On canvas | On glass surface |
|---|---|---|---|---|
| Dark | text-primary | `#f8fafc` | 18.2 | 16.8 |
| Dark | text-secondary | `#a3b1c6` | 8.8 | 8.1 |
| Dark | text-tertiary | `#8794a8` | 6.2 | 5.7 |
| Dark | accent (sky) | `#38bdf8` | 8.9 | 8.2 |
| Dark | accent-alt (mint) | `#00e5bf` | 11.7 | 10.9 |
| Dark | critical | `#fb7185` | 7.1 | 6.5 |
| Dark | warning | `#fbbf24` | 11.4 | 10.6 |
| Dark | success | `#34d399` | 9.9 | 9.2 |
| Light | text-primary | `#0f172a` | 16.3 | 17.4 |
| Light | text-secondary | `#475569` | 6.9 | 7.4 |
| Light | text-tertiary | `#566479` | 5.5 | 5.9 |
| Light | accent | `#0369a1` | 5.4 | 5.8 |
| Light | accent-alt | `#0f766e` | 5.0 | 5.3 |
| Light | critical | `#be123c` | 5.7 | 6.1 |
| Light | warning | `#b45309` | 4.6 | 4.9 |
| Light | success | `#047857` | 5.0 | 5.3 |

**Known failures in v0/v1 that this version fixes** (do not reintroduce):

| Old token | Value | Ratio | Problem |
|---|---|---|---|
| dark text-tertiary | `#64748b` | 4.0 | fails AA |
| dark critical | `#f43f5e` | 4.8 on surface | borderline; use `#fb7185` for text |
| light accent-cyan | `#0284c7` | 3.7 | fails AA as text |
| light warning | `#d97706` | 2.9 | fails badly |
| light success | `#059669` | 3.4 | fails AA |
| light border-subtle | white 85% | ~1.1 on canvas | card edge invisible |

Button text: `#05131f` on `#00b4d8` is 7.6:1, on `#00e5bf` 11.6:1 (used in both modes).
Brighter colours (`#f43f5e`, `#10b981`, `#00b4d8`) are allowed for **non-text** decoration (glows, dots, gradients), not for text.

---

## 5. Typography

- Body, tables, forms: `--lg-font-sans` (IBM Plex Sans, self-hosted), 13-15px.
- Headings: `--lg-font-display` (system by default; optional self-hosted Space Grotesk 500/600/700). Tight tracking `-0.01em` to `-0.03em` on large sizes only.
- Mono (`--lg-font-mono`): code, IPs, hashes, IDs, log lines, CLI. Not for paragraphs or table text in general.
- Labels / overlines: uppercase, 12px minimum, `letter-spacing: 0.04em`, weight 600.
- Type roles: `headline-xl 48/56` (marketing only), `headline-lg 32/40`, `headline-md 22/28`, `headline-sm 18/24`, `body 15/24`, `body-sm 13/20`, `label 12/16`, `code 12/16`.
- Mobile headings step down: 32 > 24, 48 > 32.
- If a web font is used: self-host (`font-display: swap`), no third-party font CDN, document the CSP `font-src` entry, and keep the system stack as fallback.

---

## 6. Components

All components specify **default, hover (pointer only), active, focus-visible and disabled** states, in both modes.
Hover styles are wrapped in `@media (hover: hover)`.

### 6.1 Glass card `.lg-card`
- Surface `--lg-surface-primary`, edge `1px solid var(--lg-edge)`, radius `--lg-radius-card`.
- Shadow `var(--lg-shadow-card), var(--lg-rim)`.
- Blur `--lg-blur-card`, only on top-level cards (not nested, not in repeated rows).
- Hover: border colour to `--lg-edge-hover` and `--lg-shadow-elevated`. **No transform** on ordinary cards. Only a card that is itself a single clickable target (`.lg-card--interactive`) may scale up to `1.01`, wrapped in `motion-safe:` / `@media (prefers-reduced-motion: no-preference)` (Cronzy's `.card-interactive`).
- Header zone separated by `1px solid var(--lg-edge)`.
- Variants: `.lg-card--elevated` (elevated surface), `.lg-card--inset` (inset surface, no blur, for wells and code).

### 6.2 Buttons
- **Primary** `.lg-btn-primary`: `--lg-gradient-primary`, text `--lg-on-accent`, weight 600, radius control, shadow `0 4px 14px color-mix(in srgb, var(--lg-accent-alt) 30%, transparent)`. Hover: `filter: brightness(1.08)`. Active: `brightness(0.96)`. Disabled: 45% opacity, no shadow, `cursor: not-allowed`.
- **Primary ghost** `.lg-btn-primary--ghost`: transparent fill tinted `--lg-info-bg`, 1px `--lg-accent` border, text `--lg-accent`. Hover fills with `--lg-accent`, text `--lg-on-accent`.
- **Glass (secondary)** `.lg-btn-glass`: `--lg-btn-glass-bg`, `1px solid var(--lg-edge-strong)`, text `--lg-text-primary`. Hover `--lg-btn-glass-bg-hover`.
- **Destructive** `.lg-btn-danger`: `--lg-critical-bg`, border `--lg-critical-edge`, text `--lg-critical`. Hover increases fill. A solid variant uses `--lg-gradient-danger` with white text.
- Min height 36px desktop, 44px touch. Icon-only buttons need an accessible name.

### 6.3 Form controls
- **Text, textarea, select** `.lg-input`: bg `--lg-input-bg`, border `1px solid var(--lg-input-border)` (>= 3:1), radius control, placeholder `--lg-input-placeholder`. Focus: border `--lg-focus-ring` plus `outline: 2px solid var(--lg-focus-ring); outline-offset: 2px`. Invalid: border `--lg-critical` plus message text in `--lg-critical` (never colour alone: add icon or text). Disabled: `--lg-text-disabled` and reduced fill.
- **Checkbox / radio**: 16px (touch target 44px via padding/label), border as input, checked fill `--lg-accent` with `--lg-on-accent` mark.
- **Switch**: 44x24 track, thumb 20px, on = `--lg-accent`, off = inset surface with strong edge; label always visible.
- Labels above fields, 13px, weight 500, `--lg-text-secondary`. Help text 12px `--lg-text-tertiary`.

### 6.4 Badges and pills `.lg-badge`
Translucent pills with a coloured edge. Never flat rectangles, never colour alone: include a text label or icon.

```css
.lg-badge { display:inline-flex; align-items:center; gap:.375rem; padding:.125rem .5rem;
  border-radius: var(--lg-radius-pill); border: 1px solid; font-size: var(--lg-text-xs); font-weight: 600; }
.lg-badge--critical { background: var(--lg-critical-bg); border-color: var(--lg-critical-edge); color: var(--lg-critical); }
.lg-badge--warning  { background: var(--lg-warning-bg);  border-color: var(--lg-warning-edge);  color: var(--lg-warning); }
.lg-badge--info     { background: var(--lg-info-bg);     border-color: var(--lg-info-edge);     color: var(--lg-info); }
.lg-badge--success  { background: var(--lg-success-bg);  border-color: var(--lg-success-edge);  color: var(--lg-success); }
.lg-badge--neutral  { background: var(--lg-surface-inset); border-color: var(--lg-edge); color: var(--lg-text-secondary); }
```

### 6.5 Live sync indicator `.lg-live-dot`
```css
@keyframes lg-sync-pulse {
  0%, 100% { opacity: 1; transform: scale(1);   box-shadow: 0 0 10px color-mix(in srgb, var(--lg-success) 70%, transparent); }
  50%      { opacity: .55; transform: scale(.9); box-shadow: 0 0 3px  color-mix(in srgb, var(--lg-success) 25%, transparent); }
}
.lg-live-dot { display:inline-block; width:8px; height:8px; border-radius:9999px;
  background: var(--lg-success); animation: lg-sync-pulse 2.5s infinite ease-in-out; }
@media (prefers-reduced-motion: reduce) { .lg-live-dot { animation: none; } }
```
Always pair with a text label ("Live", "Synced"); the dot alone is not accessible.

### 6.6 Inset code / data block `.lg-code`
Background `--lg-surface-inset`, border `1px solid var(--lg-edge)`, radius control, font mono 12-13px, padding 8-12px, `overflow-x: auto`. For hostnames, commands, IPs, payloads. Line numbers use `--lg-text-tertiary`. Highlighted line: `--lg-info-bg` plus a 2px left border in `--lg-accent`.

### 6.7 Tables
- Container: `.lg-card` with `overflow-x: auto` (the table scrolls **inside** the card; the page never scrolls horizontally).
- Header row: sticky optional, 12px uppercase labels `--lg-text-secondary`, bottom border `--lg-edge-strong`.
- Row headers (`<th scope="row">` in the body: a provider, an area, an event) read as body text: normal case, body size, `--lg-text-primary`, the row's own border; they are not column labels.
- Rows: 1px `--lg-edge` separators, hover `--lg-row-hover`, optional stripe `--lg-row-stripe`. **No blur on rows.**
- Numeric columns right-aligned with tabular numerals (`font-variant-numeric: tabular-nums`).
- Sortable headers are buttons with `aria-sort`.
- Mobile: scroll inside the card, or collapse to labelled stacked rows (section 8).

### 6.8 Navigation items (sidebar)
- Default: `--lg-text-secondary`, radius 8px, padding 8x12.
- Hover (pointer): `--lg-row-hover` background, text primary.
- Active: `--lg-info-bg` background, `--lg-accent` text, 1px `--lg-info-edge` edge, `aria-current="page"`.
- Collapsible groups: chevron rotates, `aria-expanded`.
- Sidebar surface `--lg-surface-sidebar`, blur `--lg-blur-nav`, right edge `--lg-edge`.

### 6.9 Tabs
Underline tabs: inactive `--lg-text-secondary`, hover primary, active text `--lg-accent` with a 2px underline `--lg-accent`; list has bottom `--lg-edge`. Horizontal scroll on overflow. `role="tablist"` semantics when not navigating routes; use `aria-current` for route-based tabs.

### 6.10 Modals and sheets
- Scrim `--lg-scrim` (optionally 4px blur on desktop only).
- Panel `--lg-surface-modal`, edge `--lg-edge-strong`, radius `--lg-radius-sheet`, shadow elevated, blur `--lg-blur-modal`.
- Focus trap, `Esc` closes, focus returns to the trigger, body scroll locked while open.
- Mobile: bottom sheet (section 8).

### 6.11 Toasts and flash alerts
Status-tinted glass (`--lg-*-bg`, `--lg-*-edge`) with an icon, text in `--lg-text-primary`, dismiss button, `role="status"` (or `role="alert"` for errors). Auto-dismiss never shorter than 6s; pausable on hover/focus.

### 6.12 Empty states and skeletons
Empty: centred inset card, icon, one-line explanation, one primary action. Skeleton: `--lg-surface-inset` blocks with a subtle shimmer (disabled under `prefers-reduced-motion`). Reports (lists of records: Execution, Rejected orders, Alerts, A-Book Execution and shadow log, logs, audit, change log, deliveries) show `LoadingBar` instead while their first list loads (owner 2026-12-04): a 4 px `--lg-accent` bar moving on a `--lg-surface-inset` track with what is loading below it in `--lg-text-secondary`; after 5 s it adds that a long list takes a while; static and full width under `prefers-reduced-motion`. The server sends no total, so it shows activity, not a percentage.

### 6.13 Charts
Grid `--lg-chart-grid`, axis text `--lg-chart-axis` (12px), series `--lg-chart-1..8` in order. Never rely on colour alone: add direct labels, patterns, or distinct markers. Tooltips use `--lg-surface-modal`. Chart libraries must read colours from tokens at theme change.

### 6.14 Scrollbars
Do **not** hide scrollbars globally (the Stitch demo did; this hurts keyboard and low-vision users). Style subtly: `scrollbar-width: thin; scrollbar-color: var(--lg-edge-strong) transparent;`.

---

## 7. Layout and responsive architecture

### 7.1 Core (the skin; applies to the app's existing layout)
Restyle the existing sidebar, header and content area with the tokens above. Do not move, add or remove navigation.

### 7.2 Optional extensions (only when explicitly requested)

| Viewport | Width | Layout | Navigation |
|---|---|---|---|
| Mobile | `< 768px` | 1-column stack | Sticky mini-header + bottom nav (section 8) |
| Tablet | `768-1023px` | 2-column grid | Collapsed icon sidebar (64-72px) or top bar |
| Desktop | `1024-1439px` | Content + optional 40% side rail | Persistent glass sidebar 240px; optional command bar |
| Wide | `>= 1440px` | Optional 3-column (nav / feed / rail) | Sidebar 260px |

- The `Cmd/Ctrl+K` command bar is an **optional** extension: search input plus kbd hint, opens a command palette, fully keyboard accessible.
- Grid for custom pages: 12 columns desktop (margin 3rem, gutter 1.5rem), 8 columns tablet (margin 2rem), 4 columns mobile (margin 1rem, gutter 1rem).
- Ambient canvas: body background `--lg-canvas-bg`, `background-attachment: fixed` (use `scroll` on mobile for performance).

---

## 8. Mobile

- **Navigation**: the app's existing mobile nav (bottom bar, floating menu button, drawer) is kept and **restyled** with `--lg-surface-nav`, `--lg-edge-strong`, `--lg-shadow-elevated`. A floating bottom dock is an optional replacement:
  - Max 5 items; extra items go into a "More" bottom sheet.
  - Item = icon (24px) + label (12px min), min target 44x44px, active = accent colour + `aria-current`.
  - Position: `fixed; bottom: calc(env(safe-area-inset-bottom) + 1rem); left: 1rem; right: 1rem; z-index: var(--lg-z-nav)`.
- **Safe areas**: `<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">`; header gets `padding-top: env(safe-area-inset-top)`; bottom nav gets `env(safe-area-inset-bottom)`.
- **Content clearance**: main content `padding-bottom` = nav height + safe-area + 1rem (about 7rem).
- **Header (sticky mini-header)**: 56px high, logo or title left, at most two actions right, blur 12px, bottom edge `--lg-edge`.
- **Touch**: 44x44px minimum targets; hover effects only inside `@media (hover: hover)`.
- **Tables**: scroll horizontally inside the card; never page-level horizontal scroll. Optionally collapse key tables to stacked label/value rows.
- **Forms**: full-width inputs and buttons, 16px minimum input font size (prevents iOS zoom).
- **Modals**: bottom sheets with `max-height: 90dvh`, internal scroll, drag handle optional, `Esc`/close button, body scroll lock, safe-area padding.
- **Performance**: below 768px blur only on header and nav (<= 12px); cards use solid translucent surfaces with `--lg-blur-card: 0`; `background-attachment: scroll`.
- **Landscape phones** (`max-height: 500px`): bottom nav auto-hides on scroll down or collapses to icons only.
- **Tablet (768-1023px)**: collapsed icon sidebar with tooltips (labels on focus/hover), or top bar with overflow menu; content max width fluid, 2-column grids.
- Mobile typography: headings step down per section 5; body stays 15px.

---

## 9. Guest and portal pages (no sidebar)

Login, invite, password reset and end-user portal pages have no sidebar.
- Body uses the glass canvas (`--lg-canvas-bg`).
- A single centred `.lg-card--elevated`, max width 28-32rem, padding 1.5-2rem, logo above, form controls per 6.3, primary action full width.
- Footer links in `--lg-text-secondary`. The design toggle may be omitted; the user's preference applies if known, else follows the saved device setting.
- Same contrast, focus and reduced-motion rules apply.

---

## 10. Accessibility and performance

### Accessibility (WCAG 2.2 AA)
- Contrast per section 4. Never use a colour as the only carrier of meaning.
- Visible `:focus-visible` everywhere: `outline: 2px solid var(--lg-focus-ring); outline-offset: 2px;` (>= 3:1 against adjacent colours; verify on glass).
- Targets >= 24x24px on desktop (WCAG 2.2), >= 44x44px on touch.
- Skip link first in tab order. Landmarks: `header`, `nav`, `main`.
- Honour user preferences:

```css
@media (prefers-reduced-motion: reduce) {
  [data-design="glass"] * { animation: none !important; transition-duration: 0.01ms !important; }
}
@media (prefers-reduced-transparency: reduce) {
  [data-design="glass"] { --lg-blur-card: 0px; --lg-blur-nav: 0px; --lg-blur-modal: 0px; }
  [data-design="glass"] .lg-card, [data-design="glass"] .lg-sidebar, [data-design="glass"] .lg-nav { background: var(--lg-surface-opaque); }
}
@media (forced-colors: active) {
  [data-design="glass"] .lg-card, [data-design="glass"] .lg-btn-glass, [data-design="glass"] .lg-input { border: 1px solid CanvasText; background: Canvas; box-shadow: none; }
}
@supports not ((backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px))) {
  [data-design="glass"] .lg-card, [data-design="glass"] .lg-sidebar, [data-design="glass"] .lg-nav { background: var(--lg-surface-opaque); }
}
```

- Do **not** add a global `*` colour transition (the Stitch demo did): it lags large tables and flashes on theme change. Transition only specific components (`.lg-card`, buttons, inputs) with `--lg-dur`.

### Performance
- Blur budget: allowed on sidebar, header, nav, modals and **top-level** cards only.
- Forbidden: nested `backdrop-filter`, blur on table rows or repeated list items, more than about 6 blurred layers visible at once.
- Mobile: see section 8. Test on a mid-range Android device.
- Fonts: system by default; if self-hosted, subset and preload at most two weights.
- No-blur fallback is always legible (`--lg-surface-opaque`).

---

## 11. Reference stylesheet (`liquid-glass.css`)

```css
/* Place after the app stylesheet. All rules scoped; removing data-design restores the original look. */

[data-design="glass"] body {
  margin: 0;
  background-color: var(--lg-canvas-base);
  background-image: var(--lg-canvas-bg);
  background-attachment: fixed;
  color: var(--lg-text-primary);
  font-family: var(--lg-font-sans);
  -webkit-font-smoothing: antialiased;
  min-height: 100vh;
}
@media (max-width: 767px) { [data-design="glass"] body { background-attachment: scroll; } }
[data-design="glass"] ::selection { background: var(--lg-selection); }
[data-design="glass"] :focus-visible { outline: 2px solid var(--lg-focus-ring); outline-offset: 2px; }
[data-design="glass"] * { scrollbar-width: thin; scrollbar-color: var(--lg-edge-strong) transparent; }

/* Surfaces */
[data-design="glass"] .lg-card {
  background: var(--lg-surface-primary);
  -webkit-backdrop-filter: blur(var(--lg-blur-card));
  backdrop-filter: blur(var(--lg-blur-card));
  border: 1px solid var(--lg-edge);
  box-shadow: var(--lg-shadow-card), var(--lg-rim);
  border-radius: var(--lg-radius-card);
  transition: border-color var(--lg-dur) var(--lg-ease), box-shadow var(--lg-dur) var(--lg-ease);
}
@media (hover: hover) {
  [data-design="glass"] .lg-card:hover { border-color: var(--lg-edge-hover); box-shadow: var(--lg-shadow-elevated), var(--lg-rim); }
}
[data-design="glass"] .lg-card--elevated { background: var(--lg-surface-elevated); }
[data-design="glass"] .lg-sidebar {
  background: var(--lg-surface-sidebar);
  -webkit-backdrop-filter: blur(var(--lg-blur-nav)); backdrop-filter: blur(var(--lg-blur-nav));
  border-right: 1px solid var(--lg-edge);
}
[data-design="glass"] .lg-nav {
  background: var(--lg-surface-nav);
  -webkit-backdrop-filter: blur(var(--lg-blur-nav)); backdrop-filter: blur(var(--lg-blur-nav));
  border: 1px solid var(--lg-edge-strong);
  box-shadow: var(--lg-shadow-elevated);
}
[data-design="glass"] .lg-code {
  background: var(--lg-surface-inset); border: 1px solid var(--lg-edge);
  border-radius: var(--lg-radius-control); font-family: var(--lg-font-mono); font-size: var(--lg-text-sm);
  padding: .5rem .75rem; overflow-x: auto;
}

/* Buttons */
[data-design="glass"] .lg-btn-primary,
[data-design="glass"] .lg-btn-glass,
[data-design="glass"] .lg-btn-danger {
  display: inline-flex; align-items: center; justify-content: center; gap: .5rem;
  min-height: 2.25rem; padding: .375rem .875rem; border-radius: var(--lg-radius-control);
  font-weight: 600; font-size: var(--lg-text-sm); cursor: pointer;
  transition: filter var(--lg-dur-fast) ease, background var(--lg-dur-fast) ease, border-color var(--lg-dur-fast) ease;
}
@media (pointer: coarse) { [data-design="glass"] .lg-btn-primary, [data-design="glass"] .lg-btn-glass, [data-design="glass"] .lg-btn-danger { min-height: 2.75rem; } }
[data-design="glass"] .lg-btn-primary { background: var(--lg-gradient-primary); color: var(--lg-on-accent); border: 0;
  box-shadow: 0 4px 14px color-mix(in srgb, var(--lg-accent-alt) 30%, transparent); }
[data-design="glass"] .lg-btn-glass { background: var(--lg-btn-glass-bg); color: var(--lg-text-primary); border: 1px solid var(--lg-edge-strong); }
[data-design="glass"] .lg-btn-danger { background: var(--lg-critical-bg); color: var(--lg-critical); border: 1px solid var(--lg-critical-edge); }
@media (hover: hover) {
  [data-design="glass"] .lg-btn-primary:hover { filter: brightness(1.08); }
  [data-design="glass"] .lg-btn-glass:hover { background: var(--lg-btn-glass-bg-hover); }
  [data-design="glass"] .lg-btn-danger:hover { background: color-mix(in srgb, var(--lg-critical) 22%, transparent); }
}
[data-design="glass"] .lg-btn-primary:active { filter: brightness(.96); }
[data-design="glass"] :is(.lg-btn-primary, .lg-btn-glass, .lg-btn-danger):disabled { opacity: .45; cursor: not-allowed; box-shadow: none; }

/* Inputs */
[data-design="glass"] .lg-input {
  background: var(--lg-input-bg); color: var(--lg-text-primary);
  border: 1px solid var(--lg-input-border); border-radius: var(--lg-radius-control);
  padding: .5rem .75rem; font: inherit; width: 100%;
}
[data-design="glass"] .lg-input::placeholder { color: var(--lg-input-placeholder); }
[data-design="glass"] .lg-input:focus { border-color: var(--lg-focus-ring); }
[data-design="glass"] .lg-input[aria-invalid="true"] { border-color: var(--lg-critical); }
[data-design="glass"] .lg-input:disabled { color: var(--lg-text-disabled); opacity: .7; cursor: not-allowed; }

/* Badges: see 6.4. Live dot: see 6.5. Tables: */
[data-design="glass"] .lg-table { width: 100%; border-collapse: collapse; font-size: var(--lg-text-sm); }
[data-design="glass"] .lg-table th { text-align: left; font-size: var(--lg-text-xs); text-transform: uppercase; letter-spacing: .04em;
  color: var(--lg-text-secondary); padding: .625rem .75rem; border-bottom: 1px solid var(--lg-edge-strong); }
[data-design="glass"] .lg-table td { padding: .625rem .75rem; border-bottom: 1px solid var(--lg-edge); }
@media (hover: hover) { [data-design="glass"] .lg-table tbody tr:hover { background: var(--lg-row-hover); } }
[data-design="glass"] .lg-table-wrap { overflow-x: auto; }

/* Modal */
[data-design="glass"] .lg-scrim { background: var(--lg-scrim); }
[data-design="glass"] .lg-modal {
  background: var(--lg-surface-modal); border: 1px solid var(--lg-edge-strong);
  border-radius: var(--lg-radius-sheet); box-shadow: var(--lg-shadow-elevated);
  -webkit-backdrop-filter: blur(var(--lg-blur-modal)); backdrop-filter: blur(var(--lg-blur-modal));
}
@media (max-width: 767px) {
  [data-design="glass"] .lg-modal { position: fixed; inset: auto 0 0 0; max-height: 90dvh; overflow-y: auto;
    border-radius: var(--lg-radius-sheet) var(--lg-radius-sheet) 0 0; padding-bottom: env(safe-area-inset-bottom); }
}
```

Plus the accessibility blocks from section 10 (reduced motion, reduced transparency, forced colors, no-backdrop fallback) and the badge/live-dot CSS from 6.4 and 6.5.

---

## 12. Integrating into an existing app

### 12.1 What this skin deliberately does NOT change
- Data, API calls, routes, permissions and validation
- Component behaviour and information architecture
- Navigation structure (items, order, hierarchy)
- Content and copy
- Existing mode (dark/light) logic: it is reused, not replaced

### 12.2 Recommended steps
1. Add `liquid-glass.css` (all rules scoped under `[data-design="glass"]`).
2. Extend the pre-paint script (2.3) to set `data-design`.
3. Persist the preference per user (profile preference + `localStorage`).
4. Add a Theme page (for example Settings > Theme) with the design picker (2.5) and a live preview. Design choice is per user; it should not need server-settings permissions.
5. Map existing shared classes/components (card, input, buttons, sidebar, header, modal, tables) to the `lg-*` styles under the attribute, rather than editing every page.
6. Add chart theming (read token colours at runtime).
7. Verify with section 13.

### 12.3 Agent prompt (for Claude Code / Cursor / Windsurf)

```markdown
Implement the Liquid Glass skin from LIQUID-GLASS-DESIGN-SYSTEM.md as an OPT-IN theme.
- Scope every rule under [data-design="glass"]; removing the attribute must restore the original look exactly.
- Use the existing .dark class for mode. Do not use a `light:` Tailwind variant. Do not use !important.
- Restyle only. Do not restructure layouts, routes, data, permissions or navigation.
- Use tokens for every colour. Meet WCAG AA using the contrast table. Fonts: system stack, no third-party CDNs.
- Respect prefers-reduced-motion, prefers-reduced-transparency, forced-colors, and the blur budget (especially under 768px).
- Keep the existing mobile navigation and restyle it; the floating dock is optional.
- Add a Settings > Theme page with a Classic / Liquid Glass picker and persist it per user.
- Add/adjust tests; run the full test suite and the accessibility checks before finishing.
```

---

## 13. Acceptance checklist

- [ ] Both modes render correctly; switching design or mode never changes layout, behaviour or data
- [ ] Removing `data-design` restores the original look exactly (visual diff)
- [ ] Screenshots reviewed at 360, 390, 768, 1024 and 1440px in light and dark
- [ ] axe-core: no violations; contrast table matches computed values on real pages
- [ ] No horizontal page scroll at any width; tables scroll inside their cards
- [ ] Focus rings visible on every interactive element, on glass and on solid surfaces
- [ ] `prefers-reduced-motion`, `prefers-reduced-transparency`, `forced-colors` and no-`backdrop-filter` paths verified
- [ ] Smooth scrolling on a mid-range Android phone (blur budget respected)
- [ ] Safe-area insets respected on iOS (notch and home indicator)
- [ ] No third-party font/CDN requests; CSP unchanged or documented
- [ ] No pre-paint flash (hard reload with each saved design/mode)
- [ ] Guest/portal pages themed and tested
- [ ] Charts follow the active design and mode
- [ ] Unit/integration tests cover preference storage, the pre-paint script, and the picker

---

## Appendix A: Differences vs earlier files (for reviewers)

| Item | v0 (dark only) | v1 (dual) | DESIGN.md | v2 (this file) |
|---|---|---|---|---|
| Light mode | no | tokens only | no | tokens + components, verified contrast |
| Selector | `:root` | `[data-theme]` | n/a | `data-design` + `.dark` |
| Body font | system | Space Grotesk first | JetBrains Mono | system sans |
| Card radius | 1rem | 1rem | 8px | 8px |
| Card hover | lift | lift | -2px lift | border/shadow only |
| Badges / sync dot / code inset | yes | no | partial | yes, tokenised |
| Inputs, tables, modals, tabs, toasts, charts | no | no | partial | yes |
| Mobile detail | dock only | dock only | grid only | full section 8 |
| Accessibility section | no | no | no | yes (tokens fixed) |
| Emoji icons | yes | yes | no | no |
| Third-party fonts | no | yes | yes | no (self-host only) |

---

## Appendix B: Reference implementation, Cronzy Watch

Cronzy Watch (a separate repository: React 18 + Vite + Tailwind 3, decision D-060, docs in its `docs/design-system.md`) already ships this look in production. It validates most of this spec. Use it as a working example, not as the source of truth (it has a few gaps, listed below).

### B.1 How Cronzy does it (patterns worth copying)

| Topic | Cronzy | Notes for other apps |
|---|---|---|
| Tokens | Short CSS variables (`--glass`, `--glass-2`, `--glass-inset`, `--glass-border`, `--sidebar`, `--dock`, `--hover`, `--text`, `--text-muted`, `--input`, `--input-border`) on `:root` (light) and `.dark` | Same structure as section 3; the `--lg-*` names are the portable version |
| Always-on vs opt-in | The glass look is the **only** look (not scoped) | For apps with an existing design, scope everything under `[data-design="glass"]` |
| Mode | `localStorage "cronzy-theme"` = `light` / `dark` / `system`, default `dark`, resolved in an external `public/theme-init.js`, plus `colorScheme` | Matches section 2.3. Radio-group toggle with icon + label |
| Legacy utilities | Central remap block: `.dark .dark\:bg-navy-900 { background-color: var(--glass) }`, `html:not(.dark) .bg-white { background-color: var(--glass-2) }`, border and hover equivalents | The key technique for re-skinning an app with hundreds of hard-coded utilities (see B.2) |
| Component classes | `.glass`, `.glass-elevated`, `.glass-inset`, `.glass-sidebar`, `.glass-dock`, `.card`, `.btn-primary/-secondary/-ghost/-danger`, `.input`, `.chip` (`aria-pressed`), `.kbd`, `.eyebrow`, `.live-dot` (+ `.stale` amber, `.down` rose) | Add `.chip` (filter pill) and `.eyebrow` to section 6 |
| Fonts | IBM Plex Sans 400/600/700, self-hosted woff2, `font-display: swap`; `.font-medium` mapped to 600 so no faux bold | Valid self-hosted alternative to the system stack |
| CSP | `default-src 'self'; script-src 'self'; style-src 'self'; font-src 'self'; ...` and it works | Proof that glass + blur + no CDNs is fine under strict CSP |
| Touch | `.btn` is `min-h-[44px]` on phones, 38px from `sm:`; inputs 16px on phones | Matches section 8 |
| Mobile scroll | `scroll-padding-top: 7.5rem; scroll-padding-bottom: 6.5rem` below 768px so anchors/focus clear the sticky header and dock | Add to section 8 |
| Safe area | `.pb-safe { padding-bottom: max(1rem, env(safe-area-inset-bottom)) }` | Matches section 8 |
| Layout | 240px sidebar (260px from 1440px), 76px icon rail on tablet, sticky two-row header + floating dock on phone (5th item "Menu" so nothing is unreachable) | A concrete answer for the "More" overflow rule |
| Header | Scope switcher, live sync status, command palette (Cmd/Ctrl+K and `/`), theme switch, notification bell | The optional command bar in section 7.2, implemented |
| Motion | `cubic-bezier(0.16, 1, 0.3, 1)`, 200 ms; every animation stops under `prefers-reduced-motion` | Same as `--lg-ease` / `--lg-dur` |
| Performance | Route-level code splitting (first download 523 kB to 280 kB) | Recommended for any large app |
| Charts/maps | Separate light/dark classes (`.map-canvas`, `.map-label`) with `paint-order: stroke` halos for legible labels | Good pattern for SVG labels over busy backgrounds |
| Semantic severity | Critical rose, high amber, medium sky, low indigo, fixed emerald, applied consistently to scores, cases and events | Add `low: indigo` to the status set if an app needs five levels |

### B.2 Re-skinning an app full of hard-coded utilities (for example Tailwind `bg-white dark:bg-gray-800`)

Do not edit every page. Add a **scoped** remap block (Cronzy's block is unscoped; scope it):

```css
/* Tailwind v4: utilities are plain classes, so attribute-scoped overrides win by specificity. */
[data-design="glass"] .bg-white                      { background-color: var(--lg-surface-elevated); }
[data-design="glass"] .bg-gray-50                    { background-color: var(--lg-surface-inset); }
[data-design="glass"].dark .dark\:bg-gray-800,
[data-design="glass"] .dark .dark\:bg-gray-800       { background-color: var(--lg-surface-primary); }
[data-design="glass"] .dark .dark\:bg-gray-700       { background-color: var(--lg-surface-inset); }
[data-design="glass"] .border-gray-200               { border-color: var(--lg-edge); }
[data-design="glass"] .dark .dark\:border-gray-700   { border-color: var(--lg-edge); }
[data-design="glass"] .hover\:bg-gray-100:hover      { background-color: var(--lg-row-hover); }
/* ...then map the shared component classes (card, input, btn-*) to the lg-* styles. */
```

Rules for the remap block:
- Scope it under `[data-design="glass"]` so Classic is untouched.
- Prefer remapping **shared component classes** first (card, input, button, sidebar, header, modal), then the handful of repeated palette utilities.
- Verify by screenshot; hard-coded colours inside charts and SVGs need token reads instead.
- Do not remap the Tailwind palette variables globally (they also colour text).

### B.3 Gaps found in Cronzy (fix there, and do not copy)

The openvpn-admin implementation (Appendix C) avoids items 1, 2, 3, 5, 6, 8 and 11. Cronzy itself has **not** been changed; it has its own repo and workflow.

| # | Finding | Impact | Fix |
|---|---|---|---|
| 1 | Focus ring is `#06B6D4` in both modes | About 2.4:1 on a light glass surface; fails WCAG 1.4.11 (3:1) | Use `--lg-focus-ring` (`#0369a1` light, `#38bdf8` dark) |
| 2 | `.kbd` uses `text-[10px]` | Below the 12px minimum | 12px |
| 3 | Light `--text-muted: #64748B` | About 4.4-4.6:1 on the glass surface; borderline | `#566479` (5.5:1) |
| 4 | Dark `--text-muted: #94A3B8` | About 7:1; passes | Keep, or `#A3B1C6` |
| 5 | Light `.eyebrow` / chips use `teal-600` and `cyan-700` text | Verify at runtime; teal-600 is about 3.7:1 on white | Use `#0f766e` / `#0369a1` |
| 6 | Dark severity text `#F43F5E` | About 4.8:1 on glass; borderline | `#fb7185` for text |
| 7 | `.card-interactive` uses `hover:scale-[1.01]` (motion-safe) | Acceptable (single target) | Keep, only for clickable cards |
| 8 | Remap block (`.dark .dark\:bg-navy-900`, `html:not(.dark) .bg-white`) is global | Fine for an app that is always glass; wrong for an opt-in skin | Scope under `[data-design="glass"]` |
| 9 | `.no-scrollbar` hides scrollbars on carousels | Acceptable for swipe carousels with other affordances; never apply to scrollable tables | Keep it limited |
| 10 | `.font-medium { font-weight: 600 }` | Fine since 500 is not shipped | Keep, or ship the 500 weight |
| 11 | No `prefers-reduced-transparency` / `forced-colors` / no-`backdrop-filter` fallback | Not handled | Add the section 10 blocks |
| 12 | Card radius `rounded-2xl` (16px), controls `rounded-xl` (12px) | Differs from this spec's 8/4/12 defaults | Not a defect: pick one. If matching Cronzy visually, set `--lg-radius-card: 1rem; --lg-radius-control: 0.75rem;` |

### B.4 Why v2 differs from the Stitch showcase, based on what shipped

- Cronzy dropped Space Grotesk and JetBrains Mono for **IBM Plex Sans** (one self-hosted family, system mono for code). This confirms the "no monospace body, no CDN fonts" decision.
- Cronzy kept the 4-item-plus-Menu phone dock and the icon rail on tablet, so those layouts are proven. The 3-column HUD is not used in Cronzy ("we do not use 2xl"), so it stays optional.
- Cronzy's "Where it differs from the spec, on purpose" list (real data instead of placeholder scores; "Fix" instead of "Apply Fix") reinforces that visual specs must not dictate product behaviour (section 12.1).

### B.5 Suggested check when adopting in another app

1. Diff your tokens against section 3 and Cronzy's `index.css`.
2. Re-run the contrast table on your own pages (B.3 items 1, 3, 5, 6 are the usual offenders).
3. Confirm CSP still passes with the external `theme-init.js`.
4. Exercise light, dark and system, and a hard reload, for no flash.

---

## Appendix C: Implementation notes, openvpn-admin (Laravel 12 + Inertia + React 19 + Tailwind 4)

Shipped as an opt-in theme: **Settings > Theme** with a Classic / Liquid Glass picker plus the existing Light / Dark mode (PRs #113 to #119, all merged on 2026-11-11). The repository's own guide is `docs/theme.md`; this spec is mirrored in `docs/liquid-glass-design-system.md`.

### C.1 What was built
| Piece | Where |
|---|---|
| Per-admin preference `design` (`classic`/`glass`), default Classic, validated `in:classic,glass`, stored in `ui_preferences` next to `dark_mode`/`fab_position`, mirrored into the session | `ProfileController::updatePreference`, `AdminUser::design()`, `LoginController::completeLogin` |
| Shared Inertia prop `prefs.design` | `HandleInertiaRequests` |
| No-flash `data-design` in the existing pre-paint script (server value wins, then `localStorage`) | `resources/views/app.blade.php` |
| Theme page, open to every role (it only writes the admin's own preference) | `SettingsController::theme`, route `GET /settings/theme`, `Pages/Settings/Theme.tsx`, Settings tab and sidebar child |
| Hook: sets/removes `data-design`, `localStorage`, `savePreference({design})`; `persist=false` for signed-out pages | `hooks/useDesign.ts` |
| The skin, scoped under `[data-design="glass"]` | `resources/css/glass.css`, imported by `app.css` |
| Hooks for the skin on existing markup: classes `lg-sidebar`, `lg-header`, `lg-nav`, `lg-modal` (no effect in Classic) | `AppLayout.tsx`, `Modal.tsx` |
| Tests | `tests/Feature/ThemeDesignTest.php` (8), `hooks/useDesign.test.tsx` (5) |

The picker is a real radio group (visually hidden `<input type="radio">` inside a labelled card, visible focus ring, checkmark icon, no emoji). Mode is independent of design.

### C.2 Technical lessons (apply to any Tailwind app)
1. **Unlayered CSS beats Tailwind's layered utilities.** Tailwind v4 puts utilities in `@layer`, so a plain (unlayered) rule wins regardless of specificity. That removes the need for `!important`, but it also means a remap rule beats **both** light and dark utilities. Always qualify:
   - light remaps: `html:not(.dark)[data-design="glass"] .bg-white`
   - dark remaps: `html.dark[data-design="glass"] .dark\:bg-gray-800`
2. **Never set `border-color` on `*` or `::before/::after` in the skin.** Being unlayered it would override every coloured border utility (`border-red-200`, `border-indigo-500`). Remap only the neutral ones (`border-gray-100/200/300`, `dark:border-gray-600/700`).
3. **Divide utilities** need their child selector: `.divide-gray-200 > :not(:last-child)`.
4. **Classic must stay byte-identical.** Do not set `color-scheme` or any base style from JS or unscoped CSS. `color-scheme: dark` lives under `html.dark[data-design="glass"]`.
5. **Hard-coded dark chrome** (a sidebar that is always `bg-gray-900`) needs text remaps inside it for light mode (`text-gray-300/400/white` to token text) and an explicit exception for white-on-indigo marks (logo tile, avatars).
6. **Elements that carry both a utility and a skin class** (header has `bg-white dark:bg-gray-800` and `lg-header`) need the skin class re-asserted at higher specificity (`html[data-design="glass"] .lg-header`).
7. **Body background**: the body had `bg-gray-50 dark:bg-gray-900`; the skin sets `background-color` and `background-image`. The remap rule also matches `body` (it has the class), which is harmless because the opaque gradient image covers it.
8. **Dialog modals**: native `<dialog>` keeps focus handling; the skin only changes surface, edge, radius and `::backdrop`. Under 768px the dialog becomes a bottom sheet (`max-height: 90dvh`, safe-area padding).
9. **Import order**: `@import './glass.css'` must come before `@plugin` (CSS `@import` rule). Placement does not affect precedence because the file is unlayered.
10. **Local setup**: if `vite build` reports a missing `@vitejs/plugin-react`, `node_modules` is stale; run `npm ci`.

### C.3 Accessibility choices made here (fixes for the gaps in B.3)
- Focus ring `--lg-focus-ring` is `#0369a1` (light) and `#38bdf8` (dark), at least 3:1 on glass (Cronzy's `#06B6D4` is about 2.4:1 on light).
- Light/dark text, accent, critical, warning and success tokens use the section 4 values (all at least 4.5:1).
- No text below 12px introduced; touch targets at least 44px on coarse pointers (`@media (pointer: coarse)`); hover only under `@media (hover: hover)`.
- Fallbacks included: `prefers-reduced-motion`, `prefers-reduced-transparency`, `forced-colors`, and `@supports not (backdrop-filter)`.
- Blur budget: header, sidebar, mobile menu, modal and top-level cards only; nested cards never blur; under 768px cards do not blur at all.

### C.4 Status and known gaps (updated after the last release)

**Done since the first release:** visual verification in a real browser and axe on 15 pages (C.5), the Cronzy look (C.5), the logo, accent remap, phone icons and the sidebar-specificity fix (C.6).

**Still open (be explicit):**
- The repo's own Playwright **e2e suite** (`npm run e2e`) has not been run against these changes; it needs the docker environment. The ad-hoc Playwright + axe checks described in C.5 and `docs/theme.md` were run instead.
- Not tested on a physical phone: Add to Home Screen with the new icons and manifest.
- The Inertia page-load **progress bar** colour is set in JS and is still indigo.
- Login and portal pages follow the saved device preference but have **no design picker** of their own.
- Colours not remapped on purpose: amber, rose, emerald and other semantic status colours keep their meaning. New hard-coded accents in pages are not remapped automatically (see `docs/theme.md`, rule 9).
- The floating bottom dock, command bar and 3-column layout from section 7.2 are deliberately not implemented (the existing sidebar and mobile menu are restyled instead).
- Tailwind palette variables are not overridden globally (see B.2).

### C.5 Update 2026-11-11: matching Cronzy's look (PR `feat/glass-match-cronzy`)

Result after the first release looked "generic glass" (indigo accents, small radii, system font). It was brought in line with Cronzy Watch:

| Change | How |
|---|---|
| Radii: cards 16px, controls 12px, sheets 16px | `--lg-radius-*` tokens (section 3.3) |
| IBM Plex Sans, self-hosted | `public/fonts/*.woff2` + `@font-face` in `glass.css`; CSP `font-src 'self'` unchanged |
| Cyan-to-aqua brand with dark text in both modes | `--lg-gradient-primary`, `--lg-on-accent: #05131f` |
| Aqua/cyan glow canvas | `--lg-canvas-bg` (two radial glows over the base gradient) |
| The app's hard-coded **indigo** becomes brand | scoped remap: `bg-indigo-500/600` to gradient (+ dark text), `bg-indigo-50/100/900/*` to `--lg-info-bg`, `text-indigo-*` to `--lg-accent`, `border-indigo-*`, focus rings |
| Chart series follow the design | `Chart.tsx`: indigo and green series swapped for cyan/aqua when `data-design="glass"` (observes the attribute, rebuilds the chart); AA axis colours |
| Hard-coded gray text raised to AA | `text-gray-400/500/600` mapped to `--lg-text-tertiary/secondary`, excluding text inside intentionally dark panels (log viewer) |
| Active nav item | cyan-tinted pill with edge (`background:` shorthand to clear the gradient remap) |

**Verified this time (local app, SQLite, Playwright + axe):**
- Screenshots of the Dashboard in Classic dark, Glass dark and Glass light, plus Settings > Theme and a phone viewport. Classic is visually unchanged (indigo and gray).
- axe (WCAG 2a/2aa/2.2aa), serious and critical only, 15 admin pages (`/`, clients, theme, vpn, smtp, status, traffic, audit, security, backup, users, profile, profiles, certs, monitoring): **Glass light 0, Glass dark 0.** (Classic dark has one pre-existing contrast finding on `/monitoring`.)
- Contrast issues found and fixed during this pass: `#6a7282` on light inset (4.26:1) and `#99a1af` on a raised dark surface (4.42:1), both from hard-coded Tailwind grays.

**Lessons**
1. **Measure, don't assume.** Token tables pass while hard-coded utility colours on the real surfaces do not. Run axe on every page in every design and mode.
2. A **`background:` shorthand** is needed when overriding an element that another rule gave a `background-image` (gradient); `background-color` alone leaves the gradient.
3. Remaps that change text colour must **exclude intentionally dark containers** (`:not(:is(.bg-gray-900, ...) *)`), otherwise light-mode text becomes dark-on-dark there.
4. Chart libraries ignore CSS. Recolour datasets when the chart is built and observe `data-design` so toggling the design rebuilds it.
5. Local verification recipe: throwaway SQLite DB, `php artisan serve`, one owner created with tinker, Playwright script that logs in and flips `data-design` / `.dark` on `<html>`; `@axe-core/playwright` for the audit.

Still not covered at the time: blue/purple accents (done in C.6), the Inertia progress bar colour (set in JS), and guest/portal pages (no picker; they follow the saved device preference).

### C.6 Update 2026-11-11 (later): logo, accents, phone icons, and a specificity bug found in production

| Change | Notes |
|---|---|
| **Logo** | Shield + keyhole on a gradient tile, `OPENVPN` wordmark (bold, wide tracking) and an `ADMIN` badge: the same family as Cronzy Watch's pulse tile + WATCH badge. React: `Components/Brand.tsx` (`ShieldGlyph`, `ShieldMark`, `Logo`). The tile is `bg-indigo-600` in Classic and becomes the brand gradient in glass through the indigo remap; one accessible name for the whole logo. Used in the sidebar, mobile header (mark only), guest pages and the portal header. |
| **Favicon** | `public/favicon.svg`. **Gotcha:** an SVG gradient stroke on a perfectly straight vertical/horizontal line has a zero-width bounding box and paints nothing; give such strokes a solid colour. |
| **Blue and purple accents** | Under the glass scope blue becomes the brand cyan (`--lg-accent`) and purple the brand aqua (`--lg-aqua`, `-bg`, `-edge`), so they stay distinct. AA in both modes. |
| **Phone icons** | `apple-touch-icon.png` (180), `icon-192.png`, `icon-512.png`: **full-bleed, opaque squares** (the OS applies its own mask), glyph inside the 80% safe zone, rendered from `public/brand/openvpn-admin-app-icon.svg` with Chromium. `manifest.webmanifest` (standalone, navy theme). A test checks pixel sizes, opaque corners and that the manifest only references existing files. |

**Bug found only in production, and the lesson.** In glass dark the sidebar was flat near-black instead of translucent navy. The sidebar carries `dark:bg-gray-950`; the glass remap turns that into a surface token at specificity (0,3,1), which beat the `.lg-sidebar` rule at (0,2,1). Screenshots looked plausible, so it slipped through.
1. **Assert computed styles** for the surfaces that define the design (`getComputedStyle(el).backgroundColor` / `backdropFilter` for sidebar, header, card, modal) in both modes, not just "looks right".
2. When a skin class must beat a remap of the same property, **raise specificity deliberately**: repeat the attribute selector (`html[data-design="glass"][data-design] .lg-sidebar`) and keep it after the remaps in source order.
3. The reduced-transparency and no-`backdrop-filter` fallbacks must use the same raised selector, otherwise they lose to the same remaps.
4. Check the **deployed** site once after a release (the live page, in dark and light), not only the local build.

### C.7 Release map (openvpn-admin)

| PR | What |
|---|---|
| #113 | Settings > Theme (per-admin design preference, pre-paint script, first glass skin) |
| #114 | Cronzy look: radii 16/12/16, IBM Plex Sans, brand gradient, indigo remap, chart colours, AA grays |
| #115 | Logo (shield + keyhole, wordmark, ADMIN badge) and favicon |
| #116 | Fix: dark sidebar/header lost their glass surface (specificity) |
| #117 | Blue and purple accents mapped to the brand cyan and aqua |
| #118 | Phone icons (apple-touch 180, 192, 512) and web app manifest |
| #119 | Docs: `docs/theme.md`, this spec, README, CLAUDE.md |
| #112 | Unrelated prerequisite: CI static analysis fixed after the Larastan bump |

**Quality gates used for every release:** PHPUnit, vitest, typecheck, PHPStan, Pint; screenshots in Classic dark, glass dark and glass light; computed-style assertions for sidebar/header/card/modal; axe with 0 serious/critical on 15 admin pages in both glass modes; a look at the live site after deploy.
