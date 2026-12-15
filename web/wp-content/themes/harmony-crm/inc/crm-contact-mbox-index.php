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

const HARMONY_CRM_MBOX_BODY_READ_MAX_BYTES = 65536;
const HARMONY_CRM_MBOX_BODY_PREVIEW_MAX_CHARS = 800;

/**
 * @param array{s?: string, d?: int, f?: string, t?: list<string>, c?: list<string>, p?: string} $record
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

function harmony_crm_decode_mime_header_value(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    if (!str_contains($value, '=?')) {
        return $value;
    }

    if (function_exists('mb_decode_mimeheader')) {
        $decoded = @mb_decode_mimeheader($value);
        if (is_string($decoded) && $decoded !== '' && !str_contains($decoded, '=?')) {
            return trim(preg_replace('/\s+/u', ' ', $decoded) ?? $decoded);
        }
    }

    if (function_exists('iconv_mime_decode')) {
        $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
        if (is_string($decoded) && $decoded !== '' && !str_contains($decoded, '=?')) {
            return trim(preg_replace('/\s+/u', ' ', $decoded) ?? $decoded);
        }
    }

    $folded = (string) preg_replace('/\s+/', ' ', $value);
    $decoded = (string) preg_replace_callback(
        '/=\?([^?]+)\?([BbQq])\?([^?]*)\?=/',
        static function (array $matches): string {
            $charset = (string) ($matches[1] ?? 'UTF-8');
            $encoding = strtoupper((string) ($matches[2] ?? 'B'));
            $payload = (string) ($matches[3] ?? '');
            if ($payload === '') {
                return '';
            }

            if ($encoding === 'B') {
                $binary = base64_decode($payload, true);
            } else {
                $binary = quoted_printable_decode(str_replace('_', ' ', $payload));
            }

            if (!is_string($binary) || $binary === '') {
                return '';
            }

            if (function_exists('mb_convert_encoding')) {
                $converted = @mb_convert_encoding($binary, 'UTF-8', $charset);
                if (is_string($converted) && $converted !== '') {
                    return $converted;
                }
            }

            return $binary;
        },
        $folded
    );

    $decoded = trim(preg_replace('/\s+/u', ' ', $decoded) ?? $decoded);

    return $decoded !== '' ? $decoded : $value;
}

function harmony_crm_repair_utf8_mojibake(string $text): string
{
    if ($text === '') {
        return '';
    }

    if (!preg_match('/Ã.|â€|â\x80|\sâ\s/u', $text)) {
        return $text;
    }

    static $map = null;
    if ($map === null) {
        $map = [
            'Ã©' => 'é', 'Ã¨' => 'è', 'Ãª' => 'ê', 'Ã«' => 'ë', 'Ã ' => 'à', 'Ã¢' => 'â',
            'Ã´' => 'ô', 'Ã®' => 'î', 'Ã¯' => 'ï', 'Ã§' => 'ç', 'Ã‰' => 'É', 'Ãˆ' => 'È',
            'â€"' => '—', 'â€“' => '–', 'â€™' => '’', 'â€œ' => '«', 'â€˜' => '‘',
        ];
    }

    $text = str_replace(array_keys($map), array_values($map), $text);
    $text = (string) preg_replace('/â\x80[\x93\x94]/u', ' - ', $text);
    $text = (string) preg_replace('/\sâ\s/u', ' - ', $text);

    if (preg_match('/Ã/u', $text) && function_exists('iconv')) {
        $iconv = @iconv('UTF-8', 'ISO-8859-1//IGNORE', $text);
        if (is_string($iconv) && $iconv !== '' && mb_check_encoding($iconv, 'UTF-8')) {
            if (substr_count($iconv, 'Ã') < substr_count($text, 'Ã')) {
                $text = $iconv;
            }
        }
    }

    return $text;
}

function harmony_crm_normalize_crm_task_title(string $title): string
{
    $title = harmony_crm_repair_utf8_mojibake(trim($title));
    if ($title === '') {
        return '';
    }

    $title = str_replace(["\xE2\x80\x94", "\xE2\x80\x93", '–', '—', '−'], ' - ', $title);
    $title = (string) preg_replace('/â\x80[\x93\x94]/u', ' - ', $title);
    $title = (string) preg_replace('/\s*â\s*/u', ' - ', $title);
    $title = (string) preg_replace('/\s*-\s*/', ' - ', $title);
    $title = (string) preg_replace('/\s{2,}/u', ' ', $title);

    /** @var list<string> $parts */
    $parts = array_values(array_filter(array_map('trim', explode(' - ', $title)), static fn(string $p): bool => $p !== ''));

    if (count($parts) > 1) {
        $last = $parts[count($parts) - 1];
        if (
            preg_match('/^[\p{L}\s\'-.]{2,32}$/u', $last)
            && !preg_match(
                '/\b(devis|proposition|rdv|relance|echeance|échéance|janv|fevr|mars|avr|mai|juin|juil|sept|oct|nov|dec|suite|demande|mise|codes|audit|rgpd|bon|kick|off|site|refonte|projet|visio|commercial|action|contact|avant|apres|migration|formation|facture|negociation|négociation|charte|timing|contenus|message|landing|salon|report|calendrier|questionnaire|installation|commande)\b/iu',
                $last
            )
            && preg_match('/^[\p{L}\s\'-]+$/u', $last)
            && mb_strlen($last) <= 22
        ) {
            array_pop($parts);
        }
    }

    $unique = [];
    foreach ($parts as $part) {
        $fold_part = function_exists('harmony_crm_openai_fold_accents')
            ? harmony_crm_openai_fold_accents(strtolower($part))
            : strtolower($part);
        $is_duplicate = false;
        foreach ($unique as $existing) {
            $fold_existing = function_exists('harmony_crm_openai_fold_accents')
                ? harmony_crm_openai_fold_accents(strtolower($existing))
                : strtolower($existing);
            if (
                $fold_part === $fold_existing
                || str_contains($fold_existing, $fold_part)
                || str_contains($fold_part, $fold_existing)
            ) {
                $is_duplicate = true;
                break;
            }
        }
        if (!$is_duplicate) {
            $unique[] = $part;
        }
    }

    $unique = array_slice($unique, 0, 3);

    return trim(implode(' - ', $unique));
}

