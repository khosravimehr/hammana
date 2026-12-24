# hammana: production deployment (Ubuntu VPS)

This guide takes a fresh Ubuntu 24.04 server to a running hammana site. The stack is Nginx, PHP-FPM 8.3 and MySQL 8, with a queue worker and the Laravel scheduler. No Kubernetes or container platform is needed; Docker Compose is an optional alternative (§12).

Every configuration file mentioned is in the repository under `deploy/`, ready to copy:

| File | Goes to |
|---|---|
| `deploy/nginx/zaryab.conf` | `/etc/nginx/sites-available/zaryab` |
| `deploy/php/zaryab-fpm.conf` | `/etc/php/8.3/fpm/pool.d/zaryab.conf` |
| `deploy/php/99-zaryab.ini` | `/etc/php/8.3/fpm/conf.d/` and `/etc/php/8.3/cli/conf.d/` |
| `deploy/mysql/zaryab.cnf` | `/etc/mysql/mysql.conf.d/zaryab.cnf` |
| `deploy/supervisor/zaryab-worker.conf` | `/etc/supervisor/conf.d/zaryab-worker.conf` |
| `deploy/cron/zaryab` | `/etc/cron.d/zaryab` |
| `deploy/logrotate/zaryab` | `/etc/logrotate.d/zaryab` |

Scripts: `scripts/deploy.sh` (every update), `scripts/backup.sh` (nightly), `scripts/restore.sh` (drills and recovery).

Replace `zaryab.example.ir` with the real domain everywhere.

## 1. Server size

Start with **2 vCPU, 4 GB RAM and 40 GB SSD**. That leaves room for MySQL's buffer pool, 16 PHP workers and a year of photos and backups. A 2 GB server works for a pilot; lower `innodb_buffer_pool_size` and `pm.max_children` accordingly. Measured capacity is in `docs/PERFORMANCE.md`.

## 2. Server preparation

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y nginx mysql-server supervisor certbot python3-certbot-nginx git unzip gnupg rsync \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-intl php8.3-gd php8.3-bcmath \
  php8.3-xml php8.3-curl php8.3-zip php8.3-opcache
# Composer (https://getcomposer.org/download/) and Node.js 20 (only to build the front end; see §8).

sudo timedatectl set-timezone Asia/Tehran

# Firewall: SSH, HTTP and HTTPS only. MySQL is never reachable from outside.
sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable

# Application user: owns the code, runs PHP-FPM, the worker and cron jobs.
sudo adduser --disabled-password --gecos "" zaryab
sudo mkdir -p /var/www/zaryab /var/log/zaryab /var/backups/zaryab
sudo chown zaryab:zaryab /var/www/zaryab /var/log/zaryab /var/backups/zaryab
```

Allow the deploy script to reload PHP-FPM without a password. Run `sudo visudo -f /etc/sudoers.d/zaryab` and add:

```
zaryab ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm
```

If composer or npm registries are slow or blocked from the server, build `vendor/` and `public/build/` on a CI runner and copy them with rsync. `deploy.sh` accepts prebuilt assets.

## 3. MySQL

```bash
sudo cp deploy/mysql/zaryab.cnf /etc/mysql/mysql.conf.d/zaryab.cnf   # after cloning (§4), or paste it
sudo systemctl restart mysql
sudo mysql
```

```sql
CREATE DATABASE zaryab CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'zaryab'@'localhost' IDENTIFIED BY '<long random password>';
GRANT ALL PRIVILEGES ON zaryab.* TO 'zaryab'@'localhost';
-- For monthly restore drills (§9) into a scratch database:
GRANT ALL PRIVILEGES ON zaryab_restore_drill.* TO 'zaryab'@'localhost';
```

Requirements:
- **Bind address**: `bind-address = 127.0.0.1`. `zaryab:doctor` fails if MySQL listens on all interfaces.
- **Character set**: `utf8mb4`, for Persian text.
- **Triggers**: `log_bin_trust_function_creators = 1`. The migrations create append-only triggers on the ledgers and the audit log. With binary logging on, which is the MySQL 8 default, a non-SUPER user can create them only with this setting; otherwise `migrate` fails with error 1419. Restores need it too.

## 4. Code

```bash
sudo -iu zaryab
git clone <repository-url> /var/www/zaryab
cd /var/www/zaryab
cp .env.example .env && chmod 600 .env
```

The web root is `/var/www/zaryab/public`. Nothing outside it is web-served: not `.env`, not `storage/`, and not the private photo disk `storage/app/photos`.

## 5. Environment (`.env`)

`.env.example` is the production template. Fill every empty value.

- **Application**:
  - `APP_ENV=production`, `APP_DEBUG=false`.
  - `APP_URL=https://zaryab.example.ir`.
  - `APP_KEY`: run `php artisan key:generate` **once**.
  - `ZARYAB_HASH_KEY`: generate with `php -r "echo bin2hex(random_bytes(32));"` **once**. It keys the duplicate-detection hashes and OTP codes.
