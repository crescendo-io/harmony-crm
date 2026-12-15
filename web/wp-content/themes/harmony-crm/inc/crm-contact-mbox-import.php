<?php

declare(strict_types=1);

/**
 * Import de contacts depuis une archive Gmail (fichier .mbox, export Takeout).
 */

const HARMONY_CRM_MBOX_IMPORT_TRANSIENT_PREFIX = 'harmony_mbox_import_';
const HARMONY_CRM_MBOX_SCAN_MESSAGES_PER_BATCH = 2500;
const HARMONY_CRM_MBOX_CREATE_CONTACTS_PER_BATCH = 60;

function harmony_crm_mbox_import_user_emails(): array
{
    $user = wp_get_current_user();
    if (!$user instanceof WP_User || $user->ID <= 0) {
        return [];
    }

    $emails = array_filter([
        strtolower((string) $user->user_email),
    ]);

    return array_values(array_unique($emails));
}

function harmony_crm_normalize_import_email(string $raw): string
{
    $raw = strtolower(trim($raw));
    $raw = sanitize_email($raw);

    return $raw !== false ? $raw : '';
}

/**
 * @return array<int, array{email: string, name: string}>
 */
function harmony_crm_parse_email_addresses_from_header_value(string $value): array
{
    $value = trim($value);
    if ($value === '') {
        return [];
    }

    $out = [];
    $seen = [];

    preg_match_all(
        '/(?:"([^"]*)"|[^<,"]*)\s*<?([a-zA-Z0-9.!#$%&\'*+\/=?^_`{|}~-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,})>?/',
        $value,
        $matches,
        PREG_SET_ORDER
    );

    foreach ($matches as $match) {
        $email = harmony_crm_normalize_import_email((string) ($match[2] ?? ''));
        if ($email === '' || isset($seen[$email])) {
            continue;
        }
        $name = trim((string) ($match[1] ?? ''));
        $seen[$email] = true;
        $out[] = [
            'email' => $email,
            'name'  => $name,
        ];
    }

    if ($out === []) {
        if (preg_match_all(
            '/[a-zA-Z0-9.!#$%&\'*+\/=?^_`{|}~-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/',
            $value,
            $fallback
        )) {
            foreach ($fallback[0] as $candidate) {
                $email = harmony_crm_normalize_import_email($candidate);
                if ($email === '' || isset($seen[$email])) {
                    continue;
                }
                $seen[$email] = true;
                $out[] = ['email' => $email, 'name' => ''];
            }
        }
    }

    return $out;
}

function harmony_crm_mbox_should_skip_import_email(string $email): bool
{
    if ($email === '' || !is_email($email)) {
        return true;
    }

    $local = strstr($email, '@', true);
    if ($local === false) {
        return true;
    }

    if (strlen($local) === 1) {
        return true;
    }

    $blocked_locals = [
        'noreply',
        'no-reply',
        'donotreply',
        'do-not-reply',
        'mailer-daemon',
        'postmaster',
        'bounce',
        'bounces',
        'notifications',
        'notification',
        'newsletter',
        'news',
        'support',
    ];

    foreach ($blocked_locals as $blocked) {
        if ($local === $blocked || str_starts_with($local, $blocked . '+') || str_starts_with($local, $blocked . '.')) {
            return true;
        }
    }

    if (in_array($email, harmony_crm_mbox_import_user_emails(), true)) {
        return true;
    }

    return false;
}

function harmony_crm_guess_contact_name_from_email(string $email, string $display_name = ''): string
{
    $display_name = trim(sanitize_text_field($display_name));
    if ($display_name !== '' && !str_contains($display_name, '@')) {
        return $display_name;
    }

    $local = strstr($email, '@', true);
    if ($local === false) {
        return $email;
    }

    $local = str_replace(['.', '_', '-'], ' ', $local);
    $local = preg_replace('/\s+/', ' ', $local) ?? $local;
    $local = trim($local);

    if ($local === '') {
        return $email;
    }

    if (function_exists('mb_convert_case')) {
        return mb_convert_case($local, MB_CASE_TITLE, 'UTF-8');
    }

    return ucwords(strtolower($local));
}

function harmony_crm_mbox_import_upload_dir(): string
{
    $upload = wp_upload_dir();
    $dir = trailingslashit((string) ($upload['basedir'] ?? '')) . 'harmony-crm-mbox-imports';
    if (!is_dir($dir)) {
        wp_mkdir_p($dir);
    }

    return $dir;
}

