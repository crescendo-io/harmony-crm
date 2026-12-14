#!/bin/bash

set -e

cd "$(dirname "$0")/.."
source .env

COUNT="${1:-50}"

docker exec "${APP_NAME}-wp" php -r "require '/var/www/html/wp-load.php'; echo harmony_crm_seed_tasks((int) ${COUNT}, true);"