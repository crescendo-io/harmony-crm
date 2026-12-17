<?php

declare(strict_types=1);

$stages = harmony_crm_get_project_pipeline_stages();
$stage_counts = harmony_crm_get_stage_project_counts();
$archive_stage_slug = harmony_crm_get_project_archive_stage_slug();
$total_projects = harmony_crm_count_active_projects();
$archived_count = (int) ($stage_counts[$archive_stage_slug] ?? 0);
$board_column_page_size = HARMONY_CRM_BOARD_COLUMN_PAGE_SIZE;
$board_lazy_sync = $total_projects >= HARMONY_CRM_BOARD_LAZY_SYNC_THRESHOLD;
$board_revision = harmony_crm_get_project_board_revision();
$contact_priorities = harmony_crm_get_contact_priorities();
$custom_field_defs = harmony_crm_get_project_custom_field_defs();
$can_manage_custom_fields = current_user_can('manage_options');
$custom_field_types = harmony_crm_contact_custom_field_types();
$custom_field_tabs = harmony_crm_project_custom_field_tabs();
$can_view_finances = harmony_crm_current_user_can_view('finances');

$render_project_custom_fields_group = static function (string $tab, string $modifier_class = '') : void {
    $modifier_class = trim($modifier_class);
    ?>
    <fieldset
        class="contact-custom-fields-group<?php echo $modifier_class !== '' ? ' ' . esc_attr($modifier_class) : ''; ?>"
        data-contact-custom-fields-group="<?php echo esc_attr($tab); ?>"
        hidden
    >
        <legend class="contact-custom-fields-group__legend"><?php esc_html_e('Champs personnalisés', 'default'); ?></legend>
        <div class="contact-custom-fields" data-contact-custom-field-mount="<?php echo esc_attr($tab); ?>"></div>
    </fieldset>
    <?php
};
$archive_stage_label = (string) ($stages[$archive_stage_slug] ?? __('Archivé', 'default'));
$archive_column_total = (int) ($stage_counts[$archive_stage_slug] ?? 0);
$archive_column_projects = harmony_crm_query_projects_for_stage($archive_stage_slug, 0, $board_column_page_size);
$archive_column_offset = count($archive_column_projects);
?>

<?php
/**
 * En-tête de colonne pipeline (projets).
 */
$render_project_column_header = static function (string $stage_slug, string $stage_label, int $column_total, bool $is_archive_column) : void {
    ?>
    <div
        class="contacts-board__column-header<?php echo $is_archive_column ? ' contacts-board__column-header--archive' : ''; ?>"
        data-stage="<?php echo esc_attr($stage_slug); ?>"
    >
        <label class="contacts-board__column-title-wrap">
            <span class="screen-reader-text"><?php esc_html_e('Nom de la colonne', 'default'); ?></span>
            <input
                type="text"
                class="contacts-board__column-title-input"
                id="pipeline-<?php echo esc_attr($stage_slug); ?>"
                data-stage="<?php echo esc_attr($stage_slug); ?>"
                value="<?php echo esc_attr($stage_label); ?>"
                maxlength="80"
            >
        </label>
        <div class="contacts-board__column-header-actions">
            <span
                class="contacts-board__column-badge"
                data-column-badge
                data-stage="<?php echo esc_attr($stage_slug); ?>"
            ><?php echo esc_html((string) $column_total); ?></span>
            <?php if (!$is_archive_column) : ?>
                <button
                    type="button"
                    class="contacts-board__column-delete crm-tooltip"
                    data-stage="<?php echo esc_attr($stage_slug); ?>"
                    data-tooltip="<?php esc_attr_e('Supprimer la colonne', 'default'); ?>"
                    aria-label="<?php esc_attr_e('Supprimer la colonne', 'default'); ?>"
                >
                    <span aria-hidden="true">&times;</span>
                </button>
            <?php endif; ?>
        </div>
    </div>
    <?php
};

/**
 * Corps de colonne pipeline (projets).
 */
