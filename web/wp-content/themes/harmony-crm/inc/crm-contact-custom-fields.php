<?php

declare(strict_types=1);

const HARMONY_CRM_CONTACT_CUSTOM_FIELDS_OPTION = 'harmony_crm_contact_custom_fields';
const HARMONY_CRM_DEMO_CUSTOM_FIELDS_OPTION = 'harmony_crm_demo_custom_fields';
const HARMONY_CRM_CONTACT_CUSTOM_FIELDS_META = '_harmony_custom_fields';
const HARMONY_CRM_ATTACHMENT_CONTACT_META = '_harmony_crm_contact_id';
const HARMONY_CRM_ATTACHMENT_CUSTOM_FIELD_META = '_harmony_crm_custom_field_id';

function harmony_crm_contact_document_field_meta_key(string $field_id): string
{
    $field_id = sanitize_key($field_id);

    return $field_id !== '' ? '_harmony_cf_' . $field_id : '';
}

function harmony_crm_set_contact_document_field_attachment(int $contact_id, string $field_id, int $attachment_id): void
{
    $meta_key = harmony_crm_contact_document_field_meta_key($field_id);
    if ($contact_id <= 0 || $meta_key === '' || $attachment_id <= 0) {
        return;
    }

    update_post_meta($contact_id, $meta_key, $attachment_id);
}

function harmony_crm_clear_contact_document_field_attachment(int $contact_id, string $field_id): void
{
    $meta_key = harmony_crm_contact_document_field_meta_key($field_id);
    if ($contact_id <= 0 || $meta_key === '') {
        return;
    }

    delete_post_meta($contact_id, $meta_key);
}

function harmony_crm_get_contact_document_field_attachment(int $contact_id, string $field_id): int
{
    $meta_key = harmony_crm_contact_document_field_meta_key($field_id);
    if ($contact_id <= 0 || $meta_key === '') {
        return 0;
    }

    return (int) get_post_meta($contact_id, $meta_key, true);
}

/**
 * @return array<string, mixed>
 */
function harmony_crm_decode_custom_fields_meta_json(string $json): array
{
    $json = trim(wp_unslash($json));
    if ($json === '') {
        return [];
    }

    $decoded = json_decode($json, true);
    if (!is_array($decoded)) {
        $decoded = json_decode(stripslashes($json), true);
    }

    return is_array($decoded) ? $decoded : [];
}

function harmony_crm_persist_document_field_side_meta(int $contact_id, array $values): void
{
    harmony_crm_persist_contact_custom_field_value_metas($contact_id, $values);
}

/**
 * Stockage fiable : une meta WordPress par champ (_harmony_cf_{id}).
 *
 * @param array<string, string> $sanitized
 */
function harmony_crm_persist_contact_custom_field_value_metas(int $contact_id, array $sanitized, ?array $defs = null): void
{
    if ($contact_id <= 0) {
        return;
    }

    if ($defs === null) {
        $defs = harmony_crm_get_contact_custom_field_defs();
    }

    $defs_by_id = [];
    foreach ($defs as $def) {
        $defs_by_id[$def['id']] = $def;
    }

    foreach ($defs_by_id as $field_id => $def) {
        $meta_key = harmony_crm_contact_document_field_meta_key((string) $field_id);
        if ($meta_key === '') {
            continue;
        }

        if (!array_key_exists($field_id, $sanitized)) {
            continue;
        }

        $value = (string) $sanitized[$field_id];
        if ($value === '') {
            delete_post_meta($contact_id, $meta_key);
            continue;
        }

        if (($def['type'] ?? '') === 'document') {
            $attachment_id = harmony_crm_document_attachment_id_from_storage($value);
            if ($attachment_id > 0) {
                update_post_meta($contact_id, $meta_key, $attachment_id);
            }

            continue;
        }

        update_post_meta($contact_id, $meta_key, $value);
    }
}

/**
 * Onglets autorisés pour les champs personnalisés.
 *
 * @return array<string, string>
 */
function harmony_crm_contact_custom_field_tabs(): array
{
    return [
        'overview'     => __('Synthèse', 'default'),
        'identity'     => __('Identité', 'default'),
        'coordinates'  => __('Coordonnées', 'default'),
        'commercial'   => __('Commercial', 'default'),
        'tasks'        => __('Tâches', 'default'),
        'notes'        => __('Notes', 'default'),
    ];
}

/**
 * @return array<string, string>
 */
function harmony_crm_contact_custom_field_types(): array
{
    return [
        'text'     => __('Texte court', 'default'),
        'textarea' => __('Texte long', 'default'),
        'number'   => __('Nombre', 'default'),
        'date'     => __('Date', 'default'),
        'url'      => __('URL', 'default'),
        'select'   => __('Liste', 'default'),
        'document' => __('Document', 'default'),
    ];
}

/**
 * @return array<string, string>
 */
function harmony_crm_get_custom_field_document_mimes(): array
{
    $mimes = [
        'pdf'  => 'application/pdf',
        'jpg|jpeg|jpe' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls'  => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'txt'  => 'text/plain',
    ];

    $allowed = get_allowed_mime_types();
    $filtered = [];

    foreach ($mimes as $ext => $mime) {
        if (in_array($mime, $allowed, true)) {
            $filtered[$ext] = $mime;
        }
    }

    return $filtered !== [] ? $filtered : $mimes;
}

/**
 * @return array<int, array{
 *     id: string,
 *     label: string,
 *     tab: string,
 *     type: string,
 *     options: array<int, array{value: string, label: string}>,
 *     full_width: bool
 * }>
 */
