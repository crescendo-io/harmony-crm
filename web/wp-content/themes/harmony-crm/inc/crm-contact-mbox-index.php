<?php

declare(strict_types=1);

const HARMONY_CRM_MBOX_INDEX_OPTION = 'harmony_crm_mbox_mail_index';
const HARMONY_CRM_MBOX_INDEX_BUILD_LINES_BATCH = 6000;

function harmony_crm_mbox_index_storage_dir(): string
{
    $upload = wp_upload_dir();
    $dir = trailingslashit((string) ($upload['basedir'] ?? '')) . 'harmony-crm-mbox-index';
    if (!is_dir($dir)) {
        wp_mkdir_p($dir);
    }

    return $dir;
}

function harmony_crm_mbox_index_public_path(): string
{
    return trailingslashit(harmony_crm_mbox_index_storage_dir()) . 'mail-index.json';
}

/**
 * @param array{s?: string, d?: int, f?: string, t?: list<string>, c?: list<string>} $record
 */
function harmony_crm_mbox_index_append_ndjson_record(string $ndjson_path, array $record): void
{
    if ($ndjson_path === '') {
        return;
    }

    $line = wp_json_encode($record, JSON_UNESCAPED_UNICODE);
    if (!is_string($line)) {
        return;
    }

    file_put_contents($ndjson_path, $line . "\n", FILE_APPEND | LOCK_EX);
}

function harmony_crm_mbox_normalize_subject(string $subject): string
{
    $subject = trim($subject);
    $subject = preg_replace('/\s+/', ' ', $subject) ?? $subject;
    while ($subject !== '' && preg_match('/^(re|fw|fwd|tr|ré|rep|rép)\s*:\s*/iu', $subject)) {
        $subject = preg_replace('/^(re|fw|fwd|tr|ré|rep|rép)\s*:\s*/iu', '', $subject) ?? $subject;
        $subject = trim($subject);
    }

    if ($subject === '') {
        return '(sans objet)';
    }

    if (function_exists('mb_strtolower')) {
        return mb_strtolower($subject, 'UTF-8');
    }

    return strtolower($subject);
}

/**
 * @param list<string> $emails
 */
function harmony_crm_mbox_thread_key(string $subject, array $emails): string
{
    $emails = array_values(array_unique(array_filter(array_map(
        'harmony_crm_normalize_import_email',
        $emails
    ))));
    sort($emails);

    return hash('sha256', harmony_crm_mbox_normalize_subject($subject) . '|' . implode(',', array_slice($emails, 0, 8)));
}

function harmony_crm_mbox_parse_date_header(array $headers): int
{
    $raw = (string) ($headers['date'][0] ?? '');
    if ($raw === '') {
        return 0;
    }
    $ts = strtotime($raw);

    return $ts !== false ? $ts : 0;
}

function harmony_crm_mbox_header_subject(array $headers): string
{
    return trim((string) ($headers['subject'][0] ?? ''));
}

/**
 * @return array{f: string, t: list<string>, c: list<string>}
 */
function harmony_crm_mbox_participants_from_headers(array $headers): array
{
    $from_list = harmony_crm_parse_email_addresses_from_header_value((string) ($headers['from'][0] ?? ''));
    $from = $from_list[0]['email'] ?? '';

    $to = [];
    foreach (['to', 'cc'] as $key) {
        if (!isset($headers[$key])) {
            continue;
        }
        foreach ($headers[$key] as $value) {
            foreach (harmony_crm_parse_email_addresses_from_header_value($value) as $parsed) {
                $email = harmony_crm_normalize_import_email($parsed['email']);
                if ($email !== '') {
                    $to[] = $email;
                }
            }
        }
    }

    return [
        'f' => harmony_crm_normalize_import_email($from),
        't' => array_values(array_unique($to)),
        'c' => [],
    ];
}

function harmony_crm_mbox_index_record_from_headers(array $headers): ?array
{
    $parts = harmony_crm_mbox_participants_from_headers($headers);
    if ($parts['f'] === '') {
        return null;
    }

    $all = array_merge([$parts['f']], $parts['t']);
    $has_external = false;
    foreach ($all as $email) {
        if ($email !== '' && !harmony_crm_mbox_should_skip_import_email($email)) {
            $has_external = true;
            break;
        }
    }
    if (!$has_external) {
        return null;
    }

    return [
        's' => harmony_crm_mbox_header_subject($headers),
        'd' => harmony_crm_mbox_parse_date_header($headers),
        'f' => $parts['f'],
        't' => $parts['t'],
        'c' => $parts['c'],
    ];
}