$render_project_column_body = static function (
    string $stage_slug,
    int $column_total,
    array $column_projects,
    int $column_offset,
    bool $is_archive_column
) : void {
    ?>
    <section
        class="contacts-board__column<?php echo $is_archive_column ? ' contacts-board__column--archive' : ''; ?>"
        data-stage="<?php echo esc_attr($stage_slug); ?>"
        aria-labelledby="pipeline-<?php echo esc_attr($stage_slug); ?>"
    >
        <ul
            class="contacts-board__cards"
            data-stage="<?php echo esc_attr($stage_slug); ?>"
            data-lazy-offset="<?php echo esc_attr((string) $column_offset); ?>"
            data-lazy-total="<?php echo esc_attr((string) $column_total); ?>"
            data-lazy-loading="0"
        >
            <?php if ($column_projects === []) : ?>
                <li class="contacts-board__empty"><?php esc_html_e('Aucun projet', 'default'); ?></li>
            <?php else : ?>
                <?php foreach ($column_projects as $project) : ?>
                    <?php harmony_crm_render_board_project_card($project); ?>
                <?php endforeach; ?>
            <?php endif; ?>
            <?php if ($column_offset < $column_total) : ?>
                <li class="contacts-board__lazy-sentinel" data-column-lazy-sentinel hidden aria-hidden="true"></li>
            <?php endif; ?>
        </ul>
    </section>
    <?php
};
?>

<header class="contacts-board__toolbar contacts-board__toolbar--projects">
    <div class="contacts-board__toolbar-start">
        <p class="contacts-board__count">
            <?php
            printf(
                /* translators: %d: number of projects */
                esc_html(_n('%d projet', '%d projets', $total_projects, 'default')),
                (int) $total_projects
            );
            ?>
        </p>
        <?php
        get_template_part(
            'template-parts/crm/board-search-field',
            null,
            ['placeholder' => __('Rechercher un projet…', 'default')]
        );
        ?>
        <label class="projects-archived-filter">
            <input
                type="checkbox"
                class="projects-archived-filter__input"
                data-projects-show-archived
            >
            <span class="projects-archived-filter__switch" aria-hidden="true"></span>
            <span class="projects-archived-filter__text"><?php esc_html_e('Afficher les projets archivés', 'default'); ?></span>
            <span
                class="projects-archived-filter__badge"
                data-projects-archived-count
                <?php echo $archived_count > 0 ? '' : 'hidden'; ?>
            ><?php echo $archived_count > 0 ? esc_html((string) $archived_count) : ''; ?></span>
        </label>
    </div>
    <div class="contacts-board__toolbar-actions">
        <?php if ($can_manage_custom_fields) : ?>
            <button
                type="button"
                class="contacts-board__fields-manage crm-modal__btn crm-modal__btn--ghost"
                data-contact-custom-fields-manage-open
            >
                <?php esc_html_e('Gestion des champs', 'default'); ?>
            </button>
        <?php endif; ?>
        <?php if (current_user_can('edit_posts')) : ?>
            <button type="button" class="contacts-board__cta crm-modal__btn crm-modal__btn--primary" data-contact-create>
                <?php esc_html_e('Nouveau projet', 'default'); ?>
            </button>
        <?php endif; ?>
        <button
            type="button"
            class="contacts-board__add-column-toggle crm-tooltip"
            data-tooltip="<?php esc_attr_e('Ajouter une colonne', 'default'); ?>"
            aria-label="<?php esc_attr_e('Ajouter une colonne', 'default'); ?>"
        >
            <span aria-hidden="true">+</span>
        </button>
    </div>
</header>

