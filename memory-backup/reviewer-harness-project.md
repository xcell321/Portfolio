# reviewer-harness project entry (2026-11-07)

Added the reviewer-harness landing page to Selected work. Related: [[project]], [[decisions]].

## What changed

- **DB** (`portfolio_db.projects`) is the source of truth the site reads. Newest project is
  featured first; existing rows renumbered `02`–`05`.
- **Fallback** — `fallback_projects()` in `lib/content.php` mirrors the DB rows for when the
  DB is unreachable. Keep it in sync with the table.
- **Seed** — the `INSERT IGNORE INTO projects` block in `schema.sql` carries the same rows
  for fresh installs. Note the block now includes `long_desc`.
- **Case copy** — `case.copy['reviewer-harness']` in `config/tokens.php`; the key is the
  slug of the project title (`reviewer-harness`).

## Screenshots

Captured the live site with headless Chrome (CDP `Page.captureScreenshot`), saved as WebP.

- `assets/img/work/reviewer-harness.webp` — **full page**, 1280x10614, WebP q86 (~788 KB).
  The page hides sections with `.rv` until an IntersectionObserver adds `.rv-in`; before
  capturing, the script forces `document.querySelectorAll('.rv')` to `.rv-in`, otherwise
  half the sections come out blank.
- `assets/img/work/reviewer-harness-mobile.webp` — 500x1083 mobile hero. The phone frame
  uses `object-fit:cover` / `object-position:top`, so a taller mobile capture would only
  show the same top slice.

`getimagesize()` reads WebP fine, so the pan math in `partials/work.php` works unchanged.
The full-page image yields `--pan:-92.463%; --pan-duration:34s` (~289 px/s), the same
speed class as mikedev.site's Axion walkthrough (17.81s at ~263 px/s).

## Case study frame

`partials/case-study.php` now caps the inline walkthrough frame at `aspect-ratio:0.8`
(`$frameRatio`). Without the cap a 1280x10614 screenshot makes the case page ~10k px tall.
The frame crops to the top of the shot; the lightbox still scrolls the full image.