function harmony_crm_mbox_upload_error_message(int $error_code): string
{
    return match ($error_code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => __(
            'Fichier trop volumineux (limite serveur). Réduisez l’export Takeout ou augmentez upload_max_filesize / post_max_size.',
            'default'
        ),
        UPLOAD_ERR_PARTIAL => __('Fichier reçu partiellement. Réessayez.', 'default'),
        UPLOAD_ERR_NO_FILE => __('Aucun fichier envoyé.', 'default'),
        default => __('Téléversement impossible.', 'default'),
    };
}

/**
 * @return array<string, mixed>|null
 */
function harmony_crm_mbox_load_import_state(string $import_id): ?array
{
    $import_id = sanitize_key($import_id);
    if ($import_id === '') {
        return null;
    }

    $state = get_transient(HARMONY_CRM_MBOX_IMPORT_TRANSIENT_PREFIX . $import_id);
    if (!is_array($state)) {
        return null;
    }

    $user_id = get_current_user_id();
    if ((int) ($state['user_id'] ?? 0) !== $user_id) {
        return null;
    }

    $path = (string) ($state['path'] ?? '');
    if ($path === '' || !is_readable($path)) {
        return null;
    }

    return $state;
}

function harmony_crm_mbox_save_import_state(string $import_id, array $state): void
{
    $import_id = sanitize_key($import_id);
    if ($import_id === '') {
        return;
    }

    set_transient(HARMONY_CRM_MBOX_IMPORT_TRANSIENT_PREFIX . $import_id, $state, 2 * HOUR_IN_SECONDS);
}

function harmony_crm_mbox_delete_import_state(string $import_id, bool $delete_file = true): void
{
    $state = harmony_crm_mbox_load_import_state($import_id);
    delete_transient(HARMONY_CRM_MBOX_IMPORT_TRANSIENT_PREFIX . sanitize_key($import_id));

    if ($delete_file && is_array($state)) {
        foreach (['path', 'index_ndjson', 'index_build'] as $file_key) {
            $path = (string) ($state[$file_key] ?? '');
            if ($path !== '' && is_file($path)) {
                wp_delete_file($path);
            }
        }
    }
}

/**
 * @param array<string, mixed> $state
 * @return array{done: bool, state: array<string, mixed>}
 */
