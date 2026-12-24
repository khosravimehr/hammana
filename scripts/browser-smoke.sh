#!/usr/bin/env bash
# Runs the browser walk-through (scripts/browser-smoke.cjs) against its OWN database and port.
#
# The walk-through starts from a freshly seeded database. Running it against the dev database
# (the one behind http://localhost:8096) would drop every table, including `sessions`, and so
# sign out everyone using the dev site at that moment. This script never touches it: it uses
# a throwaway SQLite file (the test suite also runs on SQLite) and its own port.
#
# Usage: scripts/browser-smoke.sh            (port 8097)
#        SMOKE_PORT=9000 scripts/browser-smoke.sh
set -euo pipefail
cd "$(dirname "$0")/.."

PORT="${SMOKE_PORT:-8097}"
ROOT="$(pwd -W 2>/dev/null || pwd)"
if curl -s -o /dev/null "http://127.0.0.1:${PORT}/"; then
    echo "Port ${PORT} is already in use (a previous run still serving?). Stop it or set SMOKE_PORT." >&2
    exit 1
fi
# Real environment variables win over .env, for artisan and for the server below.
export DB_CONNECTION=sqlite
export DB_DATABASE="${ROOT}/storage/framework/smoke.sqlite"

: >"storage/framework/smoke.sqlite"
php artisan migrate:fresh --seed --force --no-interaction >/dev/null

# Laravel's router script serves from the current directory, so start it inside public/.
(cd public && exec php -S "127.0.0.1:${PORT}" ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php \
    >../storage/logs/smoke-server.log 2>&1) &
SERVER=$!
trap 'kill "$SERVER" 2>/dev/null || true' EXIT

for _ in $(seq 1 30); do
    curl -s -o /dev/null "http://127.0.0.1:${PORT}/up" && break
    sleep 1
done

node scripts/browser-smoke.cjs "http://127.0.0.1:${PORT}" "$@"