function harmony_crm_sanitize_mail_derived_label(string $text): string
{
    $text = trim($text);
    if ($text === '') {
        return '';
    }

    $text = harmony_crm_decode_mime_header_value($text);
    $text = harmony_crm_repair_utf8_mojibake($text);

    if (str_contains($text, '=?')) {
        $text = (string) preg_replace('/\s*[\x{2013}\x{2014}\-]\s+.*$/u', '', $text);
        $text = (string) preg_replace('/=\?[^?]*\?[BbQq]\?[^?]*\?=/u', '', $text);
    }

    $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

    return harmony_crm_normalize_crm_task_title(trim($text));
}

function harmony_crm_mbox_header_subject(array $headers): string
{
    $subject = trim((string) ($headers['subject'][0] ?? ''));

    return harmony_crm_decode_mime_header_value($subject);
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

function harmony_crm_mbox_unfold_qp_soft_breaks(string $text): string
{
    if ($text === '') {
        return '';
    }

    $text = (string) preg_replace("/=\r\n/", '', $text);
    $text = (string) preg_replace("/=\n/", '', $text);

    return $text;
}

function harmony_crm_mbox_looks_quoted_printable(string $text): bool
{
    if ($text === '') {
        return false;
    }

    if (preg_match('/=\r?\n/', $text)) {
        return true;
    }

    return preg_match_all('/=[0-9A-F]{2}/i', $text) >= 2;
}

function harmony_crm_mbox_decode_quoted_printable_string(string $text): string
{
    $text = harmony_crm_mbox_unfold_qp_soft_breaks($text);
    $decoded = quoted_printable_decode($text);

    return is_string($decoded) ? $decoded : $text;
}

function harmony_crm_mbox_strip_html_reply_history(string $html): string
{
    $html = (string) $html;
    if ($html === '') {
        return '';
    }

    $patterns = [
        '/<div[^>]*class="[^"]*gmail_quote[^"]*"[^>]*>[\s\S]*$/iu',
        '/<div[^>]*class="[^"]*gmail_attr[^"]*"[^>]*>[\s\S]*$/iu',
        '/<blockquote\b[^>]*>[\s\S]*$/iu',
        '/<p[^>]*class="[^"]*gmail_quote[^"]*"[^>]*>[\s\S]*$/iu',
        '/<div[^>]*id="appendonsend"[^>]*>[\s\S]*$/iu',
    ];

    foreach ($patterns as $pattern) {
        $next = (string) preg_replace($pattern, '', $html);
        if ($next !== $html) {
            $html = $next;
            break;
        }
    }

    return $html;
}

/**
 * @return list<string>
 */
function harmony_crm_mbox_quote_cut_patterns(): array
{
    return [
        '/\bLe\s+(?:lun|mar|mer|jeu|ven|sam|dim)\./iu',
        '/\bLe\s+\d{1,2}\s+(?:janv|févr|fevr|mars|avr|mai|juin|juil|août|aout|sept|oct|nov|déc|dec)\b/iu',
        '/\bLe\s+.+?\s+a\s+écrit\s*:/iu',
        '/\bOn\s+(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun).+?\s+wrote\s*:/iu',
        '/\bOn\s+.+?\s+wrote\s*:/iu',
        '/,<[^>]*@[^>]+>\s+a\s+écrit\s*:/iu',
        '/\s+a\s+écrit\s*:\s*(?:\s*>\s*)+/iu',
        '/\s>\s*Le\s+/iu',
        '/\s>\s*On\s+/iu',
        '/\sDe\s*:\s+\p{L}/iu',
        '/\sFrom\s*:\s+\p{L}/iu',
        '/\sEnvoyé\s*:\s/iu',
    ];
}

function harmony_crm_mbox_truncate_at_quote_markers(string $text): string
{
    if ($text === '') {
        return '';
    }

    $cut_at = null;
    foreach (harmony_crm_mbox_quote_cut_patterns() as $pattern) {
        if (preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE)) {
            $pos = (int) $match[0][1];
            if ($cut_at === null || $pos < $cut_at) {
                $cut_at = $pos;
            }
        }
    }

    if ($cut_at !== null && $cut_at > 0) {
        $text = trim(substr($text, 0, $cut_at));
    }

    return $text;
}

