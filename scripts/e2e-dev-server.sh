#!/usr/bin/env bash
set -euo pipefail

PORT="${1:-8100}"

export APP_ENV="testing"
export CAMERA_GATEWAY_DRIVER="fake"

if [ ! -f "public/build/manifest.json" ]; then
    echo "[e2e-dev-server] Building Vite frontend assets..."
    npm run build
fi

echo "[e2e-dev-server] Resetting and seeding testing database via PlaywrightDevSeeder..."
php artisan migrate:fresh --seed --seeder=PlaywrightDevSeeder --env=testing --force

echo "[e2e-dev-server] Starting Laravel dev server on 127.0.0.1:${PORT} (APP_ENV=testing, FakeCameraGateway)..."
exec php artisan serve --host=127.0.0.1 --port="${PORT}" --env=testing