function harmony_crm_mbox_scan_batch(array $state, int $max_messages): array
{
    $path = (string) ($state['path'] ?? '');
    $offset = max(0, (int) ($state['offset'] ?? 0));
    $message_phase = (string) ($state['message_phase'] ?? 'headers');
    if (!in_array($message_phase, ['headers', 'body'], true)) {
        $message_phase = 'headers';
    }
    /** @var list<string> $header_lines */
    $header_lines = is_array($state['header_lines'] ?? null) ? $state['header_lines'] : [];
    /** @var array<string, list<string>>|null $pending_headers */
    $pending_headers = is_array($state['pending_headers'] ?? null) ? $state['pending_headers'] : null;
    $body_buffer = (string) ($state['body_buffer'] ?? '');
    $ndjson_path = (string) ($state['index_ndjson'] ?? '');
    /** @var array<string, array{name: string, hits: int}> $address_book */
    $address_book = is_array($state['address_book'] ?? null) ? $state['address_book'] : [];

    $messages_in_run = 0;
    $stats = is_array($state['stats'] ?? null) ? $state['stats'] : [
        'messages'          => 0,
        'addresses'         => 0,
        'created'           => 0,
        'skipped_duplicate' => 0,
        'skipped_filtered'  => 0,
        'errors'            => 0,
    ];

    $finalize_message = static function (
        array $headers,
        string $body_raw
    ) use (
        $ndjson_path,
        &$address_book,
        &$stats,
        &$messages_in_run
    ): void {
        harmony_crm_mbox_index_message_into_ndjson($headers, $body_raw, $ndjson_path, $address_book);
        $stats['messages']++;
        $messages_in_run++;
    };

    $handle = fopen($path, 'rb');
    if ($handle === false) {
        $state['phase'] = 'failed';
        return ['done' => true, 'state' => $state];
    }

    if ($offset > 0) {
        fseek($handle, $offset);
    }

    $eof = false;
    $body_read_max = defined('HARMONY_CRM_MBOX_BODY_READ_MAX_BYTES')
        ? (int) HARMONY_CRM_MBOX_BODY_READ_MAX_BYTES
        : 65536;

    try {
        while (($line = fgets($handle)) !== false && $messages_in_run < $max_messages) {
            if (str_starts_with($line, 'From ')) {
                if ($message_phase === 'body' && is_array($pending_headers)) {
                    $finalize_message($pending_headers, $body_buffer);
                    $pending_headers = null;
                    $body_buffer = '';
                } elseif ($message_phase === 'headers' && $header_lines !== []) {
                    $finalize_message(harmony_crm_mbox_unfold_headers($header_lines), '');
                    $header_lines = [];
                }

                $message_phase = 'headers';
                continue;
            }

            if ($message_phase === 'headers') {
                if ($line === "\n" || $line === "\r\n") {
                    if ($header_lines !== []) {
                        $pending_headers = harmony_crm_mbox_unfold_headers($header_lines);
                        $header_lines = [];
                        $message_phase = 'body';
                        $body_buffer = '';
                    }
                    continue;
                }

                $header_lines[] = $line;
                continue;
            }

            if (strlen($body_buffer) < $body_read_max) {
                $body_buffer .= $line;
            }
        }

        $eof = feof($handle);
        if ($eof) {
            if ($message_phase === 'body' && is_array($pending_headers)) {
                $finalize_message($pending_headers, $body_buffer);
                $pending_headers = null;
                $body_buffer = '';
                $message_phase = 'headers';
            } elseif ($message_phase === 'headers' && $header_lines !== []) {
                $finalize_message(harmony_crm_mbox_unfold_headers($header_lines), '');
                $header_lines = [];
            }
        }
    } finally {
        $offset = (int) ftell($handle);
        fclose($handle);
    }

    $stats['addresses'] = count($address_book);
    $state['offset'] = $offset;
    $state['message_phase'] = $message_phase;
    $state['header_lines'] = $header_lines;
    $state['pending_headers'] = $pending_headers;
    $state['body_buffer'] = $body_buffer;
    unset($state['in_headers']);
    $state['address_book'] = $address_book;
    $state['stats'] = $stats;

    if ($eof) {
        $state['phase'] = 'index';
        $state['index_ndjson_offset'] = 0;
        $state['pending_emails'] = [];
        $state['pending_index'] = 0;

        return ['done' => false, 'state' => $state];
    }

    $state['phase'] = 'scan';
    return ['done' => false, 'state' => $state];
}

/**
 * @param array<string, mixed> $state
 * @return array{done: bool, state: array<string, mixed>}
 */
