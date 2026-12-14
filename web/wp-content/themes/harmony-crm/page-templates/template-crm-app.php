<?php
/**
 * Template Name: Application CRM
 */

declare(strict_types=1);

if (!is_user_logged_in()) {
    wp_safe_redirect(harmony_crm_get_login_page_url());
    exit;
}

get_header('crm');
?>

<main class="crm-page" id="main">
    <header class="crm-page__header">
        <h1 class="crm-page__title"><?php the_title(); ?></h1>
    </header>
    <div class="crm-page__content entry-content">
        <?php
        while (have_posts()) :
            the_post();
            the_content();
        endwhile;
        ?>
    </div>
</main>

<?php
get_footer('crm');