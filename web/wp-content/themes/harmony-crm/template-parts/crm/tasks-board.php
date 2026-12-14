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

    <div class="crm-modal tasks-board__create-modal" data-tasks-create-modal hidden>
        <div class="crm-modal__backdrop" data-tasks-create-close tabindex="-1" aria-hidden="true"></div>
        <div
            class="crm-modal__dialog tasks-board__create-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="tasks-create-modal-title"
        >
            <h2 class="crm-modal__title" id="tasks-create-modal-title" data-tasks-modal-title>
                <?php esc_html_e('Nouvelle tâche', 'default'); ?>
            </h2>
            <p class="crm-field tasks-board__create-contact-field">
                <label class="crm-field__label" for="tasks-create-contact-input">
                    <?php esc_html_e('Contact', 'default'); ?>
                    <span class="tasks-board__create-contact-optional"><?php esc_html_e('(optionnel)', 'default'); ?></span>
                </label>
                <div class="tasks-board__contact-combobox" data-tasks-create-contact-combobox>
                    <input type="hidden" name="contact_id" value="" data-tasks-create-contact>
                    <input
                        class="crm-field__input tasks-board__contact-combobox-input"
                        type="text"
                        id="tasks-create-contact-input"
                        role="combobox"
                        aria-autocomplete="list"
                        aria-expanded="false"
                        aria-controls="tasks-create-contact-listbox"
                        autocomplete="off"
                        placeholder="<?php esc_attr_e('Rechercher un contact…', 'default'); ?>"
                        data-tasks-create-contact-input
                        data-placeholder="<?php esc_attr_e('Rechercher un contact…', 'default'); ?>"
                    >
                    <ul
                        id="tasks-create-contact-listbox"
                        class="tasks-board__contact-combobox-list"
                        role="listbox"
                        data-tasks-create-contact-listbox
                        hidden
                    ></ul>
                </div>
            </p>
            <div class="contact-tasks__list contact-tasks__list--modal" data-tasks-create-task-host></div>
            <p class="tasks-board__create-error" data-tasks-create-error hidden role="alert"></p>
            <div class="crm-modal__actions">
                <button
                    type="button"
                    class="crm-modal__btn crm-modal__btn--ghost crm-modal__btn--danger tasks-board__task-modal-delete"
                    data-tasks-create-delete
                    hidden
                >
                    <?php esc_html_e('Supprimer', 'default'); ?>
                </button>
                <span class="crm-modal__actions-spacer" aria-hidden="true"></span>
                <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-tasks-create-close>
                    <?php esc_html_e('Annuler', 'default'); ?>
                </button>
                <button type="button" class="crm-modal__btn crm-modal__btn--primary" data-tasks-create-submit>
                    <?php esc_html_e('Créer la tâche', 'default'); ?>
                </button>
            </div>
        </div>
    </div>

    <template data-tasks-create-task-template>
        <article class="contact-task tasks-board__create-task" data-tasks-create-task>
            <input type="hidden" data-task-id value="">
            <header class="contact-task__header">
                <label class="contact-task__check-wrap">
                    <input type="checkbox" class="contact-task__check" data-task-done>
                    <span class="contact-task__check-ui" aria-hidden="true"></span>
                    <span class="screen-reader-text"><?php esc_html_e('Marquer comme terminée', 'default'); ?></span>
                </label>
                <input
                    type="text"
                    class="crm-field__input contact-task__title"
                    data-task-title
                    maxlength="200"
                    placeholder="<?php esc_attr_e('Intitulé de la tâche', 'default'); ?>"
                >
            </header>
            <div class="contact-task__grid">
                <p class="crm-field">
                    <span class="crm-field__label"><?php esc_html_e('Échéance', 'default'); ?></span>
                    <input type="date" class="crm-field__input" data-task-due>
                </p>
                <p class="crm-field">
                    <span class="crm-field__label"><?php esc_html_e('Assigné à', 'default'); ?></span>
                    <select class="crm-field__input crm-field__select" data-task-assignee></select>
                </p>
            </div>
            <p class="crm-field crm-field--full">
                <span class="crm-field__label"><?php esc_html_e('Commentaire', 'default'); ?></span>
                <textarea
                    class="crm-field__textarea contact-task__comment"
                    data-task-comment
                    rows="3"
                    maxlength="2000"
                    placeholder="<?php esc_attr_e('Détails, contexte, résultat attendu…', 'default'); ?>"
                ></textarea>
            </p>
        </article>
    </template>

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