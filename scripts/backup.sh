#!/usr/bin/env bash
# hammana backup (docs/DEPLOYMENT.md §9): a consistent MySQL dump with triggers, the private
# photos, row counts for restore verification, and checksums. Run nightly from cron.
#
# Environment (all optional):
#   BACKUP_DIR=/var/backups/zaryab   where backups go (one folder per run)
#   KEEP_DAYS=14                     local retention
#   BACKUP_GPG_RECIPIENT=key-id      encrypt every file to this GPG public key (recommended)
#   BACKUP_RSYNC_TARGET=user@host:/backups/zaryab/   copy each run off the server
#   MYSQL_BIN_DIR=/usr/bin           where mysqldump and mysql live
#
# APP_KEY and ZARYAB_HASH_KEY are NOT in the backup: store them separately (password manager).
# Without APP_KEY, national IDs, messages and counseling notes in a backup cannot be read.
set -euo pipefail
umask 077

APP_DIR="${APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/zaryab}"
KEEP_DAYS="${KEEP_DAYS:-14}"
BIN="${MYSQL_BIN_DIR:+$MYSQL_BIN_DIR/}"
cd "$APP_DIR"

env_get() { grep -E "^$1=" .env | tail -n 1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"; }
DB_HOST="$(env_get DB_HOST)"; DB_PORT="$(env_get DB_PORT)"; DB_NAME="${DB_DATABASE_OVERRIDE:-$(env_get DB_DATABASE)}"
DB_USER="$(env_get DB_USERNAME)"; DB_PASS="$(env_get DB_PASSWORD)"

STAMP="$(date +%Y%m%d-%H%M%S)"
TARGET="$BACKUP_DIR/$STAMP"
mkdir -p "$TARGET"

# Credentials in a private temp file, never on the command line (visible in ps).
CNF="$(mktemp)"
trap 'rm -f "$CNF"' EXIT
printf '[client]\nhost=%s\nport=%s\nuser=%s\npassword="%s"\n' "${DB_HOST:-127.0.0.1}" "${DB_PORT:-3306}" "$DB_USER" "$DB_PASS" > "$CNF"

echo "[$STAMP] Backing up database $DB_NAME"
"${BIN}mysqldump" --defaults-extra-file="$CNF" --single-transaction --quick --routines --triggers \
    --hex-blob --no-tablespaces --set-gtid-purged=OFF --default-character-set=utf8mb4 "$DB_NAME" \
    | gzip -9 > "$TARGET/database.sql.gz"

# Row counts for the restore check (volatile tables excluded: they change between dump and count).
"${BIN}mysql" --defaults-extra-file="$CNF" -N -B -e \
    "SELECT table_name FROM information_schema.tables WHERE table_schema = '$DB_NAME' AND table_type = 'BASE TABLE' AND table_name NOT IN ('sessions','cache','cache_locks','jobs','failed_jobs') ORDER BY table_name" "$DB_NAME" \
    | tr -d '\r' | while read -r table; do
        printf '%s\t%s\n' "$table" "$("${BIN}mysql" --defaults-extra-file="$CNF" -N -B -e "SELECT COUNT(*) FROM \`$table\`" "$DB_NAME" | tr -d '\r')"
    done > "$TARGET/row-counts.tsv"
"${BIN}mysql" --defaults-extra-file="$CNF" -N -B -e \
    "SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = '$DB_NAME'" | tr -d '\r' > "$TARGET/trigger-count.txt"

echo "Backing up photos"
if [ -d storage/app/photos ]; then
    tar -czf "$TARGET/photos.tar.gz" -C storage/app photos
fi

{
    echo "created_at=$STAMP"
    echo "database=$DB_NAME"
    echo "app_version=$(git rev-parse --short HEAD 2>/dev/null || echo unknown)"
    echo "last_migration=$(ls database/migrations | sort | tail -n 1)"
} > "$TARGET/manifest.txt"

if [ -n "${BACKUP_GPG_RECIPIENT:-}" ]; then
    echo "Encrypting for $BACKUP_GPG_RECIPIENT"
    for f in "$TARGET"/database.sql.gz "$TARGET"/photos.tar.gz; do
        [ -f "$f" ] && gpg --batch --yes --trust-model always --encrypt --recipient "$BACKUP_GPG_RECIPIENT" --output "$f.gpg" "$f" && rm -f "$f"
    done
fi

(cd "$TARGET" && sha256sum ./* > SHA256SUMS)

if [ -n "${BACKUP_RSYNC_TARGET:-}" ]; then
    echo "Copying off the server to $BACKUP_RSYNC_TARGET"
    rsync -a "$TARGET" "$BACKUP_RSYNC_TARGET"
fi

find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -mtime +"$KEEP_DAYS" -exec rm -rf {} +
echo "Done: $TARGET ($(du -sh "$TARGET" | cut -f1))"
