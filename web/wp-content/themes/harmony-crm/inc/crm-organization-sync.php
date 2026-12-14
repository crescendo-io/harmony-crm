<?php

declare(strict_types=1);

const HARMONY_CRM_ORG_SYNC_TRANSIENT_PREFIX = 'harmony_org_sync_';
const HARMONY_CRM_ORG_SYNC_SCAN_CONTACTS_BATCH = 250;
const HARMONY_CRM_ORG_SYNC_PROCESS_DOMAINS_BATCH = 4;
const HARMONY_CRM_ORG_FAVICON_MAX_BYTES = 524288;

/**
 * Fournisseurs d’e-mail grand public à exclure (domaine => true).
 *
 * @return array<string, true>
 */
function harmony_crm_organization_freemail_domains(): array
{
    static $domains = null;
    if ($domains !== null) {
        return $domains;
    }

    $list = [
        'gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.fr', 'hotmail.com', 'hotmail.fr',
        'outlook.com', 'outlook.fr', 'live.com', 'live.fr', 'msn.com', 'icloud.com', 'me.com',
        'mac.com', 'proton.me', 'protonmail.com', 'pm.me', 'aol.com', 'gmx.com', 'gmx.fr',
        'mail.com', 'yandex.com', 'yandex.ru', 'free.fr', 'orange.fr', 'wanadoo.fr', 'sfr.fr',
        'laposte.net', 'bbox.fr', 'neuf.fr', 'club-internet.fr', 'aliceadsl.fr', 'numericable.fr',
        'skynet.be', 'telenet.be', 'bluewin.ch', 'mail.ru', 'bk.ru', 'list.ru', 'inbox.ru',
        'zoho.com', 'fastmail.com', 'tutanota.com', 'hey.com', 'mailinator.com', 'example.com',
        'example.test', 'test.com', 'localhost',
    ];

    $domains = [];
    foreach ($list as $domain) {
        $domains[$domain] = true;
    }

    return $domains;
}

