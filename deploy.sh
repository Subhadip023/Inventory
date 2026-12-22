#!/usr/bin/env bash
#
# One-command deploy for ShopEssey. Run on the server, in the project folder:
#
#   ./deploy.sh            # deploy
#   ./deploy.sh --no-down  # deploy without maintenance mode
#
# Steps:
#   1. Stop if there are uncommitted changes to tracked files (a pull would fail or overwrite them).
#   2. Maintenance mode on (switched off again even if a step fails).
#   3. git pull (fast-forward only).
#   4. composer install, only if composer.lock changed.
#   5. If there are new migrations: back up the database, then migrate.
#   6. bun install (exactly what bun.lock says); then bun run build.
#   7. php artisan optimize:clear and queue:restart.
#
# Needs Bun 1.2 or newer, and Node (Vite runs on it).
#
set -euo pipefail

cd "$(dirname "$0")"

USE_DOWN=1
for arg in "$@"; do
    case "$arg" in
        --no-down) USE_DOWN=0 ;;
        -h|--help) sed -n '2,19p' "$0"; exit 0 ;;
        *) echo "Unknown option: $arg" >&2; exit 1 ;;
    esac
done

step() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
fail() { printf '\n\033[1;31mDeploy failed: %s\033[0m\n' "$*" >&2; exit 1; }

# Value of KEY from .env (quotes removed).
env_value() {
    grep -E "^$1=" .env 2>/dev/null | tail -n 1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"
}

[ -f .env ] || fail ".env not found. Run this in the project folder on the server."

# Checked before anything is touched. Bun's installer puts it in ~/.bun/bin,
# which is not on the PATH of every shell.
export PATH="$PATH:${BUN_INSTALL:-$HOME/.bun}/bin"
step "Checking tools"
command -v bun >/dev/null || fail "Bun not found. Install it (https://bun.sh/docs/installation), then run this again. Nothing was changed."
command -v node >/dev/null || fail "Node not found. Vite needs it to build. Nothing was changed."
BUN_VERSION=$(bun --version)
case "$BUN_VERSION" in
    0.*|1.0.*|1.1.*) fail "Bun $BUN_VERSION is too old to read bun.lock. Run 'bun upgrade'. Nothing was changed." ;;
esac
echo "Bun $BUN_VERSION, Node $(node --version)"

step "Checking for local changes"
if ! git diff --quiet || ! git diff --cached --quiet; then
    git status --short
    fail "There are uncommitted changes to tracked files (listed above). Commit, stash or discard them first."
fi

if [ "$USE_DOWN" = 1 ]; then
    step "Maintenance mode on"
    php artisan down --retry=15 || true
    trap 'php artisan up >/dev/null 2>&1 || true' EXIT
fi

step "Pulling latest code"
BEFORE=$(git rev-parse HEAD)
git pull --ff-only || fail "git pull could not fast-forward. Check 'git status' on the server."
AFTER=$(git rev-parse HEAD)

changed() { [ "$BEFORE" != "$AFTER" ] && git diff --name-only "$BEFORE" "$AFTER" -- "$1" | grep -q .; }

if [ "$BEFORE" = "$AFTER" ]; then
    echo "Already up to date ($(git rev-parse --short HEAD))."
else
    git log --oneline "$BEFORE..$AFTER"
fi

if [ ! -d vendor ] || changed composer.lock; then
    step "Installing PHP packages"
    composer install --no-dev --optimize-autoloader --no-interaction
fi

step "Checking migrations"
PENDING=$(php artisan migrate:status --pending 2>/dev/null | grep -c "Pending" || true)
if [ "${PENDING:-0}" -gt 0 ]; then
    echo "$PENDING new migration(s)."
    BACKUP_DIR="storage/backups"
    mkdir -p "$BACKUP_DIR"
    STAMP=$(date +%Y%m%d-%H%M%S)
    DB_CONNECTION=$(env_value DB_CONNECTION)

    step "Backing up the database before migrating"
    case "$DB_CONNECTION" in
        mysql|mariadb)
            command -v mysqldump >/dev/null || fail "mysqldump not found: back up the database by hand, then run: php artisan migrate --force"
            FILE="$BACKUP_DIR/db-$STAMP.sql.gz"
            MYSQL_PWD="$(env_value DB_PASSWORD)" mysqldump \
                --single-transaction --quick --no-tablespaces \
                -h "$(env_value DB_HOST)" -P "$(env_value DB_PORT)" -u "$(env_value DB_USERNAME)" \
                "$(env_value DB_DATABASE)" | gzip > "$FILE"
            ;;
        sqlite)
            DB_FILE=$(env_value DB_DATABASE)
            DB_FILE=${DB_FILE:-database/database.sqlite}
            FILE="$BACKUP_DIR/db-$STAMP.sqlite"
            cp "$DB_FILE" "$FILE"
            ;;
        *)
            fail "Don't know how to back up '$DB_CONNECTION'. Back up by hand, then run: php artisan migrate --force"
            ;;
    esac
    [ -s "$FILE" ] || fail "Backup file is empty ($FILE). Not migrating."
    echo "Backup: $FILE ($(du -h "$FILE" | cut -f1))"

    step "Running migrations"
    php artisan migrate --force
else
    echo "No new migrations."
fi

step "Building frontend"
# Takes about a second when nothing changed, so it always runs.
bun install --frozen-lockfile
bun run build

step "Clearing caches"
php artisan optimize:clear
php artisan queue:restart || true

if [ "$USE_DOWN" = 1 ]; then
    php artisan up
    trap - EXIT
fi

printf '\n\033[1;32mDeployed %s\033[0m\n' "$(git log -1 --format='%h %s')"
