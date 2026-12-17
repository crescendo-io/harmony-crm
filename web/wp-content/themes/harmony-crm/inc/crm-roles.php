<?php

declare(strict_types=1);

const HARMONY_CRM_OPTION_CUSTOM_ROLES = 'harmony_crm_custom_roles';
const HARMONY_CRM_ROLE_PREFIX = 'harmony_crm_';

/**
 * Permissions « vue » et d’administration (clé interne => libellé).
 *
 * @return array<string, string>
 */
function harmony_crm_get_data_scope_definitions(): array
{
    return [
        'self'      => __('Voir uniquement ce qui me concerne', 'default'),
        'same_role' => __('Voir ce qui concerne les utilisateurs du même rôle', 'default'),
        'all'       => __('Tout voir', 'default'),
    ];
}

function harmony_crm_get_access_mode_definitions(): array
{
    return [
        'read_write' => __('Lecture et écriture', 'default'),
        'read_only'  => __('Lecture seule', 'default'),
    ];
}

function harmony_crm_normalize_access_mode(string $mode): string
{
    $mode = sanitize_key($mode);

    return in_array($mode, ['read_write', 'read_only'], true) ? $mode : 'read_write';
}

function harmony_crm_normalize_data_scope(string $scope): string
{
    $scope = sanitize_key($scope);

    return in_array($scope, ['self', 'same_role', 'all'], true) ? $scope : 'self';
}

function harmony_crm_get_default_data_scope_for_role_slug(string $slug): string
{
    if ($slug === HARMONY_CRM_ROLE_PREFIX . 'full') {
        return 'all';
    }
    if ($slug === HARMONY_CRM_ROLE_PREFIX . 'sales') {
        return 'same_role';
    }

    return 'self';
}

/**
 * @return array<string, mixed>|null
 */
function harmony_crm_get_role_definition_by_slug(string $slug): ?array
{
    foreach (harmony_crm_get_stored_custom_roles() as $role) {
        if ($role['slug'] === $slug) {
            return $role;
        }
    }

    return null;
}

function harmony_crm_get_current_user_data_scope(): string
{
    if (current_user_can('manage_options')) {
        return 'all';
    }

    $user = wp_get_current_user();
    foreach ($user->roles as $role_slug) {
        if (!str_starts_with((string) $role_slug, HARMONY_CRM_ROLE_PREFIX)) {
            continue;
        }
        $def = harmony_crm_get_role_definition_by_slug((string) $role_slug);
        if ($def !== null) {
            return harmony_crm_normalize_data_scope((string) ($def['data_scope'] ?? 'self'));
        }
    }

    return 'all';
}

/**
 * @return list<int>|null Liste d’IDs autorisés, ou null = pas de filtre (tout).
 */
function harmony_crm_get_data_scope_user_ids(): ?array
{
    $scope = harmony_crm_get_current_user_data_scope();
    if ($scope === 'all') {
        return null;
    }

    $user_id = get_current_user_id();
    if ($scope === 'self') {
        return $user_id > 0 ? [$user_id] : [];
    }

    $user = wp_get_current_user();
    $primary_role = (string) ($user->roles[0] ?? '');
    if ($primary_role === '') {
        return $user_id > 0 ? [$user_id] : [];
    }

    $ids = get_users([
        'role'   => $primary_role,
        'fields' => 'ID',
    ]);

    return array_map('intval', $ids);
}

function harmony_crm_assignee_id_in_data_scope(int $assignee_id): bool
{
    $allowed = harmony_crm_get_data_scope_user_ids();
    if ($allowed === null) {
        return true;
    }

    if ($assignee_id <= 0) {
        return true;
    }

    return in_array($assignee_id, $allowed, true);
}

function harmony_crm_task_visible_for_scope(int $assignee_id, bool $mine_only, int $user_id): bool
{
    if (!harmony_crm_assignee_id_in_data_scope($assignee_id)) {
        return false;
    }

    if (
        $mine_only
        && $user_id > 0
        && harmony_crm_get_current_user_data_scope() === 'all'
        && $assignee_id !== $user_id
    ) {
        return false;
    }

    return true;
}

function harmony_crm_get_data_scope_payload_for_client(): array
{
    $scope = harmony_crm_get_current_user_data_scope();

    return [
        'data_scope'        => $scope,
        'data_scope_locked' => $scope !== 'all',
        'data_scope_label'  => harmony_crm_get_data_scope_definitions()[$scope] ?? '',
    ];
}

