<?php

declare(strict_types=1);

$modal_id_suffix = isset($modal_id_suffix) ? (string) $modal_id_suffix : '';
$contact_input_id = 'tasks-create-contact-input' . $modal_id_suffix;
$listbox_id = 'tasks-create-contact-listbox' . $modal_id_suffix;
$modal_title_id = 'tasks-create-modal-title' . $modal_id_suffix;
?>
<div class="crm-modal tasks-board__create-modal" data-tasks-create-modal hidden>
    <div class="crm-modal__backdrop" data-tasks-create-close tabindex="-1" aria-hidden="true"></div>
    <div
        class="crm-modal__dialog tasks-board__create-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="<?php echo esc_attr($modal_title_id); ?>"
    >
        <h2 class="crm-modal__title" id="<?php echo esc_attr($modal_title_id); ?>" data-tasks-modal-title>
            <?php esc_html_e('Nouvelle tâche', 'default'); ?>
        </h2>
        <p class="crm-field tasks-board__create-contact-field">
            <label class="crm-field__label" for="<?php echo esc_attr($contact_input_id); ?>">
                <?php esc_html_e('Contact', 'default'); ?>
                <span class="tasks-board__create-contact-optional"><?php esc_html_e('(optionnel)', 'default'); ?></span>
            </label>
            <div class="tasks-board__contact-combobox" data-tasks-create-contact-combobox>
                <input type="hidden" name="contact_id" value="" data-tasks-create-contact>
                <input
                    class="crm-field__input tasks-board__contact-combobox-input"
                    type="text"
                    id="<?php echo esc_attr($contact_input_id); ?>"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-expanded="false"
                    aria-controls="<?php echo esc_attr($listbox_id); ?>"
                    autocomplete="off"
                    placeholder="<?php esc_attr_e('Rechercher un contact…', 'default'); ?>"
                    data-tasks-create-contact-input
                    data-placeholder="<?php esc_attr_e('Rechercher un contact…', 'default'); ?>"
                >
                <ul
                    id="<?php echo esc_attr($listbox_id); ?>"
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
        <header class="contact-task__header contact-task__header--modal">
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
            <p class="crm-field crm-field--full tasks-board__task-modal-status">
                <span class="crm-field__label" id="tasks-modal-status-label<?php echo esc_attr($modal_id_suffix); ?>">
                    <?php esc_html_e('Statut', 'default'); ?>
                </span>
                <input
                    type="checkbox"
                    class="contact-task__check"
                    data-task-done
                    tabindex="-1"
                    aria-hidden="true"
                >
                <div
                    class="tasks-board__modal-status"
                    role="group"
                    aria-labelledby="tasks-modal-status-label<?php echo esc_attr($modal_id_suffix); ?>"
                    data-task-status-toggle-group
                >
                    <button
                        type="button"
                        class="tasks-board__modal-status-btn tasks-board__modal-status-btn--open"
                        data-task-status-set="0"
                    >
                        <?php esc_html_e('À faire', 'default'); ?>
                    </button>
                    <button
                        type="button"
                        class="tasks-board__modal-status-btn tasks-board__modal-status-btn--done"
                        data-task-status-set="1"
                    >
                        <?php esc_html_e('Terminée', 'default'); ?>
                    </button>
                </div>
                <span class="tasks-board__modal-status-hint" data-task-status-hint hidden></span>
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