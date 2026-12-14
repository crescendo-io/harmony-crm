<?php

declare(strict_types=1);

const HARMONY_CRM_ORGANIZATION_POST_TYPE = 'harmony_organization';
const HARMONY_CRM_ORGANIZATIONS_LIST_PAGE_SIZE = 50;
const HARMONY_CRM_ORG_HAS_EXCHANGE_META = '_harmony_org_has_exchange';
const HARMONY_CRM_ORG_EXCHANGE_FLAGS_OPTION = 'harmony_crm_org_exchange_flags_at';

/**
 * @return array<string, string>
 */
function harmony_crm_organization_profile_defaults(): array
{
    return [
        'email'   => '',
        'phone'   => '',
        'website' => '',
        'sector'  => '',
        'city'    => '',
        'notes'   => '',
    ];
}

function harmony_crm_normalize_org_label(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    if (function_exists('mb_strtolower')) {
        return mb_strtolower($value, 'UTF-8');
    }

    return strtolower($value);
}

function harmony_crm_get_organization_initials(string $name): string
{
    $name = trim($name);
    if ($name === '') {
        return '?';
    }

    $parts = preg_split('/\s+/', $name) ?: [];
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }

    if ($initials === '') {
        $initials = mb_strtoupper(mb_substr($name, 0, 2));
    }

    return $initials;
}

/**
 * @return array<string, mixed>
 */
function harmony_crm_map_post_to_organization(WP_Post $post): array
{
    $defaults = harmony_crm_organization_profile_defaults();
    $data = [
      'id'         => $post->ID,
      'name'       => get_the_title($post),
      'updated_at' => get_the_modified_date('Y-m-d', $post),
  ];

    foreach (array_keys($defaults) as $key) {
        $data[$key] = (string) get_post_meta($post->ID, '_harmony_org_' . $key, true);
    }

    $data['domain'] = (string) get_post_meta($post->ID, '_harmony_org_domain', true);
    $data['favicon_url'] = (string) get_post_meta($post->ID, '_harmony_org_favicon_url', true);

    return $data;
}

/**
 * @param array<string, mixed> $organization
 * @return array<string, mixed>
 */
function harmony_crm_format_organization_for_list(array $organization): array
{
    $id = (int) ($organization['id'] ?? 0);
    $name = (string) ($organization['name'] ?? '');
    $updated = (string) ($organization['updated_at'] ?? '');

    return [
        'id'             => (string) $id,
        'name'           => $name,
        'email'          => (string) ($organization['email'] ?? ''),
        'phone'          => (string) ($organization['phone'] ?? ''),
        'website'        => (string) ($organization['website'] ?? ''),
        'sector'         => (string) ($organization['sector'] ?? ''),
        'city'           => (string) ($organization['city'] ?? ''),
        'notes'          => (string) ($organization['notes'] ?? ''),
        'domain'         => (string) ($organization['domain'] ?? ''),
        'favicon_url'    => (string) ($organization['favicon_url'] ?? ''),
        'updated_at'     => $updated,
        'date_display'   => $updated !== '' ? date_i18n('d/m/Y', strtotime($updated)) : '',
        'initials'       => harmony_crm_get_organization_initials($name),
        'contacts_count' => $id > 0 ? harmony_crm_count_contacts_linked_to_organization($id) : 0,
    ];
}

function harmony_crm_count_contacts_linked_to_organization(int $organization_id): int
{
    if ($organization_id <= 0 || get_post_type($organization_id) !== HARMONY_CRM_ORGANIZATION_POST_TYPE) {
        return 0;
    }

    $title = get_the_title($organization_id);
    $label = harmony_crm_normalize_org_label($title);
    if ($label === '') {
        return 0;
    }

    global $wpdb;

    $sql = $wpdb->prepare(
        "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->postmeta} company_meta ON company_meta.post_id = p.ID AND company_meta.meta_key = %s
        LEFT JOIN {$wpdb->postmeta} org_meta ON org_meta.post_id = p.ID AND org_meta.meta_key = %s
        WHERE p.post_type = %s AND p.post_status IN ('publish','draft','pending','private')
        AND (
            org_meta.meta_value = %d
            OR LOWER(TRIM(company_meta.meta_value)) = %s
        )",
        '_harmony_company',
        '_harmony_organization_id',
        HARMONY_CRM_CONTACT_POST_TYPE,
        $organization_id,
        $label
    );

    return (int) $wpdb->get_var($sql);
}

