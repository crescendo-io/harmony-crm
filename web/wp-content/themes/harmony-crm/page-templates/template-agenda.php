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

    <?php
    $contacts_url = harmony_crm_get_contacts_page_url();
    $today = gmdate('Y-m-d');
    ?>
    <div
        class="tasks-board tasks-board--modal-host"
        data-module="tasksBoard"
        data-tasks-modal-only
        data-tasks-modal-host
        hidden
        aria-hidden="true"
        data-contacts-url="<?php echo esc_url($contacts_url); ?>"
        data-today="<?php echo esc_attr($today); ?>"
    >
        <?php
        $modal_id_suffix = '-agenda';
        get_template_part('template-parts/crm/tasks-task-modal');
        ?>
    </div>
</main>

<?php
get_footer('crm');