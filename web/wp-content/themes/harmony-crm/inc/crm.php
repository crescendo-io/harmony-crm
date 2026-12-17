<?php

declare(strict_types=1);

/**
 * Entrées de navigation de l’application CRM.
 *
 * @return array<int, array{slug: string, label: string, icon: string}>
 */
function harmony_crm_get_app_nav_items(): array
{
    return [
        [
            'slug'  => 'dashboard',
            'label' => __('Tableau de bord', 'default'),
            'icon'  => 'dashboard',
        ],
        [
            'slug'  => 'organisations',
            'label' => __('Organisations', 'default'),
            'icon'  => 'organizations',
        ],
        [
            'slug'  => 'contacts',
            'label' => __('Contacts', 'default'),
            'icon'  => 'contacts',
        ],
        [
            'slug'  => 'projets',
            'label' => __('Projets', 'default'),
            'icon'  => 'projects',
        ],
        [
            'slug'  => 'taches',
            'label' => __('Tâches', 'default'),
            'icon'  => 'tasks',
        ],
        [
            'slug'  => 'agenda',
            'label' => __('Agenda', 'default'),
            'icon'  => 'calendar',
        ],
        [
            'slug'  => 'tresorerie',
            'label' => __('Trésorerie', 'default'),
            'icon'  => 'finances',
        ],
        [
            'slug'  => 'rapports',
            'label' => __('Rapports', 'default'),
            'icon'  => 'reports',
        ],
    ];
}

/**
 * URL d’une entrée de navigation.
 */
function harmony_crm_get_app_nav_url(string $slug): string
{
    if ($slug === 'dashboard') {
        $url = harmony_crm_get_dashboard_page_url();
        return $url !== admin_url() ? $url : home_url('/dashboard/');
    }

    if ($slug === 'organisations') {
        $url = harmony_crm_get_organizations_page_url();
        if ($url !== '' && $url !== admin_url()) {
            return $url;
        }
    }

    if ($slug === 'agenda') {
        return harmony_crm_get_agenda_page_url();
    }

    if ($slug === 'taches') {
        return harmony_crm_get_tasks_page_url();
    }

    if ($slug === 'projets') {
        return harmony_crm_get_projects_page_url();
    }

    if ($slug === 'tresorerie') {
        return harmony_crm_get_finances_page_url();
    }

    $page = get_page_by_path($slug);
    if ($page instanceof WP_Post && $page->post_status === 'publish') {
        return (string) get_permalink($page);
    }

    return home_url('/' . $slug . '/');
}

/**
 * Indique si une entrée de navigation est active.
 */
function harmony_crm_is_app_nav_active(string $slug): bool
{
    if ($slug === 'dashboard') {
        return is_page_template(HARMONY_CRM_TEMPLATE_DASHBOARD) || is_page('dashboard');
    }

    if ($slug === 'contacts') {
        return is_page_template('page-templates/template-contacts.php') || is_page('contacts');
    }

    if ($slug === 'projets') {
        return is_page_template(HARMONY_CRM_TEMPLATE_PROJECTS) || is_page('projets');
    }

    if ($slug === 'organisations') {
        return is_page_template(HARMONY_CRM_TEMPLATE_ORGANIZATIONS) || is_page('organisations');
    }

    if ($slug === 'agenda') {
        return is_page_template(HARMONY_CRM_TEMPLATE_AGENDA) || is_page('agenda');
    }

    if ($slug === 'taches') {
        return is_page_template(HARMONY_CRM_TEMPLATE_TASKS) || is_page('taches');
    }

    if ($slug === 'tresorerie') {
        return is_page_template(HARMONY_CRM_TEMPLATE_FINANCES) || is_page('tresorerie');
    }

    return is_page($slug);
}

/**
 * Crée la page Trésorerie si elle n’existe pas encore (une fois).
 */
function harmony_crm_bootstrap_finances_page(): void
{
    if (get_option('harmony_crm_finances_page_ready')) {
        return;
    }

    if (!defined('HARMONY_CRM_TEMPLATE_FINANCES')) {
        return;
    }

    $existing_url = harmony_crm_get_page_url_by_template(HARMONY_CRM_TEMPLATE_FINANCES);
    if ($existing_url !== '') {
        update_option('harmony_crm_finances_page_ready', 1, false);

        return;
    }

    $page = get_page_by_path('tresorerie');
    if ($page instanceof WP_Post) {
        update_post_meta($page->ID, '_wp_page_template', HARMONY_CRM_TEMPLATE_FINANCES);
        update_option('harmony_crm_finances_page_ready', 1, false);

        return;
    }

    wp_insert_post([
        'post_title'  => __('Trésorerie', 'default'),
        'post_name'   => 'tresorerie',
        'post_status' => 'publish',
        'post_type'   => 'page',
        'meta_input'  => [
            '_wp_page_template' => HARMONY_CRM_TEMPLATE_FINANCES,
        ],
    ]);

    update_option('harmony_crm_finances_page_ready', 1, false);
}

function harmony_crm_migrate_finances_permission_for_full_role(): void
{
    if (get_option('harmony_crm_finances_permission_migrated')) {
        return;
    }

    $stored = get_option(HARMONY_CRM_OPTION_CUSTOM_ROLES, []);
    if (!is_array($stored) || $stored === []) {
        update_option('harmony_crm_finances_permission_migrated', 1, false);

        return;
    }

    $changed = false;
    foreach ($stored as &$row) {
        if (!is_array($row)) {
            continue;
        }
        if ((string) ($row['slug'] ?? '') !== HARMONY_CRM_ROLE_PREFIX . 'full') {
            continue;
        }
        if (!is_array($row['permissions'] ?? null)) {
            $row['permissions'] = [];
        }
        if (!empty($row['permissions']['finances'])) {
            continue;
        }
        $row['permissions']['finances'] = true;
        $changed = true;
    }
    unset($row);

    if ($changed) {
        update_option(HARMONY_CRM_OPTION_CUSTOM_ROLES, $stored, false);
        if (function_exists('harmony_crm_sync_custom_roles_to_wp')) {
            harmony_crm_sync_custom_roles_to_wp();
        }
    }

    update_option('harmony_crm_finances_permission_migrated', 1, false);
}

function harmony_crm_bootstrap_finances_module(): void
{
    harmony_crm_bootstrap_finances_page();
    harmony_crm_migrate_finances_permission_for_full_role();
}
add_action('init', 'harmony_crm_bootstrap_finances_module', 20);

/**
 * Initiales affichées dans l’avatar utilisateur.
 */
function harmony_crm_get_user_initials(?WP_User $user = null): string
{
    if ($user === null) {
        $user = wp_get_current_user();
    }

    $source = trim($user->first_name . ' ' . $user->last_name);
    if ($source === '') {
        $source = (string) $user->display_name;
    }
    if ($source === '') {
        $source = (string) $user->user_login;
    }

    $parts = preg_split('/\s+/', $source) ?: [];
    $initials = '';

    foreach (array_slice($parts, 0, 2) as $part) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }

    if ($initials === '') {
        $initials = mb_strtoupper(mb_substr($source, 0, 2));
    }

    return $initials;
}