# ZAARI Security Audit

Date: 2026-12-08. Evidence: code reading, targeted searches (`{!! !!}`, raw SQL, mass assignment, uploads), `composer audit` (run on the live server), `npm audit`, live response headers, and the edge-case tests from Phase 4 run against the real app. No secrets are quoted in this file.

## 1. Summary

The application has a sound baseline: CSRF everywhere, hashed passwords, parameterised queries, escaped output, private storage for sensitive uploads, role and permission checks on every admin route, rate limits, session regeneration, HSTS and security headers. There are **no known vulnerable dependencies**. The findings below are hardening items, one of which (admin-authored HTML) is a real stored-XSS exposure if a content account is ever compromised.

## 2. Checklist (brief section 5)

| Area | Status | Evidence |
|---|---|---|
| CSRF | **Pass** | Laravel's forgery middleware on every web route; token-less POST returns 419 (tested on checkout and admin PUT); AJAX sends `X-CSRF-TOKEN` |
| Authentication | **Pass, one improvement** | Session auth, regenerate on login, passwords hashed (bcrypt, 12 rounds), reset tokens 60 min with 60 s throttle. Login limiter is per IP only (S2) |
| Authorization | **Pass** | `EnsureStaff` with permission keys on every admin group; per-resource permission in the generic CRUD; customers get 403 on `/admin`; other customers' orders return 404; role cannot be changed through the profile form |
| Admin access | **Pass, recommend 2FA** | Same login form as customers; admin role required. No two-factor option (S6) |
| Input validation | **Pass, one gap closed earlier** | Server-side validation on checkout, cart, account, returns, admin product and settings (settings validated in Phase 4). Inline in controllers, not Form Requests (maintainability only) |
| SQL injection | **Pass** | All raw SQL fragments are static or use bound parameters; price and size filters are cast to integers and bound |
| XSS | **One finding (S1)** | All user text is escaped with `{{ }}`; tested with `<script>` in a customer name on tracking and admin pages. Three places print admin-authored HTML unescaped |
| File upload validation | **Pass** | Images: MIME checked, re-encoded to WebP with GD (strips metadata); receipts and return photos on the private disk with type and size limits; a PHP file renamed `.jpg` was refused; CSV import validated |
| Rate limiting | **Fixed in Phase 4, one improvement** | Every throttled route now has its own bucket (a shared-bucket bug was fixed). Login improvement S2 |
| Session security | **Pass, recommend encryption** | `HttpOnly`, `SameSite=Lax`, `Secure` on the live host, 120 min. Session payload is not encrypted (S4) |
| Password handling | **Pass** | Hashed with the framework hasher; minimum 8 characters; current password required to change it |
| Sensitive configuration | **Pass** | `.env`, `vendor`, logs not web-reachable on the live site (403/404 verified); `APP_DEBUG=false` live; credentials only in `.env` |
| API security | **Pass** | No public API. Internal JSON endpoints are CSRF-protected and throttled |
| Dependencies | **Pass** | `composer audit`: no advisories (live server). `npm audit`: 0 vulnerabilities |
| Transport | **Pass** | HTTPS with Let's Encrypt, HTTP redirects with 301, HSTS sent by the app (`max-age=31536000; includeSubDomains`) |

## 3. Findings