function harmony_crm_mbox_create_batch(array $state, int $max_contacts): array
{
    $stage = sanitize_key((string) ($state['stage'] ?? ''));
    /** @var array<string, array{name: string, hits: int}> $address_book */
    $address_book = is_array($state['address_book'] ?? null) ? $state['address_book'] : [];
    /** @var list<string> $pending */
    $pending = is_array($state['pending_emails'] ?? null) ? $state['pending_emails'] : [];
    $index = max(0, (int) ($state['pending_index'] ?? 0));
    $stats = is_array($state['stats'] ?? null) ? $state['stats'] : [
        'messages'          => 0,
        'addresses'         => 0,
        'created'           => 0,
        'skipped_duplicate' => 0,
        'skipped_filtered'  => 0,
        'skipped_no_exchange' => 0,
        'errors'            => 0,
    ];

    $processed_in_run = 0;
    wp_suspend_cache_addition(true);

    while ($index < count($pending) && $processed_in_run < $max_contacts) {
        $email = $pending[$index];
        $index++;
        $processed_in_run++;

        if (harmony_crm_mbox_should_skip_import_email($email)) {
            $stats['skipped_filtered']++;
            continue;
        }

        if (harmony_crm_find_contact_id_by_email($email) > 0) {
            $stats['skipped_duplicate']++;
            continue;
        }

        $info = $address_book[$email] ?? ['name' => '', 'hits' => 0];
        $contact_name = (string) ($info['name'] ?? '');
        $resolved_stage = $stage;
        $ai_reason = '';
        $classification = [];

        if (!empty($state['use_ai_classification']) && function_exists('harmony_crm_openai_resolve_pipeline_stage_for_import')) {
            $classification = harmony_crm_openai_resolve_pipeline_stage_for_import($email, $contact_name, $stage);
            $resolved_stage = (string) ($classification['stage'] ?? $stage);
            if (!empty($classification['via_ai'])) {
                $stats['ai_classified'] = (int) ($stats['ai_classified'] ?? 0) + 1;
                $ai_reason = (string) ($classification['reason'] ?? '');
            } else {
                $stats['ai_fallback'] = (int) ($stats['ai_fallback'] ?? 0) + 1;
            }
            $stages_map = harmony_crm_get_contact_pipeline_stages();
            $state['last_ai_contact'] = [
                'email' => $email,
                'stage' => $resolved_stage,
                'label' => (string) ($stages_map[$resolved_stage] ?? $resolved_stage),
                'reason'=> $ai_reason,
            ];
        }

        $created_id = harmony_crm_create_contact_from_mbox_import([
            'email' => $email,
            'name'  => $contact_name,
            'stage' => $resolved_stage,
            'ai_pipeline_reason' => $ai_reason,
        ]);

        if ($created_id > 0) {
            $stats['created']++;

            if (
                !empty($state['use_ai_classification'])
                && function_exists('harmony_crm_openai_apply_import_tasks_to_contact')
            ) {
                $suggested_tasks = is_array($classification['tasks'] ?? null) ? $classification['tasks'] : [];
                if ($suggested_tasks !== []) {
                    $assignee_id = get_current_user_id();
                    $task_count = harmony_crm_openai_apply_import_tasks_to_contact(
                        $created_id,
                        $suggested_tasks,
                        $assignee_id
                    );
                    if ($task_count > 0) {
                        $stats['ai_tasks_created'] = (int) ($stats['ai_tasks_created'] ?? 0) + $task_count;
                    }
                }
            }
        } else {
            $stats['errors']++;
        }
    }

    wp_suspend_cache_addition(false);

    $state['pending_index'] = $index;
    $state['stats'] = $stats;

    if ($index >= count($pending)) {
        $state['phase'] = 'done';
        if ($stats['created'] > 0) {
            harmony_crm_bump_board_revision();
        }

        return ['done' => false, 'state' => $state];
    }

    $state['phase'] = 'create';
    return ['done' => false, 'state' => $state];
}

function harmony_crm_find_contact_id_by_email(string $email): int
{
    $email = harmony_crm_normalize_import_email($email);
    if ($email === '') {
        return 0;
    }

    $posts = get_posts([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => ['publish', 'draft', 'pending', 'private'],
        'posts_per_page'         => 1,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
        'meta_query'             => [
            [
                'key'     => '_harmony_email',
                'value'   => $email,
                'compare' => '=',
            ],
        ],
    ]);

    return isset($posts[0]) ? (int) $posts[0] : 0;
}

/**
 * @param array{email: string, name: string, stage: string} $row
 */
function harmony_crm_create_contact_from_mbox_import(array $row): int
{
    $email = harmony_crm_normalize_import_email($row['email'] ?? '');
    if ($email === '') {
        return 0;
    }

    $stages = array_keys(harmony_crm_get_contact_pipeline_stages());
    $stage = sanitize_key((string) ($row['stage'] ?? ''));
    if (!in_array($stage, $stages, true)) {
        $stage = harmony_crm_get_first_pipeline_stage_slug();
    }

    $name = harmony_crm_guess_contact_name_from_email($email, (string) ($row['name'] ?? ''));

    $post_id = wp_insert_post([
        'post_type'   => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status' => 'publish',
        'post_title'  => $name,
    ], true);

    if (is_wp_error($post_id)) {
        return 0;
    }

    $post_id = (int) $post_id;
    update_post_meta($post_id, '_harmony_stage', $stage);
    update_post_meta($post_id, '_harmony_email', $email);
    update_post_meta($post_id, '_harmony_phone', '');
    $notes = __('Contact importé depuis une archive Gmail (.mbox).', 'default');
    $ai_reason = sanitize_text_field((string) ($row['ai_pipeline_reason'] ?? ''));
    if ($ai_reason !== '') {
        $notes .= "\n" . sprintf(
            /* translators: %s: short AI explanation */
            __('Colonne suggérée par l’IA : %s', 'default'),
            $ai_reason
        );
    }
    update_post_meta($post_id, '_harmony_notes', $notes);
    if ($ai_reason !== '') {
        update_post_meta($post_id, '_harmony_pipeline_ai_reason', $ai_reason);
    }

    $identity = function_exists('harmony_crm_infer_contact_identity_from_email')
        ? harmony_crm_infer_contact_identity_from_email($email)
        : ['company' => '', 'website' => ''];

    update_post_meta($post_id, '_harmony_company', sanitize_text_field((string) ($identity['company'] ?? '')));

    harmony_crm_save_contact_profile_meta($post_id, [
        'source'   => 'import_gmail',
        'priority' => 'medium',
        'website'  => (string) ($identity['website'] ?? ''),
    ]);

    return $post_id;
}