function harmony_crm_mbox_index_headers_into_ndjson(array $headers, string $ndjson_path): void
{
    if ($ndjson_path === '') {
        return;
    }

    $record = harmony_crm_mbox_index_record_from_headers($headers);
    if ($record === null) {
        return;
    }

    harmony_crm_mbox_index_append_ndjson_record($ndjson_path, $record);
}

/**
 * @param array<string, array{subject: string, messages: list<array<string, mixed>>}> $threads
 * @param array{f: string, s: string, d: int, t: list<string>} $record
 */
function harmony_crm_mbox_merge_record_into_threads(array &$threads, array $record): void
{
    $from = harmony_crm_normalize_import_email((string) ($record['f'] ?? ''));
    if ($from === '') {
        return;
    }

    $recipients = is_array($record['t'] ?? null) ? $record['t'] : [];
    $participants = array_merge([$from], $recipients);
    $key = harmony_crm_mbox_thread_key((string) ($record['s'] ?? ''), $participants);

    if (!isset($threads[$key])) {
        $threads[$key] = [
            'subject'  => (string) ($record['s'] ?? ''),
            'messages' => [],
        ];
    }

    $threads[$key]['messages'][] = [
        'd' => max(0, (int) ($record['d'] ?? 0)),
        'f' => $from,
        't' => array_values(array_unique(array_map(
            'harmony_crm_normalize_import_email',
            $recipients
        ))),
    ];

    if (count($threads[$key]['messages']) > 120) {
        usort($threads[$key]['messages'], static fn ($a, $b) => ($a['d'] ?? 0) <=> ($b['d'] ?? 0));
        $threads[$key]['messages'] = array_slice($threads[$key]['messages'], -120);
    }
}

/**
 * @param array<string, array{subject: string, messages: list<array<string, mixed>>}> $base
 * @param array<string, array{subject: string, messages: list<array<string, mixed>>}> $incoming
 */
function harmony_crm_mbox_merge_thread_maps(array $base, array $incoming): array
{
    foreach ($incoming as $key => $thread) {
        if (!isset($base[$key])) {
            $base[$key] = $thread;
            continue;
        }
        $base[$key]['messages'] = array_merge(
            $base[$key]['messages'] ?? [],
            $thread['messages'] ?? []
        );
        if (($base[$key]['subject'] ?? '') === '' && ($thread['subject'] ?? '') !== '') {
            $base[$key]['subject'] = $thread['subject'];
        }
    }

    return $base;
}

/**
 * @return array<string, mixed>|null
 */
function harmony_crm_mbox_load_build_threads(string $build_path): ?array
{
    if ($build_path === '' || !is_readable($build_path)) {
        return null;
    }

    $raw = file_get_contents($build_path);
    if ($raw === false || $raw === '') {
        return null;
    }

    $data = json_decode($raw, true);

    return is_array($data) ? $data : null;
}

/**
 * @param array<string, array{subject: string, messages: list<array<string, mixed>>}> $threads
 * @param array<string, int> $from_counts
 */
function harmony_crm_mbox_save_build_threads(string $build_path, array $threads, array $from_counts): void
{
    if ($build_path === '') {
        return;
    }

    file_put_contents(
        $build_path,
        wp_json_encode([
            'threads'      => $threads,
            'from_counts'  => $from_counts,
        ], JSON_UNESCAPED_UNICODE) ?: '{}',
        LOCK_EX
    );
}

/**
 * @return array{done: bool, state: array<string, mixed>}
 */
