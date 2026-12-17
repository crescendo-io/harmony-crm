<?php
/**
 * Template Name: Projets
 */

declare(strict_types=1);

harmony_crm_require_view('projects');

get_header('crm');
?>

<main class="crm-page contacts-page projects-page" id="main">
    <header class="crm-page__header">
        <h1 class="crm-page__title"><?php esc_html_e('Projets', 'default'); ?></h1>
        <p class="crm-page__subtitle"><?php esc_html_e('Suivez l’avancement de vos projets par étape.', 'default'); ?></p>
    </header>

    <?php get_template_part('template-parts/crm/projects-board'); ?>
</main>

<?php
get_footer('crm');