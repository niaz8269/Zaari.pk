# ZAARI Deployment Guide (https://zaari.pk)

**Status: deployed 2026-12-08 to the 20i package for zaari.pk** (code at `~/zaari`, web root `public_html` is a symlink to `zaari/public`; backups in `~/backups`). HTTPS: Let's Encrypt wildcard certificate went live about 35 minutes after activation; "Force HTTPS" was switched on in the 20i panel (the HTTP redirect can take up to 30 minutes to start). The live database still holds the demo catalogue. Below are the steps used. Phase 4 fixes deployed the same day (backups: `~/backups/zaari-db-before-phase4.sql`, `zaari-code-before-phase4.tgz`).

## Requirements

PHP 8.3+ with extensions: bcmath, ctype, curl, fileinfo, gd (or imagick), intl, mbstring, openssl, pdo_mysql, tokenizer, xml, zip. MySQL 8 / MariaDB 10.6+. Composer 2. Node 20+ (build step only; can be done locally and the `public/build` folder uploaded). HTTPS certificate.

## First deploy

```bash
git clone <repo> /var/www/zaari && cd /var/www/zaari
composer install --no-dev --optimize-autoloader
cp .env.example .env            # then edit as below
php artisan key:generate
npm ci && npm run build         # or upload public/build
php artisan migrate --force
php artisan db:seed --force     # ONLY on first install: creates the admin, options, demo catalogue
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Point the web server document root at `public/`. The `storage/` and `bootstrap/cache/` folders must be writable by the web user.

### Production `.env`

```
APP_NAME=ZAARI
APP_ENV=production
APP_DEBUG=false
APP_URL=https://zaari.pk
APP_TIMEZONE=Asia/Karachi
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=zaari
DB_USERNAME=zaari_app        # a dedicated user, not root
DB_PASSWORD=<strong password>
ADMIN_EMAIL=<your admin email>
ADMIN_PASSWORD=<strong password, used only by the first seed>
SESSION_SECURE_COOKIE=true
MAIL_MAILER=smtp
MAIL_HOST=<provider>
MAIL_PORT=587
MAIL_USERNAME=<...>
MAIL_PASSWORD=<...>
MAIL_FROM_ADDRESS=noreply@zaari.pk
MAIL_FROM_NAME=ZAARI
CACHE_STORE=database        # or redis
SESSION_DRIVER=database
```

Never commit `.env`. The default seed password in the repository (`ChangeMe!2026`) is for local development only: set `ADMIN_PASSWORD` before seeding production, then change it after first login.

## Do not run `db:seed` on a live store with real data

The seeder is idempotent for most reference data but creates the demo products. Remove the demo products from Admin → Products and delete or edit the placeholder pages before launch.

## Domain, SSL, email

- DNS: A record for `zaari.pk` and `www`; redirect `www` to the apex (or the reverse) at the web server.
- SSL: Let's Encrypt (certbot) or the host's AutoSSL. `SecurityHeaders` sends HSTS on HTTPS requests.
- Email: the brief lists noreply@, sales@, info@, contact@, support@zaari.pk. Create the mailboxes at your mail host, set SPF, DKIM and DMARC DNS records, then put the SMTP credentials in `.env`. The mailbox addresses are defaults in Admin → Settings.

## Web server (nginx sketch)

```
root /var/www/zaari/public;
index index.php;
location / { try_files $uri $uri/ /index.php?$query_string; }
location ~ \.php$ { include fastcgi_params; fastcgi_pass unix:/run/php/php8.3-fpm.sock; fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name; }
location ~ /\.(?!well-known) { deny all; }
client_max_body_size 20M;
```

Enable gzip/brotli, and long-cache `/build/*` (filenames are hashed) and `/brand/*`.

## Queue and scheduler

Emails are currently sent synchronously, so no queue worker is required. If you later queue mail, run `php artisan queue:work` under Supervisor. No scheduled commands exist yet.

## Backups

Daily database dump plus a copy of `storage/app` (uploads and private receipts):

```bash
mysqldump --single-transaction -u zaari_app -p zaari | gzip > /backups/zaari-$(date +%F).sql.gz
tar czf /backups/zaari-storage-$(date +%F).tgz storage/app
```

Keep at least 14 days, store a copy off the server, and test a restore.

## Pre-launch checklist

- [ ] Replace placeholders in Admin → Settings: WhatsApp number, phone, address, bank details.
- [ ] Review and replace policy pages (shipping, returns, privacy, terms).
- [ ] Upload real product photography (4:5, ≥900×1125) and delete demo products.
- [ ] Review shipping rates and free-shipping thresholds.
- [ ] Configure SMTP and send a test order.
- [ ] Add GA4 ID, Meta Pixel ID and Search Console verification in Settings (only after the cookie/consent approach is decided).
- [ ] Change the admin password; create named staff accounts instead of sharing one.
- [ ] Submit `https://zaari.pk/sitemap.xml` to Search Console.
- [ ] Enable GD/Imagick and add image resizing/WebP conversion, or serve images through a CDN image service.

## Updating

```bash
git pull && composer install --no-dev -o && npm ci && npm run build
php artisan migrate --force && php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache
```

## Admin setup

Sign in at `/admin` with the seeded admin, open Admin → Staff & roles to add users, then Settings. Roles: Admin (everything), Manager (catalogue, orders, marketing, CMS, returns), Staff (orders, inventory, returns).
