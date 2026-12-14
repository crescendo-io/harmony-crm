<?php
/**
 * Template Name: Agenda
 */

declare(strict_types=1);

if (!is_user_logged_in()) {
    wp_safe_redirect(harmony_crm_get_login_page_url());
    exit;
}

get_header('crm');
?>

<main class="crm-page agenda-page" id="main">
    <header class="crm-page__header">
        <h1 class="crm-page__title"><?php esc_html_e('Agenda', 'default'); ?></h1>
        <p class="crm-page__subtitle"><?php esc_html_e('Tâches des contacts positionnées sur leur date d’échéance.', 'default'); ?></p>
    </header>

    <?php get_template_part('template-parts/crm/agenda-board'); ?>
</main>

<?php
get_footer('crm');