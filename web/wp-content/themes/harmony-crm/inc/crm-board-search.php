<?php

declare(strict_types=1);

/**
 * Recherche texte libre sur les tableaux pipeline (contacts / projets).
 */
function harmony_crm_board_search_from_request(): string
{
    if (!isset($_POST['search'])) {
        return '';
    }

    return harmony_crm_sanitize_board_search_query((string) wp_unslash((string) $_POST['search']));
}

function harmony_crm_sanitize_board_search_query(string $raw): string
{
    $raw = trim(sanitize_text_field($raw));
    if ($raw === '') {
        return '';
    }

    if (function_exists('mb_substr')) {
        return mb_substr($raw, 0, 120);
    }

    return substr($raw, 0, 120);
}

function harmony_crm_board_search_normalize(string $text): string
{
    if (function_exists('mb_strtolower')) {
        return mb_strtolower($text);
    }

    return strtolower($text);
}

function harmony_crm_board_search_blob_matches(string $query, string $blob): bool
{
    $query = harmony_crm_sanitize_board_search_query($query);
    if ($query === '') {
        return true;
    }

    $tokens = preg_split('/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($tokens) || $tokens === []) {
        return true;
    }

    $haystack = harmony_crm_board_search_normalize($blob);

    foreach ($tokens as $token) {
        $needle = harmony_crm_board_search_normalize($token);
        if ($needle === '') {
            continue;
        }
        if (!str_contains($haystack, $needle)) {
            return false;
        }
    }

    return true;
}

/**
 * @param array<string, string> $values
 */
function harmony_crm_board_search_blob_from_custom_field_values(array $values): string
{
    $parts = [];
    foreach ($values as $value) {
        if (!function_exists('harmony_crm_stringify_custom_field_storage_value')) {
            $parts[] = is_scalar($value) ? (string) $value : '';
            continue;
        }
        $parts[] = harmony_crm_stringify_custom_field_storage_value($value);
    }

    return implode(' ', $parts);
}

/**
 * @param array<string, mixed> $contact
 */
function harmony_crm_contact_board_search_blob(array $contact): string
{
    if (!function_exists('harmony_crm_apply_contact_profile_defaults')) {
        return '';
    }

    $contact = harmony_crm_apply_contact_profile_defaults($contact);
    $parts = [
        (string) ($contact['name'] ?? ''),
        (string) ($contact['company'] ?? ''),
        (string) ($contact['email'] ?? ''),
        (string) ($contact['phone'] ?? ''),
        (string) ($contact['notes'] ?? ''),
        (string) ($contact['id'] ?? ''),
    ];

    if (function_exists('harmony_crm_contact_profile_defaults')) {
        foreach (array_keys(harmony_crm_contact_profile_defaults()) as $key) {
            $parts[] = (string) ($contact[$key] ?? '');
        }
    }

    if (function_exists('harmony_crm_get_contact_sources')) {
        $source = (string) ($contact['source'] ?? '');
        $sources = harmony_crm_get_contact_sources();
        if ($source !== '' && isset($sources[$source])) {
            $parts[] = (string) $sources[$source];
        }
    }

    if (function_exists('harmony_crm_read_contact_custom_field_values')) {
        $parts[] = harmony_crm_board_search_blob_from_custom_field_values(
            harmony_crm_read_contact_custom_field_values($contact)
        );
    }

    return implode(' ', array_filter($parts, static fn (string $p): bool => trim($p) !== ''));
}

/**
 * @param array<string, mixed> $contact
 */
function harmony_crm_contact_matches_board_search(array $contact, string $query): bool
{
    return harmony_crm_board_search_blob_matches($query, harmony_crm_contact_board_search_blob($contact));
}

/**
 * @param array<string, mixed> $project
 */
function harmony_crm_project_board_search_blob(array $project): string
{
    $parts = [
        (string) ($project['name'] ?? ''),
        (string) ($project['company'] ?? ''),
        (string) ($project['notes'] ?? ''),
        (string) ($project['deal_value'] ?? ''),
        (string) ($project['priority'] ?? ''),
        (string) ($project['id'] ?? ''),
    ];

    $post_id = (int) ($project['id'] ?? 0);
    if ($post_id > 0 && function_exists('harmony_crm_read_project_post_custom_field_values')) {
        $parts[] = harmony_crm_board_search_blob_from_custom_field_values(
            harmony_crm_read_project_post_custom_field_values($post_id)
        );
    }

    return implode(' ', array_filter($parts, static fn (string $p): bool => trim($p) !== ''));
}

/**
 * @param array<string, mixed> $project
 */
function harmony_crm_project_matches_board_search(array $project, string $query): bool
{
    return harmony_crm_board_search_blob_matches($query, harmony_crm_project_board_search_blob($project));
}