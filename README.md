# هم‌مانا (hammana)

An Iranian marriage introduction and matchmaking platform built with Laravel 12, Livewire 3, Tailwind CSS 4 and MySQL 8. It is Persian-first, RTL and privacy-focused.

- Architecture and business rules: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)
- Progress: [docs/ROADMAP.md](docs/ROADMAP.md)
- Production deployment (Ubuntu VPS, backups, monitoring, go-live checklist): [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)
- Security review: [docs/SECURITY.md](docs/SECURITY.md)
- Tests and spec §22 coverage: [docs/TESTING.md](docs/TESTING.md)
- Performance review and capacity: [docs/PERFORMANCE.md](docs/PERFORMANCE.md)
- Questionnaire and compatibility system (18 domains, 280 questions, scoring 2.0): [docs/COMPATIBILITY-DESIGN.md](docs/COMPATIBILITY-DESIGN.md)

## Local development

Requirements: PHP 8.3 (extensions intl, mbstring, pdo_mysql, openssl), Composer, Node 20, MySQL 8.

```bash
composer install
npm install && npm run build      # or: npm run dev
cp .env.example .env               # then set APP_ENV=local, DB_*, SMS_DRIVER=fake
php artisan key:generate
php artisan migrate --seed         # roles, permissions, legal v1 (+ demo accounts in local)
php artisan serve --port=8096
```

- Demo accounts (local only, password `zaryab1404`): sign in with the mobile number. Staff use `09120000001` through `09120000004` (super admin, administrator, support, moderator). Members use `09121111111`, `09122222222`, `09123333333`, `09124444444`.
- With `SMS_DRIVER=fake`, the SMS messages, including OTP codes, appear at <http://localhost:8096/_dev/sms>. That route exists only when `APP_ENV=local`.
- Identity checks use fake providers locally (`IDENTITY_A_DRIVER=fake`). Any checksum-valid national ID verifies, except these test IDs: `0010000003` (not found), `0010000011` (name mismatch), `0010000021` (temporary error, retried by `php artisan identity:retry-due`), `0010000038` (mobile mismatch), `0010000046` (Service B error). Demo member `09121111111` is fully verified; `09122222222` has a national ID on file.
- Demo members for discovery: `09151000000`–`09151000019`, all with password `zaryab1404`. Log in as `09121111111` and open `/discover` to see suggestions with compatibility explanations.
- Questionnaires: members answer at `/questionnaire`. The basic questionnaire is required before sending introduction requests, and 18 optional domains feed the detailed compatibility report on each profile page. Demo members have sample answers, about half of them with consent to the sensitive domains, and `demo06` has a deal breaker on children. Admins edit, preview and publish questionnaires at `/admin/questionnaires`.
- Payments use a fake bank locally (`PAYMENT_DRIVER=fake`): the gateway step opens `/_dev/bank/…` with “پرداخت موفق” / “انصراف” buttons. Demo member `09121111111` has 2,000,000 Toman in her wallet.
- Counseling demo: `09120000005` (center manager) and `09120000006` (counselor) at «مرکز مشاوره آرامش», same password.
- Provider settings (`/admin/providers`) ask the super admin to re-enter the password first. Members close or delete their account on `/account/security`; `php artisan accounts:purge-deleted` anonymises accounts past the grace period.
- The scheduler must run for automatic identity retries: `php artisan schedule:work` locally.
- Create a real staff account with `php artisan zaryab:create-staff --role=super_admin`.

## Tests

```bash
php artisan test                                          # MySQL database zaryab_test (credentials from .env)
DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test # quick run on SQLite
php artisan test --testsuite=Concurrency                  # real multi-process races (MySQL only)
bash scripts/browser-smoke.sh                             # browser walk-through on its own database and port 8097
```

The MySQL user needs privileges on `zaryab_test`. The browser smoke test needs Chrome and `puppeteer-core` (set the `PUPPETEER_CORE` path).

## Operations

```bash
php artisan zaryab:doctor     # production readiness review (fails on unsafe settings)
php artisan zaryab:health     # runtime health: database, cache, storage, scheduler/worker heartbeats, queue, disk
php artisan zaryab:prune      # data retention (scheduled daily)
php artisan questionnaires:install-bank   # idempotent question-bank install (run by deploy.sh)
php artisan compatibility:build-vectors   # warm members' compiled answer vectors after a ruleset change
scripts/deploy.sh             # every production update
scripts/backup.sh             # nightly backup; scripts/restore.sh for drills and recovery
```

Performance tooling, for local use only: `php artisan zaryab:perf-seed` and `php artisan zaryab:benchmark` (see `docs/PERFORMANCE.md`).