- **Store both keys** in a password manager, **outside** the server and the backups:
  - `APP_KEY` encrypts national IDs, message bodies, counseling notes and panel-stored provider credentials.
  - Without it, a backup cannot be read.
  - Never rotate it without re-encrypting; `APP_PREVIOUS_KEYS` lets old values decrypt during a rotation.
- **Sessions and queues**: `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`, `CACHE_STORE=database`.
  - `SESSION_LIFETIME=120` is the **inactivity** timeout in minutes. Activity keeps a session open (see `ARCHITECTURE.md` decision 87); it is not a cap on the working day.
  - Keep `SESSION_EXPIRE_ON_CLOSE=false` and `SESSION_DOMAIN=null`. `SESSION_SECURE_COOKIE=true` needs HTTPS on the address members use.
  - Never empty or drop the `sessions` table on a live server (`migrate:fresh`, `db:wipe`): it signs everyone out.
- **Database**: `DB_*` as created in §3.
- **SMS**: `SMS_DRIVER=kavenegar`, `KAVENEGAR_API_KEY`, `KAVENEGAR_SENDER` and an approved verify template `KAVENEGAR_OTP_TEMPLATE` (one token, `%token`).
- **Identity**: `IDENTITY_A_DRIVER=zohal`, `IDENTITY_B_DRIVER=zohal` and `ZOHAL_TOKEN`.
  - The endpoint paths and field names in `ZohalClient` follow Zohal's inquiry API.
  - They **must be checked against the purchased plan's documentation** before go-live. They can be changed with `ZOHAL_PATH_*`.
- **Payments**: `PAYMENT_DRIVER=zarinpal` and `ZARINPAL_MERCHANT_ID`.
  - Callback URL: `{APP_URL}/payments/callback/zarinpal`.
  - For staging, point `ZARINPAL_API_URL` and `ZARINPAL_STARTPAY_URL` at the sandbox. `zaryab:doctor` fails in production while they point there.
- **Google sign-in** (optional): set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`, with redirect URI `{APP_URL}/auth/google/callback`. While they are empty, no Google route or button exists.
- **Operations**:
  - `TRUSTED_PROXIES`: only when a CDN or another proxy sits in front of Nginx. Add its published IP ranges, or every member shares the CDN's IP in rate limits.
  - `ZARYAB_EXPECT_WORKERS=true`: health checks report a stopped worker or scheduler.
- **Test drivers**: the `fake` SMS, identity and payment drivers **stop the app from booting** in production.
- **Panel overrides**: provider credentials can also be set in `/admin/providers` (super admin, password re-entry).
  - Panel values override `.env` and are stored encrypted with `APP_KEY`.
  - A change restarts the queue workers.
  - Removing a panel value falls back to `.env`.

## 6. First install and HTTPS

```bash
cd /var/www/zaryab
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan key:generate                 # first install only
php artisan migrate --force
php artisan db:seed --force              # roles, permissions, legal v1, provinces/cities, starter fields, package and the question bank
php artisan compatibility:build-vectors  # harmless on an empty site; warms vectors after an import
php artisan zaryab:create-staff --role=super_admin
php artisan optimize
```

Demo data is never seeded outside `local`. After the first login:
- review the legal texts in `/admin/legal`;
- review and activate the membership package in `/admin/membership`;
- review the settings in `/admin/settings`;
- review the questionnaires, domain weights and deal-breaker policy in `/admin/questionnaires`.

**Nginx and PHP-FPM** (as root):

```bash
cp /var/www/zaryab/deploy/php/zaryab-fpm.conf /etc/php/8.3/fpm/pool.d/zaryab.conf
cp /var/www/zaryab/deploy/php/99-zaryab.ini /etc/php/8.3/fpm/conf.d/99-zaryab.ini
cp /var/www/zaryab/deploy/php/99-zaryab.ini /etc/php/8.3/cli/conf.d/99-zaryab.ini
systemctl restart php8.3-fpm

