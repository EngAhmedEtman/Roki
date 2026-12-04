#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
cd -- "$(dirname -- "${BASH_SOURCE[0]}")"
export PATH="$HOME/.local/node/bin:$PATH"
BRANCH="${DEPLOY_BRANCH:-main}"
PHP_BIN="${PHP_BIN:-php}"
BACKUP_ROOT="${BACKUP_ROOT:-$HOME/roki-backups}"

# Lock outside the checkout so two deployments cannot run at the same time.
mkdir -p "$BACKUP_ROOT"
exec 9>"$BACKUP_ROOT/deploy.lock"
flock -n 9 || { echo 'Another deployment is running.' >&2; exit 1; }
for tool in git composer npm tar curl; do
    command -v "$tool" >/dev/null || { echo "Missing required command: $tool" >&2; exit 1; }
done
command -v "$PHP_BIN" >/dev/null
test -f .env || { echo '.env is missing.' >&2; exit 1; }
test "$(git branch --show-current)" = "$BRANCH" || { echo "Switch to $BRANCH first." >&2; exit 1; }
git diff --quiet && git diff --cached --quiet || { echo 'Tracked server changes found. Back them up and reconcile them before deploying.' >&2; exit 1; }
git fetch origin "$BRANCH"
git merge-base --is-ancestor HEAD "origin/$BRANCH" || { echo 'The server branch has diverged; refusing to overwrite changes.' >&2; exit 1; }

RELEASE_BACKUP="$BACKUP_ROOT/$(date -u +%Y%m%dT%H%M%SZ)-$(git rev-parse --short HEAD)"
mkdir -p "$RELEASE_BACKUP"
git rev-parse HEAD > "$RELEASE_BACKUP/revision.txt"
git archive HEAD | gzip > "$RELEASE_BACKUP/source.tar.gz"
cp .env "$RELEASE_BACKUP/environment.env"
tar -czf "$RELEASE_BACKUP/uploads.tar.gz" storage/app/public
if [ -d storage/app/private/orders ]; then
    tar -czf "$RELEASE_BACKUP/order-files.tar.gz" storage/app/private/orders
fi
if [ -d storage/app/private/receipts ]; then
    tar -czf "$RELEASE_BACKUP/receipts.tar.gz" storage/app/private/receipts
fi
if [ -d storage/app/private/print-studio ]; then
    tar -czf "$RELEASE_BACKUP/print-studio-assets.tar.gz" storage/app/private/print-studio
fi

MAINTENANCE=0
finish() {
    status=$?
    if [ "$MAINTENANCE" = 1 ]; then "$PHP_BIN" artisan up || true; fi
    if [ "$status" != 0 ]; then
        echo "Deployment failed. Backup: $RELEASE_BACKUP" >&2
    fi
    exit "$status"
}
trap finish EXIT
# Backups remain private; web assets must be readable by the HTTP server.
umask 022
"$PHP_BIN" artisan down --retry=30
MAINTENANCE=1
git pull --ff-only origin "$BRANCH"
composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev
"$PHP_BIN" scripts/backup-database.php "$RELEASE_BACKUP/database.sqlite"
npm ci --no-audit --no-fund
npm run build
find public/build -type d -exec chmod 0755 {} +
find public/build -type f -exec chmod 0644 {} +
"$PHP_BIN" artisan migrate --force
"$PHP_BIN" artisan roki:setup
"$PHP_BIN" artisan roki:verify-ledger
"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache
if [ ! -e public/storage ]; then "$PHP_BIN" artisan storage:link; fi
"$PHP_BIN" artisan queue:restart
"$PHP_BIN" artisan up
MAINTENANCE=0
SITE_URL="$("$PHP_BIN" scripts/site-url.php)"
curl --fail --silent --show-error --location --max-time 30 "$SITE_URL/up" > /dev/null
curl --fail --silent --show-error --location --max-time 30 "$SITE_URL/" > /dev/null
ASSET_URLS="$("$PHP_BIN" scripts/site-url.php --assets)"
while IFS= read -r asset_url; do
    curl --fail --silent --show-error --location --max-time 30 "$asset_url" > /dev/null
done <<< "$ASSET_URLS"
echo "Deployment complete: $(git rev-parse --short HEAD)"
echo "Verified: $SITE_URL"
echo "Backup: $RELEASE_BACKUP"