function harmony_crm_get_permission_definitions(): array
{
    return [
        'dashboard'     => __('Tableau de bord', 'default'),
        'organisations' => __('Organisations', 'default'),
        'contacts'      => __('Contacts', 'default'),
        'projects'      => __('Projets', 'default'),
        'tasks'         => __('Tâches', 'default'),
        'agenda'        => __('Agenda', 'default'),
        'finances'      => __('Trésorerie', 'default'),
        'reports'       => __('Rapports', 'default'),
        'access'        => __('Droits et accès', 'default'),
    ];
}

/**
 * @return array<string, string> permission key => capability name
 */
function harmony_crm_get_permission_cap_map(): array
{
    $map = [
        'app' => 'harmony_crm_access',
    ];

    foreach (array_keys(harmony_crm_get_permission_definitions()) as $key) {
        $map[$key] = 'harmony_crm_view_' . $key;
    }

    $map['manage_access'] = 'harmony_crm_manage_access';
    $map['edit'] = 'harmony_crm_edit';

    return $map;
}

function harmony_crm_permission_to_cap(string $permission): string
{
    if ($permission === 'app') {
        return 'harmony_crm_access';
    }

    if ($permission === 'manage_access') {
        return 'harmony_crm_manage_access';
    }

    return 'harmony_crm_view_' . sanitize_key($permission);
}

/**
 * @return list<array{
 *     slug: string,
 *     name: string,
 *     permissions: array<string, bool>,
 *     is_system: bool,
 *     users_count: int
 * }>
 */
function harmony_crm_get_stored_custom_roles(): array
{
    $stored = get_option(HARMONY_CRM_OPTION_CUSTOM_ROLES, []);
    if (!is_array($stored)) {
        return [];
    }

    $items = [];
    foreach ($stored as $row) {
        if (!is_array($row)) {
            continue;
        }
        $slug = sanitize_key((string) ($row['slug'] ?? ''));
        if ($slug === '') {
            continue;
        }
        $permissions = is_array($row['permissions'] ?? null) ? $row['permissions'] : [];
        $normalized = [];
        foreach (array_keys(harmony_crm_get_permission_definitions()) as $key) {
            $normalized[$key] = !empty($permissions[$key]);
        }
        if (!empty($permissions['manage_access'])) {
            $normalized['manage_access'] = true;
        } else {
            $normalized['manage_access'] = false;
        }

        $raw_scope = isset($row['data_scope']) ? (string) $row['data_scope'] : '';
        $data_scope = $raw_scope !== ''
            ? harmony_crm_normalize_data_scope($raw_scope)
            : harmony_crm_get_default_data_scope_for_role_slug($slug);

        $items[] = [
            'slug'         => $slug,
            'name'         => (string) ($row['name'] ?? $slug),
            'permissions'  => $normalized,
            'data_scope'   => $data_scope,
            'access_mode'  => harmony_crm_normalize_access_mode((string) ($row['access_mode'] ?? 'read_write')),
            'is_system'    => !empty($row['is_system']),
            'users_count'  => harmony_crm_count_users_with_role($slug),
        ];
    }

    return $items;
}

function harmony_crm_count_users_with_role(string $role_slug): int
{
    $users = get_users([
        'role'   => $role_slug,
        'fields' => 'ID',
    ]);

    return count($users);
}

/**
 * @param list<array{slug: string, name: string, permissions: array<string, bool>, is_system?: bool}> $roles
 */
function harmony_crm_save_stored_custom_roles(array $roles): void
{
    update_option(HARMONY_CRM_OPTION_CUSTOM_ROLES, $roles, false);
}

function harmony_crm_build_role_capabilities(array $permissions, string $access_mode = 'read_write'): array
{
    $access_mode = harmony_crm_normalize_access_mode($access_mode);
    $caps = [
        'read' => true,
        'harmony_crm_access' => true,
    ];

    foreach (harmony_crm_get_permission_definitions() as $key => $_label) {
        if (!empty($permissions[$key])) {
            $caps[harmony_crm_permission_to_cap($key)] = true;
        }
    }

    if (!empty($permissions['manage_access'])) {
        $caps['harmony_crm_manage_access'] = true;
        $caps['harmony_crm_view_access'] = true;
        $access_mode = 'read_write';
    }

    if ($access_mode === 'read_write') {
        $caps['harmony_crm_edit'] = true;
    }

    return $caps;
}

