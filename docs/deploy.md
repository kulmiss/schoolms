# Deploy guide: putting SchoolMS online

Simple steps, in order. Everything here was used and tested while building SchoolMS.
Commands run on the server as the user that owns the site (not root), unless it says `sudo`.

## 1. What you need

| Thing | Minimum | Good choice |
|---|---|---|
| Server | 2 CPU, 4 GB RAM, 40 GB SSD | Ubuntu 24.04 LTS VPS (Hetzner, DigitalOcean, Contabo…) |
| PHP | 8.3 with `pdo_mysql intl bcmath gd zip mbstring xml curl` | PHP 8.3 FPM |
| Database | MySQL 8.0+ or MariaDB 10.11+ | MariaDB 10.11 (same server) |
| Tools | `mysqldump`/`mysql` (or `mariadb-dump`/`mariadb`), `tar`, `git`, `composer` 2 | — |
| Node | 22 (only to build; not needed at run time) | build on the server or in CI |
| Web server | nginx | nginx + Cloudflare in front |
| Domain | `schoolms.example` and `demo.schoolms.example` | Cloudflare DNS (free) |
| Email | any SMTP | Postmark, Mailgun, Amazon SES, Brevo |

## 2. Server set-up (once)

```bash
sudo apt update && sudo apt install -y nginx mariadb-server git unzip supervisor \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-intl php8.3-bcmath php8.3-gd \
  php8.3-zip php8.3-mbstring php8.3-xml php8.3-curl
# Composer: https://getcomposer.org/download/
sudo mysql_secure_installation
```

In `/etc/php/8.3/fpm/php.ini` set: `expose_php = Off`, `upload_max_filesize = 10M`,
`post_max_size = 12M`, `memory_limit = 512M`. Then `sudo systemctl restart php8.3-fpm`.

### Databases (one for the real site, two for the demo, one for the restore test)

```sql
CREATE DATABASE schoolms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE schoolms_check CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'schoolms'@'localhost' IDENTIFIED BY '<a long random password>';
GRANT ALL PRIVILEGES ON schoolms.* TO 'schoolms'@'localhost';
GRANT ALL PRIVILEGES ON schoolms_check.* TO 'schoolms'@'localhost';

-- Live demo (separate user, so the demo can never touch real data)
CREATE DATABASE schoolms_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE schoolms_demo_build CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'schoolms_demo'@'localhost' IDENTIFIED BY '<another long random password>';
GRANT ALL PRIVILEGES ON schoolms_demo.* TO 'schoolms_demo'@'localhost';
GRANT ALL PRIVILEGES ON schoolms_demo_build.* TO 'schoolms_demo'@'localhost';
FLUSH PRIVILEGES;
```

## 3. Get the code and build

```bash
sudo mkdir -p /var/www && sudo chown $USER /var/www && cd /var/www
git clone https://github.com/kulmiss/schoolms.git schoolms && cd schoolms
git checkout main
composer install --no-dev --optimize-autoloader
npm ci && npm run build          # makes public/build
cp .env.example .env && php artisan key:generate
```

## 4. The `.env` file (real site)

Change these lines (keep the rest as in `.env.example`):

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://schoolms.example
TRUSTED_PROXIES=*                     # behind Cloudflare / nginx: real visitor IPs and HTTPS

DB_CONNECTION=mariadb                 # or mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=schoolms
DB_USERNAME=schoolms
DB_PASSWORD=<the password from step 2>

SESSION_SECURE_COOKIE=true
SANCTUM_STATEFUL_DOMAINS=schoolms.example

MAIL_MAILER=smtp
MAIL_HOST=<smtp host>
MAIL_PORT=587
MAIL_USERNAME=<smtp user>
MAIL_PASSWORD=<smtp password>
MAIL_FROM_ADDRESS="no-reply@schoolms.example"

SCHOOLMS_NOTIFICATIONS_FAKE=false     # really send email / SMS / push
SCHOOLMS_DEMO_URL=https://demo.schoolms.example
SCHOOLMS_SUPPORT_WHATSAPP=<digits with country code, e.g. 251911000000>
SCHOOLMS_SUPPORT_EMAIL=support@schoolms.example
SCHOOLMS_TELEGRAM_BOT_TOKEN=<from @BotFather>
SCHOOLMS_TELEGRAM_CHAT_ID=<your chat id>

