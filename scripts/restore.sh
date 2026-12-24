#!/usr/bin/env bash
# hammana restore (docs/DEPLOYMENT.md §9).
#
#   scripts/restore.sh /var/backups/zaryab/20261203-023000 --database zaryab_restore_drill
#       Restore drill: load the backup into a separate database and verify it (row counts,
#       append-only triggers). The live site is not touched. Do this monthly.
#
#   scripts/restore.sh /var/backups/zaryab/20261203-023000 --live --with-photos
#       Disaster recovery: replaces the live database (and photos). Asks for confirmation,
#       puts the site in maintenance mode, then migrates and clears caches.
#
# Needs the same APP_KEY as the backed-up server to read encrypted columns afterwards.
set -euo pipefail
umask 077

usage() { echo "Usage: $0 <backup-dir> (--database NAME | --live) [--with-photos] [--yes]" >&2; exit 2; }
[ $# -ge 2 ] || usage
SOURCE="$1"; shift
TARGET_DB=""; LIVE=0; PHOTOS=0; YES=0
while [ $# -gt 0 ]; do
    case "$1" in
        --database) TARGET_DB="$2"; shift 2 ;;
        --live) LIVE=1; shift ;;
        --with-photos) PHOTOS=1; shift ;;
        --yes) YES=1; shift ;;
        *) usage ;;
    esac
done
[ -d "$SOURCE" ] || { echo "No backup at $SOURCE" >&2; exit 1; }

APP_DIR="${APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
BIN="${MYSQL_BIN_DIR:+$MYSQL_BIN_DIR/}"
cd "$APP_DIR"
env_get() { grep -E "^$1=" .env | tail -n 1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"; }
LIVE_DB="$(env_get DB_DATABASE)"
if [ "$LIVE" = 1 ]; then TARGET_DB="$LIVE_DB"; fi
[ -n "$TARGET_DB" ] || usage
if [ "$LIVE" = 0 ] && [ "$TARGET_DB" = "$LIVE_DB" ]; then
    echo "Refusing: $TARGET_DB is the live database. Use --live for a real recovery." >&2; exit 1
fi

CNF="$(mktemp)"; WORK="$(mktemp -d)"
trap 'rm -rf "$CNF" "$WORK"' EXIT
printf '[client]\nhost=%s\nport=%s\nuser=%s\npassword="%s"\n' "$(env_get DB_HOST)" "$(env_get DB_PORT)" "$(env_get DB_USERNAME)" "$(env_get DB_PASSWORD)" > "$CNF"
mysqlc() { "${BIN}mysql" --defaults-extra-file="$CNF" "$@"; }

echo "Checking checksums"
(cd "$SOURCE" && sha256sum -c --quiet SHA256SUMS)

DUMP="$SOURCE/database.sql.gz"
if [ -f "$DUMP.gpg" ]; then
    gpg --batch --decrypt --output "$WORK/database.sql.gz" "$DUMP.gpg"; DUMP="$WORK/database.sql.gz"
fi
[ -f "$DUMP" ] || { echo "No database dump in $SOURCE" >&2; exit 1; }

if [ "$LIVE" = 1 ] && [ "$YES" = 0 ]; then
    read -r -p "This REPLACES the live database '$TARGET_DB'$([ "$PHOTOS" = 1 ] && echo ' and photos'). Type the database name to continue: " answer
    [ "$answer" = "$TARGET_DB" ] || { echo "Cancelled."; exit 1; }
fi
[ "$LIVE" = 1 ] && php artisan down --retry=60 || true

echo "Loading into $TARGET_DB"
mysqlc -e "DROP DATABASE IF EXISTS \`$TARGET_DB\`; CREATE DATABASE \`$TARGET_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
gunzip -c "$DUMP" | mysqlc --default-character-set=utf8mb4 "$TARGET_DB"

echo "Verifying"
problems=0
while IFS=$'\t' read -r table expected; do
    actual="$(mysqlc -N -B -e "SELECT COUNT(*) FROM \`$table\`" "$TARGET_DB" | tr -d '\r')"
    if [ "$actual" != "$expected" ]; then echo "  $table: expected $expected rows, found $actual"; problems=$((problems + 1)); fi
done < <(tr -d '\r' < "$SOURCE/row-counts.tsv")
triggers="$(mysqlc -N -B -e "SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = '$TARGET_DB'" | tr -d '\r')"
if [ "$triggers" != "$(tr -d '\r' < "$SOURCE/trigger-count.txt")" ]; then
    echo "  triggers: expected $(cat "$SOURCE/trigger-count.txt"), found $triggers (is log_bin_trust_function_creators=1 set?)"; problems=$((problems + 1))
fi
tables="$(wc -l < "$SOURCE/row-counts.tsv" | tr -d ' ')"
if [ "$problems" -gt 0 ]; then echo "Restore verification FAILED ($problems problem(s))."; exit 1; fi
echo "Verified: $tables tables with matching row counts, $triggers append-only triggers."

if [ "$PHOTOS" = 1 ]; then
    ARCHIVE="$SOURCE/photos.tar.gz"
    if [ -f "$ARCHIVE.gpg" ]; then gpg --batch --decrypt --output "$WORK/photos.tar.gz" "$ARCHIVE.gpg"; ARCHIVE="$WORK/photos.tar.gz"; fi
    if [ "$LIVE" = 1 ]; then
        [ -d storage/app/photos ] && mv storage/app/photos "storage/app/photos.before-restore-$(date +%Y%m%d-%H%M%S)"
        tar -xzf "$ARCHIVE" -C storage/app
        echo "Photos restored (the previous folder was kept next to it)."
    else
        mkdir -p "$WORK/photos-check" && tar -xzf "$ARCHIVE" -C "$WORK/photos-check"
        echo "Photo archive readable: $(find "$WORK/photos-check" -type f | wc -l | tr -d ' ') files."
    fi
fi

if [ "$LIVE" = 1 ]; then
    php artisan migrate --force
    php artisan optimize:clear && php artisan optimize
    php artisan queue:restart
    php artisan up
    echo "Live database restored from $SOURCE."
fi