function harmony_crm_mbox_strip_quoted_reply_history(string $text): string
{
    $text = str_replace(["\r\n", "\r"], "\n", trim($text));
    if ($text === '') {
        return '';
    }

    foreach (
        [
            '/\n-{2,}\s*Original Message\s*-{2,}[\s\S]*$/iu',
            '/\n_{5,}[\s\S]*$/u',
            '/\nDe\s*:\s*.+?\nEnvoyé\s*:[\s\S]*$/iu',
            '/\nFrom:\s*.+?\nSent\s*:[\s\S]*$/iu',
        ] as $pattern
    ) {
        $next = (string) preg_replace($pattern, '', $text);
        if ($next !== $text) {
            $text = trim($next);
            break;
        }
    }

    $lines = explode("\n", $text);
    $kept = [];
    foreach ($lines as $line) {
        $trim = ltrim($line);
        if ($trim === '') {
            if ($kept !== []) {
                $kept[] = '';
            }
            continue;
        }

        $trim = harmony_crm_mbox_truncate_at_quote_markers($trim);
        if ($trim === '') {
            break;
        }

        if (preg_match(
            '/^(?:>+\s*)?(?:Le\s+.+?\s+a\s+écrit\s*:|On\s+.+?\s+wrote\s*:|De\s*:\s|From\s*:\s|Envoyé\s*:|-----Original Message)/iu',
            $trim
        )) {
            break;
        }

        if ($kept !== [] && preg_match('/^>+\s*\S/u', $trim)) {
            break;
        }

        $kept[] = $trim;
    }

    $text = trim(implode("\n", $kept));
    if ($text === '') {
        return '';
    }

    return harmony_crm_mbox_truncate_at_quote_markers($text);
}

function harmony_crm_mbox_clean_preview_artifacts(string $text): string
{
    $text = (string) preg_replace('/\[cid:[^\]]+\]/iu', '', $text);
    $text = (string) preg_replace('/\[[^\]]{0,120}\]\s*<https?:\/\/[^>]+>/iu', '', $text);
    $text = (string) preg_replace('/\[[^\]]{0,120}\]\s*\(https?:\/\/[^)]+\)/iu', '', $text);
    $text = (string) preg_replace(
        '/\[(?:LinkedIn|site web|WhatsApp|Campaign Banner|Facebook|Twitter|Instagram)\]/iu',
        '',
        $text
    );
    $text = (string) preg_replace('/<https?:\/\/[^>]+>/iu', '', $text);
    $text = (string) preg_replace('/<tel:[^>]+>/iu', '', $text);
    $text = (string) preg_replace('/\s*https?:\/\/\S+/iu', '', $text);
    $text = (string) preg_replace('/\b\d{2}\s?\d{4}\s?\d{4}\b/u', '', $text);

    return trim($text);
}

