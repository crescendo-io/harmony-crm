<?php

declare(strict_types=1);

const HARMONY_CRM_TEMPLATE_LOGIN = 'page-templates/template-login.php';
const HARMONY_CRM_TEMPLATE_DASHBOARD = 'page-templates/template-dashboard.php';
const HARMONY_CRM_TEMPLATE_CONTACTS = 'page-templates/template-contacts.php';
const HARMONY_CRM_TEMPLATE_ORGANIZATIONS = 'page-templates/template-organisations.php';
const HARMONY_CRM_TEMPLATE_AGENDA = 'page-templates/template-agenda.php';
const HARMONY_CRM_TEMPLATE_TASKS = 'page-templates/template-taches.php';
const HARMONY_CRM_TEMPLATE_ACCESS = 'page-templates/template-droits-acces.php';
const HARMONY_CRM_TEMPLATE_FINANCES = 'page-templates/template-tresorerie.php';
const HARMONY_CRM_TEMPLATE_PROJECTS = 'page-templates/template-projets.php';

/**
 * Page publiée qui utilise un template de page donné.
 */
function harmony_crm_get_page_url_by_template(string $template): string
{
    $pages = get_pages([
        'meta_key'   => '_wp_page_template',
        'meta_value' => $template,
        'number'     => 1,
        'post_status'=> 'publish',
    ]);

    if (!empty($pages)) {
        return (string) get_permalink($pages[0]->ID);
    }

    return '';
}

/**
 * URL de la page de connexion.
 */
function harmony_crm_get_login_page_url(): string
{
    $url = harmony_crm_get_page_url_by_template(HARMONY_CRM_TEMPLATE_LOGIN);

    if ($url !== '') {
        return $url;
    }

    return wp_login_url();
}

/**
 * URL de la page dashboard.
 */
function harmony_crm_get_dashboard_page_url(): string
{
    $url = harmony_crm_get_page_url_by_template(HARMONY_CRM_TEMPLATE_DASHBOARD);

    if ($url !== '') {
        return $url;
    }

    $page = get_page_by_path('dashboard');
    if ($page instanceof WP_Post && $page->post_status === 'publish') {
        return (string) get_permalink($page);
    }

    return admin_url();
}

/**
 * URL de la page contacts (pipeline).
 */
function harmony_crm_get_contacts_page_url(): string
{
    $url = harmony_crm_get_page_url_by_template(HARMONY_CRM_TEMPLATE_CONTACTS);

    if ($url !== '') {
        return $url;
    }

    $page = get_page_by_path('contacts');
    if ($page instanceof WP_Post && $page->post_status === 'publish') {
        return (string) get_permalink($page);
    }

    return harmony_crm_get_dashboard_page_url();
}

/**
 * URL de la page organisations (entreprises).
 */
function harmony_crm_get_organizations_page_url(): string
{
    $url = harmony_crm_get_page_url_by_template(HARMONY_CRM_TEMPLATE_ORGANIZATIONS);

    if ($url !== '') {
        return $url;
    }

    $page = get_page_by_path('organisations');
    if ($page instanceof WP_Post && $page->post_status === 'publish') {
        return (string) get_permalink($page);
    }

    return home_url('/organisations/');
}

/**
 * URL de la page agenda.
 */
function harmony_crm_get_agenda_page_url(): string
{
    $url = harmony_crm_get_page_url_by_template(HARMONY_CRM_TEMPLATE_AGENDA);

    if ($url !== '') {
        return $url;
    }

    $page = get_page_by_path('agenda');
    if ($page instanceof WP_Post && $page->post_status === 'publish') {
        return (string) get_permalink($page);
    }

    return home_url('/agenda/');
}

/**
 * URL de la page tâches.
 */
function harmony_crm_get_tasks_page_url(): string
{
    $url = harmony_crm_get_page_url_by_template(HARMONY_CRM_TEMPLATE_TASKS);

    if ($url !== '') {
        return $url;
    }

    $page = get_page_by_path('taches');
    if ($page instanceof WP_Post && $page->post_status === 'publish') {
        return (string) get_permalink($page);
    }

    return home_url('/taches/');
}

/**
 * URL de la page trésorerie (pilotage financier).
 */
