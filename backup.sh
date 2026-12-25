#!/usr/bin/env bash
#
# Daily backup of the database and uploaded files to Google Drive.
# Run on the server, in the project folder. First-time steps: README.md, "Daily backup".
#
#   ./backup.sh --setup   # connect Google Drive, back up once, then every night
#   ./backup.sh           # back up now (what runs every night)
#   ./backup.sh --check   # download the newest backup from Drive and test it
#
# On Drive, in "Inventory backups":
#   daily/    one database file a day, the last 30 days
#   monthly/  the first one of each month, never deleted
#   files/    uploaded files, such as logos and certificates
#
# The last 7 daily files also stay in storage/backups/daily. The result is
# written to storage/app/private/backup-status.json, so the app can warn.
#
set -euo pipefail

cd "$(dirname "$0")"
umask 077
# Cron starts with a very short PATH.
export PATH="$PATH:/usr/local/bin:/snap/bin:$HOME/.local/bin"

REMOTE_NAME="gdrive"
REMOTE="${BACKUP_REMOTE:-$REMOTE_NAME:Inventory backups}"
LOCAL="storage/backups/daily"
STATUS="storage/app/private/backup-status.json"
KEEP_DAYS=30
KEEP_LOCAL_DAYS=7

step() { printf '\n==> %s\n' "$*"; }
fail() { REASON="$*"; printf '\nBackup failed: %s\n' "$*" >&2; exit 1; }

# Value of KEY from .env (quotes removed).
env_value() {
    { grep -E "^$1=" .env || true; } | tail -n 1 | cut -d= -f2- | tr -d '\r' | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"
}

[ -f .env ] || fail ".env not found. Run this in the project folder on the server."
DB_NAME=$(env_value DB_DATABASE)

db_args() {
    printf '%s\n' -h "$(env_value DB_HOST | grep . || echo 127.0.0.1)" -P "$(env_value DB_PORT | grep . || echo 3306)" -u "$(env_value DB_USERNAME)"
}

# The dump program writes this line last, so a file cut short doesn't have it.
is_whole() { gzip -t "$1" 2>/dev/null && gunzip -c "$1" | tail -n 5 | grep -q 'Dump completed'; }

# write_status ok|failed REASON. Keeps the time of the last good backup.
write_status() {
    local now good
    now=$(date -u +%Y-%m-%dT%H:%M:%SZ)
    good=$(grep -o '"last_success":"[^"]*"' "$STATUS" 2>/dev/null | cut -d'"' -f4 || true)
    [ "$1" = ok ] && good=$now
    mkdir -p "$(dirname "$STATUS")"
    printf '{"result":"%s","tried_at":"%s","last_success":"%s","reason":"%s"}\n' "$1" "$now" "$good" "$(printf '%s' "$2" | tr -d '"\\\n')" > "$STATUS.new"
    chmod 644 "$STATUS.new" # the web server may be another user
    mv "$STATUS.new" "$STATUS"
}

need_rclone() {
    command -v rclone >/dev/null || fail "rclone not found. Install it: sudo apt install rclone"
}