function harmony_crm_get_contact_custom_field_defs(): array
{
    $raw = get_option(HARMONY_CRM_CONTACT_CUSTOM_FIELDS_OPTION, []);
    if (!is_array($raw)) {
        return [];
    }

    $defs = [];
    $tabs = harmony_crm_contact_custom_field_tabs();
    $types = harmony_crm_contact_custom_field_types();

    foreach ($raw as $item) {
        if (!is_array($item)) {
            continue;
        }
        $normalized = harmony_crm_normalize_custom_field_def($item, $tabs, $types);
        if ($normalized !== null) {
            $defs[] = $normalized;
        }
    }

    return $defs;
}

/**
 * @param array<string, mixed> $item
 * @param array<string, string> $tabs
 * @param array<string, string> $types
 * @return array{id: string, label: string, tab: string, type: string, options: array<int, array{value: string, label: string}>, full_width: bool}|null
 */
function harmony_crm_normalize_custom_field_def(array $item, array $tabs, array $types): ?array
{
    $id = isset($item['id']) ? sanitize_key((string) $item['id']) : '';
    $label = isset($item['label']) ? sanitize_text_field((string) $item['label']) : '';
    $tab = isset($item['tab']) ? sanitize_key((string) $item['tab']) : '';
    $type = isset($item['type']) ? sanitize_key((string) $item['type']) : 'text';
    $full_width = !empty($item['full_width']);

    if ($id === '' || $label === '' || !isset($tabs[$tab])) {
        return null;
    }

    if (!isset($types[$type])) {
        $type = 'text';
    }

    $options = [];
    if ($type === 'select' && isset($item['options']) && is_array($item['options'])) {
        foreach ($item['options'] as $option) {
            if (is_array($option)) {
                $value = sanitize_key((string) ($option['value'] ?? ''));
                $opt_label = sanitize_text_field((string) ($option['label'] ?? ''));
            } else {
                $value = sanitize_key((string) $option);
                $opt_label = sanitize_text_field((string) $option);
            }
            if ($value === '' || $opt_label === '') {
                continue;
            }
            $options[] = ['value' => $value, 'label' => $opt_label];
        }
    }

    if ($type === 'select' && $options === []) {
        return null;
    }

    return [
        'id'         => $id,
        'label'      => $label,
        'tab'        => $tab,
        'type'       => $type,
        'options'    => $options,
        'full_width' => $full_width,
    ];
}

/**
 * @param array<int, array<string, mixed>> $defs
 */
function harmony_crm_save_contact_custom_field_defs(array $defs): bool
{
    return update_option(HARMONY_CRM_CONTACT_CUSTOM_FIELDS_OPTION, $defs, false);
}

function harmony_crm_make_unique_custom_field_id(string $label, array $existing_ids): string
{
    $base = sanitize_title($label);
    if ($base === '') {
        $base = 'champ';
    }
    $base = preg_replace('/[^a-z0-9_]/', '_', $base) ?? 'champ';
    $base = trim($base, '_');
    if ($base === '') {
        $base = 'champ';
    }
    if (strlen($base) > 40) {
        $base = substr($base, 0, 40);
    }

    $id = 'cf_' . $base;
    $index = 2;
    while (in_array($id, $existing_ids, true)) {
        $id = 'cf_' . $base . '_' . $index;
        $index++;
    }

    return $id;
}

/**
 * @return array<string, string>
 */
function harmony_crm_read_post_custom_field_values(int $post_id, ?array $defs = null): array
{
    $values = [];

    if ($defs === null) {
        $defs = harmony_crm_get_contact_custom_field_defs();
    }

    foreach ($defs as $def) {
        $field_id = (string) ($def['id'] ?? '');
        if ($field_id === '') {
            continue;
        }

        $meta_key = harmony_crm_contact_document_field_meta_key($field_id);
        if ($meta_key === '') {
            continue;
        }

        $raw_meta = get_post_meta($post_id, $meta_key, true);
        if ($raw_meta === '' || $raw_meta === false) {
            continue;
        }

        if (($def['type'] ?? '') === 'document') {
            $attachment_id = is_numeric($raw_meta)
                ? (int) $raw_meta
                : harmony_crm_document_attachment_id_from_storage((string) $raw_meta);
            if ($attachment_id > 0) {
                $encoded = harmony_crm_encode_document_custom_field_value($attachment_id);
                if ($encoded !== '') {
                    $values[$field_id] = $encoded;
                }
            }

            continue;
        }

        $values[$field_id] = (string) $raw_meta;
    }

    $raw_blob = get_post_meta($post_id, HARMONY_CRM_CONTACT_CUSTOM_FIELDS_META, true);
    $from_blob = [];

    if (is_array($raw_blob)) {
        foreach ($raw_blob as $key => $value) {
            $id = sanitize_key((string) $key);
            if ($id !== '') {
                $from_blob[$id] = harmony_crm_stringify_custom_field_storage_value($value);
            }
        }
    } elseif (is_string($raw_blob) && $raw_blob !== '') {
        $decoded = harmony_crm_decode_custom_fields_meta_json($raw_blob);
        foreach ($decoded as $key => $value) {
            $id = sanitize_key((string) $key);
            if ($id !== '') {
                $from_blob[$id] = harmony_crm_stringify_custom_field_storage_value($value);
            }
        }
    }

    foreach ($from_blob as $id => $stored) {
        if ($stored === '') {
            continue;
        }
        if (!isset($values[$id]) || $values[$id] === '') {
            $values[$id] = $stored;
        }
    }

    return $values;
}

/**
 * @param array<string, mixed> $contact
 * @return array<string, string>
 */
