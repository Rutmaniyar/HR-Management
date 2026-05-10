# Design System

HR System uses a PHP-view design system built from CSS custom properties, Bootstrap primitives, and reusable PHP partials. The goal is consistency without adding a Node.js build step.

## Foundation Tokens

Tokens live in `public/assets/css/app.css`.

Color tokens:
- `--color-surface-app`, `--color-surface`, `--color-surface-soft`
- `--color-border`, `--color-border-strong`
- `--color-text`, `--color-muted`
- `--color-primary`, `--color-primary-soft`, `--color-primary-rgb`
- Semantic accents: `--teal`, `--amber`, `--indigo`, `--rose`, `--slate`, `--success`, `--danger`

Layout tokens:
- Spacing: `--space-1`, `--space-2`, `--space-3`, `--space-4`, `--space-5`, `--space-6`, `--space-8`
- Radius: `--radius-sm`, `--radius-md`, `--radius-pill`
- Typography: `--font-size-xs`, `--font-size-sm`, `--font-size-base`, `--font-size-lg`
- Focus: `--focus-ring`, `--focus-ring-soft`, `--focus-border`
- Elevation: `--shadow-sm`, `--shadow-md`

Theme classes:
- `theme-blue`, `theme-teal`, `theme-indigo`, `theme-rose`, `theme-slate`
- `density-comfortable`, `density-compact`

## Reusable PHP Partials

Partials live in `app/Views/partials`.

`page_header`
- Use once at the top of primary pages.
- Supports `title`, `subtitle`, `eyebrow`, and `actions`.

`metric_card`
- Use for dashboard and report metrics.
- Supports `label`, `value`, `icon`, `tone`, `hint`, and optional `href`.
- Use explicit tone classes: `primary`, `teal`, `amber`, `indigo`, `rose`, `slate`.

`empty_state`
- Use inside panels where records may be empty.
- Supports `icon`, `title`, `message`, `actionUrl`, `actionLabel`, and `actionHtml`.

`data_table`
- Use for standard list/report tables.
- Supports `caption`, `rows`, `columns`, and `empty`.
- Columns may provide `label`, `srLabel`, `key`, `class`, or a `render` callback.

## Component Rules

- Use cards only for repeated items, panels, modals, and framed tools.
- Keep border radius at `--radius-md` unless the component is intentionally pill-shaped.
- Use Bootstrap Icons as decorative icons with `aria-hidden="true"` and provide labels for icon-only controls.
- Do not color metric cards by grid position. Set `tone` explicitly in the `metric_card` partial.
- Prefer `data_table` for tables unless the view needs special structures such as a table footer or per-row modal ownership.
- Keep density and theme changes variable-driven so System Settings can alter the UI without code changes.

## Verification

Run these checks after changing shared UI:

```bash
php tests/design-system.php
php tests/a11y-static.php
powershell -ExecutionPolicy Bypass -File tests/run-syntax.ps1
```