cp /var/www/zaryab/deploy/nginx/zaryab.conf /etc/nginx/sites-available/zaryab
sed -i 's/zaryab.example.ir/YOUR-DOMAIN/g' /etc/nginx/sites-available/zaryab
ln -s /etc/nginx/sites-available/zaryab /etc/nginx/sites-enabled/zaryab
rm -f /etc/nginx/sites-enabled/default
```

**HTTPS**: the site config already points at Let's Encrypt certificate paths, so get the certificate first:

```bash
# Nginx briefly stops so certbot can answer on port 80; the hooks are saved for renewals,
# which then stop Nginx for a few seconds every ~60 days.
certbot certonly --standalone -d YOUR-DOMAIN -d www.YOUR-DOMAIN \
  --pre-hook "systemctl stop nginx" --post-hook "systemctl start nginx"
nginx -t && systemctl reload nginx
systemctl list-timers | grep certbot    # renewals are automatic
```

What the setup does:
- **HTTP to HTTPS**: plain HTTP redirects to HTTPS, and `www.` redirects to the bare domain.
- **TLS**: TLS 1.2 and 1.3 only.
- **Headers**: the application sends HSTS and the other security headers (`SECURITY.md` §2).
- **PHP**: only `index.php` runs PHP, and hidden files are denied.
- **Flood limit**: a coarse limit of 20 requests per second per IP, with bursts of 40, sits in front of the app's own login, OTP and message limits.

**Checks**:
- `curl -I https://YOUR-DOMAIN/login` returns `200` with `Content-Security-Policy` and `Strict-Transport-Security`.
- <https://www.ssllabs.com/ssltest/> rates the site A.

## 7. Queue worker, scheduler, cron and logs

```bash
cp /var/www/zaryab/deploy/supervisor/zaryab-worker.conf /etc/supervisor/conf.d/
supervisorctl reread && supervisorctl update && supervisorctl status     # two zaryab-worker processes RUNNING

cp /var/www/zaryab/deploy/cron/zaryab /etc/cron.d/zaryab && chmod 644 /etc/cron.d/zaryab   # set MAILTO first
cp /var/www/zaryab/deploy/logrotate/zaryab /etc/logrotate.d/zaryab
```

- **Queue workers**: they send SMS and notifications and run identity checks. Two processes are recycled hourly and restarted by every deploy (`queue:restart`).
- **Scheduler** (cron every minute), which runs:
  - `identity:retry-due` every minute: identity retries;
  - `introductions:expire` every 5 minutes: expires unanswered requests and refunds senders;
  - `credits:expire` hourly: writes off expired credit lots;
  - `payments:reconcile` every 10 minutes: settles payments whose callback never arrived;
  - `referrals:evaluate` every 15 minutes: qualifies referrals and grants rewards;
  - `memberships:remind` daily at 10:00: membership expiry reminders;
  - `accounts:purge-deleted` daily at 03:30: anonymises accounts whose deletion grace period has ended;
  - `zaryab:prune` daily at 04:00: data retention, see below;
  - `zaryab:heartbeat` every minute: proves to the health checks that the scheduler and a worker are alive.
