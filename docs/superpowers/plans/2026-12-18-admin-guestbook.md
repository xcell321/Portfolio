# Admin Guest-note Page Implementation Plan

**Goal:** Build a private `/portfolio/admin/` page where only Edsiel can log in by answering four personal questions, then delete one or all guestbook notes.
**Architecture:** A small standalone PHP page in `admin/` that reuses the existing PDO connection, CSRF helpers and rate limiting. Login checks all four normalized answers against one bcrypt hash stored in `admin_users` (username `edsiel`). Delete actions are POST + CSRF and redirect back to `./`. All DB work lives in `lib/admin.php` (no HTML).
**Tech Stack:** PHP 8, PDO/MySQL (`portfolio_db`), plain CSS, Node 24 (tests only), no new dependencies.
**Spec:** `docs/superpowers/specs/2026-12-18-admin-guestbook-design.md`
**Rollback anchor:** `fae5164`

## Global Constraints

- PHP 8, PDO via `config/db.local.php` + `lib/database.php`.
- Reuse `lib/http.php` (CSRF) and `lib/security.php` (rate limit, log).
- No new dependencies. No protected files touched.
- All queries use prepared statements.
- Answers are never stored in plain text in files or in the database.
- Every request without `$_SESSION['admin_id']` shows only the login form.
- All POST actions require `csrf_ok()`; missing/invalid → 403 `Forbidden` and nothing changes.
- Login attempts limited: 5 per 15 minutes per bucket `admin_login`; failures logged with `security_log`.
- Wrong answers show one generic message `Wrong answers` and never say which field was wrong.
- No change to the public homepage or guestbook.
- No project, timeline, or certificate editing.

## Review Focus

1. Answers typed with different case or extra spaces (`Edsiel `, `  VideoGames`) → still logs in (normalize = trim, lowercase, collapse inner spaces). Test: `verify_variation_true` (Task 1) + `login_case_space_variation` (Task 2).
2. A guest note containing HTML like `<script>alert(1)</script>` or `<b>` → shown as literal text in the admin list, never executes. Test: `note_escaped` (Task 3).
3. POST without a valid CSRF token (login, delete, delete_all) → 403 and nothing changes. Tests: `login_without_csrf_403` (Task 2), `delete_without_csrf_403` (Task 3), `delete_all_without_csrf_403` (Task 4).
4. Deleting a note id that does not exist (double submit / old tab) → still redirects, no error, list unchanged. Tests: `delete_missing_false` (Task 1), `delete_missing_id_harmless` (Task 3).
5. Direct visit without session, or after logout → login form only, no note text. Tests: `unauth_shows_login_only`, `logout_clears_session` (Task 2).

## File Structure

| File | Job |
| --- | --- |
| `lib/admin.php` (create) | Answer normalization + hash check, note list, delete one/all. No HTML. |
| `admin/index.php` (create) | Session guard, login/logout, delete actions, login screen and notes panel markup. |
| `admin/admin.css` (create) | Small dark theme matching the site (lime accent). |
| `verify/admin_lib_test.php` (create, CLI-only) | Tests for `lib/admin.php` inside a rolled-back DB transaction. |
| `verify/admin_e2e.mjs` (create) | HTTP tests against a running server; admin answers come from env vars. |
| `memory/admin-guestbook.md` (create, gitignored) | Memory note with links. |

Admin row for `edsiel` is seeded directly in the DB (no repo file).

---

## Task 1: Admin logic in `lib/admin.php`

**Files:**
- Create: `lib/admin.php`
- Test: `verify/admin_lib_test.php`

**Produces:**
- `admin_normalize(string $s): string` — trim, lowercase, collapse inner whitespace.
- `admin_answers_blob(array $answers): string` — keys `first`, `last`, `middle`, `likes`; normalized in that order, joined with `|`; missing keys count as `''`.
- `admin_verify_answers(?PDO $pdo, array $answers, string $username = 'edsiel'): bool` — `password_verify` of the blob against `admin_users.password_hash` for that username; false when no row.
- `admin_notes(?PDO $pdo): array` — rows `id, name, message, color, created_at`, newest first (`ORDER BY id DESC`).
- `admin_delete_note(?PDO $pdo, int $id): bool` — prepared delete; true when a row was removed.
- `admin_delete_all_notes(?PDO $pdo): int` — deletes all rows; returns rows removed.

