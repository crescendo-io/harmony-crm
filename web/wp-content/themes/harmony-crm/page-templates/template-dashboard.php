<?php
/**
 * Template Name: Dashboard
 */

declare(strict_types=1);

if (!is_user_logged_in()) {
    wp_safe_redirect(harmony_crm_get_login_page_url());
    exit;
}

get_header('crm');
?>

<main class="crm-page dashboard" id="main">
    <header class="crm-page__header">
        <h1 class="crm-page__title"><?php esc_html_e('Tableau de bord', 'default'); ?></h1>
        <p class="crm-page__subtitle">
            <?php
            $user = wp_get_current_user();
            printf(
                /* translators: %s: display name */
                esc_html__('Bienvenue, %s', 'default'),
                esc_html($user->display_name ?: $user->user_login)
            );
            ?>
        </p>
    </header>

    <div class="crm-page__content">
        <p><?php esc_html_e('Vue d’ensemble — indicateurs et activité récents à venir.', 'default'); ?></p>
    </div>
</main>

<?php
get_footer('crm');