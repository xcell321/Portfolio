# App security hardening (2026-10-24)

Related: [[project]] · [[decisions]] · [[php-security-update]]

## What changed
1. **CSRF on forms** — `lib/helpers.php` gained `csrf_start()`, `csrf_token()`, `csrf_field()`, `csrf_ok()`.
   - `index.php` starts the session once (before output) and rejects contact/guestbook POSTs without a valid token (403, nothing saved).
   - Tokens rendered in `partials/contact.php` and `partials/guestbook.php`.
   - Session cookie: `HttpOnly`, `SameSite=Lax`, `path=/`.
2. **Same-origin guard on JSON APIs** — `same_origin_post()` checks `Sec-Fetch-Site`, then `Origin` vs `HTTP_HOST`.
   - `api_like.php` (POST only) and `api_react.php` (POST only) return 403 for cross-site callers. GET stays open (read-only).
   - Header-less clients (curl) still pass — they are not CSRF-able.
3. **Default admin removed** — `schema.sql` no longer inserts `admin/admin123` (the hash was invalid bcrypt anyway: 62 chars, `password_verify()` false). Live row deleted from `portfolio_db.admin_users`. No login code exists in this repo; create an admin explicitly when one is added.

## Verified (actual output)
- `php -l` clean on all 6 changed PHP files.
- GET `/portfolio/` → 200, 2 CSRF fields, `Set-Cookie: ... HttpOnly; SameSite=Lax`, 0 fatals.
- POST contact/guestbook **without** token → 403, DB row count unchanged.
- POST **with** token → contact 200 ("Thanks …"), guestbook 302 + row inserted (test rows deleted after).
- `api_like` GET → `{"total":1,"liked":false}`; POST `Origin: evil` → 403; `Sec-Fetch-Site: cross-site` → 403.
- `api_react` poll same-origin / no headers → `{"ok":true,...}`; evil Origin → 403.
- Apache error log clean after changes.

## Do not touch / gotchas
- `csrf_start()` must run before any output in `index.php` or the session cookie/token is not persisted.
- Do not remove `csrf_field()` from forms; POSTs will 403 silently.
- If an admin panel is added later: never ship a default password; generate with `password_hash()`, store hash only.

## Known findings (not changed)
- `partials/contact.php` note says "Nothing is stored on this site", but `save_message()` writes to `portfolio_db.messages`. Text vs behaviour mismatch — decide which one is true.
- `messages` has no length caps / rate limiting; guestbook neither. Consider moderation limits later.
- `$mock`/partials already escape all DB output with `e()` — no XSS found in current render paths.