- [ ] **Write the failing tests** in `verify/admin_lib_test.php`:
  - First line: `if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }`
  - Require `lib/helpers.php`, `lib/database.php`, `lib/admin.php`; `$pdo = db_connect();` fail if null.
  - Each test in a tiny `t($name, $cond)` helper that counts pass/fail.
  - `beginTransaction()` before tests, `rollBack()` at the end, then assert the existing `hi baby` note is still in `guestbook`.
  - Tests:
    - `normalize_case`: `admin_normalize("  Edsiel  ") === "edsiel"`.
    - `normalize_whitespace`: `admin_normalize("  Video   Games ") === "video games"`.
    - `blob_order`: `admin_answers_blob(['first'=>'Edsiel','last'=>'Ursal','middle'=>'Lumpayao','likes'=>'VideoGames']) === "edsiel|ursal|lumpayao|videogames"`; `admin_answers_blob([]) === "|||"`.
    - `verify_exact_true`: insert `admin_users(username='__test__', password_hash=password_hash(admin_answers_blob(['first'=>'Edsiel','last'=>'Ursal','middle'=>'Lumpayao','likes'=>'VideoGames']), PASSWORD_DEFAULT))`; `admin_verify_answers($pdo, ['first'=>'Edsiel','last'=>'Ursal','middle'=>'Lumpayao','likes'=>'VideoGames'], '__test__') === true`.
    - `verify_variation_true`: same with `' EDSIEL '`, `'ursal'`, `'  LUMPAYAO'`, `'videogames  '` → true.
    - `verify_wrong_false`: middle `'Other'` → false.
    - `verify_unknown_user_false`: `admin_verify_answers($pdo, [...], 'nobody') === false`.
    - `notes_newest_first`: insert test notes `<b>t1</b>` then `t2`; `admin_notes($pdo)[0]['id']` equals the second insert's id.
    - `delete_note_true`: `admin_delete_note($pdo, $id1) === true` and that id is gone from `admin_notes($pdo)`.
    - `delete_missing_false`: `admin_delete_note($pdo, 999999999) === false`.
    - `delete_all_count_and_empty`: `admin_delete_all_notes($pdo) >= 1` and `admin_notes($pdo) === []`.
    - `rollback_restores_existing`: after `rollBack()`, a query for `message = 'hi baby'` returns 1 row.
  - Print `<n> passed, <m> failed` and exit non-zero on failure.
- [ ] **Run it** to see it fail (missing `lib/admin.php`):
  `& "C:\xampp\php\php.exe" verify\admin_lib_test.php`
- [ ] **Implement `lib/admin.php`** with the exact signatures above.
- [ ] **Run tests** → expect `12 passed, 0 failed`; also `& "C:\xampp\php\php.exe" -l lib\admin.php` and `-l verify\admin_lib_test.php` → no syntax errors.
- [ ] **Commit**: `git add lib/admin.php verify/admin_lib_test.php; git commit -m "add admin guest-note logic"`.

---

## Task 2: Login page, session guard, logout, seed admin row

**Files:**
- Create: `admin/index.php` (login + logout only; notes panel comes in Task 3)
- Create: `admin/admin.css`
- Create: `verify/admin_e2e.mjs` (first 5 tests)
- Seed: `admin_users` row `username='edsiel'` (no repo file)

**Consumes:** `admin_normalize`, `admin_answers_blob`, `admin_verify_answers`.
**Produces:** route `/admin/` with login form (`first`, `last`, `middle`, `likes` inputs, `action=login`), session keys `admin_id` + `admin_user`, POST `action=logout`.

- [ ] **Seed the admin row** using a throwaway CLI script in `C:\Users\edsie\AppData\Local\Temp\opencode\seed-admin.php`: require `lib/helpers.php`, `lib/database.php`, `lib/admin.php`; read `ADMIN_FIRST`, `ADMIN_LAST`, `ADMIN_MIDDLE`, `ADMIN_LIKES` from `getenv`; `password_hash(admin_answers_blob([...]), PASSWORD_DEFAULT)`; upsert `username='edsiel'` in `admin_users` (insert, or update hash if the row exists). Set the env vars for that one command and clear them after. Verify: `SELECT username, LEFT(password_hash,4) FROM admin_users` → `edsiel`, `$2y$` (or `$argon2id$`), and `password_verify` of the blob returns true. Plain answers never written to files.
- [ ] **Write failing e2e tests** in `verify/admin_e2e.mjs`:
  - Usage: `node verify/admin_e2e.mjs http://127.0.0.1:8099/admin/`; answers from `process.env.ADMIN_FIRST/ADMIN_LAST/ADMIN_MIDDLE/ADMIN_LIKES` (exit with a clear message if missing).
  - Tiny helpers: cookie jar from `headers.getSetCookie()`; `getCsrf(html)` matching `name="csrf" value="([a-f0-9]+)"`; POST form helper with `redirect: 'manual'`; `t(name, cond)` counter; final `<n> passed, <m> failed` and exit code.
  - Tests:
    - `unauth_shows_login_only`: GET admin URL → 200, body has `name="first"` and `name="middle"`, body lacks `action" value="delete` / `Delete all`.
    - `login_without_csrf_403`: POST `action=login` with correct answers but no `csrf` → 403, no session cookie, login form still the only thing shown.
    - `wrong_answers_rejected`: fresh GET → csrf; POST `action=login` with 3 right answers and middle `nope` → 401, body contains `Wrong answers`, no note list.
    - `login_case_space_variation`: fresh GET → csrf; POST `action=login` with answers upper-cased and padded (`' ' . strtoupper(a) . '  '`) → 302 with `Location`, session cookie; GET admin with cookie → 200, contains `Admin · Guest notes` and `value="logout"`.
    - `logout_clears_session`: logged in, POST `action=logout` with csrf → 302; GET admin with old cookie → login form only (`name="first"`, no `Admin · Guest notes`).
  - Run: expect fail (page missing).
