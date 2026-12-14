<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit(1);
}

$count = isset($args[0]) ? (int) $args[0] : HARMONY_CRM_SEED_CONTACT_COUNT;
$replace = true;

$created = harmony_crm_seed_contacts($count, $replace);

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::success(sprintf('%d contacts créés.', $created));
} else {
    echo $created . PHP_EOL;
}