function harmony_crm_sync_custom_roles_to_wp(): void
{
    $roles = harmony_crm_get_stored_custom_roles();
    $known_slugs = [];

    foreach ($roles as $role) {
        $slug = $role['slug'];
        $known_slugs[] = $slug;
        $caps = harmony_crm_build_role_capabilities(
            $role['permissions'],
            (string) ($role['access_mode'] ?? 'read_write')
        );

        $wp_role = get_role($slug);
        if ($wp_role === null) {
            add_role($slug, $role['name'], $caps);
            continue;
        }

        foreach ($wp_role->capabilities as $cap => $grant) {
            if (str_starts_with((string) $cap, 'harmony_crm_')) {
                $wp_role->remove_cap((string) $cap);
            }
        }

        foreach ($caps as $cap => $grant) {
            if ($grant) {
                $wp_role->add_cap($cap);
            }
        }
    }

    foreach (wp_roles()->roles as $slug => $data) {
        if (!str_starts_with((string) $slug, HARMONY_CRM_ROLE_PREFIX)) {
            continue;
        }
        if (in_array($slug, $known_slugs, true)) {
            continue;
        }
        remove_role((string) $slug);
    }
}

function harmony_crm_bootstrap_default_custom_roles(): void
{
    if (get_option('harmony_crm_custom_roles_bootstrapped')) {
        return;
    }

    $defaults = [
        [
            'slug'        => HARMONY_CRM_ROLE_PREFIX . 'full',
            'name'        => __('Accès complet', 'default'),
            'is_system'   => false,
            'permissions' => [
                'dashboard'     => true,
                'organisations' => true,
                'contacts'      => true,
                'projects'      => true,
                'tasks'         => true,
                'agenda'        => true,
                'finances'      => true,
                'reports'       => true,
                'access'        => false,
                'manage_access' => false,
            ],
            'data_scope'   => 'all',
            'access_mode'  => 'read_write',
        ],
        [
            'slug'        => HARMONY_CRM_ROLE_PREFIX . 'sales',
            'name'        => __('Commercial', 'default'),
            'is_system'   => false,
            'permissions' => [
                'dashboard'     => true,
                'organisations' => true,
                'contacts'      => true,
                'projects'      => true,
                'tasks'         => true,
                'agenda'        => true,
                'finances'      => false,
                'reports'       => false,
                'access'        => false,
                'manage_access' => false,
            ],
            'data_scope'   => 'same_role',
            'access_mode'  => 'read_write',
        ],
    ];

    harmony_crm_save_stored_custom_roles($defaults);
    harmony_crm_sync_custom_roles_to_wp();
    update_option('harmony_crm_custom_roles_bootstrapped', 1, false);
}
add_action('init', 'harmony_crm_bootstrap_default_custom_roles', 8);

function harmony_crm_register_core_capabilities(): void
{
    $caps = array_values(harmony_crm_get_permission_cap_map());
    foreach (['administrator'] as $role_slug) {
        $role = get_role($role_slug);
        if ($role === null) {
            continue;
        }
        foreach (array_merge($caps, ['harmony_crm_edit']) as $cap) {
            $role->add_cap($cap);
        }
    }

    $editor_caps = [
        'harmony_crm_access',
        'harmony_crm_view_dashboard',
        'harmony_crm_view_organisations',
        'harmony_crm_view_contacts',
        'harmony_crm_view_projects',
        'harmony_crm_view_tasks',
        'harmony_crm_view_agenda',
        'harmony_crm_view_finances',
        'harmony_crm_view_reports',
    ];
    foreach (['editor', 'author'] as $role_slug) {
        $role = get_role($role_slug);
        if ($role === null) {
            continue;
        }
        foreach ($editor_caps as $cap) {
            $role->add_cap($cap);
        }
    }

    $author = get_role('author');
    if ($author !== null) {
        $author->remove_cap('harmony_crm_view_organisations');
    }

    harmony_crm_sync_custom_roles_to_wp();
}
add_action('init', 'harmony_crm_register_core_capabilities', 12);

function harmony_crm_current_user_can_use_app(): bool
{
    return is_user_logged_in()
        && (current_user_can('manage_options') || current_user_can('harmony_crm_access'));
}