function harmony_crm_mbox_truncate_email_signature(string $text): string
{
    if (!preg_match(
        '/\b(cordialement|bien cordialement|salutations distinguées|cdt|cdtl)\b/iu',
        $text,
        $match,
        PREG_OFFSET_CAPTURE
    )) {
        return $text;
    }

    $pos = $match[0][1] + strlen($match[0][0]);
    $head = rtrim(substr($text, 0, $pos));
    $tail = trim(substr($text, $pos));
    if ($tail === '') {
        return $head;
    }

    $signature_markers = '/(?:https?:|boostmymail|directeur|directrice|responsable|allée|rue |avenue |'
        . '\d{5}\b|saint-|tel\.|@\d{2}|<tel:|\[cid:)/iu';
    if (preg_match($signature_markers, $tail)) {
        return $head;
    }

    if (strlen($tail) <= 42 && !preg_match('/\d{4,}/', $tail)) {
        return $head . ' ' . $tail;
    }

    return $head;
}

function harmony_crm_mbox_normalize_preview_text(string $text): string
{
    $text = trim($text);
    if ($text === '') {
        return '';
    }

    if (harmony_crm_mbox_looks_quoted_printable($text)) {
        $text = harmony_crm_mbox_decode_quoted_printable_string($text);
    }

    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = harmony_crm_mbox_strip_quoted_reply_history($text);
    $text = harmony_crm_mbox_clean_preview_artifacts($text);
    $text = harmony_crm_mbox_truncate_email_signature($text);
    $text = (string) preg_replace('/\s+/u', ' ', $text);

    return trim($text);
}

function harmony_crm_mbox_decode_mime_part_content(string $part_blob, string $content): string
{
    $encoding = '';
    if (preg_match('/Content-Transfer-Encoding:\s*([^\s;]+)/i', $part_blob, $match)) {
        $encoding = strtolower(trim($match[1]));
    }

    $content = trim($content);
    if ($content === '') {
        return '';
    }

    if ($encoding === 'base64') {
        $decoded = base64_decode(preg_replace('/\s+/', '', $content) ?? '', true);

        return is_string($decoded) ? $decoded : $content;
    }

    if ($encoding === 'quoted-printable' || harmony_crm_mbox_looks_quoted_printable($content)) {
        return harmony_crm_mbox_decode_quoted_printable_string($content);
    }

    return $content;
}

function harmony_crm_mbox_body_preview_from_raw(string $raw, int $max_len = HARMONY_CRM_MBOX_BODY_PREVIEW_MAX_CHARS): string
{
    $raw = (string) $raw;
    if ($raw === '') {
        return '';
    }

    $max_len = max(80, min(2000, $max_len));
    $plain_parts = [];

    if (preg_match_all(
        '/Content-Type:\s*text\/plain[^\r\n]*(?:\r?\n[ \t][^\r\n]+|\r?\n[^\r\n:]+[^\r\n]*)*\r?\n\r?\n(.*?)(?=\r?\n--[^\r\n]+|\z)/is',
        $raw,
        $matches,
        PREG_SET_ORDER
    )) {
        foreach ($matches as $match) {
            $plain_parts[] = harmony_crm_mbox_decode_mime_part_content($match[0], (string) ($match[1] ?? ''));
        }
    }

    if ($plain_parts === [] && preg_match_all(
        '/Content-Type:\s*text\/html[^\r\n]*(?:\r?\n[ \t][^\r\n]+|\r?\n[^\r\n:]+[^\r\n]*)*\r?\n\r?\n(.*?)(?=\r?\n--[^\r\n]+|\z)/is',
        $raw,
        $html_matches,
        PREG_SET_ORDER
    )) {
        foreach ($html_matches as $match) {
            $html = harmony_crm_mbox_decode_mime_part_content($match[0], (string) ($match[1] ?? ''));
            $html = harmony_crm_mbox_strip_html_reply_history($html);
            $html = (string) preg_replace('/<img\b[^>]*>/iu', ' ', $html);
            $html = (string) preg_replace('/<a\b[^>]*>[\s\S]*?<\/a>/iu', ' ', $html);
            $plain_parts[] = wp_strip_all_tags($html);
        }
    }

    if ($plain_parts !== []) {
        $text = trim((string) end($plain_parts));
    } else {
        $text = $raw;
        if (preg_match('/<html|<body|<div/i', $text)) {
            $text = wp_strip_all_tags($text);
        } else {
            $text = (string) preg_replace('/^Content-[^\r\n]+\r?\n/im', '', $text);
        }
    }

    $text = harmony_crm_mbox_normalize_preview_text($text);

    if ($text === '') {
        return '';
    }

    if (function_exists('mb_strlen') && mb_strlen($text) > $max_len) {
        return mb_substr($text, 0, $max_len - 1) . '…';
    }

    if (strlen($text) > $max_len) {
        return substr($text, 0, $max_len - 1) . '…';
    }

    return $text;
}