/**
 * @param list<string> $header_lines
 * @return array<string, list<string>>
 */
function harmony_crm_mbox_unfold_headers(array $header_lines): array
{
    $folded = [];
    $current = '';

    foreach ($header_lines as $line) {
        $line = rtrim($line, "\r\n");
        if ($line !== '' && ($line[0] === ' ' || $line[0] === "\t")) {
            $current .= ' ' . trim($line);
            continue;
        }
        if ($current !== '') {
            $folded[] = $current;
        }
        $current = $line;
    }

    if ($current !== '') {
        $folded[] = $current;
    }

    $headers = [];
    foreach ($folded as $line) {
        if (!preg_match('/^([^:]+):\s*(.*)$/', $line, $match)) {
            continue;
        }
        $key = strtolower(trim($match[1]));
        $headers[$key] ??= [];
        $headers[$key][] = (string) $match[2];
    }

    return $headers;
}

/**
 * @param array<string, list<string>> $headers
 * @param array<string, array{name: string, hits: int}> $address_book
 */
function harmony_crm_mbox_collect_addresses_from_headers(array $headers, array &$address_book): void
{
    $keys = ['from', 'to', 'cc', 'reply-to'];
    foreach ($keys as $key) {
        if (!isset($headers[$key])) {
            continue;
        }
        foreach ($headers[$key] as $value) {
            foreach (harmony_crm_parse_email_addresses_from_header_value($value) as $parsed) {
                $email = $parsed['email'];
                if (harmony_crm_mbox_should_skip_import_email($email)) {
                    continue;
                }
                if (!isset($address_book[$email])) {
                    $address_book[$email] = [
                        'name' => $parsed['name'],
                        'hits' => 0,
                    ];
                }
                $address_book[$email]['hits']++;
                if ($address_book[$email]['name'] === '' && $parsed['name'] !== '') {
                    $address_book[$email]['name'] = $parsed['name'];
                }
            }
        }
    }
}

/**
 * @return array{
 *     messages: int,
 *     addresses: int,
 *     created: int,
 *     skipped_duplicate: int,
 *     skipped_filtered: int,
 *     errors: int
 * }
 */
function harmony_crm_import_contacts_from_mbox_file(string $file_path, string $stage): array
{
    $stats = [
        'messages'          => 0,
        'addresses'         => 0,
        'created'           => 0,
        'skipped_duplicate' => 0,
        'skipped_filtered'  => 0,
        'errors'            => 0,
    ];

    if ($file_path === '' || !is_readable($file_path)) {
        return $stats;
    }

    if (function_exists('set_time_limit')) {
        set_time_limit(0);
    }

    $handle = fopen($file_path, 'rb');
    if ($handle === false) {
        return $stats;
    }

    /** @var array<string, array{name: string, hits: int}> $address_book */
    $address_book = [];
    $header_lines = [];
    $in_headers = false;

    try {
        while (($line = fgets($handle)) !== false) {
            if (str_starts_with($line, 'From ')) {
                if ($header_lines !== []) {
                    $headers = harmony_crm_mbox_unfold_headers($header_lines);
                    harmony_crm_mbox_collect_addresses_from_headers($headers, $address_book);
                    $stats['messages']++;
                    $header_lines = [];
                }
                $in_headers = true;
                continue;
            }

            if (!$in_headers) {
                continue;
            }

            if ($line === "\n" || $line === "\r\n") {
                if ($header_lines !== []) {
                    $headers = harmony_crm_mbox_unfold_headers($header_lines);
                    harmony_crm_mbox_collect_addresses_from_headers($headers, $address_book);
                    $stats['messages']++;
                }
                $header_lines = [];
                $in_headers = false;
                continue;
            }

            $header_lines[] = $line;
        }

        if ($header_lines !== []) {
            $headers = harmony_crm_mbox_unfold_headers($header_lines);
            harmony_crm_mbox_collect_addresses_from_headers($headers, $address_book);
            $stats['messages']++;
        }
    } finally {
        fclose($handle);
    }

    $stats['addresses'] = count($address_book);

    wp_suspend_cache_addition(true);

    foreach ($address_book as $email => $info) {
        if (harmony_crm_mbox_should_skip_import_email($email)) {
            $stats['skipped_filtered']++;
            continue;
        }

        if (harmony_crm_find_contact_id_by_email($email) > 0) {
            $stats['skipped_duplicate']++;
            continue;
        }

        $created_id = harmony_crm_create_contact_from_mbox_import([
            'email' => $email,
            'name'  => (string) $info['name'],
            'stage' => $stage,
        ]);

        if ($created_id > 0) {
            $stats['created']++;
        } else {
            $stats['errors']++;
        }
    }

    wp_suspend_cache_addition(false);

    if ($stats['created'] > 0) {
        harmony_crm_bump_board_revision();
    }

    return $stats;
}