function harmony_crm_user_has_custom_crm_role(?WP_User $user = null): bool
{
    $user = $user ?? wp_get_current_user();
    foreach ($user->roles as $role_slug) {
        if (str_starts_with((string) $role_slug, HARMONY_CRM_ROLE_PREFIX)) {
            return true;
        }
    }

    return false;
}

function harmony_crm_current_user_can_edit_crm(): bool
{
    if (!is_user_logged_in()) {
        return false;
    }

    if (current_user_can('manage_options') || current_user_can('harmony_crm_edit')) {
        return true;
    }

    if (!harmony_crm_user_has_custom_crm_role() && current_user_can('edit_posts')) {
        return true;
    }

    return false;
}

function harmony_crm_assert_crm_write_ajax_request(): void
{
    if (!harmony_crm_current_user_can_edit_crm()) {
        wp_send_json_error(['message' => __('Droits en lecture seule.', 'default')], 403);
    }
}

function harmony_crm_get_access_mode_payload_for_client(): array
{
    $can_edit = harmony_crm_current_user_can_edit_crm();
    $mode = $can_edit ? 'read_write' : 'read_only';

    $can_view_finances = harmony_crm_current_user_can_view('finances');

    return [
        'can_edit_crm'        => $can_edit,
        'access_mode'         => $mode,
        'access_mode_label'   => harmony_crm_get_access_mode_definitions()[$mode] ?? '',
        'can_view_finances'   => $can_view_finances,
        'finances_page_url'   => $can_view_finances && function_exists('harmony_crm_get_finances_page_url')
            ? harmony_crm_get_finances_page_url()
            : '',
    ];
}

/**
 * Compte éligible comme assignataire de tâche (rôle CRM ou éditeur classique).
 */
function harmony_crm_user_can_be_task_assignee(int|WP_User $user): bool
{
    if ($user instanceof WP_User) {
        $user_id = (int) $user->ID;
    } else {
        $user_id = $user;
        $user = get_user_by('id', $user_id);
    }

    if (!$user instanceof WP_User || $user_id <= 0) {
        return false;
    }

    return user_can($user, 'manage_options')
        || user_can($user, 'harmony_crm_access')
        || user_can($user, 'edit_posts');
}

/**
 * Accès à une section du CRM (lecture / navigation).
 */
function harmony_crm_current_user_can_view(string $module): bool
{
    if (!is_user_logged_in()) {
        return false;
    }

    if (current_user_can('manage_options')) {
        return true;
    }

    $module = sanitize_key($module);
    if ($module === 'tasks') {
        $module = 'tasks';
    }

    return current_user_can(harmony_crm_permission_to_cap($module));
}

function harmony_crm_nav_slug_to_permission(string $slug): string
{
    return match ($slug) {
        'dashboard'     => 'dashboard',
        'organisations' => 'organisations',
        'contacts'      => 'contacts',
        'projets'       => 'projects',
        'taches'        => 'tasks',
        'agenda'        => 'agenda',
        'tresorerie'    => 'finances',
        'rapports'      => 'reports',
        default         => sanitize_key($slug),
    };
}

/**
 * @return array<int, array{slug: string, label: string, icon: string}>
 */
function harmony_crm_get_app_nav_items_for_current_user(): array
{
    $items = [];
    foreach (harmony_crm_get_app_nav_items() as $item) {
        $permission = harmony_crm_nav_slug_to_permission($item['slug']);
        if (!harmony_crm_current_user_can_view($permission)) {
            continue;
        }
        $items[] = $item;
    }

    return $items;
}

function harmony_crm_get_first_accessible_nav_url(): string
{
    $items = harmony_crm_get_app_nav_items_for_current_user();
    if ($items === []) {
        return harmony_crm_get_login_page_url();
    }

    return harmony_crm_get_app_nav_url($items[0]['slug']);
}

/**
 * Garde d’accès pour un template de page CRM.
 */
function harmony_crm_require_view(string $module): void
{
    if (!is_user_logged_in()) {
        wp_safe_redirect(harmony_crm_get_login_page_url());
        exit;
    }

    if (!harmony_crm_current_user_can_use_app()) {
        wp_safe_redirect(harmony_crm_get_login_page_url());
        exit;
    }

    if (!harmony_crm_current_user_can_view($module)) {
        wp_safe_redirect(harmony_crm_get_first_accessible_nav_url());
        exit;
    }
}

