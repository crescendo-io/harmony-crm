<?php

declare(strict_types=1);

/**
 * Intégration Gmail (OAuth 2.0 + import de contacts).
 *
 * Configuration (wp-config.php ou variables d’environnement) :
 * - HARMONY_GMAIL_CLIENT_ID
 * - HARMONY_GMAIL_CLIENT_SECRET
 *
 * Google Cloud Console : créer un client OAuth « Application Web »,
 * URI de redirection = URL de la page Contacts avec ?harmony_gmail=callback
 * (voir harmony_crm_gmail_redirect_uri()).
 * Activer l’API Gmail. Scope utilisé : gmail.readonly
 */

const HARMONY_CRM_GMAIL_SCOPE = 'https://www.googleapis.com/auth/gmail.readonly';
const HARMONY_CRM_GMAIL_USER_META = 'harmony_gmail_tokens';
const HARMONY_CRM_GMAIL_EMAIL_META = 'harmony_gmail_address';
const HARMONY_CRM_GMAIL_IMPORT_MAX_MESSAGES = 250;

function harmony_crm_gmail_client_id(): string
{
    if (defined('HARMONY_GMAIL_CLIENT_ID')) {
        return (string) HARMONY_GMAIL_CLIENT_ID;
    }

    $env = getenv('HARMONY_GMAIL_CLIENT_ID');

    return is_string($env) ? $env : '';
}

function harmony_crm_gmail_client_secret(): string
{
    if (defined('HARMONY_GMAIL_CLIENT_SECRET')) {
        return (string) HARMONY_GMAIL_CLIENT_SECRET;
    }

    $env = getenv('HARMONY_GMAIL_CLIENT_SECRET');

    return is_string($env) ? $env : '';
}

function harmony_crm_gmail_is_configured(): bool
{
    return harmony_crm_gmail_client_id() !== '' && harmony_crm_gmail_client_secret() !== '';
}

function harmony_crm_gmail_redirect_uri(): string
{
    return add_query_arg(
        ['harmony_gmail' => 'callback'],
        harmony_crm_get_contacts_page_url()
    );
}

function harmony_crm_gmail_user_has_connection(int $user_id = 0): bool
{
    $user_id = $user_id > 0 ? $user_id : get_current_user_id();
    if ($user_id <= 0) {
        return false;
    }

    $tokens = harmony_crm_gmail_get_user_tokens($user_id);

    return is_array($tokens) && !empty($tokens['refresh_token']);
}

function harmony_crm_gmail_get_user_tokens(int $user_id): ?array
{
    $raw = get_user_meta($user_id, HARMONY_CRM_GMAIL_USER_META, true);
    if (!is_string($raw) || $raw === '') {
        return null;
    }

    $decoded = json_decode($raw, true);

    return is_array($decoded) ? $decoded : null;
}

function harmony_crm_gmail_save_user_tokens(int $user_id, array $tokens): void
{
    update_user_meta($user_id, HARMONY_CRM_GMAIL_USER_META, wp_json_encode($tokens));
}

function harmony_crm_gmail_assert_contacts_cap(): void
{
    if (!is_user_logged_in() || !current_user_can('edit_posts')) {
        wp_die(esc_html__('Non autorisé.', 'default'), '', ['response' => 403]);
    }
}

function harmony_crm_gmail_connect_action_url(): string
{
    return wp_nonce_url(
        admin_url('admin-post.php?action=harmony_gmail_connect'),
        'harmony_gmail_connect'
    );
}

function harmony_crm_gmail_sync_action_url(): string
{
    return wp_nonce_url(
        admin_url('admin-post.php?action=harmony_gmail_sync'),
        'harmony_gmail_sync'
    );
}

function harmony_crm_gmail_build_auth_url(int $user_id): string
{
    $state = wp_generate_password(32, false, false);
    set_transient('harmony_gmail_oauth_state_' . $user_id, $state, 15 * MINUTE_IN_SECONDS);

    return add_query_arg(
        [
            'client_id'     => harmony_crm_gmail_client_id(),
            'redirect_uri'  => harmony_crm_gmail_redirect_uri(),
            'response_type' => 'code',
            'scope'         => HARMONY_CRM_GMAIL_SCOPE,
            'access_type'   => 'offline',
            'prompt'        => 'consent',
            'state'         => $state,
        ],
        'https://accounts.google.com/o/oauth2/v2/auth'
    );
}

/**
 * @return array<string, mixed>|WP_Error
 */