function harmony_crm_mbox_index_build_batch(array $state, int $max_lines): array
{
    $ndjson = (string) ($state['index_ndjson'] ?? '');
    $build = (string) ($state['index_build'] ?? '');
    $offset = max(0, (int) ($state['index_ndjson_offset'] ?? 0));

    if ($ndjson === '' || !is_readable($ndjson)) {
        $state['phase'] = 'done';

        return ['done' => true, 'state' => $state];
    }

    $build_data = harmony_crm_mbox_load_build_threads($build) ?? ['threads' => [], 'from_counts' => []];
    /** @var array<string, array{subject: string, messages: list<array<string, mixed>>}> $threads */
    $threads = is_array($build_data['threads'] ?? null) ? $build_data['threads'] : [];
    /** @var array<string, int> $from_counts */
    $from_counts = is_array($build_data['from_counts'] ?? null) ? $build_data['from_counts'] : [];

    $handle = fopen($ndjson, 'rb');
    if ($handle === false) {
        $state['phase'] = 'failed';

        return ['done' => true, 'state' => $state];
    }

    if ($offset > 0) {
        fseek($handle, $offset);
    }

    $lines = 0;
    $eof = false;
    try {
        while (($line = fgets($handle)) !== false && $lines < $max_lines) {
            $lines++;
            $record = json_decode(trim($line), true);
            if (!is_array($record)) {
                continue;
            }
            harmony_crm_mbox_merge_record_into_threads($threads, $record);
            $from = harmony_crm_normalize_import_email((string) ($record['f'] ?? ''));
            if ($from !== '') {
                $from_counts[$from] = (int) ($from_counts[$from] ?? 0) + 1;
            }
        }
        $eof = feof($handle);
    } finally {
        $offset = (int) ftell($handle);
        fclose($handle);
    }

    harmony_crm_mbox_save_build_threads($build, $threads, $from_counts);

    $state['index_ndjson_offset'] = $offset;
    $stats = is_array($state['stats'] ?? null) ? $state['stats'] : [];
    $stats['index_lines'] = (int) ($stats['index_lines'] ?? 0) + $lines;
    $state['stats'] = $stats;

    if ($eof) {
        harmony_crm_mbox_finalize_mail_index($build);
        $state['phase'] = 'done';

        return ['done' => true, 'state' => $state];
    }

    $state['phase'] = 'index';

    return ['done' => false, 'state' => $state];
}

/**
 * @param array<string, int> $from_counts
 * @return list<string>
 */
function harmony_crm_mbox_resolve_owner_emails(array $from_counts): array
{
    $owners = harmony_crm_mbox_import_user_emails();
    $user_domain = '';
    if ($owners !== []) {
        $user_domain = (string) substr(strrchr($owners[0], '@'), 1);
    }

    arsort($from_counts);
    foreach ($from_counts as $email => $count) {
        $email = harmony_crm_normalize_import_email((string) $email);
        if ($email === '' || in_array($email, $owners, true)) {
            continue;
        }
        if ($count < 2) {
            continue;
        }
        if (harmony_crm_mbox_should_skip_import_email($email)) {
            continue;
        }
        $domain = (string) substr(strrchr($email, '@'), 1);
        if ($user_domain !== '' && $domain === $user_domain) {
            $owners[] = $email;
        }
    }

    return array_values(array_unique($owners));
}

function harmony_crm_mbox_finalize_mail_index(string $build_path): void
{
    $build_data = harmony_crm_mbox_load_build_threads($build_path);
    if ($build_data === null) {
        return;
    }

    /** @var array<string, array{subject: string, messages: list<array<string, mixed>>}> $threads */
    $threads = is_array($build_data['threads'] ?? null) ? $build_data['threads'] : [];
    $from_counts = is_array($build_data['from_counts'] ?? null) ? $build_data['from_counts'] : [];

    $existing = harmony_crm_mbox_load_mail_index();
    if (is_array($existing) && is_array($existing['threads'] ?? null)) {
        $threads = harmony_crm_mbox_merge_thread_maps($existing['threads'], $threads);
    }
    if (is_array($existing) && is_array($existing['owner_emails'] ?? null)) {
        foreach ($existing['owner_emails'] as $email) {
            $email = harmony_crm_normalize_import_email((string) $email);
            if ($email !== '') {
                $from_counts[$email] = (int) ($from_counts[$email] ?? 0) + 5;
            }
        }
    }

    $owner_emails = harmony_crm_mbox_resolve_owner_emails($from_counts);

    /** @var array<string, list<string>> $email_to_threads */
    $email_to_threads = [];

    foreach ($threads as $key => $thread) {
        $messages = is_array($thread['messages'] ?? null) ? $thread['messages'] : [];
        if ($messages === []) {
            unset($threads[$key]);
            continue;
        }

        usort($messages, static fn ($a, $b) => ($a['d'] ?? 0) <=> ($b['d'] ?? 0));
        $threads[$key]['messages'] = $messages;

        $emails_in_thread = [];
        foreach ($messages as $message) {
            $from = harmony_crm_normalize_import_email((string) ($message['f'] ?? ''));
            if ($from !== '') {
                $emails_in_thread[$from] = true;
            }
            foreach ((array) ($message['t'] ?? []) as $recipient) {
                $recipient = harmony_crm_normalize_import_email((string) $recipient);
                if ($recipient !== '') {
                    $emails_in_thread[$recipient] = true;
                }
            }
        }

        foreach (array_keys($emails_in_thread) as $email) {
            if (harmony_crm_mbox_should_skip_import_email($email)) {
                continue;
            }
            $email_to_threads[$email] ??= [];
            $email_to_threads[$email][] = $key;
        }
    }

    $payload = [
        'version'          => 1,
        'updated_at'       => gmdate('c'),
        'owner_emails'     => $owner_emails,
        'threads'          => $threads,
        'email_to_threads' => $email_to_threads,
    ];

    $final = harmony_crm_mbox_index_public_path();
    file_put_contents(
        $final,
        wp_json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '{}',
        LOCK_EX
    );

    update_option(HARMONY_CRM_MBOX_INDEX_OPTION, [
        'path'       => $final,
        'updated_at' => $payload['updated_at'],
        'threads'    => count($threads),
    ], false);

    if (function_exists('harmony_crm_refresh_all_organization_exchange_flags')) {
        harmony_crm_refresh_all_organization_exchange_flags();
    }
}

