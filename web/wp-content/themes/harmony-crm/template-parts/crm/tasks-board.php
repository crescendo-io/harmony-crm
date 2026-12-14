<?php

declare(strict_types=1);

$contacts_url = harmony_crm_get_contacts_page_url();
$agenda_url = harmony_crm_get_agenda_page_url();
$today = gmdate('Y-m-d');
?>

<div
    class="tasks-board"
    data-module="tasksBoard"
    data-contacts-url="<?php echo esc_url($contacts_url); ?>"
    data-agenda-url="<?php echo esc_url($agenda_url); ?>"
    data-today="<?php echo esc_attr($today); ?>"
    role="region"
    aria-label="<?php esc_attr_e('Liste des tâches', 'default'); ?>"
>
    <header class="tasks-board__toolbar">
        <div class="tasks-board__summary">
            <p class="tasks-board__count" data-tasks-count>—</p>
            <div class="tasks-board__chips" data-tasks-summary aria-live="polite"></div>
        </div>
        <div class="tasks-board__actions">
            <div
                class="tasks-board__filters-row"
                role="group"
                aria-label="<?php esc_attr_e('Filtres des tâches', 'default'); ?>"
            >
                <label class="tasks-board__filter">
                    <input type="checkbox" value="1" data-tasks-mine-only>
                    <span><?php esc_html_e('Mes tâches', 'default'); ?></span>
                </label>
                <label class="tasks-board__filter">
                    <input type="checkbox" value="1" data-tasks-hide-done checked>
                    <span><?php esc_html_e('Masquer terminées', 'default'); ?></span>
                </label>
            </div>
            <div class="tasks-board__tools">
                <div class="tasks-board__user-filter-field">
                    <select
                        class="tasks-board__user-filter"
                        name="assignee_filter"
                        aria-label="<?php esc_attr_e('Filtrer par utilisateur', 'default'); ?>"
                        data-tasks-user-filter
                    >
                        <option value=""><?php esc_html_e('Tous les utilisateurs', 'default'); ?></option>
                    </select>
                </div>
                <button type="button" class="crm-modal__btn crm-modal__btn--primary tasks-board__create-open" data-tasks-create-open>
                    <?php esc_html_e('Nouvelle tâche', 'default'); ?>
                </button>
                <a class="crm-modal__btn crm-modal__btn--ghost tasks-board__agenda-link" href="<?php echo esc_url($agenda_url); ?>">
                    <?php esc_html_e('Voir l’agenda', 'default'); ?>
                </a>
            </div>
        </div>
        <p class="tasks-board__status" data-tasks-status hidden role="status"></p>
    </header>

    <div class="tasks-board__panel">
        <table class="tasks-board__table" data-tasks-table>
            <thead>
                <tr>
                    <th scope="col"><?php esc_html_e('Tâche', 'default'); ?></th>
                    <th scope="col"><?php esc_html_e('Échéance', 'default'); ?></th>
                    <th scope="col"><?php esc_html_e('Contact', 'default'); ?></th>
                    <th scope="col"><?php esc_html_e('Assigné à', 'default'); ?></th>
                    <th scope="col"><?php esc_html_e('Étape', 'default'); ?></th>
                    <th scope="col"><?php esc_html_e('Statut', 'default'); ?></th>
                </tr>
            </thead>
            <tbody data-tasks-tbody>
                <tr data-tasks-loading-row>
                    <td colspan="6" class="tasks-board__empty">
                        <?php esc_html_e('Chargement des tâches…', 'default'); ?>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <?php get_template_part('template-parts/crm/tasks-task-modal'); ?>

    <div class="crm-modal tasks-board__comment-modal" data-tasks-comment-modal hidden>
        <div class="crm-modal__backdrop" data-tasks-comment-close tabindex="-1" aria-hidden="true"></div>
        <div
            class="crm-modal__dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="tasks-comment-modal-title"
        >
            <h2 class="crm-modal__title" id="tasks-comment-modal-title">
                <?php esc_html_e('Commentaire de la tâche', 'default'); ?>
            </h2>
            <p class="tasks-board__comment-modal-task" data-tasks-comment-task-label></p>
            <label class="crm-field">
                <span class="crm-field__label"><?php esc_html_e('Notes', 'default'); ?></span>
                <textarea
                    class="crm-field__textarea"
                    data-tasks-comment-text
                    rows="5"
                    maxlength="2000"
                    placeholder="<?php esc_attr_e('Détails, contexte, résultat attendu…', 'default'); ?>"
                ></textarea>
            </label>
            <div class="crm-modal__actions">
                <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-tasks-comment-close>
                    <?php esc_html_e('Annuler', 'default'); ?>
                </button>
                <button type="button" class="crm-modal__btn crm-modal__btn--primary" data-tasks-comment-save>
                    <?php esc_html_e('Enregistrer', 'default'); ?>
                </button>
            </div>
        </div>
    </div>
</div>