function harmony_crm_role_to_json_row(array $role): array
{
    return [
        'slug'        => $role['slug'],
        'name'        => $role['name'],
        'permissions' => $role['permissions'],
        'data_scope'  => harmony_crm_normalize_data_scope((string) ($role['data_scope'] ?? 'self')),
        'access_mode' => harmony_crm_normalize_access_mode((string) ($role['access_mode'] ?? 'read_write')),
        'is_system'   => !empty($role['is_system']),
        'users_count' => (int) ($role['users_count'] ?? 0),
    ];
}

function harmony_crm_normalize_role_permissions_from_request(): array
{
    $defs = array_keys(harmony_crm_get_permission_definitions());
    $permissions = [];
    foreach ($defs as $key) {
        $permissions[$key] = isset($_POST['perm_' . $key])
            && filter_var(wp_unslash((string) $_POST['perm_' . $key]), FILTER_VALIDATE_BOOLEAN);
    }
    $permissions['manage_access'] = isset($_POST['perm_manage_access'])
        && filter_var(wp_unslash((string) $_POST['perm_manage_access']), FILTER_VALIDATE_BOOLEAN);
    if ($permissions['manage_access']) {
        $permissions['access'] = true;
    }

    return $permissions;
}

function harmony_crm_normalize_data_scope_from_request(): string
{
    $scope = isset($_POST['data_scope']) ? sanitize_key(wp_unslash((string) $_POST['data_scope'])) : 'self';

    return harmony_crm_normalize_data_scope($scope);
}

function harmony_crm_normalize_access_mode_from_request(): string
{
    $mode = isset($_POST['access_mode']) ? sanitize_key(wp_unslash((string) $_POST['access_mode'])) : 'read_write';

    return harmony_crm_normalize_access_mode($mode);
}

function harmony_crm_generate_custom_role_slug(string $name): string
{
    $base = sanitize_title($name);
    if ($base === '') {
        $base = 'role';
    }
    $slug = HARMONY_CRM_ROLE_PREFIX . $base;
    $suffix = 1;
    while (get_role($slug) !== null || harmony_crm_find_stored_role($slug) !== null) {
        $slug = HARMONY_CRM_ROLE_PREFIX . $base . '-' . (string) $suffix;
        ++$suffix;
    }

    return $slug;
}

/**
 * @return array<string, mixed>|null
 */
function harmony_crm_find_stored_role(string $slug): ?array
{
    foreach (harmony_crm_get_stored_custom_roles() as $role) {
        if ($role['slug'] === $slug) {
            return $role;
        }
    }

    return null;
}

function harmony_crm_ajax_list_crm_roles(): void
{
    harmony_crm_assert_access_manage_roles_ajax();

    wp_send_json_success([
        'roles'       => array_map('harmony_crm_role_to_json_row', harmony_crm_get_stored_custom_roles()),
        'permissions' => harmony_crm_get_permission_definitions(),
        'data_scopes'  => harmony_crm_get_data_scope_definitions(),
        'access_modes' => harmony_crm_get_access_mode_definitions(),
    ]);
}
add_action('wp_ajax_harmony_list_crm_roles', 'harmony_crm_ajax_list_crm_roles');

