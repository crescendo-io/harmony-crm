#!/bin/bash

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/../.." && pwd)"

# Export variables for docker compose interpolation (${APP_NAME}, ${DOMAIN}, ...)
set -a
# shellcheck disable=SC1091
source "$REPO_ROOT/.docker/.env"
set +a

cd "$REPO_ROOT/.docker"

docker compose -f docker-compose.yml build --no-cache nodejs
docker compose -f docker-compose.yml up -d --force-recreate nodejs
docker compose -f docker-compose.yml up -d
