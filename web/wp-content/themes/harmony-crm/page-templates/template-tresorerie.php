<?php
/**
 * Template Name: Trésorerie
 */

declare(strict_types=1);

harmony_crm_require_view('finances');

get_header('crm');
?>

<main class="crm-page tresorerie finances-page" id="main">
    <header class="crm-page__header">
        <h1 class="crm-page__title"><?php esc_html_e('Trésorerie', 'default'); ?></h1>
        <p class="crm-page__subtitle">
            <?php esc_html_e('Pilotage financier — devis, factures et encaissements.', 'default'); ?>
        </p>
    </header>

    <?php get_template_part('template-parts/crm/finances-board'); ?>
</main>

<?php
get_footer('crm');