function harmony_crm_normalize_email_domain(string $domain): string
{
    $domain = strtolower(trim($domain));
    $domain = ltrim($domain, '.');
    if (function_exists('idn_to_ascii')) {
        $ascii = idn_to_ascii($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        if (is_string($ascii) && $ascii !== '') {
            $domain = strtolower($ascii);
        }
    }

    return $domain;
}

function harmony_crm_extract_domain_from_email(string $email): string
{
    $email = trim($email);
    if ($email === '' || !str_contains($email, '@')) {
        return '';
    }

    $domain = substr(strrchr($email, '@'), 1);
    $domain = harmony_crm_normalize_email_domain($domain);
    if ($domain === '' || !preg_match('/^[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)+$/', $domain)) {
        return '';
    }

    $freemail = harmony_crm_organization_freemail_domains();
    if (isset($freemail[$domain])) {
        return '';
    }

    foreach (array_keys($freemail) as $blocked) {
        if (str_ends_with($domain, '.' . $blocked)) {
            return '';
        }
    }

    return $domain;
}

function harmony_crm_is_safe_public_http_host(string $host): bool
{
    $host = strtolower(trim($host));
    if ($host === '' || strlen($host) > 253) {
        return false;
    }

    if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
        return false;
    }

    if (filter_var($host, FILTER_VALIDATE_IP)) {
        return (bool) filter_var(
            $host,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
    }

    $records = @dns_get_record($host, DNS_A | DNS_AAAA);
    if ($records === false || $records === []) {
        return false;
    }

    foreach ($records as $record) {
        if (!is_array($record)) {
            continue;
        }
        $ip = (string) ($record['ip'] ?? $record['ipv6'] ?? '');
        if ($ip === '') {
            continue;
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
    }

    return true;
}

/**
 * @return array{url: string, body: string, code: int}|null
 */
function harmony_crm_http_get_safe(string $url, int $timeout = 8): ?array
{
    $url = esc_url_raw($url);
    if ($url === '') {
        return null;
    }

    $parts = wp_parse_url($url);
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = (string) ($parts['host'] ?? '');
    if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
        return null;
    }
    if (!harmony_crm_is_safe_public_http_host($host)) {
        return null;
    }

    $response = wp_remote_get($url, [
        'timeout'     => $timeout,
        'redirection' => 3,
        'headers'     => [
            'User-Agent' => 'HarmonyCRM-OrgSync/1.0; WordPress',
            'Accept'     => 'text/html,application/xhtml+xml,image/*,*/*;q=0.8',
        ],
    ]);

    if (is_wp_error($response)) {
        return null;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $body = (string) wp_remote_retrieve_body($response);
    if ($code < 200 || $code >= 400) {
        return null;
    }

    if (strlen($body) > 2_000_000) {
        $body = substr($body, 0, 2_000_000);
    }

    return [
        'url'  => $url,
        'body' => $body,
        'code' => $code,
    ];
}

function harmony_crm_decode_html_title(string $html): string
{
    if (!preg_match('/<meta[^>]+property=["\']og:site_name["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $og)) {
        if (!preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:site_name["\']/i', $html, $og)) {
            $og = [];
        }
    }
    if (!empty($og[1])) {
        return trim(html_entity_decode($og[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $match)) {
        $title = trim(html_entity_decode(wp_strip_all_tags($match[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $title = preg_replace('/\s*[\|\-–—:].*$/u', '', $title) ?? $title;

        return trim($title);
    }

    return '';
}

function harmony_crm_discover_favicon_url(string $page_url, string $html): string
{
    if (preg_match_all('/<link[^>]+rel=["\'](?:shortcut )?icon["\'][^>]*>/i', $html, $links)) {
        foreach ($links[0] as $tag) {
            if (preg_match('/href=["\']([^"\']+)["\']/i', $tag, $href)) {
                $candidate = esc_url_raw(harmony_crm_normalize_remote_url($href[1], $page_url));
                if ($candidate !== '') {
                    return $candidate;
                }
            }
        }
    }

    $parts = wp_parse_url($page_url);
    $scheme = $parts['scheme'] ?? 'https';
    $host = $parts['host'] ?? '';
    if ($host !== '') {
        return $scheme . '://' . $host . '/favicon.ico';
    }

    return '';
}

/**
 * Résout une URL relative par rapport à une base.
 */
function harmony_crm_normalize_remote_url(string $maybe_relative, string $base): string
{
    $maybe_relative = trim($maybe_relative);
    if ($maybe_relative === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $maybe_relative)) {
        return esc_url_raw($maybe_relative);
    }
    if (str_starts_with($maybe_relative, '//')) {
        $base_parts = wp_parse_url($base);

        return esc_url_raw(($base_parts['scheme'] ?? 'https') . ':' . $maybe_relative);
    }

    $base_parts = wp_parse_url($base);
    $scheme = $base_parts['scheme'] ?? 'https';
    $host = $base_parts['host'] ?? '';
    if ($host === '') {
        return '';
    }
    $path = $base_parts['path'] ?? '/';
    if (!str_starts_with($maybe_relative, '/')) {
        $dir = rtrim(dirname($path), '/\\');
        $path = ($dir === '' || $dir === '.') ? '/' : $dir . '/';
    }
    $joined = $scheme . '://' . $host . ($maybe_relative[0] === '/' ? '' : rtrim($path, '/') . '/') . ltrim($maybe_relative, '/');

    return esc_url_raw($joined);
}

function harmony_crm_guess_organization_name_from_domain(string $domain): string
{
    $domain = harmony_crm_normalize_email_domain($domain);
    $parts = explode('.', $domain);
    $label = $parts[0] ?? $domain;
    $label = str_replace(['-', '_'], ' ', $label);
    $label = preg_replace('/\s+/', ' ', $label) ?? $label;
    if (function_exists('mb_convert_case')) {
        return mb_convert_case(trim($label), MB_CASE_TITLE, 'UTF-8');
    }

    return ucwords(strtolower(trim($label)));
}

/**
 * Devine raison sociale et site web à partir d’un e-mail professionnel.
 *
 * @return array{company: string, website: string}
 */
function harmony_crm_infer_contact_identity_from_email(string $email): array
{
    $empty = ['company' => '', 'website' => ''];
    $email = harmony_crm_normalize_import_email($email);
    if ($email === '') {
        return $empty;
    }

    $domain = harmony_crm_extract_domain_from_email($email);
    if ($domain === '') {
        return $empty;
    }

    $default_website = 'https://' . $domain;
    $website = esc_url_raw($default_website);
    if ($website === false || $website === '') {
        $website = $default_website;
    }

    $org_id = harmony_crm_find_organization_id_by_domain($domain);
    if ($org_id > 0) {
        $org_name = trim(get_the_title($org_id));
        $org_website = trim((string) get_post_meta($org_id, '_harmony_org_website', true));
        if ($org_website !== '') {
            $parsed = esc_url_raw($org_website);
            if ($parsed !== false && $parsed !== '') {
                $website = $parsed;
            }
        }

        return [
            'company' => $org_name !== '' ? $org_name : harmony_crm_guess_organization_name_from_domain($domain),
            'website' => $website,
        ];
    }

    return [
        'company' => harmony_crm_guess_organization_name_from_domain($domain),
        'website' => $website,
    ];
}

/**
 * Complète entreprise et site web si vides (domaine pro ou organisation liée).
 */
function harmony_crm_enrich_contact_identity_from_email(int $contact_id): bool
{
    if ($contact_id <= 0 || get_post_type($contact_id) !== HARMONY_CRM_CONTACT_POST_TYPE) {
        return false;
    }

    $email = harmony_crm_normalize_import_email((string) get_post_meta($contact_id, '_harmony_email', true));
    if ($email === '') {
        return false;
    }

    $company = trim((string) get_post_meta($contact_id, '_harmony_company', true));
    $website = trim((string) get_post_meta($contact_id, '_harmony_website', true));
    if ($company !== '' && $website !== '') {
        return false;
    }

    $inferred = harmony_crm_infer_contact_identity_from_email($email);
    $changed = false;

    if ($company === '' && ($inferred['company'] ?? '') !== '') {
        update_post_meta($contact_id, '_harmony_company', sanitize_text_field((string) $inferred['company']));
        $changed = true;
    }

    if ($website === '' && ($inferred['website'] ?? '') !== '') {
        update_post_meta(
            $contact_id,
            '_harmony_website',
            harmony_crm_sanitize_contact_profile_field('website', (string) $inferred['website'])
        );
        $changed = true;
    }

    return $changed;
}

/**
 * @return array{name: string, website: string, favicon_url: string, favicon_attachment_id: int}
 */
function harmony_crm_fetch_organization_metadata_for_domain(string $domain): array
{
    $domain = harmony_crm_normalize_email_domain($domain);
    $fallback_name = harmony_crm_guess_organization_name_from_domain($domain);
    $website = 'https://' . $domain;

    $result = [
        'name'                    => $fallback_name,
        'website'                 => $website,
        'favicon_url'             => '',
        'favicon_attachment_id'   => 0,
    ];

    if (!harmony_crm_is_safe_public_http_host($domain)) {
        return $result;
    }

    $home = harmony_crm_http_get_safe($website, 8);
    $html = $home['body'] ?? '';
    $page_url = $home['url'] ?? $website;

    if ($html !== '') {
        $title = harmony_crm_decode_html_title($html);
        if ($title !== '' && strlen($title) <= 160) {
            $result['name'] = sanitize_text_field($title);
        }
        $favicon_remote = harmony_crm_discover_favicon_url($page_url, $html);
        if ($favicon_remote !== '') {
            $stored = harmony_crm_store_organization_favicon($domain, $favicon_remote);
            $result['favicon_url'] = $stored['url'];
            $result['favicon_attachment_id'] = $stored['attachment_id'];
        }
    }

    if ($result['favicon_url'] === '') {
        $ico = harmony_crm_http_get_safe('https://' . $domain . '/favicon.ico', 5);
        if ($ico !== null && $ico['body'] !== '') {
            $stored = harmony_crm_store_organization_favicon($domain, 'https://' . $domain . '/favicon.ico', $ico['body']);
            $result['favicon_url'] = $stored['url'];
            $result['favicon_attachment_id'] = $stored['attachment_id'];
        }
    }

    return $result;
}

/**
 * @return array{url: string, attachment_id: int}
 */
function harmony_crm_store_organization_favicon(string $domain, string $remote_url, ?string $body = null): array
{
    $empty = ['url' => '', 'attachment_id' => 0];
    $domain = harmony_crm_normalize_email_domain($domain);

    if ($body === null) {
        $parts = wp_parse_url($remote_url);
        $host = (string) ($parts['host'] ?? '');
        if ($host === '' || !harmony_crm_is_safe_public_http_host($host)) {
            return $empty;
        }
        $response = wp_remote_get($remote_url, [
            'timeout'     => 8,
            'redirection' => 2,
            'headers'     => ['User-Agent' => 'HarmonyCRM-OrgSync/1.0'],
        ]);
        if (is_wp_error($response)) {
            return $empty;
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            return $empty;
        }
        $content_type = (string) wp_remote_retrieve_header($response, 'content-type');
        if ($content_type !== '' && !preg_match('#^image/|octet-stream#i', $content_type)) {
            return $empty;
        }
        $body = (string) wp_remote_retrieve_body($response);
    }

    if ($body === '' || strlen($body) > HARMONY_CRM_ORG_FAVICON_MAX_BYTES) {
        return $empty;
    }

    $upload = wp_upload_dir();
    $dir = trailingslashit((string) ($upload['basedir'] ?? '')) . 'harmony-crm-org-favicons';
    if (!is_dir($dir)) {
        wp_mkdir_p($dir);
    }

    $ext = 'ico';
    if (str_starts_with($body, "\x89PNG")) {
        $ext = 'png';
    } elseif (str_starts_with($body, "\xFF\xD8\xFF")) {
        $ext = 'jpg';
    } elseif (str_starts_with($body, 'GIF')) {
        $ext = 'gif';
    } elseif (str_starts_with($body, '<') || str_starts_with($body, '<!')) {
        return $empty;
    }

    $filename = sanitize_file_name($domain) . '.' . $ext;
    $path = trailingslashit($dir) . $filename;

    if (file_put_contents($path, $body) === false) {
        return $empty;
    }

    $url = trailingslashit((string) ($upload['baseurl'] ?? '')) . 'harmony-crm-org-favicons/' . $filename;

    return [
        'url'           => esc_url_raw($url),
        'attachment_id' => 0,
    ];
}

function harmony_crm_find_organization_id_by_domain(string $domain): int
{
    $domain = harmony_crm_normalize_email_domain($domain);
    if ($domain === '') {
        return 0;
    }

    $posts = get_posts([
        'post_type'              => HARMONY_CRM_ORGANIZATION_POST_TYPE,
        'post_status'            => ['publish', 'draft', 'private'],
        'posts_per_page'         => 1,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
        'meta_query'             => [
            [
                'key'   => '_harmony_org_domain',
                'value' => $domain,
            ],
        ],
    ]);

    return isset($posts[0]) ? (int) $posts[0] : 0;
}

/**
 * @param list<int> $contact_ids
 */
function harmony_crm_link_contacts_to_organization(array $contact_ids, int $organization_id, string $organization_name): int
{
    $organization_name = sanitize_text_field($organization_name);
    $linked = 0;

    foreach ($contact_ids as $contact_id) {
        $contact_id = (int) $contact_id;
        if ($contact_id <= 0 || get_post_type($contact_id) !== HARMONY_CRM_CONTACT_POST_TYPE) {
            continue;
        }
        if (!current_user_can('edit_post', $contact_id)) {
            continue;
        }
        update_post_meta($contact_id, '_harmony_organization_id', $organization_id);
        update_post_meta($contact_id, '_harmony_company', $organization_name);

        $org_website = trim((string) get_post_meta($organization_id, '_harmony_org_website', true));
        if ($org_website !== '') {
            $existing_website = trim((string) get_post_meta($contact_id, '_harmony_website', true));
            if ($existing_website === '') {
                update_post_meta(
                    $contact_id,
                    '_harmony_website',
                    harmony_crm_sanitize_contact_profile_field('website', $org_website)
                );
            }
        }

        $linked++;
    }

    return $linked;
}

function harmony_crm_create_organization_from_domain(string $domain, array $metadata): int
{
    $domain = harmony_crm_normalize_email_domain($domain);
    $existing = harmony_crm_find_organization_id_by_domain($domain);
    if ($existing > 0) {
        return $existing;
    }

    $name = sanitize_text_field((string) ($metadata['name'] ?? harmony_crm_guess_organization_name_from_domain($domain)));
    if ($name === '') {
        $name = harmony_crm_guess_organization_name_from_domain($domain);
    }

    $org_id = (int) wp_insert_post([
        'post_type'   => HARMONY_CRM_ORGANIZATION_POST_TYPE,
        'post_status' => 'publish',
        'post_title'  => $name,
    ], true);

    if (is_wp_error($org_id) || $org_id <= 0) {
        return 0;
    }

    update_post_meta($org_id, '_harmony_org_domain', $domain);
    harmony_crm_save_organization_meta($org_id, [
        'email'   => '',
        'phone'   => '',
        'website' => (string) ($metadata['website'] ?? ('https://' . $domain)),
        'sector'  => '',
        'city'    => '',
        'notes'   => sprintf(
            /* translators: %s: domain name */
            __('Créée automatiquement depuis le domaine e-mail %s.', 'default'),
            $domain
        ),
    ]);

    $favicon_url = (string) ($metadata['favicon_url'] ?? '');
    if ($favicon_url !== '') {
        update_post_meta($org_id, '_harmony_org_favicon_url', esc_url_raw($favicon_url));
    }
    $attachment_id = (int) ($metadata['favicon_attachment_id'] ?? 0);
    if ($attachment_id > 0) {
        update_post_meta($org_id, '_harmony_org_favicon_attachment_id', $attachment_id);
    }

    return $org_id;
}

/**
 * @return array<string, mixed>|null
 */
function harmony_crm_org_sync_load_state(string $sync_id): ?array
{
    $sync_id = sanitize_key($sync_id);
    if ($sync_id === '') {
        return null;
    }

    $state = get_transient(HARMONY_CRM_ORG_SYNC_TRANSIENT_PREFIX . $sync_id);
    if (!is_array($state)) {
        return null;
    }

    if ((int) ($state['user_id'] ?? 0) !== get_current_user_id()) {
        return null;
    }

    return $state;
}

function harmony_crm_org_sync_save_state(string $sync_id, array $state): void
{
    $sync_id = sanitize_key($sync_id);
    if ($sync_id === '') {
        return;
    }

    set_transient(HARMONY_CRM_ORG_SYNC_TRANSIENT_PREFIX . $sync_id, $state, HOUR_IN_SECONDS);
}

function harmony_crm_org_sync_delete_state(string $sync_id): void
{
    delete_transient(HARMONY_CRM_ORG_SYNC_TRANSIENT_PREFIX . sanitize_key($sync_id));
}

/**
 * @param array<string, mixed> $state
 * @return array{done: bool, state: array<string, mixed>}
 */
function harmony_crm_org_sync_scan_contacts_batch(array $state, int $batch_size): array
{
    $page = max(1, (int) ($state['scan_page'] ?? 1));
    $domains = is_array($state['domains'] ?? null) ? $state['domains'] : [];

    $query = new WP_Query([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => ['publish', 'draft', 'pending', 'private'],
        'posts_per_page'         => $batch_size,
        'paged'                  => $page,
        'orderby'                => 'ID',
        'order'                  => 'ASC',
        'fields'                 => 'ids',
        'no_found_rows'          => false,
        'update_post_meta_cache' => true,
    ]);

    foreach ($query->posts as $post_id) {
        $post_id = (int) $post_id;
        $email = (string) get_post_meta($post_id, '_harmony_email', true);
        $domain = harmony_crm_extract_domain_from_email($email);
        if ($domain === '') {
            continue;
        }
        if (!isset($domains[$domain]) || !is_array($domains[$domain])) {
            $domains[$domain] = ['contact_ids' => []];
        }
        $domains[$domain]['contact_ids'][] = $post_id;
    }

    $stats = is_array($state['stats'] ?? null) ? $state['stats'] : harmony_crm_org_sync_default_stats();
    $stats['contacts_scanned'] = (int) ($stats['contacts_scanned'] ?? 0) + count($query->posts);
    $stats['domains_found'] = count($domains);

    $state['domains'] = $domains;
    $state['stats'] = $stats;

    if ($page >= (int) $query->max_num_pages) {
        $state['phase'] = 'process';
        $state['domain_queue'] = array_keys($domains);
        $state['domain_index'] = 0;
    } else {
        $state['scan_page'] = $page + 1;
        $state['phase'] = 'scan';
    }

    return ['done' => false, 'state' => $state];
}

/**
 * @return array<string, int>
 */
function harmony_crm_org_sync_default_stats(): array
{
    return [
        'contacts_scanned'  => 0,
        'domains_found'     => 0,
        'created'           => 0,
        'already_existing'  => 0,
        'linked_contacts'   => 0,
        'fetch_errors'      => 0,
        'errors'            => 0,
    ];
}

/**
 * @param array<string, mixed> $state
 * @return array{done: bool, state: array<string, mixed>}
 */
function harmony_crm_org_sync_process_domains_batch(array $state, int $batch_size): array
{
    /** @var list<string> $queue */
    $queue = is_array($state['domain_queue'] ?? null) ? $state['domain_queue'] : [];
    $index = max(0, (int) ($state['domain_index'] ?? 0));
    $domains = is_array($state['domains'] ?? null) ? $state['domains'] : [];
    $stats = is_array($state['stats'] ?? null) ? $state['stats'] : harmony_crm_org_sync_default_stats();

    $processed = 0;
    wp_suspend_cache_addition(true);

    while ($index < count($queue) && $processed < $batch_size) {
        $domain = $queue[$index];
        $index++;
        $processed++;

        $bucket = is_array($domains[$domain] ?? null) ? $domains[$domain] : ['contact_ids' => []];
        /** @var list<int> $contact_ids */
        $contact_ids = is_array($bucket['contact_ids'] ?? null) ? array_map('intval', $bucket['contact_ids']) : [];

        $existing_id = harmony_crm_find_organization_id_by_domain($domain);
        if ($existing_id > 0) {
            $stats['already_existing']++;
            $org_name = get_the_title($existing_id);
            $stats['linked_contacts'] += harmony_crm_link_contacts_to_organization($contact_ids, $existing_id, $org_name);
            continue;
        }

        $metadata = harmony_crm_fetch_organization_metadata_for_domain($domain);
        if ($metadata['name'] === '' || $metadata['name'] === harmony_crm_guess_organization_name_from_domain($domain)) {
            if ($metadata['favicon_url'] === '') {
                $stats['fetch_errors']++;
            }
        }

        $org_id = harmony_crm_create_organization_from_domain($domain, $metadata);
        if ($org_id <= 0) {
            $stats['errors']++;
            continue;
        }

        $stats['created']++;
        $stats['linked_contacts'] += harmony_crm_link_contacts_to_organization($contact_ids, $org_id, get_the_title($org_id));
    }

    wp_suspend_cache_addition(false);

    $state['domain_index'] = $index;
    $state['stats'] = $stats;

    if ($index >= count($queue)) {
        $state['phase'] = 'done';

        return ['done' => true, 'state' => $state];
    }

    $state['phase'] = 'process';

    return ['done' => false, 'state' => $state];
}

function harmony_crm_org_sync_progress_message(array $state): string
{
    $stats = is_array($state['stats'] ?? null) ? $state['stats'] : [];
    $phase = (string) ($state['phase'] ?? 'scan');

    if ($phase === 'scan') {
        return sprintf(
            __('Analyse des contacts… %1$d contact(s), %2$d domaine(s) détecté(s).', 'default'),
            (int) ($stats['contacts_scanned'] ?? 0),
            (int) ($stats['domains_found'] ?? 0)
        );
    }

    if ($phase === 'process') {
        return sprintf(
            __('Création des organisations… %1$d créée(s), %2$d contact(s) rattaché(s).', 'default'),
            (int) ($stats['created'] ?? 0),
            (int) ($stats['linked_contacts'] ?? 0)
        );
    }

    return '';
}

function harmony_crm_ajax_sync_organizations_from_contacts(): void
{
    harmony_crm_assert_pipeline_write_ajax_request('organisations');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }

    if (function_exists('set_time_limit')) {
        set_time_limit(120);
    }

    $sync_id = isset($_POST['sync_id']) ? sanitize_key(wp_unslash((string) $_POST['sync_id'])) : '';

    if ($sync_id !== '') {
        $state = harmony_crm_org_sync_load_state($sync_id);
        if ($state === null) {
            wp_send_json_error(['message' => __('Session de synchronisation expirée.', 'default')], 400);
        }

        $phase = (string) ($state['phase'] ?? 'scan');
        if ($phase === 'scan') {
            $result = harmony_crm_org_sync_scan_contacts_batch($state, HARMONY_CRM_ORG_SYNC_SCAN_CONTACTS_BATCH);
            $state = $result['state'];
            harmony_crm_org_sync_save_state($sync_id, $state);

            if (($state['phase'] ?? '') === 'process') {
                $result = harmony_crm_org_sync_process_domains_batch($state, HARMONY_CRM_ORG_SYNC_PROCESS_DOMAINS_BATCH);
                $state = $result['state'];
                harmony_crm_org_sync_save_state($sync_id, $state);
                $result['done'] = $result['done'] || ($state['phase'] ?? '') === 'done';
            }

            if (($state['phase'] ?? '') === 'done') {
                $stats = is_array($state['stats'] ?? null) ? $state['stats'] : [];
                harmony_crm_org_sync_delete_state($sync_id);
                harmony_crm_bump_board_revision();
                if (function_exists('harmony_crm_refresh_all_organization_exchange_flags')) {
                    harmony_crm_refresh_all_organization_exchange_flags();
                }
                wp_send_json_success([
                    'done'     => true,
                    'stats'    => $stats,
                    'message'  => harmony_crm_org_sync_completion_message($stats),
                    'progress' => '',
                ]);
            }

            wp_send_json_success([
                'done'      => false,
                'sync_id'   => $sync_id,
                'phase'     => (string) ($state['phase'] ?? 'scan'),
                'progress'  => harmony_crm_org_sync_progress_message($state),
                'stats'     => $state['stats'] ?? [],
            ]);
        }

        if ($phase === 'process') {
            $result = harmony_crm_org_sync_process_domains_batch($state, HARMONY_CRM_ORG_SYNC_PROCESS_DOMAINS_BATCH);
            $state = $result['state'];
            harmony_crm_org_sync_save_state($sync_id, $state);

            if ($result['done'] || ($state['phase'] ?? '') === 'done') {
                $stats = is_array($state['stats'] ?? null) ? $state['stats'] : [];
                harmony_crm_org_sync_delete_state($sync_id);
                harmony_crm_bump_board_revision();
                if (function_exists('harmony_crm_refresh_all_organization_exchange_flags')) {
                    harmony_crm_refresh_all_organization_exchange_flags();
                }
                wp_send_json_success([
                    'done'     => true,
                    'stats'    => $stats,
                    'message'  => harmony_crm_org_sync_completion_message($stats),
                    'progress' => '',
                ]);
            }

            wp_send_json_success([
                'done'      => false,
                'sync_id'   => $sync_id,
                'phase'     => 'process',
                'progress'  => harmony_crm_org_sync_progress_message($state),
                'stats'     => $state['stats'] ?? [],
            ]);
        }

        wp_send_json_error(['message' => __('Synchronisation interrompue.', 'default')], 500);
    }

    $sync_id = wp_generate_password(16, false, false);
    $state = [
        'user_id'      => get_current_user_id(),
        'phase'        => 'scan',
        'scan_page'    => 1,
        'domains'      => [],
        'domain_queue' => [],
        'domain_index' => 0,
        'stats'        => harmony_crm_org_sync_default_stats(),
    ];

    harmony_crm_org_sync_save_state($sync_id, $state);

    wp_send_json_success([
        'done'      => false,
        'sync_id'   => $sync_id,
        'phase'     => 'scan',
        'progress'  => __('Analyse des contacts en cours…', 'default'),
        'stats'     => $state['stats'],
    ]);
}
add_action('wp_ajax_harmony_sync_organizations_from_contacts', 'harmony_crm_ajax_sync_organizations_from_contacts');

/**
 * @param array<string, int> $stats
 */
function harmony_crm_org_sync_completion_message(array $stats): string
{
    return sprintf(
        __('%1$d organisation(s) créée(s), %2$d déjà en base, %3$d contact(s) rattaché(s).', 'default'),
        (int) ($stats['created'] ?? 0),
        (int) ($stats['already_existing'] ?? 0),
        (int) ($stats['linked_contacts'] ?? 0)
    );
}