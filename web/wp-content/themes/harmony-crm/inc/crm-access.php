<?php

declare(strict_types=1);

function harmony_crm_bootstrap_access_page(): void
{
    if (get_option('harmony_crm_access_page_ready')) {
        return;
    }

    if (!defined('HARMONY_CRM_TEMPLATE_ACCESS')) {
        return;
    }

    $existing_url = harmony_crm_get_page_url_by_template(HARMONY_CRM_TEMPLATE_ACCESS);
    if ($existing_url !== '') {
        update_option('harmony_crm_access_page_ready', 1, false);

        return;
    }

    $page = get_page_by_path('droits-et-acces');
    if ($page instanceof WP_Post) {
        update_post_meta($page->ID, '_wp_page_template', HARMONY_CRM_TEMPLATE_ACCESS);
        update_option('harmony_crm_access_page_ready', 1, false);

        return;
    }

    wp_insert_post([
        'post_title'  => __('Droits et accès', 'default'),
        'post_name'   => 'droits-et-acces',
        'post_status' => 'publish',
        'post_type'   => 'page',
        'meta_input'  => [
            '_wp_page_template' => HARMONY_CRM_TEMPLATE_ACCESS,
        ],
    ]);

    update_option('harmony_crm_access_page_ready', 1, false);
}
add_action('init', 'harmony_crm_bootstrap_access_page', 20);

/**
 * Indique si la page droits et accès est active.
 */
function harmony_crm_is_access_page_active(): bool
{
    return is_page_template(HARMONY_CRM_TEMPLATE_ACCESS) || is_page('droits-et-acces');
}

function harmony_crm_assert_access_create_ajax(): void
{
    check_ajax_referer('harmony_crm_contacts', 'nonce');

    if (!harmony_crm_current_user_can_manage_access() || !current_user_can('create_users')) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }
}

function harmony_crm_assert_access_edit_ajax(): void
{
    check_ajax_referer('harmony_crm_contacts', 'nonce');

    if (!harmony_crm_current_user_can_manage_access() || !current_user_can('edit_users')) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }
}

function harmony_crm_assert_access_manage_roles_ajax(): void
{
    check_ajax_referer('harmony_crm_contacts', 'nonce');

    if (!harmony_crm_current_user_can_manage_access()) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }
}

function harmony_crm_assert_access_delete_ajax(): void
{
    check_ajax_referer('harmony_crm_contacts', 'nonce');

    if (!harmony_crm_current_user_can_manage_access() || !current_user_can('delete_users')) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }
}

function harmony_crm_get_access_user_from_request(): WP_User
{
    $user_id = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
    if ($user_id <= 0) {
        wp_send_json_error(['message' => __('Utilisateur introuvable.', 'default')], 404);
    }

    $user = get_user_by('id', $user_id);
    if (!$user instanceof WP_User) {
        wp_send_json_error(['message' => __('Utilisateur introuvable.', 'default')], 404);
    }

    return $user;
}

function harmony_crm_user_row_can_delete(WP_User $user): bool
{
    $user_id = (int) $user->ID;
    if ($user_id <= 0) {
        return false;
    }

    if ($user_id === get_current_user_id()) {
        return false;
    }

    if (!current_user_can('delete_user', $user_id)) {
        return false;
    }

    if (user_can($user, 'manage_options')) {
        $admins = get_users([
            'role'   => 'administrator',
            'fields' => 'ID',
        ]);
        if (count($admins) <= 1) {
            return false;
        }
    }

    return true;
}

/**
 * Rôles WordPress pouvant utiliser le CRM (capacité edit_posts).
 *
 * @return list<array{slug: string, name: string}>
 */
function harmony_crm_get_crm_assignable_roles(): array
{
    $wp_roles = wp_roles();
    $items = [];

    foreach ($wp_roles->roles as $slug => $data) {
        $role = get_role((string) $slug);
        if (!$role) {
            continue;
        }

        if (
            !$role->has_cap('harmony_crm_access')
            && !$role->has_cap('edit_posts')
            && (string) $slug !== 'administrator'
        ) {
            continue;
        }

        if ($slug === 'administrator' && !current_user_can('promote_users')) {
            continue;
        }

        $items[] = [
            'slug' => (string) $slug,
            'name' => translate_user_role((string) $data['name']),
        ];
    }

    return $items;
}

/**
 * @return array{
 *     id: int,
 *     display_name: string,
 *     email: string,
 *     login: string,
 *     first_name: string,
 *     last_name: string,
 *     role: string,
 *     roles_label: string,
 *     is_admin: bool,
 *     can_delete: bool,
 *     initials: string
 * }
 */