function harmony_crm_read_contact_custom_field_values(array $contact): array
{
    $id = isset($contact['id']) ? (string) $contact['id'] : '';
    if ($id !== '' && harmony_crm_is_demo_contact_id($id)) {
        return harmony_crm_read_demo_contact_custom_field_values($id);
    }

    $post_id = (int) $id;
    if ($post_id > 0) {
        return harmony_crm_read_post_custom_field_values($post_id);
    }

    if (isset($contact['custom_fields']) && is_array($contact['custom_fields'])) {
        $values = [];
        foreach ($contact['custom_fields'] as $key => $value) {
            $field_id = sanitize_key((string) $key);
            if ($field_id !== '') {
                $values[$field_id] = harmony_crm_stringify_custom_field_storage_value($value);
            }
        }

        return $values;
    }

    return [];
}

/**
 * @param array<string, string> $values
 */
function harmony_crm_save_post_custom_field_values(int $post_id, array $values): void
{
    $working = harmony_crm_read_post_custom_field_values($post_id);

    foreach ($values as $field_id => $raw) {
        $id = sanitize_key((string) $field_id);
        if ($id === '') {
            continue;
        }
        $working[$id] = harmony_crm_stringify_custom_field_storage_value($raw);
    }

    harmony_crm_write_post_custom_field_values($post_id, $working);
}

/**
 * @param array<string, string> $working
 */
function harmony_crm_write_post_custom_field_values(int $post_id, array $working, ?array $defs = null): void
{
    if ($defs === null) {
        $defs = harmony_crm_get_contact_custom_field_defs();
    }
    $sanitized = harmony_crm_sanitize_custom_field_values($working, $defs);

    if ($sanitized === [] && $working !== []) {
        foreach ($working as $field_id => $raw) {
            $id = sanitize_key((string) $field_id);
            if ($id !== '') {
                $sanitized[$id] = (string) $raw;
            }
        }
    }

    harmony_crm_persist_contact_custom_field_value_metas($post_id, $sanitized, $defs);

    update_post_meta(
        $post_id,
        HARMONY_CRM_CONTACT_CUSTOM_FIELDS_META,
        wp_json_encode($sanitized, JSON_UNESCAPED_UNICODE)
    );

    $post_type = get_post_type($post_id);
    if ($post_type === HARMONY_CRM_PROJECT_POST_TYPE && function_exists('harmony_crm_sync_custom_field_documents_for_project')) {
        harmony_crm_sync_custom_field_documents_for_project($post_id, $sanitized);
    } else {
        harmony_crm_sync_custom_field_documents_for_contact($post_id, $sanitized);
    }
}

/**
 * @return array<int, string>
 */
function harmony_crm_decode_custom_fields_touched_request(): array
{
    if (!isset($_POST['custom_fields_touched'])) {
        return [];
    }

    $raw = wp_unslash((string) $_POST['custom_fields_touched']);
    if ($raw === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }

    $touched = [];
    foreach ($decoded as $field_id) {
        $id = sanitize_key((string) $field_id);
        if ($id !== '') {
            $touched[] = $id;
        }
    }

    return $touched;
}

/**
 * @return array<string, string>
 */
function harmony_crm_read_demo_contact_custom_field_values(string $demo_id): array
{
    if (!harmony_crm_is_demo_contact_id($demo_id)) {
        return [];
    }

    $all = get_option(HARMONY_CRM_DEMO_CUSTOM_FIELDS_OPTION, []);
    if (!is_array($all)) {
        return [];
    }

    $raw = $all[$demo_id] ?? [];
    if (!is_array($raw)) {
        return [];
    }

    $values = [];
    foreach ($raw as $key => $value) {
        $field_id = sanitize_key((string) $key);
        if ($field_id !== '') {
            $values[$field_id] = harmony_crm_stringify_custom_field_storage_value($value);
        }
    }

    return $values;
}

/**
 * @param array<string, string> $working
 */
function harmony_crm_write_demo_contact_custom_field_values(string $demo_id, array $working): void
{
    if (!harmony_crm_is_demo_contact_id($demo_id)) {
        return;
    }

    $defs = harmony_crm_get_contact_custom_field_defs();
    $sanitized = harmony_crm_sanitize_custom_field_values($working, $defs);

    if ($sanitized === [] && $working !== []) {
        foreach ($working as $field_id => $raw) {
            $id = sanitize_key((string) $field_id);
            if ($id !== '') {
                $sanitized[$id] = (string) $raw;
            }
        }
    }

    $all = get_option(HARMONY_CRM_DEMO_CUSTOM_FIELDS_OPTION, []);
    if (!is_array($all)) {
        $all = [];
    }

    $all[$demo_id] = $sanitized;
    update_option(HARMONY_CRM_DEMO_CUSTOM_FIELDS_OPTION, $all, false);

    harmony_crm_sync_custom_field_documents_for_demo_contact($demo_id, $sanitized);
}

/**
 * @param array<string, string> $sanitized
 */
function harmony_crm_sync_custom_field_documents_for_demo_contact(string $demo_id, array $sanitized): void
{
    if (!harmony_crm_is_demo_contact_id($demo_id)) {
        return;
    }

    $defs_by_id = [];
    foreach (harmony_crm_get_contact_custom_field_defs() as $def) {
        $defs_by_id[$def['id']] = $def;
    }

    foreach ($sanitized as $field_id => $stored) {
        $id = sanitize_key((string) $field_id);
        if ($id === '' || $stored === '') {
            continue;
        }
        $def = $defs_by_id[$id] ?? null;
        if ($def === null || ($def['type'] ?? '') !== 'document') {
            continue;
        }

        $attachment_id = harmony_crm_document_attachment_id_from_storage($stored);
        if ($attachment_id <= 0) {
            continue;
        }

        update_post_meta($attachment_id, HARMONY_CRM_ATTACHMENT_CONTACT_META, $demo_id);
        update_post_meta($attachment_id, HARMONY_CRM_ATTACHMENT_CUSTOM_FIELD_META, $id);
    }
}