function harmony_crm_mbox_send_import_finished_response(string $import_id, array $state): void
{
    $stats = is_array($state['stats'] ?? null) ? $state['stats'] : [];
    harmony_crm_mbox_delete_import_state($import_id, true);

    if ((int) ($stats['messages'] ?? 0) === 0 && (int) ($stats['addresses'] ?? 0) === 0) {
        wp_send_json_error([
            'message' => __('Aucun message lisible dans ce fichier.', 'default'),
        ], 400);
    }

    $message = sprintf(
        __('%1$d contact(s) créé(s), %2$d déjà présent(s), %3$d adresse(s) sans échange bilatéral ignorée(s). Historique e-mail indexé.', 'default'),
        (int) ($stats['created'] ?? 0),
        (int) ($stats['skipped_duplicate'] ?? 0),
        (int) ($stats['skipped_no_exchange'] ?? 0)
    );
    if ((int) ($stats['ai_classified'] ?? 0) > 0) {
        $message .= ' ' . sprintf(
            /* translators: 1: AI classifications count, 2: fallback count */
            __('%1$d contact(s) classé(s) par l’IA, %2$d avec la colonne par défaut.', 'default'),
            (int) ($stats['ai_classified'] ?? 0),
            (int) ($stats['ai_fallback'] ?? 0)
        );
    }
    if ((int) ($stats['ai_tasks_created'] ?? 0) > 0) {
        $message .= ' ' . sprintf(
            /* translators: %d: tasks count */
            __('%d tâche(s) de suivi créée(s) depuis les e-mails.', 'default'),
            (int) ($stats['ai_tasks_created'] ?? 0)
        );
    }
    if ((int) ($stats['created'] ?? 0) === 0 && (int) ($stats['skipped_no_exchange'] ?? 0) > 0) {
        $owner_hints = harmony_crm_mbox_import_user_emails();
        $owner_label = $owner_hints !== [] ? implode(', ', $owner_hints) : __('votre compte connecté', 'default');
        $message .= ' ' . sprintf(
            /* translators: %s: expected owner email(s) */
            __(
                'Aucun contact importé : les fils doivent contenir des messages aller-retour avec l’adresse connectée (%s) ou l’expéditeur principal de l’archive. Régénérez un .mbox de test avec --owner= cette adresse, ou réimportez après correction.',
                'default'
            ),
            $owner_label
        );
    }

    harmony_crm_send_contacts_board_success([
        'done'     => true,
        'stats'    => $stats,
        'message'  => $message,
        'revision' => harmony_crm_get_board_revision(),
    ]);
}