/**
 * @param array<string, list<string>> $headers
 * @param array<string, array{name: string, hits: int}> $address_book
 */
function harmony_crm_mbox_index_message_into_ndjson(
    array $headers,
    string $body_raw,
    string $ndjson_path,
    array &$address_book
): void {
    if ($ndjson_path === '') {
        return;
    }

    harmony_crm_mbox_collect_addresses_from_headers($headers, $address_book);
    $record = harmony_crm_mbox_index_record_from_headers($headers);
    if ($record === null) {
        return;
    }

    $preview = harmony_crm_mbox_body_preview_from_raw($body_raw);
    if ($preview !== '') {
        $record['p'] = $preview;
    }

    harmony_crm_mbox_index_append_ndjson_record($ndjson_path, $record);
}

/** @deprecated Use harmony_crm_mbox_index_message_into_ndjson() */
function harmony_crm_mbox_index_headers_into_ndjson(array $headers, string $ndjson_path): void
{
    $book = [];
    harmony_crm_mbox_index_message_into_ndjson($headers, '', $ndjson_path, $book);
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

    $message = [
        'd' => max(0, (int) ($record['d'] ?? 0)),
        'f' => $from,
        't' => array_values(array_unique(array_map(
            'harmony_crm_normalize_import_email',
            $recipients
        ))),
    ];
    $preview = trim((string) ($record['p'] ?? ''));
    if ($preview !== '') {
        $message['p'] = $preview;
    }
    $threads[$key]['messages'][] = $message;

    if (count($threads[$key]['messages']) > 120) {
        usort($threads[$key]['messages'], static fn ($a, $b) => ($a['d'] ?? 0) <=> ($b['d'] ?? 0));
        $threads[$key]['messages'] = array_slice($threads[$key]['messages'], -120);
    }
}

/**
 * Signature stable d’un message (pour déduplication fil / conversation).
 */
function harmony_crm_mbox_message_signature(array $message, bool $include_date = true): string
{
    $recipients = is_array($message['t'] ?? null) ? $message['t'] : [];
    $recipients = array_values(array_unique(array_filter(array_map(
        'harmony_crm_normalize_import_email',
        $recipients
    ))));
    sort($recipients);

    $preview = harmony_crm_mbox_normalize_preview_text((string) ($message['p'] ?? ''));
    if (function_exists('mb_substr')) {
        $preview = mb_substr($preview, 0, 160, 'UTF-8');
    } else {
        $preview = substr($preview, 0, 160);
    }

    $payload = [
        harmony_crm_normalize_import_email((string) ($message['f'] ?? '')),
        $recipients,
        $preview,
    ];
    if ($include_date) {
        array_unshift($payload, (int) ($message['d'] ?? 0));
    }

    return hash('sha256', wp_json_encode($payload) ?: '');
}

/**
 * @param list<array<string, mixed>> $messages
 * @return list<array<string, mixed>>
 */
function harmony_crm_mbox_dedupe_thread_messages(array $messages): array
{
    /** @var array<int, array<string, mixed>> $out */
    $out = [];
    /** @var array<string, int> $index_by_soft */
    $index_by_soft = [];

    foreach ($messages as $message) {
        if (!is_array($message)) {
            continue;
        }

        $soft_key = harmony_crm_mbox_message_signature($message, false);

        if (isset($index_by_soft[$soft_key])) {
            $idx = $index_by_soft[$soft_key];
            if ((int) ($message['d'] ?? 0) > (int) ($out[$idx]['d'] ?? 0)) {
                $out[$idx] = $message;
            }

            continue;
        }

        $index_by_soft[$soft_key] = count($out);
        $out[] = $message;
    }

    usort($out, static fn (array $a, array $b): int => ((int) ($a['d'] ?? 0)) <=> ((int) ($b['d'] ?? 0)));

    return $out;
}