function harmony_crm_persist_contact_custom_field_document_upload(
    string $contact_id_raw,
    string $field_id,
    int $attachment_id,
    string $encoded
): void {
    $field_id = sanitize_key($field_id);
    if ($field_id === '' || $attachment_id <= 0 || $encoded === '') {
        return;
    }

    if (harmony_crm_is_demo_contact_id($contact_id_raw)) {
        $existing = harmony_crm_read_demo_contact_custom_field_values($contact_id_raw);
        $existing[$field_id] = $encoded;
        harmony_crm_write_demo_contact_custom_field_values($contact_id_raw, $existing);

        update_post_meta($attachment_id, HARMONY_CRM_ATTACHMENT_CONTACT_META, $contact_id_raw);
        update_post_meta($attachment_id, HARMONY_CRM_ATTACHMENT_CUSTOM_FIELD_META, $field_id);

        return;
    }

    $contact_id = (int) $contact_id_raw;
    if ($contact_id <= 0) {
        return;
    }

    harmony_crm_set_contact_document_field_attachment($contact_id, $field_id, $attachment_id);
    harmony_crm_save_post_custom_field_values($contact_id, [$field_id => $encoded]);
}

/**
 * @param array<string, string> $existing
 * @param array<string, mixed> $incoming
 * @return array<string, string>
 */
function harmony_crm_merge_incoming_custom_field_values(
    array $existing,
    array $incoming,
    array $touched_field_ids = []
): array {
    $merged = $existing;
    $touched = [];
    foreach ($touched_field_ids as $field_id) {
        $id = sanitize_key((string) $field_id);
        if ($id !== '') {
            $touched[$id] = true;
        }
    }

    foreach ($incoming as $field_id => $raw) {
        $id = sanitize_key((string) $field_id);
        if ($id === '') {
            continue;
        }
        $str = harmony_crm_stringify_custom_field_storage_value($raw);
        if (
            $str === ''
            && isset($existing[$id])
            && $existing[$id] !== ''
            && !isset($touched[$id])
        ) {
            continue;
        }
        $merged[$id] = $str;
    }

    return $merged;
}

function harmony_crm_persist_contact_custom_fields_from_request(string $contact_id_raw): void
{
    if (!isset($_POST['custom_fields']) || trim($contact_id_raw) === '') {
        return;
    }

    $incoming = harmony_crm_decode_custom_fields_request();
    if ($incoming === null) {
        return;
    }

    $touched = harmony_crm_decode_custom_fields_touched_request();

    if (harmony_crm_is_demo_contact_id($contact_id_raw)) {
        $existing = harmony_crm_read_demo_contact_custom_field_values($contact_id_raw);
        harmony_crm_write_demo_contact_custom_field_values(
            $contact_id_raw,
            harmony_crm_merge_incoming_custom_field_values($existing, $incoming, $touched)
        );

        return;
    }

    $post_id = (int) $contact_id_raw;
    if ($post_id <= 0 || get_post_type($post_id) !== HARMONY_CRM_CONTACT_POST_TYPE) {
        return;
    }

    $existing = harmony_crm_read_post_custom_field_values($post_id);
    harmony_crm_write_post_custom_field_values(
        $post_id,
        harmony_crm_merge_incoming_custom_field_values($existing, $incoming, $touched)
    );
}

/**
 * @param array<string, string> $values
 * @param array<int, array<string, mixed>> $defs
 * @return array<string, string>
 */
function harmony_crm_sanitize_custom_field_values(array $values, array $defs): array
{
    $out = [];
    foreach ($defs as $def) {
        $id = (string) ($def['id'] ?? '');
        if ($id === '' || !array_key_exists($id, $values)) {
            continue;
        }
        $out[$id] = harmony_crm_sanitize_custom_field_value((string) $values[$id], $def);
    }

    return $out;
}

/**
 * @param array<string, mixed> $def
 */
function harmony_crm_sanitize_custom_field_value(string $raw, array $def): string
{
    $type = (string) ($def['type'] ?? 'text');

    switch ($type) {
        case 'textarea':
            return sanitize_textarea_field($raw);
        case 'number':
            $raw = str_replace(',', '.', trim($raw));
            if ($raw === '' || !is_numeric($raw)) {
                return '';
            }

            return $raw;
        case 'date':
            $raw = trim(sanitize_text_field($raw));
            if ($raw === '') {
                return '';
            }
            $dt = date_create_from_format('Y-m-d', $raw);

            return $dt instanceof DateTimeInterface ? $dt->format('Y-m-d') : '';
        case 'url':
            $url = esc_url_raw(trim($raw));

            return $url !== false ? $url : '';
        case 'select':
            $allowed = [];
            foreach ($def['options'] ?? [] as $option) {
                if (is_array($option)) {
                    $allowed[] = (string) ($option['value'] ?? '');
                }
            }

            return in_array($raw, $allowed, true) ? $raw : '';
        case 'document':
            $normalized = harmony_crm_normalize_document_custom_field_value($raw);
            if ($normalized !== '') {
                return $normalized;
            }

            $attachment_id = harmony_crm_document_attachment_id_from_storage($raw);
            if ($attachment_id > 0 && get_post_type($attachment_id) === 'attachment') {
                $encoded = harmony_crm_encode_document_custom_field_value($attachment_id);

                return $encoded !== '' ? $encoded : trim(wp_unslash($raw));
            }

            return '';
        default:
            return sanitize_text_field(trim($raw));
    }
}

