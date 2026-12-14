#!/bin/bash

set -e

cd "$(dirname "$0")/.."
source .env

COUNT="${1:-100}"

docker exec "${APP_NAME}-wp" php -r "require '/var/www/html/wp-load.php'; echo harmony_crm_seed_contacts((int) ${COUNT}, true);"