function harmony_crm_ajax_save_crm_role(): void
{
    harmony_crm_assert_access_manage_roles_ajax();

    $slug = isset($_POST['role_slug']) ? sanitize_key(wp_unslash((string) $_POST['role_slug'])) : '';
    $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash((string) $_POST['name'])) : '';
    $name = trim($name);
    $permissions = harmony_crm_normalize_role_permissions_from_request();

    if ($name === '') {
        wp_send_json_error(['message' => __('Nom du rôle obligatoire.', 'default')], 400);
    }

    $stored = get_option(HARMONY_CRM_OPTION_CUSTOM_ROLES, []);
    if (!is_array($stored)) {
        $stored = [];
    }
    $roles = [];
    foreach ($stored as $row) {
        if (!is_array($row)) {
            continue;
        }
        $roles[] = [
            'slug'        => sanitize_key((string) ($row['slug'] ?? '')),
            'name'        => (string) ($row['name'] ?? ''),
            'permissions' => is_array($row['permissions'] ?? null) ? $row['permissions'] : [],
            'data_scope'  => harmony_crm_normalize_data_scope((string) ($row['data_scope'] ?? 'self')),
            'access_mode' => harmony_crm_normalize_access_mode((string) ($row['access_mode'] ?? 'read_write')),
            'is_system'   => !empty($row['is_system']),
        ];
    }

    $data_scope = harmony_crm_normalize_data_scope_from_request();
    $access_mode = harmony_crm_normalize_access_mode_from_request();
    if (!empty($permissions['manage_access'])) {
        $access_mode = 'read_write';
    }
    $is_new = $slug === '';

    if ($is_new) {
        $slug = harmony_crm_generate_custom_role_slug($name);
        $roles[] = [
            'slug'        => $slug,
            'name'        => $name,
            'permissions' => $permissions,
            'data_scope'  => $data_scope,
            'access_mode' => $access_mode,
            'is_system'   => false,
        ];
    } else {
        $found = false;
        foreach ($roles as &$role) {
            if ($role['slug'] !== $slug) {
                continue;
            }
            if (!empty($role['is_system'])) {
                wp_send_json_error(['message' => __('Ce rôle système ne peut pas être modifié.', 'default')], 403);
            }
            $role['name'] = $name;
            $role['permissions'] = $permissions;
            $role['data_scope'] = $data_scope;
            $role['access_mode'] = $access_mode;
            $found = true;
            break;
        }
        unset($role);
        if (!$found) {
            wp_send_json_error(['message' => __('Rôle introuvable.', 'default')], 404);
        }
    }

    harmony_crm_save_stored_custom_roles($roles);
    harmony_crm_sync_custom_roles_to_wp();

    $saved = harmony_crm_find_stored_role($slug);
    if ($saved === null) {
        wp_send_json_error(['message' => __('Enregistrement impossible.', 'default')], 500);
    }

    wp_send_json_success([
        'role'    => harmony_crm_role_to_json_row(array_merge($saved, ['users_count' => harmony_crm_count_users_with_role($slug)])),
        'message' => $is_new ? __('Rôle créé.', 'default') : __('Rôle enregistré.', 'default'),
    ]);
}
add_action('wp_ajax_harmony_save_crm_role', 'harmony_crm_ajax_save_crm_role');

function harmony_crm_ajax_delete_crm_role(): void
{
    harmony_crm_assert_access_manage_roles_ajax();

    $slug = isset($_POST['role_slug']) ? sanitize_key(wp_unslash((string) $_POST['role_slug'])) : '';
    if ($slug === '' || !str_starts_with($slug, HARMONY_CRM_ROLE_PREFIX)) {
        wp_send_json_error(['message' => __('Rôle invalide.', 'default')], 400);
    }

    $target = harmony_crm_find_stored_role($slug);
    if ($target === null) {
        wp_send_json_error(['message' => __('Rôle introuvable.', 'default')], 404);
    }

    if (!empty($target['is_system'])) {
        wp_send_json_error(['message' => __('Ce rôle ne peut pas être supprimé.', 'default')], 403);
    }

    $users_count = harmony_crm_count_users_with_role($slug);
    if ($users_count > 0) {
        wp_send_json_error([
            'message' => sprintf(
                /* translators: %d: user count */
                __('Ce rôle est attribué à %d utilisateur(s). Réassignez-les avant suppression.', 'default'),
                $users_count
            ),
        ], 400);
    }

    $stored = get_option(HARMONY_CRM_OPTION_CUSTOM_ROLES, []);
    if (!is_array($stored)) {
        $stored = [];
    }
    $roles = [];
    foreach ($stored as $row) {
        if (!is_array($row)) {
            continue;
        }
        $row_slug = sanitize_key((string) ($row['slug'] ?? ''));
        if ($row_slug === $slug) {
            continue;
        }
        $roles[] = [
            'slug'        => $row_slug,
            'name'        => (string) ($row['name'] ?? ''),
            'permissions' => is_array($row['permissions'] ?? null) ? $row['permissions'] : [],
            'data_scope'  => harmony_crm_normalize_data_scope((string) ($row['data_scope'] ?? 'self')),
            'access_mode' => harmony_crm_normalize_access_mode((string) ($row['access_mode'] ?? 'read_write')),
            'is_system'   => !empty($row['is_system']),
        ];
    }
    harmony_crm_save_stored_custom_roles($roles);
    harmony_crm_sync_custom_roles_to_wp();

    wp_send_json_success([
        'deleted' => true,
        'slug'    => $slug,
        'message' => __('Rôle supprimé.', 'default'),
    ]);
}
add_action('wp_ajax_harmony_delete_crm_role', 'harmony_crm_ajax_delete_crm_role');