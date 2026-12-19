# Footer wordmark — exact mikedev color, opacity and tickle (2026-11-03)

Related: [[project]] · [[decisions]]

## What changed
- 2026-12-18: the wordmark is no longer accent from the start. `.big` base
  color is idle `#292524` (stone-800); `.big span:hover` is `#e7e5e4`
  (stone-200); `.big span.poked` is `var(--acc)` (`#d4fd73`). Each nudged
  letter turns accent and stays; when every letter is poked the whole word
  is fully colored (same moment `secret('wordmark')` fires).
- CSS version bumped in `partials/head.php` to `style.css?v=20261218b`.
- Persistence: on load `main.js` reads `localStorage['edsiel-secrets']`; if it
  contains `wordmark` (all letters were nudged before), every letter gets the
  `poked` class at once, so the word stays fully colored and `secret()` is not
  re-fired (`announced=true`). New visitors or those who have not found it yet
  stay idle (no `.poked`). `main.js` version bumped in `partials/footer.php` to
  `main.js?v=20261218a`. Partial per-letter pokes are not saved.
- Earlier (2026-11-03): base color was set to accent `#d4fd73` (`--acc`) at
  opacity `1`; the old `.14` white tint is gone. `.big span` keeps a `500ms`
  color/opacity transition with `cubic-bezier(.4,0,.2,1)`, matching Tailwind
  `transition-colors duration-500`.

## Reference values (mikedev.site, measured)
- Accent: `rgb(212 253 115)` = `#d4fd73`. No alpha, wordmark opacity `1`.
- Idle letter: `rgb(41 37 36)` (`text-stone-800`, `#292524`).
- Hover letter: `rgb(231 229 228)` (`text-stone-200`, `#e7e5e4`).
- Poked letter: `rgb(212 253 115)` (`text-primary`); stays accent per letter.
- Poke: `y 0% → -28% → 0%`, `rotate 0 → random ±12° → 0`,
  `scaleY 1 → 1.08 → .94 → 1`, `600ms`, `cubic-bezier(.22,1,.36,1)`.
- All letters poked fires `confetti({count:140})` plus the `wordmark` secret.
- The screenshot in the task is the all-poked state: accent at full opacity.

## Gotcha
- Do not put the `.14` opacity back on the container: opacity less than `1`
  fades the whole wordmark and prevents the letters from reaching the
  screenshot color. Opacity belongs on the captured state only in old code;
  the reference has no opacity rule at all.
- CSS is query-versioned in `partials/head.php`; bump it when the stylesheet changes.
