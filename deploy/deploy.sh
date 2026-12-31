#!/usr/bin/env bash
# Updates a server that was set up as described in docs/deployment.md.
set -euo pipefail
cd /var/www/nexora
git pull --ff-only

cd frontend && npm ci && npm run build

cd ../backend
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
php artisan down --retry=15
trap 'php artisan up' EXIT
php artisan migrate --force
php artisan db:seed --class=RoleSeeder --force # brings roles and permissions in line with the code
php artisan optimize
php artisan queue:restart
sudo systemctl reload php8.3-fpm
