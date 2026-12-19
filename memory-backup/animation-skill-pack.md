---
name: animation-skill-pack
description: All portfolio animations packaged as 4 grouped global agent skills with 52 references (2026-12-13)
metadata:
  type: project
---

# Animation skill pack — 4 grouped global skills + 52 references (2026-12-13)

Related: [[project]] · [[decisions]] · [[skill-card-animation]]

## What changed
- Every animation in this portfolio (CSS keyframes, hover transitions, JS springs, canvas effects) was documented once per effect.
- Originally 52 individual skills; regrouped (user request) into 4 triggerable skills:
  - `motion-scroll`, `motion-hover`, `motion-entrance`, `motion-widgets` under `C:\Users\edsie\.agents\skills\`.
- Each group has a `SKILL.md` (frontmatter `name` + `description`, a table of contents, and rules) plus `references/motion-<effect>.md` with When to use / Recipe / Code / Source (`file:line` refs to this repo).
- 52 reference files total: scroll 10, hover 7, entrance 13, widgets 22.
- Uploaded to GitHub `xcell321/reviewer-harness` as `skills/frontend/motion-{scroll,hover,entrance,widgets}/SKILL.md` (commit `b107714`). The 52 references are inlined into each SKILL.md because the harness only installs the SKILL.md file; they are bundled but not enabled in `harness.config.json`.

## Structure
- `motion-scroll/references/` — lenis, scroll-reveal (+pop), hero parallax, scrollytelling, timeline progress/year, marquee, screenshot pan, nav pill.
- `motion-hover/references/` — spring physics, card tilt, spotlight, skill hover card, toolkit drag, guestbook drag, hover micro-interactions.
- `motion-entrance/references/` — pop, palette, cert modal, lightbox, page-in, toasts, rise, hero lines, photo enter, badge spin, squiggle, hover hint, orbs.
- `motion-widgets/references/` — AI fab/messages/typing, confetti ×2, copy swap, CTA arrow, hand tracking, dot grid, like count/heart, reactions ×4, rotating word, accordion, card open, status ×2, tool chips, wordmark.

## Gotchas
- `motion-*` skill dirs are now 5: the 4 groups + the pre-existing `motion-design`. References are `.md`, not `SKILL.md`, so they are not loaded as skills.
- Skills are outside the repo; they are not part of the site build and need no PHP/lint run.
- A reference may say "see motion-spring-physics" — that file lives in `motion-hover/references/`.
- Reusable spring tunings live in `motion-hover/references/motion-spring-physics.md`; link there instead of re-deriving.