SCHOOLMS_BACKUP_KEY=<from: php artisan backup:key>
SCHOOLMS_BACKUP_CHECK_DATABASE=schoolms_check
```

Optional, when you have them: `GOOGLE_CLIENT_ID/SECRET` (Google sign-in),
`VAPID_PUBLIC_KEY/PRIVATE_KEY` (`php artisan notifications:vapid`), `TWILIO_*` (SMS/WhatsApp).

> **The backup key**: run `php artisan backup:key`, put the line in `.env`, **and save a copy in
> your password manager**. Without it no backup can be opened. Never send it by Telegram or email.

Then:

```bash
chmod 600 .env
php artisan migrate --force
php artisan modules:install
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

After nginx works (step 5): sign up on the site with your own email (this also makes a test
school), then make yourself the Super Admin owner:

```bash
php artisan platform:grant you@example.com owner
```

## 5. nginx

`/etc/nginx/sites-available/schoolms` (the demo is the same with its own folder and name):

```nginx
server {
    listen 80;
    server_name schoolms.example;
    root /var/www/schoolms/public;
    index index.php;
    client_max_body_size 12M;

    gzip on;
    gzip_types text/css application/javascript application/json image/svg+xml application/xml text/plain;
    gzip_min_length 1024;

    # Built files have a hash in their name: cache for a year.
    location ^~ /build/   { expires 1y; add_header Cache-Control "public, immutable"; try_files $uri =404; }
    location ^~ /landing/ { expires 30d; add_header Cache-Control "public"; try_files $uri =404; }
    location ~* \.(?:svg|png|ico|webmanifest)$ { expires 30d; try_files $uri /index.php?$query_string; }

    location / { try_files $uri $uri/ /index.php?$query_string; }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known) { deny all; }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/schoolms /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

HTTPS: with Cloudflare, set SSL to **Full (strict)** and install a Cloudflare origin certificate
(listen 443 ssl), or use `sudo apt install certbot python3-certbot-nginx && sudo certbot --nginx`.
In Cloudflare, also turn on **Brotli** and **Always use HTTPS**. Cloudflare sends the visitor's
country (`CF-IPCountry`), which the landing page uses for prices.

## 6. Background work: queue worker and scheduler

Queue (emails, SMS, PDFs, alerts) — `/etc/supervisor/conf.d/schoolms.conf`:

```ini
[program:schoolms-queue]
command=php /var/www/schoolms/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
numprocs=2
process_name=%(program_name)s_%(process_num)02d
stdout_logfile=/var/www/schoolms/storage/logs/queue.log
```

```bash
sudo supervisorctl reread && sudo supervisorctl update
```

Scheduler — `crontab -e` for `www-data`:

```cron
* * * * * cd /var/www/schoolms && php artisan schedule:run >> /dev/null 2>&1
```

What runs by itself (times are UTC):

| When | What |
|---|---|
| every 15 min | `watchdog:check` — errors, stuck queue, failed jobs, backups, disk, low SMS credits → email + Telegram |
| hourly :05 | `billing:check` — plan reminders, end of plans |
| 01:30 daily | `backup:run` — encrypted backup (database + private files), old ones removed (14 days + 8 Sundays) |
| 01:45 daily | `stats:recount` |
| 02:15 / 02:20 | recycle bin purge / closed schools' data (D170) |
| 02:40 Sundays | `backup:telegram` — the newest backup to your Telegram, in parts below 50 MB |
| 03:15 daily | `activity:verify` — the tamper-proof logs |
| 04:10 Sundays | `backup:check` — **automatic restore test** into `schoolms_check` |
| 06:50 daily | `summary:daily` — yesterday in a few lines, by email + Telegram |
| 03:40 daily (demo only) | `demo:reset` — fresh demo |

## 7. The live demo (`demo.schoolms.example`)

A second copy of the same code in its own folder, with its own database user:

```bash
cd /var/www && git clone https://github.com/kulmiss/schoolms.git schoolms-demo && cd schoolms-demo
composer install --no-dev --optimize-autoloader && npm ci && npm run build
cp .env.example .env && php artisan key:generate
```

Its `.env`:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://demo.schoolms.example
TRUSTED_PROXIES=*
DB_CONNECTION=mariadb
DB_DATABASE=schoolms_demo
DB_USERNAME=schoolms_demo
DB_PASSWORD=<the demo password>
SCHOOLMS_DEMO_DATABASE=true
SCHOOLMS_MAIN_URL=https://schoolms.example
SESSION_SECURE_COOKIE=true
SANCTUM_STATEFUL_DOMAINS=demo.schoolms.example
```

