#!/bin/bash

set -e

cd "$(dirname "$0")/.."
source .env

COUNT="${1:-2000}"
MODE="${2:-replace}"

if [ "${MODE}" = "add" ]; then
  docker exec "${APP_NAME}-wp" php -r "require '/var/www/html/wp-load.php'; echo harmony_crm_seed_contacts_until((int) ${COUNT});"
else
  docker exec "${APP_NAME}-wp" php -r "require '/var/www/html/wp-load.php'; echo harmony_crm_seed_contacts((int) ${COUNT}, true);"
fi