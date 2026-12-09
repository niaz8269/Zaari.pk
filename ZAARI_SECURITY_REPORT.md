# ZAARI — Security re-audit (Step G)

Date: 2026-12-10. Scope: everything added since the first audit (redirect manager, analytics, responsive images, SEO fields, brand pages, status/preview/duplicate/reorder, journal categories, review replies and reports, abandoned-cart email, music upload, showroom layouts/lighting/preview) plus the live server and backups. This is a code and configuration review with automated tests. **It is not a penetration test**, and nothing here replaces one.

## Method
- Probed the live site read-only (exposed files, directory listings, headers, error pages, HTTP→HTTPS).
- Read the live environment flags (`APP_DEBUG`, `APP_ENV`, session and log settings) and file permissions on the server. No secret values were read or printed.
- Listed every route and checked guards: all state-changing public routes are rate-limited; all admin routes sit behind sign-in + staff role + a per-area permission.
- Reviewed every file-upload path, every raw-SQL use, every unescaped (`{!! !!}`) output.
- Ran the HTML cleaner against 15 classic script-injection payloads.
- Dependency advisories: `npm audit` (0 vulnerabilities) and `composer audit --locked` on the server (no advisories).
- New automated tests: `tests/Feature/StepG/SecurityTest.php` (14 tests, including "every admin page refuses visitors and customers").

## Findings and what was done
| # | Finding | Severity | Status |
|---|---|---|---|
| 1 | **Error pages (404 and similar) carried none of the security headers** (the header filter only ran on matched routes) | Medium | Fixed: now global |
| 2 | **`.env` was world-readable on the server (permission 664)** | Medium | Fix applied at deploy (600), verified the site still runs |
| 3 | **Backup folder and files world-readable (644), including two old `.env` copies with mail settings** | Medium | Fix applied at deploy (folder 700, files 600) |
| 4 | Uploaded files had no "never run as a program" guard (they are named and typed by the server, so not exploitable today; this is defence in depth) | Low | Fixed: `.htaccess` refuses `.php`-like names under `/uploads`, incl. double extensions |
| 5 | Laravel's built-in `storage/{path}` file route was on although unused | Low | Fixed: switched off |
| 6 | Canonical-URL field accepted `ftp://` addresses (not scripts, but pointless) | Low | Fixed: http/https only |
| 7 | No Content-Security-Policy | Low | Partly fixed: added the directives that cannot break pages (no plugins, no injected `<base>`, forms only to this site, framing only by this site). A full script policy is **open** (see below) |
| 8 | Old install zips (`zaari-app.zip`, `zaari-vendor.zip`) sit in the hosting home folder, world-readable | Low | Permission tightened to 600 at deploy; **deleting them is your call** |

## Checked and found sound
- Live: `.env`, `.git`, `vendor`, `artisan`, logs, `composer.*` return 403/404; directory listings are off; `APP_DEBUG=false`, `APP_ENV=production`; HTTP redirects to HTTPS; HSTS, `nosniff`, frame and referrer policies present; cookies are `Secure`, `HttpOnly`, `SameSite=Lax`; error pages show no stack traces.
- Authorization: all 19 unguarded POST/PUT routes are public customer actions with rate limits (login, register, cart, checkout, forms, webhook). The WhatsApp webhook verifies the HMAC signature. Admin resource screens check the area permission inside the controller. The staff role is refused on content, settings, reviews, redirects and showroom screens (tested); a manager is refused on settings, staff users and the activity log (tested).
- Injection: all raw SQL uses constants or bound values. No `eval`, `exec`, `unserialize` or request-wide mass assignment. Staff HTML is cleaned by an allow-list (all 15 payloads neutralised). Review text, replies, report notes and the admin search preview are escaped.
- Uploads: customer payment proofs, return photos and purchase documents go to the private disk; public images are re-encoded by GD (metadata stripped), types come from file content not the client's name; music and 3D models get random names; `.gltf` (can reference outside files) is refused.
- Signed links (marketing unsubscribe) reject forged and unsigned requests; a signature for one account does not work for another (tested).
- Review reports store a hash, never an IP address, and are limited to one per person per review plus a request rate limit (tested).
- Preview routes: staff-only (permission checked), never cached, `noindex`, and the showroom `?preview=1` does nothing for visitors or for staff without the showroom permission (tested).

## Backup and restore test
- **Backup completeness (checked):** the latest database dump finished cleanly ("Dump completed") and contains all 71 tables, the same number as the live database. The latest code backup lists 965 files including the environment file and 165 uploaded images (vendor and node_modules are excluded on purpose; they are rebuilt with `composer install`).
- **A real restore into a scratch database could not be done from here.** The hosting account cannot create a second database over SSH, and I did not pull customer data onto this PC. To finish the test, create an empty second database in the 20i panel (MySQL Databases) and tell me its name; I will restore the newest dump into it, compare row counts per table, and delete it. Credentials stay with you (add the user to the database in the panel, I will not need the password in chat if you run the one command in the runbook below).
- **Restore runbook (for a real emergency):**
  1. Put the site in maintenance: `php artisan down`.
  2. Restore code if needed: `tar xzf ~/backups/zaari-code-before-<name>.tgz -C ~` then `composer install --no-dev -o`.
  3. Restore data: `mysql <db-name> < ~/backups/zaari-db-before-<name>.sql` (with a `~/.my_zaari.cnf` holding the database user, password and host, mode 600; delete it afterwards).
  4. `php artisan config:cache route:cache view:cache event:cache` and `php artisan up`.
  5. Check the home page, a product, the login and the admin dashboard.
- Backups live on the same hosting account as the site. If the account were lost, so would they. Copy a recent dump and the uploads folder off the server now and then (to your PC or another storage).

## Still open (not fixed here)
1. **Full Content-Security-Policy** for scripts and styles. The site uses inline scripts and Alpine (which needs `unsafe-eval`), so a strict policy would need a nonce pass over every view. Worth doing once the site is stable; it would block most injected scripts even if a bug slipped through.
2. **Two-factor sign-in for staff** does not exist. Use long, unique passwords for admin and manager accounts, and keep the number of admins small.
3. **Backups are only on the same server** (see above).
4. **No penetration test, load test or bot/abuse test** was done. Throttles exist but were not stress-tested.
5. **Host-level items I cannot see**: CDN purge rights, database user privileges, server patching, mail account (SPF/DKIM) security.
6. **Old `.bak` copies of the environment file and install zips** should be deleted once you are sure you do not need them. They hold mail settings.