- [ ] **Implement `admin/index.php`**:
  - Requires `lib/helpers.php`, `lib/database.php`, `lib/admin.php`; calls `csrf_start()`; `$pdo = db_connect();`.
  - POST only:
    - `action=login`: `csrf_ok()` false → 403 `Forbidden`; `!rate_limit('admin_login', 5, 900)` → 429 with error `Too many tries. Wait 15 minutes.`; `admin_verify_answers($pdo, ['first'=>...,'last'=>...,'middle'=>...,'likes'=>...])` true → `session_regenerate_id(true)`, `$_SESSION['admin_id'] = 1`, `$_SESSION['admin_user'] = 'edsiel'`, `header('Location: ./'); exit;`; false → `security_log('admin_login_fail')`, 401, `$error = 'Wrong answers'`.
    - `action=logout` while logged in and `csrf_ok()` → clear `$_SESSION`, expire the session cookie, `session_destroy()`, `header('Location: ./'); exit;`; bad CSRF → 403.
  - `$logged = !empty($_SESSION['admin_id']);`
  - Logged view: heading `Admin · Guest notes`, POST logout form (`action=logout` + `csrf_field()`), placeholder `<ul class="notes">` for Task 3.
  - Login view: `<meta name="robots" content="noindex">`, `<link rel="stylesheet" href="admin.css">`, `<form method="POST">` with `action=login`, `csrf_field()`, four text inputs named `first`, `last`, `middle`, `likes` (labels `First name`, `Last name`, `Middle name`, `What you like playing`), button `Log in`, error paragraph escaped with `e()`.
  - Unauthenticated requests never call `admin_notes()`.
- [ ] **Implement `admin/admin.css`**: dark background matching the site (`#0e100e`-ish), light text, lime accent (`#c8f169`-ish) button, card style for notes, form rows, small size.
- [ ] **Run e2e**: start `& "C:\xampp\php\php.exe" -S 127.0.0.1:8099 -t C:\xampp\htdocs\portfolio` (hidden window), run `node verify\admin_e2e.mjs http://127.0.0.1:8099/admin/` with `ADMIN_*` env set → expect `5 passed, 0 failed`. Stop the server. If rate limit trips from reruns: `Remove-Item "$env:TEMP\portfolio_rate\admin_login_*"`.
- [ ] **Lint**: `php -l` on `admin/index.php`; `git status --short` shows only intended files.
- [ ] **Commit**: `git add admin/index.php admin/admin.css verify/admin_e2e.mjs; git commit -m "add admin login page"`.

---

## Task 3: Notes list + Delete one note

**Files:**
- Modify: `admin/index.php`
- Modify: `verify/admin_e2e.mjs`

**Consumes:** `admin_notes`, `admin_delete_note`, existing login/session.
**Produces:** each note in `<li class="note-row" data-id="<int>">`; POST `action=delete` with `id`; note count text.

- [ ] **Add failing e2e tests** to `verify/admin_e2e.mjs` (reuse login helper):
  - Helper `createTestNote(token)` posts to `../index.php`: GET public page for csrf, then POST `csrf`, `gmsg` = `e2e <b>bold</b> <script>alert(1)</script> ${token}`, `gname` = `e2e-test`, `gcolor` = `lime`, `website` = ``, `gbook` = `` (this is the public guestbook form).
  - `note_escaped`: after creating the note and logging in, GET admin page → body contains `&lt;b&gt;e2e&lt;/b&gt;` and `&lt;script&gt;` and does NOT contain raw `<script>alert(1)</script>`.
  - `delete_without_csrf_403`: POST `action=delete` with that note's `id` (from `data-id` of the `li` containing the token) and no csrf → 403; GET admin still shows the token.
  - `delete_removes_only_that_note`: POST `action=delete` with csrf + that id → 302; GET admin → test token gone, `hi baby` still present.
  - `delete_missing_id_harmless`: POST `action=delete` with csrf + `id=999999999` → 302; GET admin → no error, `hi baby` still present.
  - Run → expect fail (no delete action yet).