function harmony_crm_gmail_oauth_token_request(array $body)
{
    $response = wp_remote_post('https://oauth2.googleapis.com/token', [
        'timeout' => 20,
        'body'    => $body,
    ]);

    if (is_wp_error($response)) {
        return $response;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $payload = json_decode((string) wp_remote_retrieve_body($response), true);

    if ($code < 200 || $code >= 300 || !is_array($payload)) {
        return new WP_Error('gmail_token', __('Échec de l’authentification Gmail.', 'default'));
    }

    return $payload;
}

function harmony_crm_gmail_get_valid_access_token(int $user_id): string|WP_Error
{
    $tokens = harmony_crm_gmail_get_user_tokens($user_id);
    if (!is_array($tokens) || empty($tokens['refresh_token'])) {
        return new WP_Error('gmail_not_connected', __('Gmail n’est pas connecté.', 'default'));
    }

    $expires = isset($tokens['expires_at']) ? (int) $tokens['expires_at'] : 0;
    if (!empty($tokens['access_token']) && $expires > time() + 60) {
        return (string) $tokens['access_token'];
    }

    $payload = harmony_crm_gmail_oauth_token_request([
        'client_id'     => harmony_crm_gmail_client_id(),
        'client_secret' => harmony_crm_gmail_client_secret(),
        'refresh_token' => (string) $tokens['refresh_token'],
        'grant_type'    => 'refresh_token',
    ]);

    if (is_wp_error($payload)) {
        return $payload;
    }

    if (!empty($payload['access_token'])) {
        $tokens['access_token'] = (string) $payload['access_token'];
        $tokens['expires_at'] = time() + (int) ($payload['expires_in'] ?? 3600);
        harmony_crm_gmail_save_user_tokens($user_id, $tokens);
    }

    return (string) ($tokens['access_token'] ?? '');
}

/**
 * @return array{created: int, scanned: int, skipped: int}|WP_Error
 */
function harmony_crm_gmail_import_contacts_for_user(int $user_id): array|WP_Error
{
    $access_token = harmony_crm_gmail_get_valid_access_token($user_id);
    if (is_wp_error($access_token)) {
        return $access_token;
    }

    $user_email = strtolower((string) get_user_meta($user_id, HARMONY_CRM_GMAIL_EMAIL_META, true));
    if ($user_email === '') {
        $profile = harmony_crm_gmail_api_get($access_token, 'https://gmail.googleapis.com/gmail/v1/users/me/profile');
        if (is_array($profile) && !empty($profile['emailAddress'])) {
            $user_email = strtolower((string) $profile['emailAddress']);
            update_user_meta($user_id, HARMONY_CRM_GMAIL_EMAIL_META, $user_email);
        }
    }

    $participants = [];
    $scanned = 0;
    $page_token = null;

    do {
        $query = [
            'maxResults' => 100,
            'q'          => '(in:inbox OR in:sent) newer_than:2y',
        ];
        if (is_string($page_token) && $page_token !== '') {
            $query['pageToken'] = $page_token;
        }

        $list = harmony_crm_gmail_api_get(
            $access_token,
            add_query_arg($query, 'https://gmail.googleapis.com/gmail/v1/users/me/messages')
        );

        if (is_wp_error($list)) {
            return $list;
        }

        $messages = is_array($list['messages'] ?? null) ? $list['messages'] : [];
        foreach ($messages as $row) {
            if ($scanned >= HARMONY_CRM_GMAIL_IMPORT_MAX_MESSAGES) {
                break 2;
            }

            $message_id = isset($row['id']) ? (string) $row['id'] : '';
            if ($message_id === '') {
                continue;
            }

            $scanned++;
            $message_url = sprintf(
                'https://gmail.googleapis.com/gmail/v1/users/me/messages/%s?format=metadata&metadataHeaders=%s&metadataHeaders=%s&metadataHeaders=%s&metadataHeaders=%s',
                rawurlencode($message_id),
                'From',
                'To',
                'Cc',
                'Reply-To'
            );
            $message = harmony_crm_gmail_api_get($access_token, $message_url);

            if (is_wp_error($message) || !is_array($message)) {
                continue;
            }

            $headers = [];
            foreach ($message['payload']['headers'] ?? [] as $header) {
                if (!is_array($header)) {
                    continue;
                }
                $name = strtolower((string) ($header['name'] ?? ''));
                if (in_array($name, ['from', 'to', 'cc', 'reply-to'], true)) {
                    $headers[$name] = (string) ($header['value'] ?? '');
                }
            }

            foreach (['from', 'to', 'cc', 'reply-to'] as $header_name) {
                if (empty($headers[$header_name])) {
                    continue;
                }
                foreach (harmony_crm_gmail_parse_addresses($headers[$header_name]) as $parsed) {
                    harmony_crm_gmail_register_participant($participants, $parsed, $user_email);
                }
            }
        }

        $page_token = isset($list['nextPageToken']) ? (string) $list['nextPageToken'] : '';
    } while ($page_token !== '' && $scanned < HARMONY_CRM_GMAIL_IMPORT_MAX_MESSAGES);

    $created = 0;
    $skipped = 0;

    foreach ($participants as $participant) {
        $post_id = harmony_crm_import_contact_from_email(
            $participant['name'],
            $participant['email'],
            'echange_en_cours'
        );
        if ($post_id > 0) {
            $created++;
        } else {
            $skipped++;
        }
    }

    if ($created > 0) {
        harmony_crm_bump_board_revision();
    }

    return [
        'created' => $created,
        'scanned' => $scanned,
        'skipped' => $skipped,
    ];
}

/**
 * @param array<string, array{name: string, email: string}> $participants
 * @param array{name: string, email: string} $parsed
 */
function harmony_crm_gmail_register_participant(array &$participants, array $parsed, string $user_email): void
{
    $email = strtolower($parsed['email']);
    if ($email === '' || !is_email($email)) {
        return;
    }

    if ($user_email !== '' && $email === $user_email) {
        return;
    }

    if (harmony_crm_gmail_should_ignore_address($email)) {
        return;
    }

    if (!isset($participants[$email])) {
        $participants[$email] = [
            'name'  => $parsed['name'],
            'email' => $email,
        ];
        return;
    }

    if ($participants[$email]['name'] === '' && $parsed['name'] !== '') {
        $participants[$email]['name'] = $parsed['name'];
    }
}

function harmony_crm_gmail_should_ignore_address(string $email): bool
{
    if (preg_match('/@(mail\.google\.com|googlemail\.com)$/i', $email)) {
        return true;
    }

    $local = (string) strstr($email, '@', true);
    $blocked = [
        'noreply',
        'no-reply',
        'no_reply',
        'donotreply',
        'do-not-reply',
        'mailer-daemon',
        'postmaster',
        'notifications',
        'newsletter',
        'marketing',
        'support',
    ];

    foreach ($blocked as $needle) {
        if (str_contains($local, $needle)) {
            return true;
        }
    }

    return false;
}

/**
 * @return list<array{name: string, email: string}>
 */
function harmony_crm_gmail_parse_addresses(string $header_value): array
{
    $parts = preg_split('/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', $header_value) ?: [];
    $addresses = [];

    foreach ($parts as $part) {
        $part = trim((string) $part);
        if ($part === '') {
            continue;
        }

        $name = '';
        $email = '';

        if (preg_match('/<([^>]+)>/', $part, $matches)) {
            $email = sanitize_email($matches[1]);
            $name = trim(preg_replace('/<[^>]+>/', '', $part) ?? '');
            $name = trim($name, " \t\"'");
        } else {
            $email = sanitize_email($part);
            $name = sanitize_text_field(ucfirst((string) strstr($email, '@', true)));
        }

        if ($email === '') {
            continue;
        }

        $addresses[] = [
            'name'  => sanitize_text_field($name),
            'email' => strtolower($email),
        ];
    }

    return $addresses;
}

/**
 * @return array<string, mixed>|WP_Error
 */
function harmony_crm_gmail_api_get(string $access_token, string $url): array|WP_Error
{
    $response = wp_remote_get($url, [
        'timeout' => 25,
        'headers' => [
            'Authorization' => 'Bearer ' . $access_token,
            'Accept'        => 'application/json',
        ],
    ]);

    if (is_wp_error($response)) {
        return $response;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $body = json_decode((string) wp_remote_retrieve_body($response), true);

    if ($code < 200 || $code >= 300 || !is_array($body)) {
        return new WP_Error('gmail_api', __('Impossible de lire Gmail.', 'default'), ['status' => $code]);
    }

    return $body;
}

function harmony_crm_gmail_redirect_with_notice(string $key, array $args = []): void
{
    $url = add_query_arg(array_merge([$key => '1'], $args), harmony_crm_get_contacts_page_url());
    wp_safe_redirect($url);
    exit;
}

function harmony_crm_gmail_handle_connect(): void
{
    harmony_crm_gmail_assert_contacts_cap();
    check_admin_referer('harmony_gmail_connect');

    if (!harmony_crm_gmail_is_configured()) {
        harmony_crm_gmail_redirect_with_notice('gmail_error', ['code' => 'not_configured']);
    }

    $auth_url = harmony_crm_gmail_build_auth_url(get_current_user_id());
    wp_redirect($auth_url);
    exit;
}
add_action('admin_post_harmony_gmail_connect', 'harmony_crm_gmail_handle_connect');

function harmony_crm_gmail_handle_sync(): void
{
    harmony_crm_gmail_assert_contacts_cap();
    check_admin_referer('harmony_gmail_sync');

    if (!harmony_crm_gmail_user_has_connection()) {
        harmony_crm_gmail_redirect_with_notice('gmail_error', ['code' => 'not_connected']);
    }

    $result = harmony_crm_gmail_import_contacts_for_user(get_current_user_id());
    if (is_wp_error($result)) {
        harmony_crm_gmail_redirect_with_notice('gmail_error', ['code' => 'import_failed']);
    }

    harmony_crm_gmail_redirect_with_notice('gmail_success', [
        'created' => (string) $result['created'],
        'scanned' => (string) $result['scanned'],
    ]);
}
add_action('admin_post_harmony_gmail_sync', 'harmony_crm_gmail_handle_sync');

function harmony_crm_gmail_handle_oauth_callback(): void
{
    if (!isset($_GET['harmony_gmail']) || $_GET['harmony_gmail'] !== 'callback') {
        return;
    }

    harmony_crm_gmail_assert_contacts_cap();

    if (!harmony_crm_gmail_is_configured()) {
        harmony_crm_gmail_redirect_with_notice('gmail_error', ['code' => 'not_configured']);
    }

    if (!empty($_GET['error'])) {
        harmony_crm_gmail_redirect_with_notice('gmail_error', ['code' => 'denied']);
    }

    $code = isset($_GET['code']) ? sanitize_text_field(wp_unslash((string) $_GET['code'])) : '';
    $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash((string) $_GET['state'])) : '';
    $user_id = get_current_user_id();
    $expected_state = get_transient('harmony_gmail_oauth_state_' . $user_id);

    delete_transient('harmony_gmail_oauth_state_' . $user_id);

    if ($code === '' || $state === '' || !is_string($expected_state) || !hash_equals($expected_state, $state)) {
        harmony_crm_gmail_redirect_with_notice('gmail_error', ['code' => 'invalid_state']);
    }

    $payload = harmony_crm_gmail_oauth_token_request([
        'code'          => $code,
        'client_id'     => harmony_crm_gmail_client_id(),
        'client_secret' => harmony_crm_gmail_client_secret(),
        'redirect_uri'  => harmony_crm_gmail_redirect_uri(),
        'grant_type'    => 'authorization_code',
    ]);

    if (is_wp_error($payload) || empty($payload['refresh_token'])) {
        harmony_crm_gmail_redirect_with_notice('gmail_error', ['code' => 'token']);
    }

    $tokens = [
        'access_token'  => (string) ($payload['access_token'] ?? ''),
        'refresh_token' => (string) $payload['refresh_token'],
        'expires_at'    => time() + (int) ($payload['expires_in'] ?? 3600),
    ];
    harmony_crm_gmail_save_user_tokens($user_id, $tokens);

    $access_token = (string) $tokens['access_token'];
    $profile = harmony_crm_gmail_api_get($access_token, 'https://gmail.googleapis.com/gmail/v1/users/me/profile');
    if (is_array($profile) && !empty($profile['emailAddress'])) {
        update_user_meta($user_id, HARMONY_CRM_GMAIL_EMAIL_META, strtolower((string) $profile['emailAddress']));
    }

    $result = harmony_crm_gmail_import_contacts_for_user($user_id);
    if (is_wp_error($result)) {
        harmony_crm_gmail_redirect_with_notice('gmail_error', ['code' => 'import_failed']);
    }

    harmony_crm_gmail_redirect_with_notice('gmail_success', [
        'created' => (string) $result['created'],
        'scanned' => (string) $result['scanned'],
    ]);
}
add_action('template_redirect', 'harmony_crm_gmail_handle_oauth_callback', 5);