function harmony_crm_user_to_access_list_item(WP_User $user): array
{
    $roles = wp_roles();
    $role_labels = [];

    foreach ($user->roles as $role) {
        $role_labels[] = (string) ($roles->roles[$role]['name'] ?? $role);
    }

    $primary_role = (string) ($user->roles[0] ?? '');

    return [
        'id'           => (int) $user->ID,
        'display_name' => $user->display_name !== '' ? $user->display_name : $user->user_login,
        'email'        => (string) $user->user_email,
        'login'        => (string) $user->user_login,
        'first_name'   => (string) $user->first_name,
        'last_name'    => (string) $user->last_name,
        'role'         => $primary_role,
        'roles_label'  => $role_labels !== [] ? implode(', ', $role_labels) : '—',
        'is_admin'     => user_can($user, 'manage_options'),
        'can_delete'   => harmony_crm_user_row_can_delete($user),
        'initials'     => harmony_crm_get_user_initials($user),
    ];
}

function harmony_crm_is_crm_assignable_role(string $role_slug): bool
{
    foreach (harmony_crm_get_crm_assignable_roles() as $role) {
        if ($role['slug'] === $role_slug) {
            return true;
        }
    }

    $wp_role = get_role($role_slug);
    if ($wp_role === null) {
        return false;
    }

    return $wp_role->has_cap('harmony_crm_access') || $wp_role->has_cap('edit_posts');
}

function harmony_crm_suggest_user_login_from_email(string $email): string
{
    $local = strstr($email, '@', true);
    $base = sanitize_user($local !== false ? $local : $email, true);
    if ($base === '') {
        $base = 'utilisateur';
    }

    $login = $base;
    $suffix = 1;
    while (username_exists($login)) {
        $login = $base . (string) $suffix;
        ++$suffix;
    }

    return $login;
}

/**
 * Utilisateurs pouvant utiliser le CRM (capacité edit_posts).
 *
 * @return list<array{
 *     id: int,
 *     display_name: string,
 *     email: string,
 *     login: string,
 *     roles_label: string,
 *     is_admin: bool,
 *     edit_url: string
 * }>
 */
function harmony_crm_get_crm_access_users(): array
{
    $wp_users = get_users([
        'orderby' => 'display_name',
        'order'   => 'ASC',
        'fields'  => 'all',
    ]);

    $items = [];

    foreach ($wp_users as $user) {
        if (!$user instanceof WP_User) {
            continue;
        }

        if (
            !user_can($user, 'manage_options')
            && !user_can($user, 'harmony_crm_access')
            && !user_can($user, 'edit_posts')
        ) {
            continue;
        }

        $items[] = harmony_crm_user_to_access_list_item($user);
    }

    return $items;
}

function harmony_crm_ajax_create_crm_user(): void
{
    harmony_crm_assert_access_create_ajax();

    $email = isset($_POST['email']) ? sanitize_email(wp_unslash((string) $_POST['email'])) : '';
    $first_name = isset($_POST['first_name']) ? sanitize_text_field(wp_unslash((string) $_POST['first_name'])) : '';
    $last_name = isset($_POST['last_name']) ? sanitize_text_field(wp_unslash((string) $_POST['last_name'])) : '';
    $display_name = isset($_POST['display_name']) ? sanitize_text_field(wp_unslash((string) $_POST['display_name'])) : '';
    $role = isset($_POST['role']) ? sanitize_key(wp_unslash((string) $_POST['role'])) : '';
    $send_notification = !isset($_POST['send_notification']) || filter_var(wp_unslash((string) $_POST['send_notification']), FILTER_VALIDATE_BOOLEAN);

    if ($email === '' || !is_email($email)) {
        wp_send_json_error(['message' => __('Adresse e-mail invalide.', 'default')], 400);
    }

    if (email_exists($email)) {
        wp_send_json_error(['message' => __('Cette adresse e-mail est déjà utilisée.', 'default')], 400);
    }

    if ($role === '' || !harmony_crm_is_crm_assignable_role($role)) {
        wp_send_json_error(['message' => __('Rôle invalide.', 'default')], 400);
    }

    if ($display_name === '') {
        $display_name = trim($first_name . ' ' . $last_name);
    }
    if ($display_name === '') {
        $display_name = $email;
    }

    $user_id = wp_insert_user([
        'user_login'   => harmony_crm_suggest_user_login_from_email($email),
        'user_email'   => $email,
        'user_pass'    => wp_generate_password(20, true, true),
        'display_name' => $display_name,
        'first_name'   => $first_name,
        'last_name'    => $last_name,
        'role'         => $role,
    ]);

    if (is_wp_error($user_id)) {
        wp_send_json_error([
            'message' => $user_id->get_error_message() !== ''
                ? $user_id->get_error_message()
                : __('Création du compte impossible.', 'default'),
        ], 400);
    }

    if ($send_notification) {
        wp_send_new_user_notifications((int) $user_id, 'user');
    }

    $user = get_user_by('id', (int) $user_id);
    if (!$user instanceof WP_User) {
        wp_send_json_error(['message' => __('Compte créé mais introuvable.', 'default')], 500);
    }

    wp_send_json_success([
        'user'    => harmony_crm_user_to_access_list_item($user),
        'message' => $send_notification
            ? __('Compte créé. Un e-mail d’invitation a été envoyé.', 'default')
            : __('Compte créé.', 'default'),
    ]);
}
add_action('wp_ajax_harmony_create_crm_user', 'harmony_crm_ajax_create_crm_user');

