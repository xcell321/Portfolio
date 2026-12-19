---
name: skill-card-animation
description: Skill word hover animation - exact mikedev dimming, card scale/rotate and pointer spring (2026-11-03)
metadata:
  type: project
---

# Skill word hover animation - exact mikedev port (2026-11-03)

Related: [[about-cards-design]] · [[project]] · [[decisions]]

## What changed
- `.sk-word` no longer lifts. Hover/pin only changes color: hovered or pinned word `var(--acc)`, every sibling `#44403c` (stone-700), separators `#292524` (stone-800), all `.3s` on `cubic-bezier(.4,0,.2,1)`. Pinned word gets a 2px accent underline at `.18em` offset.
- `.sk-tip` ("ask me about this one") is visible from `640px` up and only changes color with the active word; no hover-only fade.
- `.sk-card` enters `opacity 0 / scale .92 / rotate -2deg -> opacity 1 / scale 1 / rotate 0` over `.22s` and exits to `scale .92 / rotate +2deg`; origin is top-left.
- Card follows the pointer through two springs: `1000/100` on fine hover pointers, `420/36/.6` on touch. Values live in `MOTION.skill`.
- Moving between words swaps the card body with a `.15s` exit `y:-4px` then enter `y:4px -> 0`; the outer card stays mounted.

## Gotchas
- Placement uses `card.offsetWidth/offsetHeight` (layout size), not `getBoundingClientRect()`, because the entrance scale shrinks the painted rect while `left/top` math is running.
- Use individual `translate` for pointer position and `scale`/`rotate` for the entrance so the two animations do not overwrite each other.
- The reference card exits `scale .92 / rotate +2deg`; `verify/motion.mjs` S2b now asserts the real `.22s` entrance instead of the old "mounts in one frame" assumption.
- Pin keeps the card open while the pointer is still over the word; it closes after the pointer leaves and the 120ms hover-intent delay.
