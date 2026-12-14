<?php
/**
 * Template Name: Droits et accès
 */

declare(strict_types=1);

harmony_crm_require_view('access');

if (!harmony_crm_current_user_can_manage_access()) {
    wp_safe_redirect(harmony_crm_get_first_accessible_nav_url());
    exit;
}

get_header('crm');
?>

<main class="crm-page access-page" id="main" data-module="accessBoard">
    <header class="crm-page__header">
        <h1 class="crm-page__title"><?php esc_html_e('Droits et accès', 'default'); ?></h1>
        <p class="crm-page__subtitle">
            <?php esc_html_e('Gérez les permissions et les accès des utilisateurs au CRM.', 'default'); ?>
        </p>
    </header>

    <?php
    get_template_part('template-parts/crm/access-roles-panel');
    get_template_part('template-parts/crm/access-users-panel');
    ?>
</main>

<?php
get_footer('crm');