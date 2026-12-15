<?php

declare(strict_types=1);

/**
 * Noms de mois en français (affichage CRM, indépendant de la locale WordPress).
 *
 * @return array<int, string>
 */
function harmony_crm_month_names_fr(): array
{
    return [
        1  => __('janvier', 'default'),
        2  => __('février', 'default'),
        3  => __('mars', 'default'),
        4  => __('avril', 'default'),
        5  => __('mai', 'default'),
        6  => __('juin', 'default'),
        7  => __('juillet', 'default'),
        8  => __('août', 'default'),
        9  => __('septembre', 'default'),
        10 => __('octobre', 'default'),
        11 => __('novembre', 'default'),
        12 => __('décembre', 'default'),
    ];
}

function harmony_crm_date_locale_for_js(): string
{
    return 'fr-FR';
}

function harmony_crm_parse_date_to_timestamp(string $raw): int
{
    $raw = trim($raw);
    if ($raw === '') {
        return 0;
    }

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
        $dt = date_create_immutable($raw . ' 12:00:00', wp_timezone());
        if ($dt instanceof DateTimeImmutable) {
            return $dt->getTimestamp();
        }
    }

    $ts = strtotime($raw);

    return $ts ? $ts : 0;
}

function harmony_crm_format_date_short(string $raw): string
{
    $ts = harmony_crm_parse_date_to_timestamp($raw);
    if ($ts <= 0) {
        return '';
    }

    if (function_exists('wp_date')) {
        return wp_date('d/m/Y', $ts, wp_timezone());
    }

    return date_i18n('d/m/Y', $ts);
}

function harmony_crm_format_date_long(string $raw): string
{
    $ts = harmony_crm_parse_date_to_timestamp($raw);
    if ($ts <= 0) {
        return '';
    }

    if (function_exists('wp_date')) {
        $switched = function_exists('switch_to_locale') ? switch_to_locale('fr_FR') : false;
        $out = wp_date('j F Y', $ts, wp_timezone());
        if ($switched) {
            restore_previous_locale();
        }

        return $out;
    }

    $day = (int) gmdate('j', $ts);
    $month = (int) gmdate('n', $ts);
    $year = gmdate('Y', $ts);
    $names = harmony_crm_month_names_fr();

    return $day . ' ' . ($names[$month] ?? (string) $month) . ' ' . $year;
}

function harmony_crm_format_datetime_short(string $raw): string
{
    $ts = harmony_crm_parse_date_to_timestamp($raw);
    if ($ts <= 0) {
        return '';
    }

    if (function_exists('wp_date')) {
        return wp_date('d/m/Y H:i', $ts, wp_timezone());
    }

    return date_i18n('d/m/Y H:i', $ts);
}

function harmony_crm_format_period_range(string $from, string $to): string
{
    $from_fmt = harmony_crm_format_date_short($from);
    $to_fmt = harmony_crm_format_date_short($to);
    if ($from_fmt === '' && $to_fmt === '') {
        return '';
    }
    if ($from_fmt !== '' && $to_fmt !== '') {
        return sprintf(
            /* translators: 1: from date 2: to date */
            __('%1$s → %2$s', 'default'),
            $from_fmt,
            $to_fmt
        );
    }

    return $from_fmt !== '' ? $from_fmt : $to_fmt;
}

/**
 * @param array<string, mixed> $doc
 * @return array<string, mixed>
 */
function harmony_crm_append_finance_document_date_displays(array $doc): array
{
    foreach (['issue_date', 'created_date', 'sent_date', 'due_date', 'valid_until'] as $key) {
        $value = (string) ($doc[$key] ?? '');
        if ($value === '') {
            continue;
        }
        $doc[$key . '_display'] = harmony_crm_format_date_short($value);
    }

    return $doc;
}