#!/usr/bin/env bash
set -euo pipefail
APP_NAME="${APP_NAME:-harmony-crm}"
QUOTES=30
INVOICES=25
REPLACE=1
while [[ $# -gt 0 ]]; do
  case "$1" in
    --quotes=*) QUOTES="${1#*=}" ;;
    --invoices=*) INVOICES="${1#*=}" ;;
    --replace) REPLACE=1 ;;
    --no-replace) REPLACE=0 ;;
    *) echo "Usage: $0 [--replace|--no-replace] [--quotes=30] [--invoices=25]" >&2; exit 1 ;;
  esac
  shift
done
docker exec \
  -e "HARMONY_FINANCE_SEED_QUOTES=${QUOTES}" \
  -e "HARMONY_FINANCE_SEED_INVOICES=${INVOICES}" \
  -e "HARMONY_FINANCE_SEED_REPLACE=${REPLACE}" \
  "${APP_NAME}-wp" php -r "
define('WP_USE_THEMES', false);
require '/var/www/html/wp-load.php';
\$replace = (int) getenv('HARMONY_FINANCE_SEED_REPLACE') === 1;
\$r = harmony_crm_finance_seed_demo((int) getenv('HARMONY_FINANCE_SEED_QUOTES'), (int) getenv('HARMONY_FINANCE_SEED_INVOICES'), \$replace);
echo sprintf(\"%d devis et %d factures créés (%d contacts utilisés).\n\", \$r['quotes'], \$r['invoices'], \$r['contacts_used']);
"