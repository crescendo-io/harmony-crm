<?php
/**
 * Template Name: Dashboard
 */

declare(strict_types=1);

harmony_crm_require_view('dashboard');

get_header('crm');
?>

<main class="crm-page dashboard-page" id="main">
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
        <?php get_template_part('template-parts/crm/dashboard-board'); ?>
    </div>
</main>

<?php
get_footer('crm');