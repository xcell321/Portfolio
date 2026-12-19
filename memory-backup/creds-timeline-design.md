# Credentials + journey - mikedev-style previews and scroll-spy (2026-10-28)

Related: [[project]] · [[about-cards-design]] · [[toolkit-drag-design]]

## What changed
- `partials/creds.php` now renders certificate preview cards + a fixed lightbox. The preview is a CSS "paper" (grid, accent emblem, org/date), not an image; clicking clones it into `#certModal`.
- `partials/journey.php` now has a sticky side ("You are reading" year + progress dots) and a scroll-spy timeline with a progress rail.
- `assets/js/main.js` adds two IIFEs: timeline scroll-spy/progress and certificate modal open/close/focus handling.
- `assets/css/style.css` adds `.journey-*`, `.tl-*`, `.cert-*`, and `.cert-modal*` styles; asset versions were bumped to `20261028d`.

## Gotchas
- Timeline active line is `Math.min(150, vh * .3)` (header-aware), not a viewport-center line; with the compact list, a center line made "2022" active while the whole timeline was visible.
- `.journey-side` only sticks if the right list is tall enough. `.tl-item` bottom padding is `46px` so the side can reach `top:112px` without being pushed by its grid containing block.
- Certificate modal locks body scroll and stops/starts Lenis; Escape returns focus to the triggering `.cert-thumb`.
- The preview is intentionally original CSS art, not Mike's certificate images. Reusing his real images would be a copyright problem.
- `get_certs()` DB rows have `emoji`, while fallback rows have `icon`; keep the existing `$c['icon'] ?? icon_for_emoji(...)` bridge.