/**
 * @return array<string, mixed>|null
 */
function harmony_crm_mbox_load_mail_index(): ?array
{
    $meta = get_option(HARMONY_CRM_MBOX_INDEX_OPTION);
    $path = is_array($meta) ? (string) ($meta['path'] ?? '') : '';
    if ($path === '' || !is_readable($path)) {
        $path = harmony_crm_mbox_index_public_path();
    }
    if (!is_readable($path)) {
        return null;
    }

    $data = json_decode((string) file_get_contents($path), true);

    return is_array($data) ? $data : null;
}

/**
 * @param array{subject: string, messages: list<array<string, mixed>>} $thread
 * @param list<string> $owner_emails
 */
function harmony_crm_mbox_thread_has_bidirectional_exchange(
    array $thread,
    string $contact_email,
    array $owner_emails
): bool {
    $contact_email = harmony_crm_normalize_import_email($contact_email);
    if ($contact_email === '') {
        return false;
    }

    $owner_lookup = [];
    foreach ($owner_emails as $owner) {
        $owner = harmony_crm_normalize_import_email($owner);
        if ($owner !== '') {
            $owner_lookup[$owner] = true;
        }
    }
    if ($owner_lookup === []) {
        $owner_lookup[harmony_crm_normalize_import_email((string) wp_get_current_user()->user_email)] = true;
    }

    $contact_sent = false;
    $user_sent = false;
    $messages = is_array($thread['messages'] ?? null) ? $thread['messages'] : [];

    foreach ($messages as $message) {
        $from = harmony_crm_normalize_import_email((string) ($message['f'] ?? ''));
        if ($from === $contact_email) {
            $contact_sent = true;
        }
        if (isset($owner_lookup[$from])) {
            $user_sent = true;
        }
    }

    return $contact_sent && $user_sent;
}

/**
 * @param array{subject: string, messages: list<array<string, mixed>>} $thread
 * @param list<string> $owner_emails
 * @return array<string, mixed>
 */
function harmony_crm_mbox_format_thread_for_contact(
    array $thread,
    string $contact_email,
    array $owner_emails
): array {
    $contact_email = harmony_crm_normalize_import_email($contact_email);
    $owner_lookup = [];
    foreach ($owner_emails as $owner) {
        $owner = harmony_crm_normalize_import_email($owner);
        if ($owner !== '') {
            $owner_lookup[$owner] = true;
        }
    }

    $messages = is_array($thread['messages'] ?? null) ? $thread['messages'] : [];
    $formatted_messages = [];

    foreach ($messages as $message) {
        $from = harmony_crm_normalize_import_email((string) ($message['f'] ?? ''));
        $ts = max(0, (int) ($message['d'] ?? 0));
        $direction = 'in';
        if (isset($owner_lookup[$from])) {
            $direction = 'out';
        } elseif ($from === $contact_email) {
            $direction = 'in';
        }

        $formatted_messages[] = [
            'date'          => $ts > 0 ? gmdate('c', $ts) : '',
            'date_display'  => $ts > 0 ? date_i18n('d/m/Y H:i', $ts) : '',
            'from'          => $from,
            'direction'     => $direction,
            'to'            => array_values(array_filter((array) ($message['t'] ?? []))),
        ];
    }

    $last_ts = 0;
    foreach ($messages as $message) {
        $last_ts = max($last_ts, (int) ($message['d'] ?? 0));
    }

    return [
        'subject'          => (string) ($thread['subject'] ?? ''),
        'message_count'    => count($formatted_messages),
        'last_date'        => $last_ts > 0 ? gmdate('c', $last_ts) : '',
        'last_date_display'=> $last_ts > 0 ? date_i18n('d/m/Y H:i', $last_ts) : '',
        'messages'         => $formatted_messages,
    ];
}