/**
 * @param array{subject?: string, messages?: list<array<string, mixed>>} $thread
 * @return array{subject: string, messages: list<array<string, mixed>>}
 */
function harmony_crm_mbox_normalize_thread_storage(array $thread): array
{
    $messages = is_array($thread['messages'] ?? null) ? $thread['messages'] : [];

    return [
        'subject'  => (string) ($thread['subject'] ?? ''),
        'messages' => harmony_crm_mbox_dedupe_thread_messages($messages),
    ];
}

/**
 * @param array{subject?: string, messages?: list<array<string, mixed>>} $thread
 */
function harmony_crm_mbox_thread_conversation_fingerprint(array $thread): string
{
    $thread = harmony_crm_mbox_normalize_thread_storage($thread);
    $parts = [];

    foreach ($thread['messages'] as $message) {
        if (!is_array($message)) {
            continue;
        }

        $parts[] = harmony_crm_mbox_message_signature($message, false);
    }

    sort($parts);

    return hash('sha256', implode("\n", $parts));
}

/**
 * Empreinte tolérante (expéditeur + destinataires, sans extrait) pour les réimports partiels.
 */
function harmony_crm_mbox_thread_loose_conversation_fingerprint(array $thread): string
{
    $thread = harmony_crm_mbox_normalize_thread_storage($thread);
    $parts = [];

    foreach ($thread['messages'] as $message) {
        if (!is_array($message)) {
            continue;
        }

        $recipients = is_array($message['t'] ?? null) ? $message['t'] : [];
        $recipients = array_values(array_unique(array_filter(array_map(
            'harmony_crm_normalize_import_email',
            $recipients
        ))));
        sort($recipients);

        $day = max(0, (int) ($message['d'] ?? 0));
        $day = $day > 0 ? (int) floor($day / 86400) : 0;

        $parts[] = hash('sha256', wp_json_encode([
            $day,
            harmony_crm_normalize_import_email((string) ($message['f'] ?? '')),
            $recipients,
        ]) ?: '');
    }

    sort($parts);

    return hash('sha256', implode("\n", $parts));
}

/**
 * Fusionne les fils qui décrivent la même conversation (clés différentes après réimport).
 *
 * @param array<string, array{subject: string, messages: list<array<string, mixed>>}> $threads
 * @return array<string, array{subject: string, messages: list<array<string, mixed>>}>
 */
function harmony_crm_mbox_compact_threads_map(array $threads): array
{
    /** @var array<string, string> $fp_to_key */
    $fp_to_key = [];
    /** @var array<string, array{subject: string, messages: list<array<string, mixed>>}> $compact */
    $compact = [];

    foreach ($threads as $key => $thread) {
        if (!is_string($key) || $key === '' || !is_array($thread)) {
            continue;
        }

        $thread = harmony_crm_mbox_normalize_thread_storage($thread);
        if ($thread['messages'] === []) {
            continue;
        }

        $fp = harmony_crm_mbox_thread_conversation_fingerprint($thread);
        if (isset($fp_to_key[$fp])) {
            $canon_key = $fp_to_key[$fp];
            $merged = harmony_crm_mbox_merge_thread_maps([$canon_key => $compact[$canon_key]], [$key => $thread]);
            $compact[$canon_key] = $merged[$canon_key];
            $incoming_subject = trim((string) ($thread['subject'] ?? ''));
            $canon_subject = trim((string) ($compact[$canon_key]['subject'] ?? ''));
            if ($canon_subject === '' && $incoming_subject !== '') {
                $compact[$canon_key]['subject'] = $incoming_subject;
            } elseif (
                $incoming_subject !== ''
                && $canon_subject !== ''
                && strlen($incoming_subject) > strlen($canon_subject)
            ) {
                $compact[$canon_key]['subject'] = $incoming_subject;
            }

            continue;
        }

        $fp_to_key[$fp] = $key;
        $compact[$key] = $thread;
    }

    return $compact;
}

/**
 * @param array<string, array{subject: string, messages: list<array<string, mixed>>}> $threads
 * @return array<string, list<string>>
 */