Then `php artisan migrate --force && php artisan demo:reset` (takes about 4 minutes the first
time), an nginx site for `demo.schoolms.example` pointing at `/var/www/schoolms-demo/public`, and
its own cron line (`schedule:run`). The demo:

- never sends email, SMS or push (forced, whatever its `.env` says);
- refuses password, 2-step, suspend-people and sign-up changes, so visitors cannot lock each other out;
- is rebuilt every night; if a build fails, the last good copy is loaded;
- is not in search engines.

If the server stops while the demo is loading, run `php artisan up` in the demo folder.

## 8. Go-live checklist

1. ☐ `https://schoolms.example` shows the landing page; `https://demo.schoolms.example` shows the demo sign-in.
2. ☐ Sign up a test school with a real email → the email arrives (SMTP works).
3. ☐ Super Admin (`/admin`) opens for you with 2-step sign-in.
4. ☐ Super Admin → company details and tax % filled (they go on invoices and the privacy page).
5. ☐ `php artisan backup:run` then `php artisan backup:check` → "Restore test passed".
6. ☐ `php artisan backup:telegram` → the file arrives in your Telegram.
7. ☐ `php artisan watchdog:check` → "All is well."; `php artisan summary:daily --print` shows numbers.
8. ☐ `sudo supervisorctl status` shows the queue workers RUNNING; `crontab -l` shows `schedule:run`.
9. ☐ Lighthouse (Chrome DevTools, mobile) on the landing page: 95+ in all four.
10. ☐ securityheaders.com on the site: A or better.
11. ☐ Make the GitHub repository **private** (it is public only for free CI).
12. ☐ Delete the test school (Super Admin → close, keep 7 days).

## 9. Updating to a new version

```bash
cd /var/www/schoolms
php artisan down --retry=60
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan modules:install
php artisan config:cache && php artisan route:cache && php artisan view:cache
sudo supervisorctl restart schoolms-queue:*
php artisan up
```

A backup is made every night; for a big update, run `php artisan backup:run` first.

## 10. When something goes wrong

| Problem | What to do |
|---|---|
| Watchdog: "Jobs are waiting" | `sudo supervisorctl status`; `sudo supervisorctl restart schoolms-queue:*` |
| Watchdog: "jobs failed" | `php artisan queue:failed`; fix; `php artisan queue:retry all` |
| Watchdog: "server errors" | `tail -n 200 storage/logs/laravel.log` |
| Watchdog: "backup is old" | `php artisan backup:run`; check the cron line |
| Watchdog: "disk" | remove old logs (`storage/logs`), make the disk bigger |
| Site down, need the last backup | see **Restore** below |

### Restore

Try it first in the check database (safe at any time):

```bash
php artisan backup:restore --database=schoolms_check          # newest backup
php artisan backup:restore storage/app/backups/schoolms-2026-12-05-013000.tar.gz.enc --database=schoolms_check
```

Real restore (replaces the live database; asks you to type RESTORE):

```bash
php artisan down
php artisan backup:restore --force --files
php artisan up
```

From Telegram: download all parts, join them in order
(`cat file.part01 file.part02 > file.tar.gz.enc`), copy to the server, then restore as above.
On a brand-new server: install SchoolMS (steps 2–4) with the **same** `SCHOOLMS_BACKUP_KEY`,
then `php artisan backup:restore <file> --force --files`.