/**
 * @return list<string>
 */
function harmony_crm_get_organization_contact_emails(int $organization_id): array
{
    if ($organization_id <= 0) {
        return [];
    }

    $posts = get_posts([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => ['publish', 'draft', 'pending', 'private'],
        'posts_per_page'         => -1,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => true,
        'meta_query'             => [
            [
                'key'   => '_harmony_organization_id',
                'value' => $organization_id,
            ],
        ],
    ]);

    $emails = [];
    foreach ($posts as $post_id) {
        $email = harmony_crm_normalize_import_email((string) get_post_meta((int) $post_id, '_harmony_email', true));
        if ($email !== '') {
            $emails[] = $email;
        }
    }

    return array_values(array_unique($emails));
}

/**
 * @param array<string, true> $exchange_email_set
 */
function harmony_crm_organization_has_mail_exchange(int $organization_id, array $exchange_email_set): bool
{
    if ($exchange_email_set === []) {
        return false;
    }

    foreach (harmony_crm_get_organization_contact_emails($organization_id) as $email) {
        if (isset($exchange_email_set[$email])) {
            return true;
        }
    }

    $domain = strtolower(trim((string) get_post_meta($organization_id, '_harmony_org_domain', true)));
    if ($domain !== '') {
        $suffix = '@' . $domain;
        foreach (array_keys($exchange_email_set) as $email) {
            if (str_ends_with($email, $suffix)) {
                return true;
            }
        }
    }

    return false;
}

function harmony_crm_maybe_refresh_organization_exchange_flags(): void
{
    if (!function_exists('harmony_crm_mbox_exchange_contact_email_set')) {
        return;
    }

    $index_meta = get_option(HARMONY_CRM_MBOX_INDEX_OPTION);
    if (!is_array($index_meta)) {
        return;
    }

    $version = (string) ($index_meta['updated_at'] ?? '');
    if ($version === '') {
        return;
    }

    if (get_option(HARMONY_CRM_ORG_EXCHANGE_FLAGS_OPTION) === $version) {
        return;
    }

    harmony_crm_refresh_all_organization_exchange_flags();
    update_option(HARMONY_CRM_ORG_EXCHANGE_FLAGS_OPTION, $version, false);
}

function harmony_crm_refresh_all_organization_exchange_flags(): void
{
    if (!function_exists('harmony_crm_mbox_exchange_contact_email_set')) {
        return;
    }

    $exchange_set = harmony_crm_mbox_exchange_contact_email_set();
    $org_ids = get_posts([
        'post_type'              => HARMONY_CRM_ORGANIZATION_POST_TYPE,
        'post_status'            => ['publish', 'draft', 'private'],
        'posts_per_page'         => -1,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
    ]);

    foreach ($org_ids as $org_id) {
        $org_id = (int) $org_id;
        $has = harmony_crm_organization_has_mail_exchange($org_id, $exchange_set);
        if ($has) {
            update_post_meta($org_id, HARMONY_CRM_ORG_HAS_EXCHANGE_META, '1');
        } else {
            delete_post_meta($org_id, HARMONY_CRM_ORG_HAS_EXCHANGE_META);
        }
    }
}

/**
 * @return array<int, array<string, mixed>>
 */