- [ ] **Implement in `admin/index.php`** (logged-in only):
  - `$notes = admin_notes($pdo);` count text `<n> note` / `<n> notes`.
  - Each note: `<li class="note-row" data-id="<?=(int)$n['id']?>">` with message `nl2br(e($n['message']))`, meta `— <name or Anonymous> · <M j date> · <color>`, and a Delete form: POST, `csrf_field()`, `<input type="hidden" name="action" value="delete">`, `<input type="hidden" name="id" value="...">`, button `Delete`, `onsubmit="return confirm('Delete this note?')"`.
  - Empty state: `No notes yet.` when count is 0.
  - POST `action=delete` (only when logged in): `csrf_ok()` false → 403 `Forbidden`; `admin_delete_note($pdo, (int)($_POST['id'] ?? 0))`; `header('Location: ./'); exit;` regardless of result.
  - POST `action=delete` when not logged in: do nothing, show login form.
- [ ] **CSS**: add `.note-row`, `.note-text`, `.note-meta`, `.note-row form` button styles to `admin/admin.css`.
- [ ] **Run e2e** → expect `9 passed, 0 failed`. Clean up the leftover test note if a test failed partway (delete the `e2e-test` row, keep `hi baby`). If rerunning within the rate window, clear `$env:TEMP\portfolio_rate\admin_login_*` and `gbook_*`. Stop server.
- [ ] **Lint + commit**: `php -l admin/index.php`; `git add admin/index.php admin/admin.css verify/admin_e2e.mjs; git commit -m "add admin guest-note delete"`.

---

## Task 4: Delete all notes + final checks + memory note

**Files:**
- Modify: `admin/index.php`
- Modify: `admin/admin.css`
- Modify: `verify/admin_e2e.mjs`
- Create (gitignored): `memory/admin-guestbook.md`

**Consumes:** `admin_delete_all_notes`.

- [ ] **Add failing e2e tests**:
  - `delete_all_button_present`: logged-in GET admin page contains `value="delete_all"` and text `Delete all notes`.
  - `delete_all_without_csrf_403`: POST `action=delete_all` with no csrf → 403; GET admin still shows `hi baby`. (Never run a successful delete_all against the real DB in e2e; that path is covered by `delete_all_count_and_empty` in the rolled-back lib test.)
  - Run → expect fail.
- [ ] **Implement in `admin/index.php`**: when logged in and count > 0, a POST form with `csrf_field()`, `action=delete_all`, button `Delete all notes`, `onsubmit="return confirm('Delete ALL notes?')"`. Handle POST `action=delete_all` (logged in): `csrf_ok()` false → 403 `Forbidden`; `admin_delete_all_notes($pdo)`; `header('Location: ./'); exit;`. Not logged in → ignore.
- [ ] **CSS**: `.danger` button style in `admin/admin.css`.
- [ ] **Run all checks**:
  - `& "C:\xampp\php\php.exe" -l lib\admin.php`, `admin\index.php`, `verify\admin_lib_test.php` → no syntax errors.
  - `& "C:\xampp\php\php.exe" verify\admin_lib_test.php` → `12 passed, 0 failed` (real `hi baby` note intact).
  - Start built-in server → `node verify\admin_e2e.mjs http://127.0.0.1:8099/admin/` with `ADMIN_*` env set → `11 passed, 0 failed`; then `node verify\motion.mjs check http://127.0.0.1:8099/index.php` → `58 passed, 0 failed` (1 skipped). Stop server.
  - Confirm `guestbook` still has the real note (`SELECT COUNT(*) FROM guestbook` → 1) and admin_users has exactly 1 row.
- [ ] **Write memory note** `memory/admin-guestbook.md`: admin at `/portfolio/admin/`, login = 4 answers hashed in `admin_users.password_hash` (username `edsiel`), delete actions POST+CSRF, e2e needs `ADMIN_*` env vars and clears `%TEMP%\portfolio_rate\admin_login_*` on reruns; links `[[guestbook-wall]]`, `[[app-security-hardening]]`, `[[project]]`.
- [ ] **Commit**: `git add admin/index.php admin/admin.css verify/admin_e2e.mjs; git commit -m "add admin delete-all notes"`.
- [ ] **Report** changed files + actual output of every check.
