#!/usr/bin/env bash
# Release a new version without downtime. Run on the server as the therapista user.
#   deploy.sh [branch or tag]
set -euo pipefail

REPO="${REPO:-https://github.com/zumbani/therapista.git}"
BASE="${BASE:-/var/www/therapista}"
REF="${1:-main}"
RELEASE="$BASE/releases/$(date +%Y%m%d%H%M%S)"
KEEP=5

[ -f "$BASE/shared/.env" ] || { echo "Missing $BASE/shared/.env. See docs/DEPLOYMENT.md."; exit 1; }

echo "Fetching $REF"
git clone --quiet --depth 1 --branch "$REF" "$REPO" "$RELEASE"
cd "$RELEASE"

ln -s "$BASE/shared/.env" .env
rm -rf storage
ln -s "$BASE/shared/storage" storage

echo "Installing and building"
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --quiet
npm ci --silent
npm run build:ssr
rm -rf node_modules

echo "Preparing the application"
php artisan storage:link --force
php artisan optimize

if [ -L "$BASE/current" ]; then
    # A backup straight before the schema changes. The release stops here if it fails.
    php artisan backup:run --only-db
fi
php artisan migrate --force

echo "Switching over"
ln -sfn "$RELEASE" "$BASE/current.new"
mv -Tf "$BASE/current.new" "$BASE/current"
sudo systemctl reload php8.3-fpm
php artisan queue:restart
php artisan inertia:stop-ssr || true

# Keep the last few releases for a quick rollback.
ls -1dt "$BASE"/releases/* | tail -n "+$((KEEP + 1))" | xargs -r rm -rf

sleep 3
curl --fail --silent --show-error --output /dev/null "$(php artisan tinker --execute 'echo config("app.url");' | tail -1)/up"
echo "Released $REF as $(basename "$RELEASE")"