function harmony_crm_ajax_update_crm_user(): void
{
    harmony_crm_assert_access_edit_ajax();

    $user = harmony_crm_get_access_user_from_request();
    $user_id = (int) $user->ID;

    if (!current_user_can('edit_user', $user_id)) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }

    $email = isset($_POST['email']) ? sanitize_email(wp_unslash((string) $_POST['email'])) : (string) $user->user_email;
    $first_name = isset($_POST['first_name']) ? sanitize_text_field(wp_unslash((string) $_POST['first_name'])) : (string) $user->first_name;
    $last_name = isset($_POST['last_name']) ? sanitize_text_field(wp_unslash((string) $_POST['last_name'])) : (string) $user->last_name;
    $display_name = isset($_POST['display_name']) ? sanitize_text_field(wp_unslash((string) $_POST['display_name'])) : (string) $user->display_name;
    $role = isset($_POST['role']) ? sanitize_key(wp_unslash((string) $_POST['role'])) : (string) ($user->roles[0] ?? '');

    if ($email === '' || !is_email($email)) {
        wp_send_json_error(['message' => __('Adresse e-mail invalide.', 'default')], 400);
    }

    $existing_id = email_exists($email);
    if ($existing_id !== false && (int) $existing_id !== $user_id) {
        wp_send_json_error(['message' => __('Cette adresse e-mail est déjà utilisée.', 'default')], 400);
    }

    if ($display_name === '') {
        $display_name = trim($first_name . ' ' . $last_name);
    }
    if ($display_name === '') {
        $display_name = $email;
    }

    if ($role !== '' && $role !== (string) ($user->roles[0] ?? '')) {
        if (!current_user_can('promote_users')) {
            wp_send_json_error(['message' => __('Vous ne pouvez pas modifier le rôle.', 'default')], 403);
        }
        if (!harmony_crm_is_crm_assignable_role($role)) {
            wp_send_json_error(['message' => __('Rôle invalide.', 'default')], 400);
        }
    }

    $updated = wp_update_user([
        'ID'           => $user_id,
        'user_email'   => $email,
        'first_name'   => $first_name,
        'last_name'    => $last_name,
        'display_name' => $display_name,
    ]);

    if (is_wp_error($updated)) {
        wp_send_json_error([
            'message' => $updated->get_error_message() !== ''
                ? $updated->get_error_message()
                : __('Enregistrement impossible.', 'default'),
        ], 400);
    }

    if ($role !== '' && $role !== (string) ($user->roles[0] ?? '')) {
        $user->set_role($role);
    }

    $fresh = get_user_by('id', $user_id);
    if (!$fresh instanceof WP_User) {
        wp_send_json_error(['message' => __('Utilisateur introuvable.', 'default')], 404);
    }

    if (!user_can($fresh, 'edit_posts')) {
        wp_send_json_success([
            'removed' => true,
            'user_id' => $user_id,
            'message' => __('Modifications enregistrées. L’utilisateur n’a plus accès au CRM.', 'default'),
        ]);
    }

    wp_send_json_success([
        'user'    => harmony_crm_user_to_access_list_item($fresh),
        'message' => __('Modifications enregistrées.', 'default'),
    ]);
}
add_action('wp_ajax_harmony_update_crm_user', 'harmony_crm_ajax_update_crm_user');

function harmony_crm_ajax_delete_crm_user(): void
{
    harmony_crm_assert_access_delete_ajax();

    $user = harmony_crm_get_access_user_from_request();
    $user_id = (int) $user->ID;

    if (!harmony_crm_user_row_can_delete($user)) {
        wp_send_json_error(['message' => __('Suppression impossible pour cet utilisateur.', 'default')], 403);
    }

    require_once ABSPATH . 'wp-admin/includes/user.php';

    $deleted = wp_delete_user($user_id, get_current_user_id());
    if (!$deleted) {
        wp_send_json_error(['message' => __('Suppression impossible.', 'default')], 500);
    }

    wp_send_json_success([
        'deleted' => true,
        'user_id' => $user_id,
        'message' => __('Utilisateur supprimé.', 'default'),
    ]);
}
add_action('wp_ajax_harmony_delete_crm_user', 'harmony_crm_ajax_delete_crm_user');