- **Cron also runs**:
  - `zaryab:health` every 5 minutes. It prints, and so mails `MAILTO`, only when something fails.
  - `scripts/backup.sh` at 02:30.
- **Logs**:
  - Laravel writes `storage/logs/laravel-YYYY-MM-DD.log` and keeps 30 days (`LOG_STACK=daily`, `LOG_DAILY_DAYS=30`).
  - Logrotate handles the worker, backup and PHP-FPM logs in `/var/log/zaryab/` and the Nginx site logs.
  - Logs never contain OTP codes, passwords, national IDs or payment secrets (`SECURITY.md`).
- **Retention** (`zaryab:prune`, settings group «نگهداری داده‌ها» in `/admin/settings`):
  - OTP rows: 7 days;
  - SMS log: 180 days;
  - read notifications: 180 days;
  - cached compatibility results: 30 days (recomputed on demand);
  - failed jobs: 30 days;
  - expired cache rows and sessions.
  - Ledgers, payments, audit logs, consents and histories are never pruned.

## 8. Updating (every deploy)

```bash
sudo -iu zaryab
cd /var/www/zaryab
scripts/deploy.sh            # deploys origin/main; or: scripts/deploy.sh v1.2.0
```

`deploy.sh` does the following:
1. Enables maintenance mode, which members see as a Persian "back soon" page.
2. Checks out the ref.
3. Runs `composer install --no-dev`, then `npm ci && npm run build` (or uses prebuilt `public/build`).
4. Runs `migrate --force`, syncs permissions and runs `questionnaires:install-bank`. The installer is idempotent and never overwrites admin edits.
5. Rebuilds the caches (`optimize`).
6. Restarts the workers and reloads PHP-FPM. This is needed because OPcache does not re-check files.
7. Disables maintenance mode.
8. Runs `zaryab:doctor`.

If any step fails, the site **stays in maintenance mode** and the script prints the rollback command.

**Rollback**:
- Run `scripts/deploy.sh <previous-tag>`.
- Migrations in this project only add tables, columns and indexes, so older code runs on a newer schema. The one exception is the compatibility upgrade below.
- If a release ever needs a destructive migration, take a backup right before deploying it (`scripts/backup.sh`).

### One-time upgrade: the compatibility assessment system (2026-12-05)

The migration `2026_12_05_000001_create_assessment_system` converts every existing answer to an encrypted facet payload and **drops** the old `member_answers.value` column. That makes it the first destructive migration, so:
1. Take a backup immediately before deploying: `scripts/backup.sh`. Rolling back to the previous release means restoring this backup, not only redeploying the old tag.
2. Plan the maintenance window. The conversion took about 3 minutes per 35,000 answers on the development laptop. `deploy.sh` keeps the site in maintenance mode throughout.
3. Deploy as usual. `deploy.sh` runs the migration, then `questionnaires:install-bank`. The installer:
   - adds the 18 domains and 280 questions;
   - publishes version 2 of the basic questionnaire;
   - moves the answers to `wants_children`, `work_after_marriage` and `relocation` to the bank questions that replace them;
   - retires the matching rules that used those three questions.
4. Warm the compiled vectors, so that members' first searches are not slow: `php artisan compatibility:build-vectors`.
5. Check that `php artisan zaryab:doctor` reports the basic questionnaire as published and 18 of 18 domain questionnaires.

Members keep their Phase 3 answers. Anyone who has not answered the new basic questions is asked to finish the basic questionnaire before sending their next introduction request (setting `compatibility.basic_required_for_requests`).

## 9. Backups and restore

`scripts/backup.sh` (nightly from cron) creates `/var/backups/zaryab/<timestamp>/` containing:
- **`database.sql.gz`**: a consistent dump taken with `--single-transaction`, including triggers and routines.
- **`photos.tar.gz`**: the private photo disk.
- **`row-counts.tsv`** and **`trigger-count.txt`**: what the restore check expects.
- **`manifest.txt`**: version and last migration.
- **`SHA256SUMS`**.