function harmony_crm_normalize_document_custom_field_value(string $raw): string
{
    $raw = trim(wp_unslash($raw));
    if ($raw === '') {
        return '';
    }

    $attachment_id = 0;
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        $decoded = json_decode(stripslashes($raw), true);
    }
    if (
        !is_array($decoded)
        && function_exists('harmony_crm_repair_unicode_escape_text')
    ) {
        $repaired = harmony_crm_repair_unicode_escape_text($raw);
        if ($repaired !== $raw) {
            $decoded = json_decode($repaired, true);
            if (is_array($decoded)) {
                $raw = $repaired;
            }
        }
    }
    if (is_array($decoded)) {
        if (isset($decoded['id'])) {
            $attachment_id = (int) $decoded['id'];
        } elseif (isset($decoded['attachment_id'])) {
            $attachment_id = (int) $decoded['attachment_id'];
        }
    } elseif (ctype_digit($raw)) {
        $attachment_id = (int) $raw;
    }

    if ($attachment_id <= 0) {
        return '';
    }

    return harmony_crm_encode_document_custom_field_value($attachment_id);
}

function harmony_crm_document_attachment_id_from_storage(string $raw): int
{
    $raw = trim(wp_unslash($raw));
    if ($raw === '') {
        return 0;
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        $decoded = json_decode(stripslashes($raw), true);
    }

    if (is_array($decoded)) {
        if (isset($decoded['id'])) {
            return (int) $decoded['id'];
        }
        if (isset($decoded['attachment_id'])) {
            return (int) $decoded['attachment_id'];
        }
    }

    return ctype_digit($raw) ? (int) $raw : 0;
}

function harmony_crm_encode_document_custom_field_value(int $attachment_id): string
{
    if ($attachment_id <= 0 || get_post_type($attachment_id) !== 'attachment') {
        return '';
    }

    $url = wp_get_attachment_url($attachment_id);
    if ($url === false || $url === '') {
        $attachment = get_post($attachment_id);
        if ($attachment instanceof WP_Post && $attachment->guid !== '') {
            $url = $attachment->guid;
        } else {
            $url = '';
        }
    }

    $file_path = get_attached_file($attachment_id);
    $name = $file_path !== false && $file_path !== '' ? basename($file_path) : __('Document', 'default');
    $mime = (string) get_post_mime_type($attachment_id);

    $payload = [
        'id'   => $attachment_id,
        'name' => $name,
        'mime' => $mime,
    ];
    if ($url !== '') {
        $payload['url'] = $url;
    }

    return (string) wp_json_encode($payload, JSON_UNESCAPED_UNICODE);
}

/**
 * @param array<string, string> $sanitized
 */
function harmony_crm_sync_custom_field_documents_for_contact(int $contact_id, array $sanitized): void
{
    if ($contact_id <= 0 || get_post_type($contact_id) !== HARMONY_CRM_CONTACT_POST_TYPE) {
        return;
    }

    $defs_by_id = [];
    foreach (harmony_crm_get_contact_custom_field_defs() as $def) {
        $defs_by_id[$def['id']] = $def;
    }

    foreach ($sanitized as $field_id => $stored) {
        $id = sanitize_key((string) $field_id);
        if ($id === '' || $stored === '') {
            continue;
        }
        $def = $defs_by_id[$id] ?? null;
        if ($def === null || ($def['type'] ?? '') !== 'document') {
            continue;
        }

        $attachment_id = harmony_crm_document_attachment_id_from_storage($stored);
        if ($attachment_id <= 0) {
            continue;
        }

        wp_update_post([
            'ID'          => $attachment_id,
            'post_parent' => $contact_id,
        ]);

        update_post_meta($attachment_id, HARMONY_CRM_ATTACHMENT_CONTACT_META, $contact_id);
        update_post_meta($attachment_id, HARMONY_CRM_ATTACHMENT_CUSTOM_FIELD_META, $id);
    }
}

/**
 * @return array<string, mixed>|null
 */
function harmony_crm_get_custom_field_def_by_id(string $field_id): ?array
{
    $field_id = sanitize_key($field_id);
    if ($field_id === '') {
        return null;
    }

    foreach (harmony_crm_get_contact_custom_field_defs() as $def) {
        if ($def['id'] === $field_id) {
            return $def;
        }
    }

    return null;
}

function harmony_crm_assert_contact_custom_field_ajax_request(): void
{
    harmony_crm_assert_pipeline_write_ajax_request('contacts');
}

/**
 * @param array<string, mixed> $formatted
 * @param array<string, mixed> $contact
 * @return array<string, mixed>
 */
function harmony_crm_append_custom_fields_to_contact_detail(array $formatted, array $contact): array
{
    $values = harmony_crm_read_contact_custom_field_values($contact);

    foreach (harmony_crm_get_contact_custom_field_defs() as $def) {
        if (($def['type'] ?? '') !== 'document') {
            continue;
        }
        $field_id = $def['id'];
        if (!isset($values[$field_id]) || $values[$field_id] === '') {
            continue;
        }
        $normalized = harmony_crm_normalize_document_custom_field_value($values[$field_id]);
        if ($normalized !== '') {
            $values[$field_id] = $normalized;
        }
    }

    $contact_id_raw = isset($contact['id']) ? (string) $contact['id'] : '';
    if (
        $contact_id_raw !== ''
        && !harmony_crm_is_demo_contact_id($contact_id_raw)
        && get_post_type((int) $contact_id_raw) === HARMONY_CRM_CONTACT_POST_TYPE
    ) {
        harmony_crm_sync_custom_field_documents_for_contact((int) $contact_id_raw, $values);
    }

    $formatted['custom_fields'] = $values;

    return $formatted;
}

