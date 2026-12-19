# Journey section - exact mikedev port (2026-11-03)

Related: [[creds-timeline-design]] · [[project]] · [[skill-card-animation]]

## What changed
- `partials/journey.php` now mirrors the reference layout: `journey-head` reveal wrapper, desktop-only "You are reading" year, `ol.tl` rows with 7rem/1fr grid, inline year dot, and `ul.tags` pills.
- `assets/css/style.css` timeline block uses the reference values: 1fr/1.6fr columns, 112px sticky side, 5rem/88px year stage, 1px rail at 70% accent, 7px knob, 12px/32px progress dots, 500ms active-state transitions.
- `assets/js/main.js` journey IIFE uses the reference IntersectionObserver band (`-45% 0px -50% 0px`), exit-up/enter-from-below year swap (clone + `.swap-out`), and list-based scroll progress (`start center` to `end center`) through the 120/30/.001 spring.
- `lib/content.php` fallback timeline carries the reference text and tags as default placeholders until the owner replaces them.

## Gotchas
- The year stage must stay `position:relative` with `overflow:hidden`; the incoming and outgoing spans are both `position:absolute`.
- `.journey-now` is hidden below 1024px on purpose - the reference only shows the year reader on desktop.
- `verify/motion.mjs` G8 looks for `.journey-now-year.swap`; keep that class on the incoming span with a `.5s` animation or the spec check fails.
- DB timeline table is empty in this environment, so the fallback rows are what the page renders.