Behaviour:
- **Credentials**: the database password goes through a temporary option file, never the command line.
- **Retention**: local copies are kept for 14 days (`KEEP_DAYS`).
- **Encryption** (strongly recommended): set `BACKUP_GPG_RECIPIENT` to a GPG public key whose private key is **not** on the server. Every file is then encrypted. Names and mobile numbers are stored in plain text in the database, so an unencrypted backup is sensitive.
- **Off-site copy**: set `BACKUP_RSYNC_TARGET=user@backup-host:/backups/zaryab/` to copy each run off the server. A backup that lives only on the server is not a backup.

Set these variables at the top of `/etc/cron.d/zaryab` or in the cron line.

**Monthly restore drill** (does not touch the live site):

```bash
scripts/restore.sh /var/backups/zaryab/<timestamp> --database zaryab_restore_drill --with-photos
DB_DATABASE=zaryab_restore_drill php artisan zaryab:doctor     # Database section: migrations, triggers
mysql -e "DROP DATABASE zaryab_restore_drill"
```

The drill checks:
- the checksums;
- that every table has its recorded row count;
- that all 15 append-only triggers exist;
- that the photo archive opens.

A tampered or truncated backup fails the check. Write the date and result in the operations log.

**Disaster recovery** on a new server:
1. Follow §2–§7 with the **same `APP_KEY` and `ZARYAB_HASH_KEY`**.
2. Run `scripts/restore.sh <backup> --live --with-photos`. It asks you to type the database name, enables maintenance mode, loads, verifies, migrates, rebuilds caches and goes live.

The restore step itself took 13 seconds in the Phase 8 drill on the demo database. Plan for under an hour in total with a prepared server; this is an estimate until the first staging drill. Data loss is up to one day, from the nightly schedule. For less, run the backup more often, or add MySQL binary-log shipping.

## 10. Go-live checklist

- [ ] `php artisan zaryab:doctor` shows no FAIL. Warnings are understood: OPcache can't be checked from the CLI, and the caches are built by `deploy.sh`.
- [ ] HTTPS works, HTTP redirects, and SSL Labs rates the site A. `/up` returns 200.
- [ ] **Kavenegar**: the sender line and the `zaryab-otp` verify template are approved. A real OTP arrives on a test phone, and the SMS log shows `sent`.
- [ ] **Zohal**: paths and field names are confirmed against the plan's documentation (§5). One real Service A and one Service B check succeed on a staff member's own data. The fake test IDs are rejected.
- [ ] **Zarinpal**: the merchant is approved and the callback URL is registered. A real 10,000-Toman deposit completes and is credited exactly once; reloading the callback does not credit it twice. A cancelled payment credits nothing. `payments:reconcile` runs.
- [ ] **Google** (if used): the consent screen is published and the redirect URI matches.
- [ ] Legal texts are reviewed and published, the membership package is active, and the settings are reviewed (`/admin/settings`, including retention).
- [ ] At least two super admins exist, each with a strong unique password. The demo accounts do not exist.
- [ ] `supervisorctl status` shows both workers running. `zaryab:health` passes, including the scheduler and queue heartbeats.
- [ ] The first nightly backup exists, is encrypted and copied off-site, and the restore drill has passed once.
- [ ] `APP_KEY` and `ZARYAB_HASH_KEY` are in the password manager.
- [ ] Uptime monitoring checks `https://YOUR-DOMAIN/up` (§11), and the `MAILTO` address receives a test mail.
- [ ] **External penetration test of the staging site**: TLS, headers, upload handling behind Nginx, authentication and authorization. Findings are fixed or accepted.
- [ ] ARCHITECTURE §8 business-rule defaults are confirmed by the product owner.

## 11. Monitoring

- **Uptime**: point an external monitor at `GET https://YOUR-DOMAIN/up` every minute. Any uptime service works; one hosted inside Iran avoids false alarms from international routing.
  - It returns **500** when a check fails: the database or cache is unreachable, storage isn't writable, the scheduler or queue heartbeat is stale, the queue backlog is older than 10 minutes, or free disk is under 1 GB.
  - Only the names of the failing checks are shown.
  - Results are cached for 15 seconds.
