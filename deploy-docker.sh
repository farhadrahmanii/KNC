#!/usr/bin/env bash
# Production deploy for the Docker app in /var/www/knc.
# Checks out the pinned commit, rebuilds the app container, then checks login.
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/knc}"
DEPLOY_REF="${DEPLOY_REF:?DEPLOY_REF is required}"
HEALTH_URL="${HEALTH_URL:-https://omarzaymis.com/admin/login}"

cd "$APP_DIR"

if [ ! -d "$APP_DIR/.git" ]; then
  echo "ERROR: $APP_DIR is not a git repository."
  exit 1
fi

if [ ! -f "$APP_DIR/.env" ]; then
  echo "ERROR: $APP_DIR/.env is missing."
  exit 1
fi

if [ ! -f "$APP_DIR/docker-compose.yml" ]; then
  echo "ERROR: $APP_DIR/docker-compose.yml is missing."
  exit 1
fi

echo "==> Snapshot MySQL"
mkdir -p "$APP_DIR/backups"
STAMP="$(date +%Y%m%d-%H%M%S)"
BACKUP_FILE="$APP_DIR/backups/pre-${DEPLOY_REF:0:7}-$STAMP.sql"
docker exec knc-mysql sh -c 'mysqldump -uknc -p"$MYSQL_PASSWORD" --no-tablespaces knc_database' > "$BACKUP_FILE"
test -s "$BACKUP_FILE"
echo "Backup: $BACKUP_FILE"

echo "==> Fetch and check out ${DEPLOY_REF}"
git fetch origin
if ! git cat-file -e "${DEPLOY_REF}^{commit}" 2>/dev/null; then
  echo "ERROR: commit ${DEPLOY_REF} is not reachable after fetch."
  exit 1
fi
git checkout -f "$DEPLOY_REF"

echo "==> Keep uploaded files on the host"
mkdir -p "$APP_DIR/storage/app/public" "$APP_DIR/storage/framework" "$APP_DIR/storage/logs"
if docker ps --format '{{.Names}}' | grep -qx knc-app; then
  docker cp knc-app:/var/www/html/storage/. "$APP_DIR/storage/" || true
fi

echo "==> Rebuild and restart"
docker compose up -d --build

echo "==> Wait for the app"
for i in 1 2 3 4 5 6 7 8 9 10 11 12; do
  if docker exec knc-app php artisan --version >/dev/null 2>&1; then
    break
  fi
  sleep 5
done

docker exec knc-app php artisan migrate --force --no-interaction

echo "==> Health check ${HEALTH_URL}"
ok=0
# The container caches config, routes and views before it answers, so allow about 90 seconds.
for i in $(seq 1 30); do
  if curl -fsS -o /dev/null -w "%{http_code}" "$HEALTH_URL" | grep -Eq '200|302'; then
    ok=1
    break
  fi
  sleep 3
done

if [ "$ok" -ne 1 ]; then
  echo "ERROR: health check failed for ${HEALTH_URL}"
  docker compose ps
  docker logs knc-app --tail 80
  exit 1
fi

echo "Deployed ${DEPLOY_REF}"
docker compose ps
