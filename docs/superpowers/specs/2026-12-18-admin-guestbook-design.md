# Admin guest-note page — design

Date: 2026-12-18
Status: awaiting approval

## Intent and why

The owner wants a private page to delete guestbook notes on his portfolio
(example: remove "hi baby" by eds) without opening phpMyAdmin. Only the owner
can use it. Guests can never see or use it.

## Goals

- Log in by answering four personal questions (first name, last name, middle
  name, what you like playing).
- See all guestbook notes, newest first.
- Delete one note, or delete all notes, with a confirmation.
- Log out.

## Non-goals

- No project, timeline, or certificate editing.
- No visitor accounts, signup, password change/reset UI, or note editing.
- No change to the public homepage or guestbook.

## Constraints

- PHP 8, PDO via `config/db.local.php` + `lib/database.php`.
- Reuse `lib/http.php` (CSRF) and `lib/security.php` (rate limit, log).
- No new dependencies. No protected files touched.
- All queries use prepared statements.

## Approaches considered

1. Separate `/portfolio/admin/` page — picked. Public page stays untouched.
2. Delete buttons on the public wall when logged in — mixes admin controls into
   what visitors see and makes the homepage depend on the admin session.

## Design

Files:

- `admin/index.php` — login screen, guard, notes list, delete actions.
- `admin/admin.css` — small dark theme matching the site (lime accent).

Auth:

- The login form asks four questions: first name, last name, middle name, and
  what you like playing.
- All four answers must match. Each answer is normalized (trim, lowercase,
  collapse spaces), combined in a fixed order, and checked with
  `password_verify` against one stored hash in `admin_users.password_hash`
  (one row, username `edsiel`). Answers are never stored in plain text in
  files or in the database.
- On success: `session_regenerate_id(true)` and store `admin_id` +
  `admin_user` in the session.
- Session cookie flags: httponly, samesite Lax, secure when HTTPS.
- Login attempts limited: 5 per 15 minutes per bucket `admin_login`; failures
  logged with `security_log`. Wrong answers always show one generic message
  ("Wrong answers") and never say which field was wrong.
- Every request checks `$_SESSION['admin_id']`; if missing, only the login form
  is shown. Logout clears the session and returns to the login form.

Actions (all POST, CSRF-checked, then redirect back):

- `action=delete` with note `id` → delete that one note.
- `action=delete_all` → delete every note.
- Notes listed via `SELECT id, name, message, color, created_at FROM guestbook
  ORDER BY id DESC`, with the note count shown.

Screen sketch:

```
Admin · Guest notes                                  [Logout]
12 notes
┌───────────────────────────────────────────────┐
│ "hi baby"                                      │
│ — eds · Nov 8 · lime                  [Delete] │
└───────────────────────────────────────────────┘
...
[Delete all notes]
```

Page has `<meta name="robots" content="noindex">`.

## Verification

- `php -l` on new files.
- Wrong login rejected; right login shows the notes list.
- Direct visit without session shows only the login form.
- A POST without a valid CSRF token is rejected.
- Delete one removes only that note; Delete all empties the table.
- Existing page check still passes (`node verify/motion.mjs check`).