/**
 * @return array<string, string>|null null si le corps est absent ou JSON invalide
 */
function harmony_crm_decode_custom_fields_request(): ?array
{
    if (!isset($_POST['custom_fields'])) {
        return null;
    }

    $posted = $_POST['custom_fields'];
    if (is_array($posted)) {
        $decoded = $posted;
    } else {
        $raw = wp_unslash((string) $posted);
        if (trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }
    }

    $values = [];
    foreach ($decoded as $key => $value) {
        $id = sanitize_key((string) $key);
        if ($id !== '') {
            $values[$id] = harmony_crm_stringify_custom_field_storage_value($value);
        }
    }

    return $values;
}

/**
 * @param mixed $value
 */
function harmony_crm_stringify_custom_field_storage_value($value): string
{
    if (is_array($value)) {
        return (string) wp_json_encode($value, JSON_UNESCAPED_UNICODE);
    }

    if (is_string($value)) {
        return wp_unslash($value);
    }

    if (is_scalar($value)) {
        return (string) $value;
    }

    return '';
}

function harmony_crm_assert_custom_fields_admin_ajax(): void
{
    check_ajax_referer('harmony_crm_contacts', 'nonce');

    if (!is_user_logged_in() || !current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }
}

/**
 * Endpoint AJAX : liste des définitions (lecture pour tous les éditeurs).
 */
function harmony_crm_ajax_get_contact_custom_field_defs(): void
{
    harmony_crm_assert_pipeline_ajax_request('contacts');

    wp_send_json_success([
        'custom_field_defs' => harmony_crm_get_contact_custom_field_defs(),
        'can_manage'        => current_user_can('manage_options'),
    ]);
}
add_action('wp_ajax_harmony_get_contact_custom_field_defs', 'harmony_crm_ajax_get_contact_custom_field_defs');

/**
 * Endpoint AJAX : téléverser un document pour un champ personnalisé.
 */
function harmony_crm_ajax_upload_contact_custom_field_file(): void
{
    harmony_crm_assert_contact_custom_field_ajax_request();

    if (!function_exists('wp_handle_upload')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    if (!function_exists('wp_generate_attachment_metadata')) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }
    if (!function_exists('media_handle_upload')) {
        require_once ABSPATH . 'wp-admin/includes/media.php';
    }

    $contact_id_raw = isset($_POST['contact_id']) ? sanitize_text_field(wp_unslash((string) $_POST['contact_id'])) : '';
    $field_id = isset($_POST['field_id']) ? sanitize_key(wp_unslash((string) $_POST['field_id'])) : '';

    if ($field_id === '' || $contact_id_raw === '') {
        wp_send_json_error(['message' => __('Paramètres invalides.', 'default')], 400);
    }

    $is_demo = harmony_crm_is_demo_contact_id($contact_id_raw);
    $contact_id = $is_demo ? 0 : (int) $contact_id_raw;

    if (!$is_demo) {
        if ($contact_id <= 0 || get_post_type($contact_id) !== HARMONY_CRM_CONTACT_POST_TYPE) {
            wp_send_json_error(['message' => __('Contact introuvable.', 'default')], 404);
        }

        if (!current_user_can('edit_post', $contact_id)) {
            wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
        }
    }

    $def = harmony_crm_get_custom_field_def_by_id($field_id);
    if ($def === null || ($def['type'] ?? '') !== 'document') {
        wp_send_json_error(['message' => __('Champ document introuvable.', 'default')], 400);
    }

    if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
        wp_send_json_error(['message' => __('Aucun fichier envoyé.', 'default')], 400);
    }

    $mimes = harmony_crm_get_custom_field_document_mimes();
    $upload = wp_handle_upload(
        $_FILES['file'],
        [
            'test_form' => false,
            'mimes'     => $mimes,
        ]
    );

    if (isset($upload['error'])) {
        wp_send_json_error(['message' => (string) $upload['error']], 400);
    }

    $file_path = (string) ($upload['file'] ?? '');
    $file_url = (string) ($upload['url'] ?? '');
    $file_type = (string) ($upload['type'] ?? '');

    if ($file_path === '' || $file_url === '') {
        wp_send_json_error(['message' => __('Téléversement impossible.', 'default')], 500);
    }

    $attachment_parent = $is_demo ? 0 : $contact_id;
    $attachment_id = wp_insert_attachment([
        'post_mime_type' => $file_type,
        'post_title'     => preg_replace('/\.[^.]+$/', '', basename($file_path)) ?: basename($file_path),
        'post_content'   => '',
        'post_status'    => 'inherit',
        'post_parent'    => $attachment_parent,
    ], $file_path, $attachment_parent);

    if (is_wp_error($attachment_id) || $attachment_id === 0) {
        wp_send_json_error(['message' => __('Impossible d’enregistrer le fichier.', 'default')], 500);
    }

    $metadata = wp_generate_attachment_metadata($attachment_id, $file_path);
    if (is_array($metadata)) {
        wp_update_attachment_metadata($attachment_id, $metadata);
    }

    $encoded = harmony_crm_encode_document_custom_field_value($attachment_id);
    if ($encoded === '') {
        $encoded = (string) wp_json_encode([
            'id'   => $attachment_id,
            'url'  => $file_url,
            'name' => basename($file_path),
            'mime' => $file_type,
        ], JSON_UNESCAPED_UNICODE);
    }

    harmony_crm_persist_contact_custom_field_document_upload(
        $contact_id_raw,
        $field_id,
        $attachment_id,
        $encoded
    );

    if (function_exists('harmony_crm_bump_board_revision')) {
        harmony_crm_bump_board_revision();
    }

    $custom_fields = $is_demo
        ? harmony_crm_read_demo_contact_custom_field_values($contact_id_raw)
        : harmony_crm_read_post_custom_field_values($contact_id);

    wp_send_json_success([
        'value'                 => $encoded,
        'file'                  => json_decode($encoded, true),
        'contact_custom_fields' => $custom_fields,
    ]);
}
add_action('wp_ajax_harmony_upload_contact_custom_field_file', 'harmony_crm_ajax_upload_contact_custom_field_file');

