# Case study page - mikedev project port (2026-11-04)

Related: [[project]] · [[guestbook-wall]] · [[journey-exact-port]] · [[decisions]]

## What changed
- `case-study.php` is the thin controller: resolves `?p=<slug>` (or `?id=`) against `get_projects()`, sets the next project, and 404s cleanly.
- `partials/case-study.php` mirrors the reference: All work, Case study eyebrow, 60px display title, tagline, primary visit button, 3-column meta, overview, built-with chips, walkthrough card, next-project surface.
- `assets/js/case-study.js` owns the walkthrough lightbox: body lock, Lenis stop/start, Escape, focus return, 250ms fade/12px entrance.
- `assets/css/style.css` adds the `.case-*` block, including the fixed lightbox bar. The 0.4s page fade remains as a fallback only; browsers with view transitions disable it.
- `partials/work.php` "Read case study" now links to `case-study.php?p=<slug>` instead of `case_url`.
- `partials/head.php` accepts `$page_title`, `$page_desc`, `$hero_active`, `$show_header`, and `$home`; `partials/footer.php` uses `$home` for anchors and command-palette navigation.
- The case page hides the site header (`$show_header = false`), includes `partials/reactions.php` for the `Just you here` badge + React bar, and hides the AI widget with `.case-main ~ .ai-widget{display:none}`.
- `config/tokens.php` owns all case-study copy plus `case.copy` overrides keyed by project slug.

## Gotchas
- The site CSS has `section{padding:128px 0}`; case sections need `.case-main section{padding:0}` or the page doubles its vertical spacing.
- Reference case main starts at 40px mobile / 56px desktop, not under the 108px fixed header. Reference title line-height is 68px at 60px (`1.1333`), not `1.05`.
- Reference has no site header, no AI widget, but does have the footer. Do not re-add the header globally just for the case page.
- The footer services marquee script runs on every page; guard `#mq` or the case page logs a null `innerHTML` error.
- Footer now carries the reference bottom row: `.pill.like#likePillFoot`, `#likeLabelFoot`, and a `#top` back-to-top link. `paintLiked`/`heartSpring` include the footer pill too.
- Work links and the controller both slugify titles with `/[^a-z0-9]+/i`; change both if the URL scheme changes.
- The walkthrough card gets its aspect ratio from the real image dimensions. Projects without a screenshot render the empty card, so the page never breaks.
- The lightbox uses `data-lenis-prevent`; Lenis is stopped while open, and native overflow handles the long screenshot.
- Built-with icons use the same devicons CDN paths as the reference; unknown tags fall back to `icon('code')`.
- Page-to-page navigation uses cross-document View Transitions (`@view-transition{navigation:auto}`), not a fetch/swap SPA. The old page stays visible until the next document is ready, so `Read case study` no longer flashes a blank case first frame. Keep `.case-main{animation:none}` behind `@supports (view-transition-name:none)`, otherwise Chrome fades twice.
- Local XAMPP MySQL binds only `::1`; `config/db.local.php` must use `'host' => 'localhost'`, not `127.0.0.1`. With `127.0.0.1` every PHP page stalls ~2s on the failed connect, which makes the view transition look late even though the transition itself is correct.
