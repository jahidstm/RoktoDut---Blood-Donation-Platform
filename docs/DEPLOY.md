# Deploying RoktoDut

A first-deploy runbook for a single Ubuntu VPS (Nginx, PHP-FPM 8.2, MySQL 8). Do it on a
staging server first, then repeat on production.

## 1. Before you start

- **Use new secrets.** Old default keys are visible in this public repository's history, so
  never reuse a value from a local `.env` or from git. Generate each one with
  `openssl rand -hex 32`.
- **Start from an empty database.** Do not copy the local database: it holds demo donors and
  accounts with public passwords.
- Server basics: SSH keys only, root login off, `ufw` allowing only 22, 80 and 443,
  `fail2ban`, automatic security updates. MySQL listens on `127.0.0.1` only.

## 2. Production `.env`

Start from `.env.example` and change at least these:

```ini
APP_NAME=RoktoDut
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain
APP_KEY=                          # php artisan key:generate
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=roktodut
DB_USERNAME=roktodut              # its own user, rights on this database only
DB_PASSWORD=

SESSION_SECURE_COOKIE=true        # already the default when APP_ENV=production
TRUSTED_PROXIES=                  # set only if a proxy or Cloudflare sits in front

MAIL_MAILER=smtp                  # "log" means password-reset emails are never sent
MAIL_HOST=
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=

ROKTODUT_ML_API_KEY=              # new random value, shared with the ML service
INTERNAL_WEBHOOK_SECRET=          # new random value
TELEGRAM_WEBHOOK_SECRET=          # required whenever TELEGRAM_BOT_TOKEN is set
```

Leave `VITE_REVERB_APP_KEY` empty unless you run Reverb. Empty means live updates are
switched off cleanly; a placeholder value makes every page try to connect and fail.

## 3. First deploy

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build

php artisan key:generate                       # first deploy only
php artisan migrate --force
php artisan db:seed --force                    # locations and badges; demo seeders do nothing in production
php artisan db:seed --class=HospitalSeeder --force
php artisan storage:link
php artisan app:create-admin you@example.com   # asks for the password

php artisan config:cache
php artisan route:cache
php artisan view:cache
```

`db:seed` empties and reloads the location tables, so run it only on the first deploy.

## 4. Background work

Cron, as the web user:

```cron
* * * * * cd /var/www/roktodut && php artisan schedule:run >> /dev/null 2>&1
```

The schedule expires old requests every 15 minutes, auto-approves donations, sends
reminders, purges old NID data and starts a queue worker if none is running. For faster
notifications, also keep a worker running with Supervisor or systemd:

```bash
php artisan queue:work --tries=3 --max-time=3600
```

If you ever import an existing database, run `php artisan requests:expire` once by hand
first: requests older than six hours expire together and each owner is notified.

## 5. ML service (optional)

Run it on the same server, bound to localhost, never public:

```bash
cd roktodut-ml-service
python3.12 -m venv .venv && .venv/bin/pip install -r requirements.txt
.venv/bin/uvicorn main:app --host 127.0.0.1 --port 8001
```

Run it under systemd with `ROKTODUT_ML_API_KEY` in its environment. Do not open port 8001
in the firewall or proxy it through Nginx. Laravel falls back to its rules when the service
is down.

## 6. Nginx and PHP

- Document root is `public/`. HTTPS with Let's Encrypt, and HTTP redirects to HTTPS.
- `client_max_body_size 10M;` and in `php.ini` `upload_max_filesize = 8M`,
  `post_max_size = 10M` (the largest upload is a 5 MB organisation document).
- Deny dotfiles: `location ~ /\.(?!well-known) { deny all; }`
- `php.ini`: `expose_php = Off`, OPcache on.
- The app already sends `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` and,
  over HTTPS, HSTS. There is no `script-src` CSP yet because views use inline scripts.

## 7. Integrations

- Telegram: `php artisan telegram:set-webhook` (needs `APP_URL` on HTTPS and the secret).
- Google sign-in: set the production callback URL in Google Cloud and `GOOGLE_REDIRECT_URI`.
- Firebase: add the production domain to the Firebase project's authorised domains.
- Server errors are sent to the admin Telegram chat when `TELEGRAM_ADMIN_CHAT_ID` is set.

## 8. Check before opening

```bash
php artisan ops:check       # must end without FAIL
php artisan launch:smoke
```

Then by hand: register, post a request, see a donor get the alert, accept, reveal the
number, confirm the donation, cancel a request, and check the admin queues. Also try a
password reset to confirm mail works.

## 9. Backups

Back up the database daily (for example `mysqldump` to off-server storage) together with
`storage/app/private`, which holds NID and proof files. Restore a backup on staging once to
prove it works.

## Updating

```bash
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart
php artisan up
```
