# Guestbook wall - exact mikedev port (2026-11-04)

Related: [[project]] · [[decisions]] · [[skill-card-animation]]

## What changed
- `partials/guestbook.php` now follows the reference: `gb-head` section header, paper `gb-form` with pushpin, five `gb-chip` color radios, `gb-count`, honeypot, and a server-rendered `ul.gb-wall` of `.guest.rv-pop` notes.
- Notes render the real DB rows: message in Caveat, `data-paper` color, tape strip, relative `time` with an ISO `datetime`.
- The wall shows one page (token `guest.page`, default 12) and hides the rest; `.gb-more` reveals another page at a time.
- `assets/css/style.css` uses the reference measurements: 18rem form / 1fr wall with 40px gap, 112px sticky form, 20px masonry gap, 1/2/3 columns at 0/640/1280, 24px chips, 20px note padding + 24px top, 1.45rem note text.
- `assets/js/main.js` drives the counter, paper repaint, submit busy label, show-more; the guestbook like button shares the existing like API/state with the hero pill.
- `verify/motion.mjs` G9 regex fixed: it required "just now ago" before, so "just now" could never pass.

## Gotchas
- The `guestbook` table needs the `color` column. This install was missing it; run the `ALTER TABLE` from `schema.sql` or saves fail silently.
- `.gb-wall .guest[hidden]{display:none}` must stay: the author `display:block` rule otherwise beats the UA `[hidden]` rule.
- `.gb-note` note rotation uses `--note-rot`; `.gb-wall .guest.vis` keeps it while the base `.rv-pop` entrance starts at -3deg.