/**
 * Médiathèque : afficher le contact CRM même si le type de contenu est non public.
 *
 * @param array<string, mixed> $response
 * @return array<string, mixed>
 */
function harmony_crm_prepare_attachment_for_js_contact_parent(array $response, WP_Post $attachment): array
{
    $parent_id = (int) $attachment->post_parent;
    if ($parent_id <= 0) {
        $parent_id = isset($response['parent']) ? (int) $response['parent'] : 0;
    }
    if ($parent_id <= 0) {
        $parent_id = (int) get_post_meta((int) ($response['id'] ?? 0), HARMONY_CRM_ATTACHMENT_CONTACT_META, true);
    }
    if ($parent_id <= 0 || get_post_type($parent_id) !== HARMONY_CRM_CONTACT_POST_TYPE) {
        return $response;
    }

    $title = get_the_title($parent_id);
    $edit_link = get_edit_post_link($parent_id, 'raw');
    if (!is_string($edit_link)) {
        $edit_link = '';
    }

    $response['parent'] = $parent_id;
    $response['uploadedTo'] = $title !== '' ? $title : sprintf(__('Contact #%d', 'default'), $parent_id);
    if ($edit_link !== '') {
        $response['uploadedToLink'] = $edit_link;
    }

    $field_id = (string) get_post_meta((int) ($response['id'] ?? 0), HARMONY_CRM_ATTACHMENT_CUSTOM_FIELD_META, true);
    if ($field_id !== '') {
        $def = harmony_crm_get_custom_field_def_by_id($field_id);
        if ($def !== null) {
            $response['harmonyCrmCustomField'] = (string) ($def['label'] ?? $field_id);
        }
    }

    return $response;
}
add_filter('wp_prepare_attachment_for_js', 'harmony_crm_prepare_attachment_for_js_contact_parent', 10, 2);

/**
 * @param array<string, mixed> $fields
 * @return array<string, mixed>
 */
function harmony_crm_attachment_contact_field_edit(array $fields, WP_Post $post): array
{
    if ($post->post_type !== 'attachment') {
        return $fields;
    }

    $contact_id = (int) get_post_meta($post->ID, HARMONY_CRM_ATTACHMENT_CONTACT_META, true);
    if ($contact_id <= 0) {
        $contact_id = (int) $post->post_parent;
    }
    if ($contact_id <= 0 || get_post_type($contact_id) !== HARMONY_CRM_CONTACT_POST_TYPE) {
        return $fields;
    }

    $title = get_the_title($contact_id);
    $edit_link = get_edit_post_link($contact_id, 'raw');
    $html = '';
    if (is_string($edit_link) && $edit_link !== '') {
        $html = sprintf(
            '<a href="%s">%s</a>',
            esc_url($edit_link),
            esc_html($title !== '' ? $title : sprintf(__('Contact #%d', 'default'), $contact_id))
        );
    } else {
        $html = esc_html($title !== '' ? $title : sprintf(__('Contact #%d', 'default'), $contact_id));
    }

    $field_id = (string) get_post_meta($post->ID, HARMONY_CRM_ATTACHMENT_CUSTOM_FIELD_META, true);
    if ($field_id !== '') {
        $def = harmony_crm_get_custom_field_def_by_id($field_id);
        if ($def !== null) {
            $html .= '<br><span class="description">' . esc_html(
                sprintf(
                    /* translators: %s: custom field label */
                    __('Champ personnalisé : %s', 'default'),
                    (string) ($def['label'] ?? $field_id)
                )
            ) . '</span>';
        }
    }

    $fields['harmony_crm_contact'] = [
        'label' => __('Contact CRM', 'default'),
        'input' => 'html',
        'html'  => $html,
    ];

    return $fields;
}
add_filter('attachment_fields_to_edit', 'harmony_crm_attachment_contact_field_edit', 10, 2);

function harmony_crm_register_contact_custom_fields_meta_box(): void
{
    add_meta_box(
        'harmony_contact_custom_fields',
        __('Champs personnalisés (documents)', 'default'),
        'harmony_crm_render_contact_custom_fields_meta_box',
        HARMONY_CRM_CONTACT_POST_TYPE,
        'side',
        'default'
    );
}
add_action('add_meta_boxes', 'harmony_crm_register_contact_custom_fields_meta_box');

