# Project section - exact mikedev scrollytelling (2026-11-06)

## Layout
- `#projects`: header `margin-bottom:40px`, grid `0.85fr / 1.15fr` with `64px` gap at `>=1024px`.
- Reference at 1440: article offset `362px` from section top, article `435.2x584.2`, preview `588.8x509.8`, browser radius `16px`.
- Header fix: `work-head-main` is `flex:1` with `max-width:42rem`; title is `48px/56px`; lead `16px/26px`.
- Reference title uses `text-wrap:balance` and an inline `.dim` tail. Both are required for the `Things I've designed,` / `built, and shipped.` line break.
- Article internals: meta `12px/16px`, title `48px/56px`, summary `18px/24.75px`, tags `12px/16px`, actions `44px`.

## Mobile inline preview
- Reference shows a static `.work-inline` preview in each article below `1024px`.
- Structure: `.il-frame` (bar + screen) then `.il-phone` as a sibling, never inside the `overflow:hidden` frame.
- `.work-inline` margin-bottom is `32px`; phone is `bottom:-20px`, `right:12px`, width `22%`.

## Animation
- Auto-pan formula matches reference exactly: `-(1 - 0.625 * w/h) * 100`, duration `min(34, max(10, (720 * h / w) / 173))`.
- Real screenshot hover pauses the image only: `.shot-img:hover{animation-play-state:paused}`.
- Phone anchors to `.work-preview`, not `.stage`; `.stage` is `position:static`.

## Adding a project
- Add a `projects` row (`sort_order` controls order), then mirror it in `fallback_projects()` and the `schema.sql` seed.
- Desktop preview uses `image`; phone overlay uses `image_mobile`. Paths are relative to the project root.
- Case study auto-resolves by slug from the title; add optional copy in `token('case.copy')` keyed by that slug.
- Renumber `num` for every project whose `sort_order` moves.

## Gotchas
- Do not move the phone back inside `.stage`, or `top:22%` becomes 22% of the browser instead of the preview.
- The mobile phone must stay outside `.il-frame`; the frame clips overflow.
- Global body line-height is `1.6`; reference small text needs explicit `16px` line-heights.
- Cache-bust `style.css` after project CSS changes.

## Validation
- `node verify/motion.mjs check`: `52 passed, 0 failed`.
- Project probe: section height `2826.9`, article offset `362`, article `584.2`, preview `509.8`, track `29`, note `16`.

[[contact-clone]] [[case-study-page]] [[decisions]]