| # | Finding | Sev | Evidence | Action |
|---|---|---|---|---|
| **S1** | **Stored XSS through admin-authored HTML.** Page content, journal post content and product descriptions are rendered with `{!! !!}` without sanitising. Anyone with the `cms` or `products` permission, or an attacker who takes over such an account, can inject script that runs for every visitor | **High** (conditional on a compromised content account) | `pages/show.blade.php:8`, `pages/post.blade.php:18`, `shop/product.blade.php:73` | Sanitise on output with an allow-list sanitiser (no new package) and on save |
| **S2** | Login throttling is per IP. One attacker IP is limited, but a distributed guessing run against one account is not, and many customers behind one office/mobile IP share a limit | Medium | `throttle:8,1,login` keyed by IP; the better `login` limiter (IP + email) is defined and unused | Use a named limiter: 5/min per IP+email and 20/min per IP |
| **S3** | No Content-Security-Policy | Medium | Response headers | Not possible to be strict: Alpine 3 evaluates expressions with `new Function` (needs `unsafe-eval`). A weak CSP adds little. Documented limitation; mitigated by S1 |
| **S4** | Session payloads are stored unencrypted in the database | Low | `SESSION_ENCRYPT=false` | Recommend `SESSION_ENCRYPT=true` on the live `.env` (signs everyone out once) |
| **S5** | `$guarded = []` on 34 models | Low | Models | No `$request->all()` reaches create/update; add a test that profile and checkout cannot set `role`/`is_active`/`payment_status` (exists for role) |
| **S6** | No two-factor authentication for admin accounts | Medium | None implemented | Recommendation only; needs a package or custom code and a decision |
| **S7** | Admin login and customer login are the same form | Low | `/login` | Acceptable; staff are redirected to `/admin`. Rate limit S2 covers it |
| **S8** | No audit entry for failed logins or password changes by staff | Low | `admin_activity_logs` records admin actions only | Log failed login bursts (rate-limit hits are already visible in the server log) |
| **S9** | Cart token cookie is unencrypted by design | Info | Excluded in `bootstrap/app.php` | It is a random 40-character token, `HttpOnly`, `Secure`, `SameSite=Lax`: acceptable |
| **S10** | Product images and uploaded files are public by URL (`/uploads/...`) | Info | Public disk | Intended for catalogue images. Payment receipts and return photos are private (verified 403 to non-staff) |

## 4. Sensitive data handling

- Customer PII (name, phone, address, email) is stored in `orders`, `addresses`, `users`; admin pages that show it sit behind staff permissions; exports (orders, customers, inventory, subscribers, reports) are staff-only and guard against spreadsheet formula injection in text cells.
- Payment receipts and return photos are on the private disk and served only through staff-authorised routes.
- Logs do not contain passwords or card data (no card data exists in the system).
- No keys or credentials are committed (scanned the repository before the first push).

## 5. Plan

1. **S1**: `Support\Html::clean()` allow-list sanitiser (DOM-based, removes scripts, event handlers, `javascript:` URLs, iframes/forms), applied when rendering page, post and product HTML and when saving them.
2. **S2**: named login limiter by IP+email and IP.
3. Tests for each (sanitiser, limiter, mass-assignment safety).
4. Document S3, S4, S6 as recommendations with exact steps.

## 6. Residual risk (after Phase 5)

Compromised staff credentials remain the largest risk: use strong unique passwords, give staff only the permissions they need, and consider two-factor authentication (S6). The live host's PHP and OS patching is the hosting provider's responsibility.

## 7. Outcome (written after the work)

| # | Finding | Result |
|---|---|---|
| **S1** | Stored XSS through staff HTML | **Fixed**: `App\Support\Html::clean()` allow-list sanitiser (no new package) applied on save and on output for pages, posts and product descriptions. Tested with hostile input and legacy rows |
| **S2** | Login limiter per IP only | **Fixed**: 5 per minute per IP+email and 20 per minute per IP. Tested: one account is blocked, another still works |
| S3 | No Content-Security-Policy | Unchanged (Alpine needs `unsafe-eval`); documented |
| S4 | Session payload unencrypted | Recommendation: set `SESSION_ENCRYPT=true` on the live `.env` (signs everyone out once) |
| S5 | `$guarded = []` | Tests assert customers cannot set `role`, `is_active`, order `status` or `payment_status` through any form |
| S6 | No admin two-factor authentication | Recommendation only |
| S8 | Failed logins not logged | Throttling now limits them; logging left as a recommendation |
| New | Shared rate-limit bucket across all numeric `throttle:N,M` routes (fixed in the previous phase) | Tested: 15 cart actions do not block register or login |
| New | Admin changes could 500 half-way (`Setting::flush()` missing) | Fixed; admin saves now tested end to end |
| New | Static caching and compression headers | `.htaccess` only affects delivery, not security |

### Correction

The checklist above says "HSTS must be enabled on the host" in the previous phase's status notes. That was wrong: the application already sends `Strict-Transport-Security` on HTTPS (verified on the live site).

### Residual risk

Unchanged from section 6: compromised staff credentials. Strong unique passwords, minimal permissions per staff member, and two-factor authentication (S6) are the remaining controls.