function harmony_crm_render_contact_custom_fields_meta_box(WP_Post $post): void
{
    $values = harmony_crm_read_post_custom_field_values($post->ID);
    $defs = harmony_crm_get_contact_custom_field_defs();
    $has_row = false;

    echo '<ul style="margin:0;padding-left:1.1em;">';
    foreach ($defs as $def) {
        if (($def['type'] ?? '') !== 'document') {
            continue;
        }
        $field_id = (string) ($def['id'] ?? '');
        $stored = $values[$field_id] ?? '';
        $attachment_id = harmony_crm_document_attachment_id_from_storage($stored);
        echo '<li><strong>' . esc_html((string) ($def['label'] ?? $field_id)) . '</strong><br>';
        if ($attachment_id > 0) {
            $has_row = true;
            $url = wp_get_attachment_url($attachment_id);
            $edit_media = get_edit_post_link($attachment_id, 'raw');
            if (is_string($url) && $url !== '') {
                echo '<a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Voir le fichier', 'default') . '</a>';
            }
            if (is_string($edit_media) && $edit_media !== '') {
                echo ' — <a href="' . esc_url($edit_media) . '">' . esc_html__('Média', 'default') . '</a>';
            }
        } else {
            echo '<em>' . esc_html__('Aucun fichier', 'default') . '</em>';
        }
        echo '</li>';
    }
    echo '</ul>';

    if (!$has_row && $defs !== []) {
        $only_docs = array_filter($defs, static fn (array $def): bool => ($def['type'] ?? '') === 'document');
        if ($only_docs === []) {
            echo '<p><em>' . esc_html__('Aucun champ document défini.', 'default') . '</em></p>';
        }
    }
}

/**
 * Endpoint AJAX : ajouter ou modifier une définition.
 */
function harmony_crm_ajax_save_contact_custom_field_def(): void
{
    harmony_crm_assert_custom_fields_admin_ajax();

    $field_id = isset($_POST['field_id']) ? sanitize_key(wp_unslash((string) $_POST['field_id'])) : '';
    $label = isset($_POST['label']) ? sanitize_text_field(wp_unslash((string) $_POST['label'])) : '';
    $tab = isset($_POST['tab']) ? sanitize_key(wp_unslash((string) $_POST['tab'])) : '';
    $type = isset($_POST['type']) ? sanitize_key(wp_unslash((string) $_POST['type'])) : 'text';
    $full_width = isset($_POST['full_width']) && (string) wp_unslash((string) $_POST['full_width']) === '1';
    $options_raw = isset($_POST['options']) ? sanitize_textarea_field(wp_unslash((string) $_POST['options'])) : '';

    $label = trim($label);
    if ($label === '') {
        wp_send_json_error(['message' => __('Le libellé est obligatoire.', 'default')], 400);
    }

    $tabs = harmony_crm_contact_custom_field_tabs();
    if (!isset($tabs[$tab])) {
        wp_send_json_error(['message' => __('Onglet invalide.', 'default')], 400);
    }

    $types = harmony_crm_contact_custom_field_types();
    if (!isset($types[$type])) {
        $type = 'text';
    }

    $options = [];
    if ($type === 'select') {
        $lines = preg_split('/\r\n|\r|\n/', $options_raw) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_contains($line, '|')) {
                [$opt_value, $opt_label] = array_map('trim', explode('|', $line, 2));
            } else {
                $opt_value = sanitize_title($line);
                $opt_label = $line;
            }
            $opt_value = sanitize_key($opt_value);
            $opt_label = sanitize_text_field($opt_label);
            if ($opt_value === '' || $opt_label === '') {
                continue;
            }
            $options[] = ['value' => $opt_value, 'label' => $opt_label];
        }
        if ($options === []) {
            wp_send_json_error(['message' => __('Ajoutez au moins une option à la liste.', 'default')], 400);
        }
    }

    $defs = harmony_crm_get_contact_custom_field_defs();
    $ids = array_map(static fn(array $def): string => $def['id'], $defs);

    $is_new = $field_id === '';
    if ($is_new) {
        $field_id = harmony_crm_make_unique_custom_field_id($label, $ids);
    } elseif (!in_array($field_id, $ids, true)) {
        wp_send_json_error(['message' => __('Champ introuvable.', 'default')], 404);
    }

    $next = [
        'id'         => $field_id,
        'label'      => $label,
        'tab'        => $tab,
        'type'       => $type,
        'options'    => $options,
        'full_width' => $full_width,
    ];

    $normalized = harmony_crm_normalize_custom_field_def($next, $tabs, $types);
    if ($normalized === null) {
        wp_send_json_error(['message' => __('Définition invalide.', 'default')], 400);
    }

    $replaced = false;
    foreach ($defs as $index => $def) {
        if ($def['id'] === $field_id) {
            $defs[$index] = $normalized;
            $replaced = true;
            break;
        }
    }
    if (!$replaced) {
        $defs[] = $normalized;
    }

    harmony_crm_save_contact_custom_field_defs($defs);

    wp_send_json_success([
        'custom_field_defs' => harmony_crm_get_contact_custom_field_defs(),
        'field'             => $normalized,
    ]);
}
add_action('wp_ajax_harmony_save_contact_custom_field_def', 'harmony_crm_ajax_save_contact_custom_field_def');

/**
 * Endpoint AJAX : supprimer une définition.
 */
function harmony_crm_ajax_delete_contact_custom_field_def(): void
{
    harmony_crm_assert_custom_fields_admin_ajax();

    $field_id = isset($_POST['field_id']) ? sanitize_key(wp_unslash((string) $_POST['field_id'])) : '';
    if ($field_id === '') {
        wp_send_json_error(['message' => __('Paramètres invalides.', 'default')], 400);
    }

    $defs = harmony_crm_get_contact_custom_field_defs();
    $before = count($defs);
    $defs = array_values(array_filter(
        $defs,
        static fn(array $def): bool => $def['id'] !== $field_id
    ));

    if (count($defs) === $before) {
        wp_send_json_error(['message' => __('Champ introuvable.', 'default')], 404);
    }

    harmony_crm_save_contact_custom_field_defs($defs);

    wp_send_json_success([
        'custom_field_defs' => $defs,
    ]);
}
add_action('wp_ajax_harmony_delete_contact_custom_field_def', 'harmony_crm_ajax_delete_contact_custom_field_def');