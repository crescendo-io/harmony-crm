<?php
/**
 * Template Name: Organisations
 */

declare(strict_types=1);

harmony_crm_require_view('organisations');

get_header('crm');
?>

<main class="crm-page organizations-page" id="main">
    <header class="crm-page__header">
        <h1 class="crm-page__title"><?php esc_html_e('Organisations', 'default'); ?></h1>
        <p class="crm-page__subtitle"><?php esc_html_e('Entreprises avec lesquelles vous avez eu au moins un échange e-mail bilatéral (import Gmail).', 'default'); ?></p>
    </header>

    <?php get_template_part('template-parts/crm/organizations-board'); ?>
</main>

<?php
get_footer('crm');