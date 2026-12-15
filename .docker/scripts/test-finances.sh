#!/usr/bin/env bash
set -euo pipefail
APP_NAME="${APP_NAME:-harmony-crm}"
docker exec "${APP_NAME}-wp" wp harmony test-finances --path=/var/www/html "$@"