function harmony_crm_query_organizations(
    string $search = '',
    int $page = 1,
    int $per_page = HARMONY_CRM_ORGANIZATIONS_LIST_PAGE_SIZE,
    bool $only_with_exchanges = true
): array {
    $page = max(1, $page);
    $per_page = max(1, min(100, $per_page));
    $search = trim($search);

    $mail_index_ready = function_exists('harmony_crm_mbox_load_mail_index')
        && harmony_crm_mbox_load_mail_index() !== null;

    if ($only_with_exchanges && $mail_index_ready) {
        harmony_crm_maybe_refresh_organization_exchange_flags();
    }

    $args = [
        'post_type'              => HARMONY_CRM_ORGANIZATION_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => $per_page,
        'paged'                  => $page,
        'orderby'                => 'title',
        'order'                  => 'ASC',
        'ignore_sticky_posts'    => true,
        'no_found_rows'          => false,
        'update_post_meta_cache' => true,
    ];

    if ($search !== '') {
        $args['s'] = $search;
    }

    if ($only_with_exchanges && $mail_index_ready) {
        $args['meta_query'] = [
            [
                'key'   => HARMONY_CRM_ORG_HAS_EXCHANGE_META,
                'value' => '1',
            ],
        ];
    }

    $query = new WP_Query($args);
    $rows = [];

    foreach ($query->posts as $post) {
        if (!$post instanceof WP_Post) {
            continue;
        }
        $rows[] = harmony_crm_format_organization_for_list(harmony_crm_map_post_to_organization($post));
    }

    return [
        'items'                => $rows,
        'total'                => (int) $query->found_posts,
        'page'                 => $page,
        'per_page'             => $per_page,
        'total_pages'          => (int) max(1, (int) ceil(((int) $query->found_posts) / $per_page)),
        'mail_index_ready'     => $mail_index_ready,
        'only_with_exchanges'  => $only_with_exchanges,
    ];
}

/**
 * @return array<string, mixed>|null
 */
function harmony_crm_get_organization_detail(int $organization_id): ?array
{
    if ($organization_id <= 0 || get_post_type($organization_id) !== HARMONY_CRM_ORGANIZATION_POST_TYPE) {
        return null;
    }

    $post = get_post($organization_id);
    if (!$post instanceof WP_Post) {
        return null;
    }

    return harmony_crm_format_organization_for_list(harmony_crm_map_post_to_organization($post));
}

function harmony_crm_save_organization_meta(int $organization_id, array $payload): void
{
    foreach (harmony_crm_organization_profile_defaults() as $key => $default) {
        $value = isset($payload[$key]) ? (string) $payload[$key] : $default;
        if ($key === 'email') {
            $value = sanitize_email($value);
        } elseif ($key === 'website') {
            $value = esc_url_raw($value);
        } elseif ($key === 'notes') {
            $value = sanitize_textarea_field($value);
        } else {
            $value = sanitize_text_field($value);
        }
        update_post_meta($organization_id, '_harmony_org_' . $key, $value);
    }
}

function harmony_crm_register_organization_post_type(): void
{
    register_post_type(HARMONY_CRM_ORGANIZATION_POST_TYPE, [
        'labels' => [
            'name'          => __('Organisations CRM', 'default'),
            'singular_name' => __('Organisation', 'default'),
            'add_new_item'  => __('Ajouter une organisation', 'default'),
            'edit_item'     => __('Modifier l’organisation', 'default'),
        ],
        'public'       => false,
        'show_ui'      => true,
        'show_in_menu' => 'edit.php?post_type=' . HARMONY_CRM_CONTACT_POST_TYPE,
        'menu_icon'    => 'dashicons-building',
        'supports'     => ['title'],
        'capability_type' => 'post',
    ]);
}
add_action('init', 'harmony_crm_register_organization_post_type');

function harmony_crm_ajax_list_organizations(): void
{
    harmony_crm_assert_pipeline_ajax_request();

    $search = isset($_POST['search']) ? sanitize_text_field(wp_unslash((string) $_POST['search'])) : '';
    $page = isset($_POST['page']) ? max(1, (int) $_POST['page']) : 1;
    $only_with_exchanges = !isset($_POST['show_all']) || (string) wp_unslash((string) $_POST['show_all']) !== '1';

    $result = harmony_crm_query_organizations($search, $page, HARMONY_CRM_ORGANIZATIONS_LIST_PAGE_SIZE, $only_with_exchanges);
    wp_send_json_success($result);
}
add_action('wp_ajax_harmony_list_organizations', 'harmony_crm_ajax_list_organizations');

function harmony_crm_ajax_get_organization(): void
{
    harmony_crm_assert_pipeline_ajax_request();

    $organization_id = isset($_POST['organization_id']) ? (int) $_POST['organization_id'] : 0;
    $detail = harmony_crm_get_organization_detail($organization_id);
    if ($detail === null) {
        wp_send_json_error(['message' => __('Organisation introuvable.', 'default')], 404);
    }

    wp_send_json_success(['organization' => $detail]);
}
add_action('wp_ajax_harmony_get_organization', 'harmony_crm_ajax_get_organization');

