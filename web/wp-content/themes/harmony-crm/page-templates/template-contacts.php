<?php
/**
 * Template Name: Contacts
 */

declare(strict_types=1);

if (!is_user_logged_in()) {
    wp_safe_redirect(harmony_crm_get_login_page_url());
    exit;
}

get_header('crm');
?>

<main class="crm-page contacts-page" id="main">
    <header class="crm-page__header">
        <h1 class="crm-page__title"><?php esc_html_e('Contacts', 'default'); ?></h1>
        <p class="crm-page__subtitle"><?php esc_html_e('Suivez vos opportunités par étape commerciale.', 'default'); ?></p>
    </header>

    <?php get_template_part('template-parts/crm/contacts-board'); ?>
</main>

<?php
get_footer('crm');