<div
    class="contacts-board"
    data-module="projectsBoard"
    data-board-kind="project"
    data-project-archive-stage="<?php echo esc_attr($archive_stage_slug); ?>"
    data-archived-columns-visible="0"
    data-empty-label="<?php esc_attr_e('Aucun projet', 'default'); ?>"
    data-delete-text-empty="<?php esc_attr_e('Voulez-vous supprimer la colonne « %s » ?', 'default'); ?>"
    data-delete-text-blocked="<?php esc_attr_e('La colonne « %s » contient %d projet(s). Retirez tous les projets avant de la supprimer.', 'default'); ?>"
    data-default-column-label="<?php esc_attr_e('Nouvelle colonne', 'default'); ?>"
    data-board-revision="<?php echo esc_attr((string) $board_revision); ?>"
    data-count-singular="<?php echo esc_attr(__('%d projet', 'default')); ?>"
    data-count-plural="<?php echo esc_attr(__('%d projets', 'default')); ?>"
    data-date-updated-label="<?php echo esc_attr(__('Mis à jour le %s', 'default')); ?>"
    data-column-page-size="<?php echo esc_attr((string) $board_column_page_size); ?>"
    data-lazy-sync="<?php echo $board_lazy_sync ? '1' : '0'; ?>"
    data-lazy-loading-label="<?php esc_attr_e('Chargement…', 'default'); ?>"
    data-custom-field-defs="<?php echo esc_attr(wp_json_encode($custom_field_defs)); ?>"
    data-custom-fields-admin="<?php echo $can_manage_custom_fields ? '1' : '0'; ?>"
    data-custom-field-tab-labels="<?php echo esc_attr(wp_json_encode($custom_field_tabs)); ?>"
    data-custom-field-type-labels="<?php echo esc_attr(wp_json_encode($custom_field_types)); ?>"
    role="region"
    aria-label="<?php esc_attr_e('Pipeline des projets', 'default'); ?>"
>
    <div class="contacts-board__sticky-head">
        <div class="contacts-board__h-scroll contacts-board__h-scroll--head">
            <div class="contacts-board__track contacts-board__track--headers">
                <?php foreach ($stages as $stage_slug => $stage_label) : ?>
                    <?php
                    if (harmony_crm_project_board_is_archive_column($stage_slug, $stage_label)) {
                        continue;
                    }
                    $column_total = (int) ($stage_counts[$stage_slug] ?? 0);
                    $render_project_column_header($stage_slug, $stage_label, $column_total, false);
                    ?>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="contacts-board__h-scroll contacts-board__h-scroll--body">
        <div class="contacts-board__track contacts-board__track--body">
            <?php foreach ($stages as $stage_slug => $stage_label) : ?>
                <?php
                if (harmony_crm_project_board_is_archive_column($stage_slug, $stage_label)) {
                    continue;
                }
                $column_total = (int) ($stage_counts[$stage_slug] ?? 0);
                $column_projects = harmony_crm_query_projects_for_stage($stage_slug, 0, $board_column_page_size);
                $column_offset = count($column_projects);
                $render_project_column_body($stage_slug, $column_total, $column_projects, $column_offset, false);
                ?>
            <?php endforeach; ?>
        </div>
    </div>

    <template data-projects-archive-header-template>
        <?php $render_project_column_header($archive_stage_slug, $archive_stage_label, $archive_column_total, true); ?>
    </template>
    <template data-projects-archive-body-template>
        <?php $render_project_column_body(
            $archive_stage_slug,
            $archive_column_total,
            $archive_column_projects,
            $archive_column_offset,
            true
        ); ?>
    </template>
</div>

<div class="crm-modal" data-pipeline-delete-modal hidden>
    <div class="crm-modal__backdrop" data-modal-close tabindex="-1" aria-hidden="true"></div>
    <div
        class="crm-modal__dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="pipeline-delete-modal-title"
        aria-describedby="pipeline-delete-modal-desc pipeline-delete-modal-notice"
    >
        <h2 class="crm-modal__title" id="pipeline-delete-modal-title">
            <?php esc_html_e('Supprimer la colonne', 'default'); ?>
        </h2>
        <p class="crm-modal__notice" id="pipeline-delete-modal-notice">
            <?php esc_html_e('Seules les colonnes vides peuvent être supprimées.', 'default'); ?>
        </p>
        <p class="crm-modal__text" id="pipeline-delete-modal-desc" data-modal-text></p>
        <div class="crm-modal__actions">
            <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-modal-close>
                <?php esc_html_e('Annuler', 'default'); ?>
            </button>
            <button type="button" class="crm-modal__btn crm-modal__btn--danger" data-modal-confirm disabled>
                <?php esc_html_e('Supprimer', 'default'); ?>
            </button>
        </div>
    </div>