backup() {
    mkdir -p "$LOCAL"
    exec 9> "$LOCAL/.lock"
    flock -n 9 || { echo "Another backup is running."; exit 0; }
    REASON="It stopped unexpectedly. See storage/logs/backup.log."
    trap 'code=$?; [ "$code" = 0 ] || write_status failed "$REASON"' EXIT

    printf '\n%s\n' "=== $(TZ=Asia/Kolkata date '+%d %b %Y %H:%M') ==="
    need_rclone
    case "$(env_value DB_CONNECTION)" in
        mysql|mariadb) command -v mysqldump >/dev/null || fail "mysqldump not found." ;;
        *) fail "Only MySQL and MariaDB can be backed up." ;;
    esac

    step "Saving the database"
    local name file month args
    name="inventory-$(TZ=Asia/Kolkata date +%Y-%m-%d-%H%M%S).sql.gz"
    file="$LOCAL/$name"
    month=$(TZ=Asia/Kolkata date +%Y-%m)
    mapfile -t args < <(db_args)
    MYSQL_PWD="$(env_value DB_PASSWORD)" mysqldump --single-transaction --quick --no-tablespaces "${args[@]}" "$DB_NAME" | gzip > "$file" \
        || { rm -f "$file"; fail "The database could not be saved."; }
    is_whole "$file" || { rm -f "$file"; fail "The database file is not complete."; }
    echo "$name ($(du -h "$file" | cut -f1))"

    # rclone compares the checksum after every upload.
    step "Sending it to Google Drive"
    rclone copyto "$file" "$REMOTE/daily/$name" || fail "Google Drive did not take the file. Run ./backup.sh to see why."
    [ "$(rclone lsf "$REMOTE/daily" --include "$name")" = "$name" ] || fail "The file is not on Google Drive after sending it."

    if [ -z "$(rclone lsf "$REMOTE/monthly" --include "inventory-$month-*.sql.gz" 2>/dev/null || true)" ]; then
        rclone copyto "$file" "$REMOTE/monthly/$name" || fail "Google Drive did not take the monthly copy."
        echo "Kept as the copy for $month."
    fi

    if [ -d storage/app/public ]; then
        step "Sending uploaded files"
        rclone copy storage/app/public "$REMOTE/files" --exclude .gitignore || fail "Google Drive did not take the uploaded files."
    fi

    # Only now that a new one is safe.
    step "Deleting old daily files"
    rclone delete "$REMOTE/daily" --min-age "${KEEP_DAYS}d" --include 'inventory-*.sql.gz' || echo "Could not delete old files on Drive. Trying again tomorrow."
    find "$LOCAL" -name 'inventory-*.sql.gz' -mtime "+$KEEP_LOCAL_DAYS" -delete

    write_status ok ""
    printf '\nBackup done.\n'
}

check() {
    need_rclone
    local newest dir args now saved
    newest=$(rclone lsf "$REMOTE/daily" --include 'inventory-*.sql.gz' | sort | tail -n 1)
    [ -n "$newest" ] || fail "There is no backup on Google Drive."
    dir=$(mktemp -d)
    trap "rm -rf '$dir'" EXIT
    step "Downloading $newest"
    rclone copyto "$REMOTE/daily/$newest" "$dir/$newest" || fail "It could not be downloaded."
    is_whole "$dir/$newest" || fail "The file is damaged or not complete."

    saved=$(gunzip -c "$dir/$newest" | grep -c '^CREATE TABLE ' || true)
    mapfile -t args < <(db_args)
    now=$(MYSQL_PWD="$(env_value DB_PASSWORD)" mysql "${args[@]}" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'" "$DB_NAME") || fail "The database could not be read."
    echo "Tables in the backup: $saved. In the database now: $now."
    [ "$saved" = "$now" ] || fail "The number of tables differs. If you deployed since that backup, run ./backup.sh and check again."
    printf '\nThe newest backup on Google Drive is whole.\n'
}

setup() {
    need_rclone
    command -v crontab >/dev/null || fail "crontab not found. Install it: sudo apt install cron"

    if [ -z "${BACKUP_REMOTE:-}" ] && ! rclone lsd "$REMOTE_NAME:" >/dev/null 2>&1; then
        step "Connecting Google Drive"
        local id secret
        read -rp "Client ID: " id
        read -rsp "Client secret (not shown while you paste): " secret; echo
        [ -n "$id" ] && [ -n "$secret" ] || fail "Both are needed. See README.md, Daily backup."
        echo "Now open the http://127.0.0.1:53682/... link below in the browser on your own computer."
        # drive.file: this server can only reach files it made itself, not the rest of your Drive.
        rclone config create "$REMOTE_NAME" drive client_id="$id" client_secret="$secret" scope=drive.file >/dev/null \
            || fail "Google Drive was not connected."
        rclone lsd "$REMOTE_NAME:" >/dev/null || fail "Google Drive did not answer. Check the client ID and secret, then run --setup again."
    fi
    echo "Google Drive is connected."

    bash ./backup.sh || exit 1

    step "Every night"
    # 23:40 in India, in the server's own time.
    local at line
    at=$(date -d 'TZ="Asia/Kolkata" 23:40' '+%-M %-H')
    line="$at * * * cd '$PWD' && bash ./backup.sh >> storage/logs/backup.log 2>&1 # inventory-backup"
    { crontab -l 2>/dev/null | grep -v '# inventory-backup$' || true; echo "$line"; } | crontab -
    echo "It will run every night at 11:40 pm, Indian time."
}

case "${1:-}" in
    "") backup ;;
    --check) check ;;
    --setup) setup ;;
    -h|--help) sed -n '2,18p' "$0" ;;
    *) echo "Unknown option: $1" >&2; exit 1 ;;
esac
