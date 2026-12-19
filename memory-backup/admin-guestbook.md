# Admin guestbook page (2026-12-18)

Owner-only page at `/portfolio/admin/` (`admin/index.php` + `admin/admin.css`) to list and delete guest notes.

- Login: four answers — first name, last name, middle name, what you like playing — all normalized (trim, lowercase, collapse spaces) and checked together with `password_verify` against one bcrypt hash in `admin_users.password_hash` (username `edsiel`). No password; answers are never stored plaintext. Related: [[app-security-hardening]].
- Logic lives in `lib/admin.php`: `admin_normalize`, `admin_answers_blob`, `admin_verify_answers`, `admin_notes`, `admin_delete_note`, `admin_delete_all_notes`.
- Actions are POST + CSRF (`action=login|logout|delete|delete_all`); login limited 5 per 15 min bucket `admin_login`; wrong answers → 401 generic "Wrong answers". Notes list escapes with `e()` + `nl2br`.
- Tests: `verify/admin_lib_test.php` (CLI, DB changes rolled back to keep the real note) and `verify/admin_e2e.mjs` (needs `ADMIN_FIRST/LAST/MIDDLE/LIKES` env vars; clear `%TEMP%\portfolio_rate\admin_login_*` and `gbook_*` between reruns). Delete-all success is proven only in the rolled-back lib test — never run it against the real DB in e2e. Related: [[guestbook-wall]].
- Extension for more admin tools: [[project]].