function harmony_crm_mbox_import_progress_message(array $state): string
{
    $stats = is_array($state['stats'] ?? null) ? $state['stats'] : [];
    $phase = (string) ($state['phase'] ?? 'scan');

    if ($phase === 'scan') {
        return sprintf(
            /* translators: 1: messages scanned, 2: distinct addresses */
            __('Analyse en cours… %1$d message(s), %2$d adresse(s) trouvée(s).', 'default'),
            (int) ($stats['messages'] ?? 0),
            (int) ($stats['addresses'] ?? 0)
        );
    }

    if ($phase === 'create') {
        $base = sprintf(
            /* translators: 1: created, 2: duplicates skipped, 3: skipped without bilateral exchange */
            __('Création des contacts (échanges bilatéraux)… %1$d créé(s), %2$d déjà en base, %3$d ignoré(s) sans échange.', 'default'),
            (int) ($stats['created'] ?? 0),
            (int) ($stats['skipped_duplicate'] ?? 0),
            (int) ($stats['skipped_no_exchange'] ?? 0)
        );
        if ((int) ($stats['ai_classified'] ?? 0) > 0) {
            $last = is_array($state['last_ai_contact'] ?? null) ? $state['last_ai_contact'] : [];
            $label = (string) ($last['label'] ?? '');
            if ($label !== '') {
                $base .= ' ' . sprintf(
                    /* translators: %s: pipeline column label */
                    __('Dernier classement IA : %s.', 'default'),
                    $label
                );
            }
        }

        return $base;
    }

    if ($phase === 'index') {
        return sprintf(
            __('Indexation des échanges e-mail… %d ligne(s) traitée(s).', 'default'),
            (int) ($stats['index_lines'] ?? 0)
        );
    }

    return '';
}