/**
 * E-mails de contacts ayant au moins un fil bilatéral dans l’index mbox.
 *
 * @return array<string, true>
 */
function harmony_crm_mbox_exchange_contact_email_set(): array
{
    static $cache = null;
    if (is_array($cache)) {
        return $cache;
    }

    $cache = [];
    $index = harmony_crm_mbox_load_mail_index();
    if ($index === null) {
        return $cache;
    }

    $owner_emails = is_array($index['owner_emails'] ?? null) ? $index['owner_emails'] : harmony_crm_mbox_import_user_emails();
    $threads = is_array($index['threads'] ?? null) ? $index['threads'] : [];
    $email_map = is_array($index['email_to_threads'] ?? null) ? $index['email_to_threads'] : [];

    foreach ($email_map as $raw_email => $keys) {
        $email = harmony_crm_normalize_import_email((string) $raw_email);
        if ($email === '' || !is_array($keys)) {
            continue;
        }
        foreach ($keys as $key) {
            $thread = is_array($threads[$key] ?? null) ? $threads[$key] : null;
            if ($thread === null) {
                continue;
            }
            if (harmony_crm_mbox_thread_has_bidirectional_exchange($thread, $email, $owner_emails)) {
                $cache[$email] = true;
                break;
            }
        }
    }

    return $cache;
}

/**
 * @return list<array<string, mixed>>
 */
function harmony_crm_get_contact_mail_exchanges(string $contact_email): array
{
    $contact_email = harmony_crm_normalize_import_email($contact_email);
    if ($contact_email === '') {
        return [];
    }

    $index = harmony_crm_mbox_load_mail_index();
    if ($index === null) {
        return [];
    }

    $owner_emails = is_array($index['owner_emails'] ?? null) ? $index['owner_emails'] : harmony_crm_mbox_import_user_emails();
    $threads = is_array($index['threads'] ?? null) ? $index['threads'] : [];
    $email_map = is_array($index['email_to_threads'] ?? null) ? $index['email_to_threads'] : [];
    $keys = is_array($email_map[$contact_email] ?? null) ? $email_map[$contact_email] : [];

    $out = [];
    foreach ($keys as $key) {
        $thread = is_array($threads[$key] ?? null) ? $threads[$key] : null;
        if ($thread === null) {
            continue;
        }
        if (!harmony_crm_mbox_thread_has_bidirectional_exchange($thread, $contact_email, $owner_emails)) {
            continue;
        }
        $out[] = harmony_crm_mbox_format_thread_for_contact($thread, $contact_email, $owner_emails);
    }

    usort($out, static function ($a, $b) {
        return strcmp((string) ($b['last_date'] ?? ''), (string) ($a['last_date'] ?? ''));
    });

    return $out;
}

function harmony_crm_ajax_get_contact_mail_exchanges(): void
{
    harmony_crm_assert_pipeline_ajax_request();

    $contact_id = isset($_POST['contact_id']) ? sanitize_text_field(wp_unslash((string) $_POST['contact_id'])) : '';
    if ($contact_id === '' || harmony_crm_is_demo_contact_id($contact_id)) {
        wp_send_json_success([
            'threads' => [],
            'indexed' => harmony_crm_mbox_load_mail_index() !== null,
        ]);
    }

    $post_id = (int) $contact_id;
    if ($post_id <= 0 || get_post_type($post_id) !== HARMONY_CRM_CONTACT_POST_TYPE) {
        wp_send_json_error(['message' => __('Contact introuvable.', 'default')], 404);
    }

    if (!current_user_can('edit_post', $post_id)) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }

    $email = harmony_crm_normalize_import_email((string) get_post_meta($post_id, '_harmony_email', true));
    $threads = harmony_crm_get_contact_mail_exchanges($email);

    wp_send_json_success([
        'threads' => $threads,
        'indexed' => harmony_crm_mbox_load_mail_index() !== null,
    ]);
}
add_action('wp_ajax_harmony_get_contact_mail_exchanges', 'harmony_crm_ajax_get_contact_mail_exchanges');