function harmony_crm_mbox_build_email_to_threads_from_threads(array $threads): array
{
    /** @var array<string, list<string>> $email_to_threads */
    $email_to_threads = [];

    foreach ($threads as $key => $thread) {
        $messages = is_array($thread['messages'] ?? null) ? $thread['messages'] : [];
        if ($messages === []) {
            continue;
        }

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
            if (!in_array($key, $email_to_threads[$email], true)) {
                $email_to_threads[$email][] = $key;
            }
        }
    }

    foreach ($email_to_threads as $email => $keys) {
        $email_to_threads[$email] = array_values(array_unique($keys));
    }

    return $email_to_threads;
}

/**
 * Déduplique l’index persisté (sans repasser le .mbox).
 */
function harmony_crm_mbox_compact_persisted_mail_index(): bool
{
    $index = harmony_crm_mbox_load_mail_index();
    if ($index === null) {
        return false;
    }

    /** @var array<string, array{subject: string, messages: list<array<string, mixed>>}> $threads */
    $threads = is_array($index['threads'] ?? null) ? $index['threads'] : [];
    $before = count($threads);
    $threads = harmony_crm_mbox_compact_threads_map($threads);
    $after = count($threads);

    $payload = [
        'version'          => (int) ($index['version'] ?? 1),
        'updated_at'       => gmdate('c'),
        'owner_emails'     => is_array($index['owner_emails'] ?? null)
            ? $index['owner_emails']
            : harmony_crm_mbox_import_user_emails(),
        'threads'          => $threads,
        'email_to_threads' => harmony_crm_mbox_build_email_to_threads_from_threads($threads),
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
        'threads'    => $after,
    ], false);

    if (function_exists('harmony_crm_mbox_exchange_contact_email_set')) {
        harmony_crm_mbox_exchange_contact_email_set(true);
    }
    if (function_exists('harmony_crm_refresh_all_organization_exchange_flags')) {
        harmony_crm_refresh_all_organization_exchange_flags();
    }

    return $before !== $after || $before > 0;
}

/**
 * @param array<string, array{subject: string, messages: list<array<string, mixed>>}> $base
 * @param array<string, array{subject: string, messages: list<array<string, mixed>>}> $incoming
 */
function harmony_crm_mbox_merge_thread_maps(array $base, array $incoming): array
{
    foreach ($incoming as $key => $thread) {
        if (!isset($base[$key])) {
            $base[$key] = harmony_crm_mbox_normalize_thread_storage($thread);
            continue;
        }
        $base[$key]['messages'] = array_merge(
            $base[$key]['messages'] ?? [],
            $thread['messages'] ?? []
        );
        if (($base[$key]['subject'] ?? '') === '' && ($thread['subject'] ?? '') !== '') {
            $base[$key]['subject'] = $thread['subject'];
        }
        $base[$key] = harmony_crm_mbox_normalize_thread_storage($base[$key]);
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
        $owner_emails = harmony_crm_mbox_resolve_owner_emails($from_counts);
        $exchange_set = harmony_crm_mbox_exchange_email_set_from_threads($threads, $owner_emails);
        harmony_crm_mbox_finalize_mail_index($build);
        harmony_crm_mbox_exchange_contact_email_set(true);

        /** @var array<string, array{name: string, hits: int}> $address_book */
        $address_book = is_array($state['address_book'] ?? null) ? $state['address_book'] : [];
        $pending = [];
        $skipped_no_exchange = 0;

        foreach (array_keys($address_book) as $raw_email) {
            $email = harmony_crm_normalize_import_email((string) $raw_email);
            if ($email === '' || harmony_crm_mbox_should_skip_import_email($email)) {
                continue;
            }
            if (!isset($exchange_set[$email])) {
                $skipped_no_exchange++;
                continue;
            }
            $pending[] = $email;
        }

        $stats['skipped_no_exchange'] = (int) ($stats['skipped_no_exchange'] ?? 0) + $skipped_no_exchange;
        $state['stats'] = $stats;
        $state['pending_emails'] = $pending;
        $state['pending_index'] = 0;
        $state['phase'] = $pending === [] ? 'done' : 'create';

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

    // Export .mbox / Takeout : l’expéditeur le plus fréquent est souvent « nous », même si ce n’est pas l’email du compte WP.
    $top_email = '';
    $top_count = 0;
    foreach ($from_counts as $email => $count) {
        $email = harmony_crm_normalize_import_email((string) $email);
        if ($email === '' || harmony_crm_mbox_should_skip_import_email($email)) {
            continue;
        }
        if ($count > $top_count) {
            $top_count = $count;
            $top_email = $email;
        }
    }
    if ($top_email !== '' && $top_count >= 5 && !in_array($top_email, $owners, true)) {
        $owners[] = $top_email;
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

    $threads = harmony_crm_mbox_compact_threads_map($threads);
    $email_to_threads = harmony_crm_mbox_build_email_to_threads_from_threads($threads);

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
    $thread = harmony_crm_mbox_normalize_thread_storage($thread);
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
            'date_display'  => $ts > 0 ? harmony_crm_format_datetime_short(gmdate('c', $ts)) : '',
            'from'          => $from,
            'direction'     => $direction,
            'to'            => array_values(array_filter((array) ($message['t'] ?? []))),
            'preview'       => harmony_crm_mbox_normalize_preview_text((string) ($message['p'] ?? '')),
        ];
    }

    $last_ts = 0;
    foreach ($messages as $message) {
        $last_ts = max($last_ts, (int) ($message['d'] ?? 0));
    }

    return [
        'subject'                  => harmony_crm_decode_mime_header_value((string) ($thread['subject'] ?? '')),
        'message_count'            => count($formatted_messages),
        'last_date'                => $last_ts > 0 ? gmdate('c', $last_ts) : '',
        'last_date_display'        => $last_ts > 0 ? harmony_crm_format_datetime_short(gmdate('c', $last_ts)) : '',
        'conversation_fingerprint' => harmony_crm_mbox_thread_conversation_fingerprint($thread),
        'messages'                 => $formatted_messages,
    ];
}

