# Security fixes (2026-10-28)

Related: [[app-security-hardening]] · [[php-security-update]] · [[project]]

## What changed
1. `like_voter_hash()` no longer trusts `X-Forwarded-For` from every client — only when
   `REMOTE_ADDR` is in `$trusted` (`127.0.0.1`, `::1`). Stops like-count spoofing.
2. Session cookie now sets `secure` when HTTPS is detected (`HTTPS` off/on or
   `X-Forwarded-Proto: https`). Plain `http://localhost` still works.
3. `api_chat.php` sends the Gemini key via `x-goog-api-key` header instead of `?key=` in
   the URL (keeps it out of access/proxy logs). Key should still be rotated once.
4. `api_chat.php` now rejects non-POST (405), blocks cross-site POSTs via
   `same_origin_post()` (403), and rate limits per IP: 30 / 10 min + 3 / 10 s (429).
5. `index.php` caps contact/guestbook inputs (`mb_substr`), validates email with
   `filter_var(..., FILTER_VALIDATE_EMAIL)`, and applies a 30 s session cooldown
   (`$_SESSION['last_contact']`, `$_SESSION['last_gbook']`).

## New helper
- `lib/helpers.php` → `rate_limit(string $bucket, int $max, int $window): bool`
  File-based, `flock`-guarded, keyed by bucket + `REMOTE_ADDR`, stored in
  `sys_get_temp_dir()/portfolio_rate/`. Fails open if the dir/file cannot be opened.

## Validation
- `php -l` clean on `lib/content.php`, `lib/helpers.php`, `api_chat.php`, `index.php`.
- Smoke (PHP built-in server on 127.0.0.1:8099):
  - no-CSRF contact/guestbook → 403
  - `X-Forwarded-Proto: https` → cookie has `secure`
  - `GET api_chat.php` → 405; evil Origin → 403; 4th rapid POST → 429
  - `api_like.php` GET → `{"total":0,"liked":false}`
  - no Fatal/Warning/Deprecated in the server log
- CLI hash check: untrusted XFF ignored = YES; trusted proxy uses XFF = YES.
- DB was not running during the smoke test, so DB writes were not exercised.

## Gotchas
- Behind a real reverse proxy, add its IP to `$trusted` in `lib/content.php`
  (and optionally use `X-Forwarded-Proto`, already handled).
- Chat rate-limit files live in the system temp dir; they auto-expire by window.
- The 30 s form cooldown is session-based. A bot that drops cookies still needs a
  fresh CSRF token per POST, so it slows spam but is not a hard limit.