function harmony_crm_ajax_save_organization(): void
{
    harmony_crm_assert_pipeline_ajax_request();

    $organization_id = isset($_POST['organization_id']) ? (int) $_POST['organization_id'] : 0;
    $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash((string) $_POST['name'])) : '';
    $name = trim($name);

    if ($name === '') {
        wp_send_json_error(['message' => __('Le nom de l’organisation est obligatoire.', 'default')], 400);
    }

    $payload = [];
    foreach (array_keys(harmony_crm_organization_profile_defaults()) as $key) {
        $payload[$key] = isset($_POST[$key]) ? (string) wp_unslash((string) $_POST[$key]) : '';
    }

    if ($organization_id > 0) {
        if (get_post_type($organization_id) !== HARMONY_CRM_ORGANIZATION_POST_TYPE) {
            wp_send_json_error(['message' => __('Organisation introuvable.', 'default')], 404);
        }
        if (!current_user_can('edit_post', $organization_id)) {
            wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
        }

        wp_update_post([
            'ID'                => $organization_id,
            'post_title'        => $name,
            'post_modified'     => current_time('mysql'),
            'post_modified_gmt' => current_time('mysql', true),
        ]);
        harmony_crm_save_organization_meta($organization_id, $payload);
    } else {
        $organization_id = (int) wp_insert_post([
            'post_type'   => HARMONY_CRM_ORGANIZATION_POST_TYPE,
            'post_status' => 'publish',
            'post_title'  => $name,
        ], true);

        if (is_wp_error($organization_id) || $organization_id <= 0) {
            wp_send_json_error(['message' => __('Création impossible.', 'default')], 500);
        }

        harmony_crm_save_organization_meta($organization_id, $payload);
    }

    $detail = harmony_crm_get_organization_detail($organization_id);
    if ($detail === null) {
        wp_send_json_error(['message' => __('Organisation introuvable.', 'default')], 404);
    }

    harmony_crm_bump_board_revision();
    wp_send_json_success([
        'organization' => $detail,
        'message'        => __('Organisation enregistrée.', 'default'),
    ]);
}
add_action('wp_ajax_harmony_save_organization', 'harmony_crm_ajax_save_organization');

function harmony_crm_ajax_delete_organization(): void
{
    harmony_crm_assert_pipeline_ajax_request();

    $organization_id = isset($_POST['organization_id']) ? (int) $_POST['organization_id'] : 0;
    if ($organization_id <= 0 || get_post_type($organization_id) !== HARMONY_CRM_ORGANIZATION_POST_TYPE) {
        wp_send_json_error(['message' => __('Organisation introuvable.', 'default')], 404);
    }

    if (!current_user_can('delete_post', $organization_id)) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }

    wp_delete_post($organization_id, true);
    harmony_crm_bump_board_revision();

    wp_send_json_success([
        'deleted' => true,
        'message' => __('Organisation supprimée.', 'default'),
    ]);
}
add_action('wp_ajax_harmony_delete_organization', 'harmony_crm_ajax_delete_organization');

/**
 * Crée la page Organisations si elle n’existe pas encore (une fois).
 */
function harmony_crm_bootstrap_organizations_page(): void
{
    if (get_option('harmony_crm_organizations_page_ready')) {
        return;
    }

    if (!defined('HARMONY_CRM_TEMPLATE_ORGANIZATIONS')) {
        return;
    }

    $existing_url = harmony_crm_get_page_url_by_template(HARMONY_CRM_TEMPLATE_ORGANIZATIONS);
    if ($existing_url !== '') {
        update_option('harmony_crm_organizations_page_ready', 1, false);

        return;
    }

    $page = get_page_by_path('organisations');
    if ($page instanceof WP_Post) {
        update_post_meta($page->ID, '_wp_page_template', HARMONY_CRM_TEMPLATE_ORGANIZATIONS);
        update_option('harmony_crm_organizations_page_ready', 1, false);

        return;
    }

    wp_insert_post([
        'post_title'  => __('Organisations', 'default'),
        'post_name'   => 'organisations',
        'post_status' => 'publish',
        'post_type'   => 'page',
        'meta_input'  => [
            '_wp_page_template' => HARMONY_CRM_TEMPLATE_ORGANIZATIONS,
        ],
    ]);

    update_option('harmony_crm_organizations_page_ready', 1, false);
}
add_action('init', 'harmony_crm_bootstrap_organizations_page', 20);