function harmony_crm_get_finances_page_url(): string
{
    $url = harmony_crm_get_page_url_by_template(HARMONY_CRM_TEMPLATE_FINANCES);

    if ($url !== '') {
        return $url;
    }

    $page = get_page_by_path('tresorerie');
    if ($page instanceof WP_Post && $page->post_status === 'publish') {
        return (string) get_permalink($page);
    }

    return home_url('/tresorerie/');
}

/**
 * URL de la page droits et accès (administrateurs).
 */
function harmony_crm_get_access_page_url(): string
{
    $url = harmony_crm_get_page_url_by_template(HARMONY_CRM_TEMPLATE_ACCESS);

    if ($url !== '') {
        return $url;
    }

    $page = get_page_by_path('droits-et-acces');
    if ($page instanceof WP_Post && $page->post_status === 'publish') {
        return (string) get_permalink($page);
    }

    return home_url('/droits-et-acces/');
}

/**
 * Accès réservé aux administrateurs WordPress (manage_options).
 */
function harmony_crm_current_user_can_manage_access(): bool
{
    return is_user_logged_in()
        && (current_user_can('manage_options') || current_user_can('harmony_crm_manage_access'));
}

/**
 * Contextes exclus du pare-feu front (admin, ajax, wp-login.php…).
 */
function harmony_crm_bypass_access_gate(): bool
{
    return is_admin() || wp_doing_ajax() || wp_doing_cron() || is_login_page();
}

/**
 * Connexion = page d’arrivée ; dashboard si session active.
 */
function harmony_crm_access_routing(): void
{
    if (harmony_crm_bypass_access_gate()) {
        return;
    }

    $login_url = harmony_crm_get_login_page_url();
    $dashboard_url = harmony_crm_get_dashboard_page_url();
    $on_login = is_page_template(HARMONY_CRM_TEMPLATE_LOGIN);

    if (!is_user_logged_in()) {
        if ($on_login || $login_url === '') {
            return;
        }

        wp_safe_redirect($login_url);
        exit;
    }

    if (!harmony_crm_current_user_can_use_app()) {
        if ($on_login) {
            return;
        }
        wp_logout();
        wp_safe_redirect(add_query_arg('login', 'no_access', $login_url));
        exit;
    }

    if ($on_login || is_front_page()) {
        wp_safe_redirect(harmony_crm_get_first_accessible_nav_url());
        exit;
    }
}
add_action('template_redirect', 'harmony_crm_access_routing', 1);

/**
 * Renvoie les erreurs de connexion vers la page dédiée.
 */
function harmony_crm_login_failed_redirect(): void
{
    $login_page = harmony_crm_get_login_page_url();
    $referrer = wp_get_referer();

    if ($referrer && $login_page && str_starts_with($referrer, $login_page)) {
        wp_safe_redirect(add_query_arg('login', 'failed', $referrer));
        exit;
    }

    if ($login_page && $login_page !== wp_login_url()) {
        wp_safe_redirect(add_query_arg('login', 'failed', $login_page));
        exit;
    }
}
add_action('wp_login_failed', 'harmony_crm_login_failed_redirect');

/**
 * Redirection après connexion réussie.
 *
 * @param string $redirect_to URL par défaut.
 * @param string $requested_redirect_to Redirection demandée.
 * @param WP_User|WP_Error $user Utilisateur ou erreur.
 */
function harmony_crm_login_redirect(string $redirect_to, string $requested_redirect_to, $user): string
{
    if (is_wp_error($user)) {
        return $redirect_to;
    }

    if ($requested_redirect_to !== '' && wp_validate_redirect($requested_redirect_to, false)) {
        return $requested_redirect_to;
    }

    return harmony_crm_get_first_accessible_nav_url();
}
add_filter('login_redirect', 'harmony_crm_login_redirect', 10, 3);

/**
 * Redirection après déconnexion vers la page de connexion.
 */
function harmony_crm_logout_redirect(string $redirect_to, string $requested_redirect_to, WP_User $user): string
{
    unset($requested_redirect_to, $user);

    $login_url = harmony_crm_get_login_page_url();
    return $login_url !== '' ? $login_url : $redirect_to;
}
add_filter('logout_redirect', 'harmony_crm_logout_redirect', 10, 3);