- **Cron alert**: `zaryab:health --quiet-ok` every 5 minutes mails a table to `MAILTO` when something fails, and logs it at `critical` level.
- **On demand**: `php artisan zaryab:health` (runtime) and `php artisan zaryab:doctor` (full readiness review).
- **Failed jobs**: `php artisan queue:failed`. The health check warns when any failed in the last 24 hours. Retry with `queue:retry all` after fixing the cause.
- **Slow queries**: `/var/log/mysql/zaryab-slow.log` records queries over 1 second.
- **Business signals**: the admin dashboard (`/admin`) shows registrations, payment success rate, open reports and identity errors.

## 12. Docker Compose (optional)

This is for operators who prefer containers. The `docker-compose.yml` and `docker/` files define:

| Service | Purpose |
|---|---|
| `app` | PHP-FPM 8.3 with OPcache and the app |
| `worker` | queue worker (same image) |
| `scheduler` | `schedule:work` (same image) |
| `web` | Caddy, serving `public/` with automatic Let's Encrypt HTTPS |
| `mysql` | MySQL 8.4 with `log_bin_trust_function_creators` and no published port |

Data persists in named volumes: `mysql_data`, `storage` (photos and logs) and `caddy_data` (certificates).

```bash
cp .env.example .env      # DB_HOST=mysql, APP_DOMAIN, ACME_EMAIL, DB_ROOT_PASSWORD, all secrets
docker compose build
docker compose up -d mysql
docker compose run --rm app php artisan key:generate --show     # put the value in .env as APP_KEY
docker compose run --rm app php artisan migrate --force
docker compose run --rm app php artisan db:seed --force
docker compose run --rm app php artisan zaryab:create-staff --role=super_admin
docker compose up -d
docker compose run --rm app php artisan zaryab:doctor
```

**Updates**: `git pull && docker compose build && docker compose run --rm app php artisan migrate --force && docker compose up -d`.

**Backups**:

```bash
docker compose exec mysql sh -c 'mysqldump --single-transaction --triggers --routines --no-tablespaces -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' | gzip > zaryab-db.sql.gz
docker compose run --rm -v "$PWD":/backup app tar -czf /backup/zaryab-photos.tar.gz -C /var/www/zaryab/storage/app photos
```

The compose files have not been run in the development environment, which has no Docker. Validate them on staging before relying on them. The plain VPS setup above is the tested path.

## 13. Troubleshooting

| Symptom | Cause and fix |
|---|---|
| `migrate` fails with error 1419 | `log_bin_trust_function_creators = 1` is missing (§3). |
| The app refuses to boot: "fake … driver cannot be used in production" | A `*_DRIVER` is still `fake` in `.env` (§5). |
| Code changes have no effect | OPcache does not check timestamps: `sudo systemctl reload php8.3-fpm` (`deploy.sh` does this). |
| `/up` returns 500 | Run `php artisan zaryab:health`; it names the failing check. A stale scheduler means cron isn't running; a stale queue worker means `supervisorctl status`. |
| SMS not arriving | `/admin` audit log and the SMS log; `php artisan queue:failed`. Check the Kavenegar balance and template approval. |
| Everyone seems to share one IP (rate limits trip together) | A CDN or proxy is in front: set `TRUSTED_PROXIES` to its ranges (§5). |
| Members are signed out while working | Check that nothing empties the `sessions` table (a `migrate:fresh`, a restore, a wipe) and that `SESSION_LIFETIME` is not tiny. Sessions only end after `SESSION_LIFETIME` minutes **without** activity. With `SESSION_SECURE_COOKIE=true` on plain http:// the cookie is never stored, so every page asks to sign in. Several app servers must share the same database sessions and the same `APP_KEY`. |
| "Decrypt" errors after moving servers | `APP_KEY` differs from the original server's. Restore the original key. |
