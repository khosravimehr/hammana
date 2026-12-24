#!/usr/bin/env bash
# hammana deploy (docs/DEPLOYMENT.md §8). Run as the zaryab user inside the app directory:
#   scripts/deploy.sh            deploy origin/main
#   scripts/deploy.sh v1.2.0     deploy a tag or commit
# Without a git checkout (code copied by rsync), the checkout step is skipped.
set -euo pipefail

APP_DIR="${APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
REF="${1:-origin/main}"
cd "$APP_DIR"

log() { printf '\n==> %s\n' "$*"; }
fail() { printf '\n!!  %s\n' "$*" >&2; exit 1; }

[ -f .env ] || fail ".env is missing: copy .env.example and fill it in first (docs/DEPLOYMENT.md §5)."
grep -q '^APP_KEY=base64:' .env || fail "APP_KEY is empty: run php artisan key:generate once (and back the key up)."

PREVIOUS="$(git rev-parse --short HEAD 2>/dev/null || echo none)"

log "Maintenance mode"
php artisan down --retry=30 --refresh=15 || true
# On failure the site stays in maintenance mode on purpose: fix, then rerun or roll back.
trap 'printf "\n!!  Deploy failed. The site is still in maintenance mode.\n    Fix the error and rerun, or roll back: scripts/deploy.sh %s\n" "$PREVIOUS" >&2' ERR

if [ -d .git ]; then
    log "Checking out $REF (was $PREVIOUS)"
    git fetch --tags --prune origin
    git checkout --force "$REF"
fi

log "PHP dependencies"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress

log "Front-end build"
if [ -f package-lock.json ] && command -v npm >/dev/null; then
    npm ci --no-audit --no-fund
    npm run build
else
    [ -f public/build/manifest.json ] || fail "No npm and no prebuilt public/build: build the assets first."
fi

log "Database migrations"
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force   # idempotent permission sync
php artisan questionnaires:install-bank                            # idempotent; never overwrites admin edits

log "Caches"
php artisan optimize:clear >/dev/null
php artisan optimize

log "Workers and PHP"
php artisan queue:restart
if command -v sudo >/dev/null && sudo -n true 2>/dev/null; then
    sudo -n systemctl reload php8.3-fpm   # OPcache does not check timestamps: reload to load the new code
else
    echo "Reload PHP-FPM now so OPcache loads the new code: sudo systemctl reload php8.3-fpm"
fi

trap - ERR
php artisan up
log "Live: $(git rev-parse --short HEAD 2>/dev/null || echo 'copied code')"

log "Readiness review"
php artisan zaryab:doctor || echo "!!  zaryab:doctor reported failures above: fix them (the site is up)."
