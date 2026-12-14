<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit(1);
}

$count = isset($args[0]) ? (int) $args[0] : 50;
$append = true;

$created = harmony_crm_seed_tasks($count, $append);

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::success(sprintf('%d tâches créées.', $created));
} else {
    echo $created . PHP_EOL;
}