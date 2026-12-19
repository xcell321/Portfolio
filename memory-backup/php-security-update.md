# Stack security update — PHP 8.5.12 / Apache 2.4.69 / MariaDB 11.4.7 / phpMyAdmin 5.2.3 (2026-10-24)

Related: [[project]]

## Final versions running
- PHP **8.5.12** (ZTS VS17 x64) + OpenSSL **3.5.9** — fixes PHP2Shell CVE-2026-109618/109619
- Apache **2.4.69** (Apache Lounge VS18)
- MariaDB **11.4.7** (was 10.4.32; upgraded in place with `mariadb-upgrade`, exit 0)
- phpMyAdmin **5.2.3** (sha256 verified vs phpmyadmin.net)

## Method (repeatable)
- PHP: robocopy overlay of official `php-8.5.12-Win32-vs17-x64.zip` onto `C:\xampp\php` (keeps `php.ini`, PEAR). Dual-mirror SHA-256 match used (php.net ships no .sha256 files).
- Apache: robocopy overlay of `httpd-2.4.69-261002-Win64-VS18.zip` onto `C:\xampp\apache` with **`/XD conf logs`** (protects XAMPP config).
- MariaDB: robocopy overlay of `mariadb-11.4.7-winx64.zip` onto `C:\xampp\mysql` with **`/XD data /XF my.ini`**; then `mariadb-upgrade -u root`.
  - Gotcha: 11.x refuses to start if the datadir was not cleanly shut down by 10.4 ("Upgrade after a crash is not supported") — must run old 10.4 from backup, `mysqladmin shutdown`, then start 11.4.
- phpMyAdmin: robocopy overlay (keeps `config.inc.php`).

## Custom fixes that must survive future updates
1. `httpd-xampp.conf` LoadFile additions: `libssh2.dll`, `brotlicommon.dll`, `brotlidec.dll` (php_curl deps live in `php\`, not `apache\bin\`).
2. `apache\bin` DLL sync (brotlicommon / libcrypto / libssl) was needed for 8.2.35→8.5.12; Apache 2.4.69's own overlay replaced them with its OpenSSL 3.5.9 pair and validation still passed.
3. SSL cert: 2048-bit, CN=localhost, SAN localhost+www.example.com, valid to 2036 (OpenSSL 3.5 rejects old 1024-bit "ee key too small").
4. `my.ini` line 36: `key_buffer` → `key_buffer_size` (removes MariaDB 11.x deprecation note).

## Advisories covered (as of 2026-10-24)
- CVE-2026-109618 / CVE-2026-109619 (php2shell, CVSS 9.2, CISA alert 2026-10-21) — **fixed** by 8.5.12
- CVE-2026-14355 (AES-WRAP-PAD, fixed 8.5.8), CVE-2026-6722 (SOAP UAF, fixed 8.5.6), CVE-2026-17544 (bccomp OOB, fixed 8.5.9) — all **fixed** by 8.5.12
- CVE-2026-115560 (disclosed 2026-10-23) — **NO upstream fix yet** (PHP says unlikely risk, no out-of-band release). Mitigation applied: `session.upload_progress.enabled = 0` in `php.ini` (backup `php.ini.bak-20261024`). Revert/keep after next regular PHP bugfix release ships a fix.

## Backups (rollback)
- `C:\xampp\php.bak-8.2.12\`, `C:\xampp\php.bak-8.2.35\`
- `C:\xampp\apache.bak-2.4.58\`
- `C:\xampp\mysql.bak-10.4.32\` + `C:\xampp\mysql\data.bak-10.4.32\` (193MB datadir copy)
- `C:\xampp\phpMyAdmin.bak-5.2.1\`
- `C:\xampp\apache\conf\extra\httpd-xampp.conf.bak-20261024`
- `C:\xampp\apache\bin\*.bak-20261024`, `C:\xampp\apache\conf\ssl.crt|ssl.key\*.bak-20261024`

## Validation (2026-10-24)
- `AH00455: Apache/2.4.69 (Win64) OpenSSL/3.5.9 PHP/8.5.12` — clean boot, no PHP warnings
- `SELECT VERSION()` = 11.4.7-MariaDB; `portfolio_db.projects` = 4 rows; MariaDB boot log clean
- `/portfolio/` 200, 0 fatals; `api_like` → `{"total":1,"liked":false}`; phpMyAdmin 200; `https://localhost` → 302
- curl functional: HTTPS 200 to php.net

## Still open (NOT done)
- No published checksum for Apache Lounge / MariaDB zip (user explicitly approved downloading without); GPG `.asc` not verifiable (gpg not installed).
- App-level hardening not done: default `admin/admin123` in `schema.sql`, CSRF tokens, XSS audit of guestbook/messages output.
- XAMPP Control Panel still reports old component metadata; actual binaries are updated.

## Support runway
PHP 8.5 → security until Dec 2029. Re-check for advisories periodically; re-read "Custom fixes" before any future swap.
