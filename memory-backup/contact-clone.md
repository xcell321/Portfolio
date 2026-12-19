# Contact section — exact mikedev clone (2026-11-06)

## Layout
- `#contact` is a `1fr / 1.1fr` grid with `gap:80px` at `>=1024px`; stacks with `gap:48px` below.
- Reference grid at 1440: `1088px` wide, left `480px`, right card `528px`, card height `794px`, section height `1050px`.
- Left owns eyebrow, title, lead, availability, and a `448px` contact list.
- Right is a `rgba(255,255,255,.024)` card with `1px rgba(255,255,255,.06)` border, `16px` radius, `32px` padding.
- Form uses `gap:20px`; fields are `48px` tall, textarea `120px`, chips `36px`.
- Reference contact has email/phone copy buttons and a static "Based in" row; no social buttons.
- Copy button swaps copy icon for check for `1600ms`.
- Chips are buttons; need chips are multi-select, budget chips are single-select radios. Selected chips show a check and gain `20px` width.

## Animation
- Left and right columns use `.rv`: `700ms cubic-bezier(.22,1,.36,1)`, `translateY(16px) -> 0`, opacity `0 -> 1`.
- Left delay `0`; card delay `80ms` via `data-rvd="0.08"`.
- Reference section and card geometry were matched relative to section top after fixing the eyebrow number to `12px/16px`.

## Decisions
- Reference submit opens the mail app and stores nothing. JS intercepts `#contactForm` submit and builds a `mailto:` URL. The server POST handler remains as the no-JS fallback.
- Contact clock reuses the hero `Asia/Manila` clock; copy says Cebu City via `contact.now`.
- `contact.f_company`, `contact.f_need`, `contact.f_budget` were split so optional/pick-any hints render in stone-600.

## Gotchas
- `eyebrow()` outputs `.mono.acc`; contact needed `#contact .sec-eyebrow .mono{font-size:12px;line-height:16px;color:var(--acc)}`.
- Global `form`, `input`, `label`, and `.row2` styles still exist for the guestbook, so `.contact-form` must reset them.
- Chip widths differ a few pixels from the reference font metrics, but row wrapping matches.
- Cache-bust CSS/JS when changing contact styles/scripts.

## Validation
- `node verify/motion.mjs check`: `52 passed, 0 failed`.
- Contact probe: section `1050px`, grid `1088x794`, left `480`, card `528x794`; title/lead/availability/form/submit/note relative offsets match the reference.
- Interaction probe: need chip active width `85.8 -> 105.8`, budget single-select works, hidden values update, copy writes `edsielursal22@gmail.com`, no console errors.

[[case-study-page]] [[guestbook-wall]] [[decisions]]
