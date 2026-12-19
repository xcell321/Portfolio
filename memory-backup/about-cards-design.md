# About cards — mikedev-style surface (2026-10-28)

Related: [[project]] · [[decisions]]

## What changed
- `partials/about.php` feature cards now use `icon('layers')`, `icon('smartphone')`, `icon('palette')`.
- `lib/icons.php` gained `layers` and `smartphone` (lucide paths).
- `assets/css/style.css` `.spot*` block matched to mikedev.site's card values:
  - surface: `background:rgba(255,255,255,.025)`, border `rgba(255,255,255,.06)`, radius `16px`
  - padding `24px` (`28px` at >=640px)
  - icon: bare `20px`, `stroke-width:1.75`, `32px` gap before title
  - title `18px/600` `#f5f5f4`; body `14px` `#a8a29e`, line-height `1.625`
  - no hover lift/shadow; only the cursor spotlight + ring (already in `main.js`)

## Gotcha
- `.card-ic` base is a 44px bordered box used only by these cards. The `.spot .card-ic`
  override resets it to a bare icon with `width:fit-content`, otherwise the icon centers.
- Design was reimplemented from public computed values, not pasted from the other site.
- `.spot-ring` border mask: `mask: ... content-box, ...; mask-composite: exclude` is the
  correct order. Writing `mask: ... content-box, ... exclude` puts `exclude` on the second
  layer, computed as `add, exclude`, and the 256px accent gradient fills the whole card
  on hover instead of showing a 1px ring.
- Cards are wrapped in `.rv` (reveal) so the tilt can write an inline transform on `.spot`
  without fighting the reveal transition. Tilt is 4deg, spring k=180 / damping=20; the
  spotlight starts and resets at `-1000px -1000px`, matching the reference build.