function harmony_crm_ajax_import_contacts_mbox(): void
{
    harmony_crm_assert_pipeline_write_ajax_request('contacts');

    if (function_exists('set_time_limit')) {
        set_time_limit(120);
    }

    $import_id = isset($_POST['import_id']) ? sanitize_key(wp_unslash((string) $_POST['import_id'])) : '';

    if ($import_id !== '') {
        $state = harmony_crm_mbox_load_import_state($import_id);
        if ($state === null) {
            wp_send_json_error(['message' => __('Session d’import expirée. Recommencez avec le fichier.', 'default')], 400);
        }

        $phase = (string) ($state['phase'] ?? 'scan');
        if ($phase === 'scan') {
            $result = harmony_crm_mbox_scan_batch($state, HARMONY_CRM_MBOX_SCAN_MESSAGES_PER_BATCH);
            $state = $result['state'];
            harmony_crm_mbox_save_import_state($import_id, $state);

            if ($phase === 'scan' && ($state['phase'] ?? '') === 'index') {
                $result = harmony_crm_mbox_index_build_batch($state, HARMONY_CRM_MBOX_INDEX_BUILD_LINES_BATCH);
                $state = $result['state'];
                harmony_crm_mbox_save_import_state($import_id, $state);
            }

            if (($state['phase'] ?? '') === 'create') {
                $result = harmony_crm_mbox_create_batch($state, harmony_crm_mbox_create_contacts_per_batch($state));
                $state = $result['state'];
                harmony_crm_mbox_save_import_state($import_id, $state);
            }

            if (($state['phase'] ?? '') === 'failed') {
                harmony_crm_mbox_delete_import_state($import_id, true);
                wp_send_json_error(['message' => __('Lecture du fichier impossible.', 'default')], 500);
            }

            if (($state['phase'] ?? '') === 'done') {
                harmony_crm_mbox_send_import_finished_response($import_id, $state);
            }

            harmony_crm_send_contacts_board_success([
                'done'      => false,
                'import_id' => $import_id,
                'phase'     => (string) ($state['phase'] ?? 'scan'),
                'progress'  => harmony_crm_mbox_import_progress_message($state),
                'stats'     => $state['stats'] ?? [],
            ]);
        }

        if ($phase === 'create') {
            $result = harmony_crm_mbox_create_batch($state, harmony_crm_mbox_create_contacts_per_batch($state));
            $state = $result['state'];
            harmony_crm_mbox_save_import_state($import_id, $state);

            if (($state['phase'] ?? '') === 'done') {
                harmony_crm_mbox_send_import_finished_response($import_id, $state);
            }

            harmony_crm_send_contacts_board_success([
                'done'      => false,
                'import_id' => $import_id,
                'phase'     => (string) ($state['phase'] ?? 'create'),
                'progress'  => harmony_crm_mbox_import_progress_message($state),
                'stats'     => $state['stats'] ?? [],
            ]);
        }

        if ($phase === 'index') {
            $result = harmony_crm_mbox_index_build_batch($state, HARMONY_CRM_MBOX_INDEX_BUILD_LINES_BATCH);
            $state = $result['state'];
            harmony_crm_mbox_save_import_state($import_id, $state);

            if (($state['phase'] ?? '') === 'failed') {
                harmony_crm_mbox_delete_import_state($import_id, true);
                wp_send_json_error(['message' => __('Indexation des échanges impossible.', 'default')], 500);
            }

            if (($state['phase'] ?? '') === 'create') {
                $result = harmony_crm_mbox_create_batch($state, harmony_crm_mbox_create_contacts_per_batch($state));
                $state = $result['state'];
                harmony_crm_mbox_save_import_state($import_id, $state);
            }

            if (($state['phase'] ?? '') === 'done') {
                harmony_crm_mbox_send_import_finished_response($import_id, $state);
            }

            harmony_crm_send_contacts_board_success([
                'done'      => false,
                'import_id' => $import_id,
                'phase'     => (string) ($state['phase'] ?? 'index'),
                'progress'  => harmony_crm_mbox_import_progress_message($state),
                'stats'     => $state['stats'] ?? [],
            ]);
        }

        wp_send_json_error(['message' => __('Import interrompu.', 'default')], 500);
    }

    $content_length = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
    if ($content_length > 0 && empty($_FILES) && empty($_POST)) {
        wp_send_json_error([
            'message' => harmony_crm_mbox_upload_error_message(UPLOAD_ERR_INI_SIZE),
        ], 413);
    }

    if (!isset($_FILES['mbox']) || !is_array($_FILES['mbox'])) {
        wp_send_json_error(['message' => __('Aucun fichier envoyé.', 'default')], 400);
    }

    $upload = $_FILES['mbox'];
    $error_code = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error_code !== UPLOAD_ERR_OK) {
        wp_send_json_error(['message' => harmony_crm_mbox_upload_error_message($error_code)], 400);
    }

    $orig_name = (string) ($upload['name'] ?? '');
    $ext = strtolower(pathinfo($orig_name, PATHINFO_EXTENSION));
    if ($ext !== 'mbox') {
        wp_send_json_error(['message' => __('Le fichier doit être une archive .mbox (export Gmail).', 'default')], 400);
    }

    $stages = array_keys(harmony_crm_get_contact_pipeline_stages());
    $stage = isset($_POST['stage']) ? sanitize_key(wp_unslash((string) $_POST['stage'])) : harmony_crm_get_first_pipeline_stage_slug();
    if (!in_array($stage, $stages, true)) {
        $stage = harmony_crm_get_first_pipeline_stage_slug();
    }

    $use_ai = isset($_POST['use_ai_classification'])
        ? filter_var(wp_unslash((string) $_POST['use_ai_classification']), FILTER_VALIDATE_BOOLEAN)
        : harmony_crm_openai_pipeline_classification_enabled();
    if (!harmony_crm_openai_api_key()) {
        $use_ai = false;
    }

    $dir = harmony_crm_mbox_import_upload_dir();
    $import_id = wp_generate_password(16, false, false);
    $target = trailingslashit($dir) . sanitize_file_name($import_id . '.mbox');
    $index_ndjson = trailingslashit($dir) . sanitize_file_name($import_id . '-messages.ndjson');
    $index_build = trailingslashit($dir) . sanitize_file_name($import_id . '-threads.json');

    if (!move_uploaded_file((string) ($upload['tmp_name'] ?? ''), $target)) {
        wp_send_json_error(['message' => __('Impossible d’enregistrer le fichier sur le serveur.', 'default')], 500);
    }

    $state = [
        'user_id'       => get_current_user_id(),
        'stage'                 => $stage,
        'use_ai_classification' => $use_ai,
        'path'                  => $target,
        'phase'         => 'scan',
        'offset'        => 0,
        'message_phase' => 'headers',
        'header_lines'  => [],
        'pending_headers' => null,
        'body_buffer'   => '',
        'address_book'  => [],
        'pending_emails'=> [],
        'pending_index' => 0,
        'index_ndjson'  => $index_ndjson,
        'index_build'   => $index_build,
        'index_ndjson_offset' => 0,
        'stats'         => [
            'messages'          => 0,
            'addresses'         => 0,
            'created'           => 0,
            'skipped_duplicate' => 0,
            'skipped_filtered'  => 0,
            'skipped_no_exchange' => 0,
            'errors'            => 0,
        ],
    ];

    harmony_crm_mbox_save_import_state($import_id, $state);

    harmony_crm_send_contacts_board_success([
        'done'      => false,
        'import_id' => $import_id,
        'phase'     => 'scan',
        'progress'  => __('Fichier reçu. Analyse en cours…', 'default'),
        'stats'     => $state['stats'],
    ]);
}
add_action('wp_ajax_harmony_import_contacts_mbox', 'harmony_crm_ajax_import_contacts_mbox');