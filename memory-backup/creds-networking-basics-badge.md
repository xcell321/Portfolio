# Credentials — Networking Basics badge + certificate preview (2026-12-11)

Related: [[creds-timeline-design]] · [[project]] · [[decisions]]

## What changed
- `get_certs()` fallback's first row is now the real Cisco Networking Academy credential: title `Networking Basics`, date `Dec 2026`, public Credly `verify_url`, and `image` = a rendered PNG of the certificate.
- Assets: `assets/certs/networking-basics-certificate.pdf` (source) + `assets/certs/networking-basics-certificate.png` (rendered page 1, 1860×1260).
- `partials/creds.php` shows the certificate image in the card; clicking it opens the existing `#certModal` lightbox (image + org/date/title + "Verify on Credly").
- The modal shows the certificate itself at its native 930/630 ratio with a 20px radius; the dark panel is transparent so no letterbox. Mobile stacks cert + copy; desktop puts copy beside it. Card uses `cert-thumb--img` (aspect 930/630) so it has no letterbox either.
- `assets/js/main.js` modal `open()` now clones any `.cert-paper, img` and hides the verify button when there is no URL. Asset version bumped in `partials/footer.php`.
- No "View certificate (PDF)" link — the certificate is displayed inline instead.

## Gotchas
- Credly earner URLs (`/earner/earned/badge/<id>`) need a login; the shareable public URL is `/badges/<id>/public_url` (verified: renders "Networking Basics - Credly").
- `certificates` DB table is empty locally, so `get_certs()` returns the fallback array. DB rows have no `image` column yet; add one before seeding.
- The PDF text uses a custom glyph encoding; it was rendered to PNG with `pypdfium2` (installed to a temp target, not the project).
- `.cert-thumb img` CSS is `object-fit:cover`; the cert image overrides to `contain` inline so the full certificate stays visible.