</div>

<div class="crm-modal" data-contact-delete-modal hidden>
    <div class="crm-modal__backdrop" data-contact-delete-modal-close tabindex="-1" aria-hidden="true"></div>
    <div
        class="crm-modal__dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="contact-delete-modal-title"
        aria-describedby="contact-delete-modal-desc"
    >
        <h2 class="crm-modal__title" id="contact-delete-modal-title">
            <?php esc_html_e('Supprimer le projet', 'default'); ?>
        </h2>
        <p class="crm-modal__notice" id="contact-delete-modal-desc" data-contact-delete-modal-text></p>
        <div class="crm-modal__actions">
            <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-contact-delete-modal-close>
                <?php esc_html_e('Annuler', 'default'); ?>
            </button>
            <button type="button" class="crm-modal__btn crm-modal__btn--danger" data-contact-delete-modal-confirm>
                <?php esc_html_e('Supprimer', 'default'); ?>
            </button>
        </div>
    </div>
</div>

<div class="crm-modal crm-modal--contact crm-drawer" data-contact-detail-modal hidden>
    <div class="crm-modal__backdrop" data-modal-close tabindex="-1" aria-hidden="true"></div>
    <aside
        class="crm-drawer__panel"
        role="dialog"
        aria-modal="true"
        aria-labelledby="contact-detail-modal-title"
    >
        <button type="button" class="crm-drawer__close" data-modal-close aria-label="<?php esc_attr_e('Fermer', 'default'); ?>">
            <span aria-hidden="true">&times;</span>
        </button>

        <header class="contact-hero">
            <div class="contact-hero__main">
                <div class="contact-hero__avatar" data-contact-detail-avatar aria-hidden="true"></div>
                <div class="contact-hero__identity">
                    <h2 class="contact-hero__name" id="contact-detail-modal-title" data-contact-hero-name>
                        <?php esc_html_e('Projet', 'default'); ?>
                    </h2>
                    <p class="contact-hero__role">
                        <span data-contact-hero-company></span>
                    </p>
                    <div class="contact-hero__badges">
                        <span class="contact-hero__badge contact-hero__badge--stage" data-contact-hero-stage></span>
                        <span class="contact-hero__badge contact-hero__badge--priority" data-contact-hero-priority></span>
                    </div>
                    <p class="contact-hero__updated" data-contact-detail-updated></p>
                </div>
            </div>
        </header>

        <p class="contact-detail-modal__feedback" data-contact-detail-feedback hidden role="alert"></p>

        <div class="contact-tabs" role="tablist" aria-label="<?php esc_attr_e('Sections fiche projet', 'default'); ?>" data-contact-tabs>
            <button type="button" class="contact-tabs__tab contact-tabs__tab--active" role="tab" aria-selected="true" data-contact-tab="overview" id="contact-tab-overview">
                <?php esc_html_e('Synthèse', 'default'); ?>
            </button>
            <button type="button" class="contact-tabs__tab" role="tab" aria-selected="false" data-contact-tab="identity" id="contact-tab-identity">
                <?php esc_html_e('Détails', 'default'); ?>
            </button>
            <button
                type="button"
                class="contact-tabs__tab"
                role="tab"
                aria-selected="false"
                data-contact-tab="project_detail"
                id="contact-tab-project-detail"
                data-contact-tab-project-custom-fields
                hidden
            >
                <?php esc_html_e('Informations projet', 'default'); ?>
            </button>
            <button type="button" class="contact-tabs__tab" role="tab" aria-selected="false" data-contact-tab="notes" id="contact-tab-notes">
                <?php esc_html_e('Notes', 'default'); ?>
            </button>
            <?php if ($can_view_finances) : ?>
                <button type="button" class="contact-tabs__tab" role="tab" aria-selected="false" data-contact-tab="finances" id="contact-tab-finances" data-contact-tab-saved-only>
                    <?php esc_html_e('Devis & factures', 'default'); ?>
                </button>
            <?php endif; ?>
        </div>

        <form class="contact-detail-form" data-contact-detail-form novalidate>
            <input type="hidden" name="contact_id" value="" data-contact-detail-id>

            <div class="contact-drawer__body">
                <section class="contact-tab-panel" role="tabpanel" aria-labelledby="contact-tab-overview" data-contact-tab-panel="overview">
                    <div class="contact-overview">
                        <div class="contact-overview__grid">
                            <?php if ($can_view_finances) : ?>
                                <div class="contact-overview__card">
                                    <h3 class="contact-overview__label"><?php esc_html_e('Budget', 'default'); ?></h3>
                                    <p class="contact-overview__value" data-contact-overview-budget>—</p>
                                    <p class="contact-overview__meta" data-contact-overview-budget-meta><?php esc_html_e('Total HT des devis rattachés', 'default'); ?></p>
                                </div>
                                <div class="contact-overview__card">
                                    <h3 class="contact-overview__label"><?php esc_html_e('Total factures', 'default'); ?></h3>
                                    <p class="contact-overview__value" data-contact-overview-invoices-total>—</p>
                                </div>
                            <?php else : ?>
                                <div class="contact-overview__card">
                                    <h3 class="contact-overview__label"><?php esc_html_e('Budget', 'default'); ?></h3>
                                    <p class="contact-overview__value" data-contact-overview-deal>—</p>
                                </div>
                            <?php endif; ?>
                            <div class="contact-overview__card">
                                <h3 class="contact-overview__label"><?php esc_html_e('Entreprise', 'default'); ?></h3>
                                <p class="contact-overview__value" data-contact-overview-company>—</p>
                            </div>
                            <div class="contact-overview__card">
                                <h3 class="contact-overview__label"><?php esc_html_e('Nom du client', 'default'); ?></h3>
                                <p class="contact-overview__value" data-contact-overview-client-name>—</p>
                            </div>
                        </div>
                        <div class="contact-overview__grid contact-overview__grid--custom" data-contact-overview-custom-grid hidden></div>
                        <div class="contact-overview__card">
                            <h3 class="contact-overview__label"><?php esc_html_e('Notes (aperçu)', 'default'); ?></h3>
                            <p class="contact-overview__notes" data-contact-overview-notes>—</p>
                        </div>
                        <?php $render_project_custom_fields_group('overview', 'contact-custom-fields-group--stack'); ?>
                    </div>
                </section>

                <section class="contact-tab-panel" role="tabpanel" aria-labelledby="contact-tab-identity" data-contact-tab-panel="identity" hidden>
                    <div class="contact-detail-form__grid">
                        <p class="crm-field crm-field--full">
                            <label class="crm-field__label" for="contact-detail-name"><?php esc_html_e('Nom du projet', 'default'); ?></label>
                            <input class="crm-field__input" type="text" id="contact-detail-name" name="name" required maxlength="120" data-contact-live>
                        </p>
                        <div class="crm-field crm-field--full crm-field--client-combobox">
                            <label class="crm-field__label" for="project-detail-client">
                                <?php esc_html_e('Client', 'default'); ?>
                            </label>
                            <div class="crm-client-combobox" data-project-field-client-combobox>
                                <input type="hidden" name="contact_id" value="" data-project-field-contact-id>
                                <input type="hidden" name="organization_id" value="" data-project-field-organization-id>
                                <input
                                    class="crm-field__input crm-client-combobox__input"
                                    type="search"
                                    id="project-detail-client"
                                    name="client_label"
                                    role="combobox"
                                    aria-autocomplete="list"
                                    aria-expanded="false"
                                    aria-controls="project-detail-client-listbox"
                                    autocomplete="off"
                                    placeholder="<?php esc_attr_e('Rechercher un contact ou une entreprise…', 'default'); ?>"
                                    data-project-field-client-search
                                >
                                <ul
                                    id="project-detail-client-listbox"
                                    class="crm-client-combobox__list"
                                    role="listbox"
                                    data-project-field-client-listbox
                                    hidden
                                ></ul>
                            </div>
                            <p class="crm-field__hint">
                                <?php esc_html_e('Sélectionnez une fiche existante : le texte seul n’est pas enregistré comme client.', 'default'); ?>
                            </p>
                        </div>
                        <p class="crm-field">
                            <label class="crm-field__label" for="contact-detail-priority"><?php esc_html_e('Priorité', 'default'); ?></label>
                            <select class="crm-field__input crm-field__select" id="contact-detail-priority" name="priority" data-contact-detail-priority data-contact-live>
                                <?php foreach ($contact_priorities as $priority_slug => $priority_label) : ?>
                                    <option value="<?php echo esc_attr($priority_slug); ?>"><?php echo esc_html($priority_label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </p>
                        <p class="crm-field">
                            <label class="crm-field__label" for="contact-detail-deal"><?php esc_html_e('Budget', 'default'); ?></label>
                            <input class="crm-field__input" type="text" id="contact-detail-deal" name="deal_value" maxlength="40" placeholder="ex. 12 000 €" data-contact-live>
                        </p>
                        <p class="crm-field crm-field--full">
                            <label class="crm-field__label" for="contact-detail-stage"><?php esc_html_e('Étape du pipeline', 'default'); ?></label>
                            <select class="crm-field__input crm-field__select" id="contact-detail-stage" name="stage" data-contact-detail-stage data-contact-live></select>
                        </p>
                    </div>
                    <?php $render_project_custom_fields_group('identity'); ?>
                </section>

                <section
                    class="contact-tab-panel contact-tab-panel--project-custom-fields"
                    role="tabpanel"
                    aria-labelledby="contact-tab-project-detail"
                    data-contact-tab-panel="project_detail"
                    hidden
                >
                    <?php $render_project_custom_fields_group('project_detail', 'contact-custom-fields-group--stack contact-custom-fields-group--solo'); ?>
                </section>

                <section class="contact-tab-panel" role="tabpanel" aria-labelledby="contact-tab-notes" data-contact-tab-panel="notes" hidden>
                    <p class="crm-field crm-field--full">
                        <label class="crm-field__label" for="contact-detail-notes"><?php esc_html_e('Notes', 'default'); ?></label>
                        <textarea class="crm-field__textarea" id="contact-detail-notes" name="notes" rows="14" maxlength="5000" data-contact-live></textarea>
                    </p>
                    <?php $render_project_custom_fields_group('notes'); ?>
                </section>

                <?php if ($can_view_finances) : ?>
                    <section class="contact-tab-panel" role="tabpanel" aria-labelledby="contact-tab-finances" data-contact-tab-panel="finances" hidden>
                        <div class="finances-embed finances-embed--project" data-contact-finances-embed>
                            <p class="finances-embed__status" data-contact-finances-status hidden role="status"></p>
                            <div class="finances-embed__lists" data-contact-finances-lists hidden></div>
                            <p class="finances-embed__empty finances-embed__empty--panel" data-contact-finances-empty hidden>
                                <?php esc_html_e('Aucun devis ni facture rattaché à ce projet.', 'default'); ?>
                            </p>
                            <div class="finances-embed__attach-card" data-project-finance-attach hidden>
                                <div class="finances-embed__attach-head">
                                    <h3 class="finances-embed__attach-title"><?php esc_html_e('Rattacher un document', 'default'); ?></h3>
                                    <p class="finances-embed__attach-lead">
                                        <?php esc_html_e('Devis ou facture existant, pas encore lié à un autre projet.', 'default'); ?>
                                    </p>
                                </div>
                                <div class="crm-field crm-field--full finances-embed__attach-field">
                                    <label class="crm-field__label" for="project-finance-link-search"><?php esc_html_e('Recherche', 'default'); ?></label>
                                    <div class="finances-embed__attach-input-wrap crm-field--picker">
                                        <input
                                            class="crm-field__input finances-embed__attach-input"
                                            type="search"
                                            id="project-finance-link-search"
                                            autocomplete="off"
                                            placeholder="<?php esc_attr_e('Référence, titre, client…', 'default'); ?>"
                                            data-project-finance-link-search
                                        >
                                    </div>
                                </div>
                                <p class="finances-embed__attach-empty" data-project-finance-link-empty hidden><?php esc_html_e('Aucun document ne correspond.', 'default'); ?></p>
                            </div>
                            <div class="finances-embed__footer">
                                <a class="crm-modal__btn crm-modal__btn--ghost" data-contact-finances-open-board href="<?php echo esc_url(harmony_crm_get_finances_page_url()); ?>"><?php esc_html_e('Ouvrir la trésorerie', 'default'); ?></a>
                            </div>
                        </div>
                        <?php $render_project_custom_fields_group('finances'); ?>
                    </section>
                <?php endif; ?>
            </div>

            <footer class="contact-drawer__footer">
                <div class="crm-modal__actions contact-detail-form__actions">
                    <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-project-archive data-contact-admin-control hidden>
                        <?php esc_html_e('Archiver', 'default'); ?>
                    </button>
                    <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-project-unarchive data-contact-admin-control hidden>
                        <?php esc_html_e('Restaurer', 'default'); ?>
                    </button>
                    <button type="button" class="crm-modal__btn crm-modal__btn--ghost crm-modal__btn--danger" data-contact-delete data-contact-admin-control hidden>
                        <?php esc_html_e('Supprimer', 'default'); ?>
                    </button>
                    <span class="crm-modal__actions-spacer" aria-hidden="true"></span>
                    <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-modal-close>
                        <?php esc_html_e('Fermer', 'default'); ?>
                    </button>
                    <button type="submit" class="crm-modal__btn crm-modal__btn--primary" data-contact-detail-save>
                        <?php esc_html_e('Enregistrer', 'default'); ?>
                    </button>
                </div>
            </footer>
        </form>
    </aside>
</div>

<?php if ($can_manage_custom_fields) : ?>
<div class="crm-modal crm-modal--contact crm-drawer" data-contact-custom-fields-manage-modal hidden>
    <div class="crm-modal__backdrop" data-contact-custom-fields-manage-close tabindex="-1" aria-hidden="true"></div>
    <aside
        class="crm-drawer__panel"
        role="dialog"
        aria-modal="true"
        aria-labelledby="project-custom-fields-manage-title"
    >
        <button type="button" class="crm-drawer__close" data-contact-custom-fields-manage-close aria-label="<?php esc_attr_e('Fermer', 'default'); ?>">
            <span aria-hidden="true">&times;</span>
        </button>

        <header class="custom-fields-manage__header">
            <h2 class="custom-fields-manage__title" id="project-custom-fields-manage-title">
                <?php esc_html_e('Gestion des champs personnalisés', 'default'); ?>
            </h2>
            <p class="custom-fields-manage__intro">
                <?php esc_html_e('Choisissez l’onglet de la fiche projet où le champ doit apparaître (après les champs standards, sauf pour « Informations projet » qui ne contient que des champs personnalisés).', 'default'); ?>
            </p>
        </header>

        <p class="contact-detail-modal__feedback" data-contact-custom-fields-manage-feedback hidden role="alert"></p>

        <div class="custom-fields-manage-drawer__body">
        <div class="custom-fields-manage">
            <div class="custom-fields-manage__list-wrap">
                <div class="custom-fields-manage__list-head">
                    <p class="custom-fields-manage__list-title"><?php esc_html_e('Champs définis', 'default'); ?></p>
                    <button type="button" class="crm-modal__btn crm-modal__btn--ghost custom-fields-manage__new" data-contact-custom-fields-manage-new>
                        <?php esc_html_e('Nouveau', 'default'); ?>
                    </button>
                </div>
                <ul class="custom-fields-manage__list" data-contact-custom-fields-manage-list></ul>
                <p class="custom-fields-manage__empty" data-contact-custom-fields-manage-empty hidden>
                    <?php esc_html_e('Aucun champ personnalisé pour le moment.', 'default'); ?>
                </p>
            </div>
            <form class="custom-fields-manage__editor" data-contact-custom-fields-manage-form novalidate>
                <h3 class="custom-fields-manage__editor-title" data-contact-custom-fields-manage-editor-title>
                    <?php esc_html_e('Nouveau champ', 'default'); ?>
                </h3>
                <input type="hidden" name="field_id" value="" data-contact-custom-fields-manage-id>
                <p class="crm-field crm-field--full">
                    <label class="crm-field__label" for="project-cf-manage-label"><?php esc_html_e('Libellé', 'default'); ?></label>
                    <input class="crm-field__input" type="text" id="project-cf-manage-label" name="label" required maxlength="120" data-contact-custom-fields-manage-label>
                </p>
                <p class="crm-field">
                    <label class="crm-field__label" for="project-cf-manage-tab"><?php esc_html_e('Onglet', 'default'); ?></label>
                    <select class="crm-field__input crm-field__select" id="project-cf-manage-tab" name="tab" data-contact-custom-fields-manage-tab>
                        <?php foreach ($custom_field_tabs as $tab_slug => $tab_label) : ?>
                            <option value="<?php echo esc_attr($tab_slug); ?>"><?php echo esc_html($tab_label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>
                <p class="crm-field">
                    <label class="crm-field__label" for="project-cf-manage-type"><?php esc_html_e('Type', 'default'); ?></label>
                    <select class="crm-field__input crm-field__select" id="project-cf-manage-type" name="type" data-contact-custom-fields-manage-type>
                        <?php foreach ($custom_field_types as $type_slug => $type_label) : ?>
                            <option value="<?php echo esc_attr($type_slug); ?>"><?php echo esc_html($type_label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>
                <p class="crm-field crm-field--full" data-contact-custom-fields-manage-options-wrap hidden>
                    <label class="crm-field__label" for="project-cf-manage-options"><?php esc_html_e('Options de la liste', 'default'); ?></label>
                    <textarea
                        class="crm-field__textarea"
                        id="project-cf-manage-options"
                        name="options"
                        rows="5"
                        data-contact-custom-fields-manage-options
                        placeholder="<?php esc_attr_e("Une option par ligne\nex. oui|Oui", 'default'); ?>"
                    ></textarea>
                </p>
                <p class="crm-field crm-field--full">
                    <label class="crm-field__check">
                        <input type="checkbox" name="full_width" value="1" data-contact-custom-fields-manage-full-width>
                        <?php esc_html_e('Pleine largeur sur la fiche', 'default'); ?>
                    </label>
                </p>
                <div class="crm-modal__actions custom-fields-manage__actions">
                    <button type="button" class="crm-modal__btn crm-modal__btn--danger" data-contact-custom-fields-manage-delete hidden>
                        <?php esc_html_e('Supprimer', 'default'); ?>
                    </button>
                    <span class="crm-modal__actions-spacer" aria-hidden="true"></span>
                    <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-contact-custom-fields-manage-close>
                        <?php esc_html_e('Fermer', 'default'); ?>
                    </button>
                    <button type="submit" class="crm-modal__btn crm-modal__btn--primary" data-contact-custom-fields-manage-save>
                        <?php esc_html_e('Enregistrer', 'default'); ?>
                    </button>
                </div>
            </form>
        </div>
        </div>
    </aside>
</div>

<div class="crm-modal" data-contact-custom-field-delete-modal hidden>
    <div class="crm-modal__backdrop" data-contact-custom-field-delete-close tabindex="-1" aria-hidden="true"></div>
    <div
        class="crm-modal__dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="project-custom-field-delete-title"
        aria-describedby="project-custom-field-delete-desc"
    >
        <h2 class="crm-modal__title" id="project-custom-field-delete-title">
            <?php esc_html_e('Supprimer le champ', 'default'); ?>
        </h2>
        <p class="crm-modal__notice" id="project-custom-field-delete-desc" data-contact-custom-field-delete-text></p>
        <div class="crm-modal__actions">
            <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-contact-custom-field-delete-close>
                <?php esc_html_e('Annuler', 'default'); ?>
            </button>
            <button type="button" class="crm-modal__btn crm-modal__btn--danger" data-contact-custom-field-delete-confirm>
                <?php esc_html_e('Supprimer', 'default'); ?>
            </button>
        </div>
    </div>
</div>
<?php endif; ?>