/**
 * @param array<string, array{subject: string, messages: list<array<string, mixed>>}> $threads
 * @param list<string> $owner_emails
 * @return array<string, true>
 */
function harmony_crm_mbox_exchange_email_set_from_threads(array $threads, array $owner_emails): array
{
    /** @var array<string, list<string>> $email_to_threads */
    $email_to_threads = [];

    foreach ($threads as $key => $thread) {
        $messages = is_array($thread['messages'] ?? null) ? $thread['messages'] : [];
        if ($messages === []) {
            continue;
        }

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
            $email_to_threads[$email][] = (string) $key;
        }
    }

    $out = [];
    foreach ($email_to_threads as $email => $keys) {
        foreach ($keys as $key) {
            $thread = is_array($threads[$key] ?? null) ? $threads[$key] : null;
            if ($thread === null) {
                continue;
            }
            if (harmony_crm_mbox_thread_has_bidirectional_exchange($thread, $email, $owner_emails)) {
                $out[$email] = true;
                break;
            }
        }
    }

    return $out;
}

/**
 * E-mails de contacts ayant au moins un fil bilatéral dans l’index mbox.
 *
 * @return array<string, true>
 */
function harmony_crm_mbox_exchange_contact_email_set(bool $force_refresh = false): array
{
    static $cache = null;
    if ($force_refresh) {
        $cache = null;
    }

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
    $keys = array_values(array_unique($keys));

    $seen_thread_keys = [];
    $seen_conversations = [];
    $seen_loose_conversations = [];
    $out = [];

    foreach ($keys as $key) {
        if (!is_string($key) || $key === '' || isset($seen_thread_keys[$key])) {
            continue;
        }
        $seen_thread_keys[$key] = true;

        $thread = is_array($threads[$key] ?? null) ? $threads[$key] : null;
        if ($thread === null) {
            continue;
        }
        $thread = harmony_crm_mbox_normalize_thread_storage($thread);
        if (!harmony_crm_mbox_thread_has_bidirectional_exchange($thread, $contact_email, $owner_emails)) {
            continue;
        }

        $fingerprint = harmony_crm_mbox_thread_conversation_fingerprint($thread);
        if (isset($seen_conversations[$fingerprint])) {
            continue;
        }

        $loose = harmony_crm_mbox_thread_loose_conversation_fingerprint($thread);
        if (isset($seen_loose_conversations[$loose])) {
            continue;
        }

        $seen_conversations[$fingerprint] = true;
        $seen_loose_conversations[$loose] = true;

        $out[] = harmony_crm_mbox_format_thread_for_contact($thread, $contact_email, $owner_emails);
    }

    usort($out, static function ($a, $b) {
        return strcmp((string) ($b['last_date'] ?? ''), (string) ($a['last_date'] ?? ''));
    });

    return $out;
}

function harmony_crm_ajax_get_contact_mail_exchanges(): void
{
    harmony_crm_assert_pipeline_ajax_request('contacts');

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