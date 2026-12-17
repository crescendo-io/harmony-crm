<?php

declare(strict_types=1);

$stages = harmony_crm_get_contact_pipeline_stages();
$stage_counts = harmony_crm_get_stage_contact_counts();
$total_contacts = array_sum($stage_counts);
$board_column_page_size = HARMONY_CRM_BOARD_COLUMN_PAGE_SIZE;
$board_lazy_sync = $total_contacts >= HARMONY_CRM_BOARD_LAZY_SYNC_THRESHOLD;
$board_revision = harmony_crm_get_board_revision();
$custom_field_defs = harmony_crm_get_contact_custom_field_defs();
$board_uses_demo_contacts = harmony_crm_board_uses_demo_contacts();
$can_manage_custom_fields = current_user_can('manage_options');
$custom_field_types = harmony_crm_contact_custom_field_types();
$custom_field_tabs = harmony_crm_contact_custom_field_tabs();
$mbox_max_upload_bytes = wp_max_upload_size();
$mbox_ai_pipeline_enabled = function_exists('harmony_crm_openai_pipeline_classification_enabled')
    && harmony_crm_openai_pipeline_classification_enabled();
$can_view_finances = harmony_crm_current_user_can_view('finances');

$render_contact_custom_fields_group = static function (string $tab, string $modifier_class = '') : void {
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
?>

<header class="contacts-board__toolbar">
    <p class="contacts-board__count">
        <?php
        printf(
            /* translators: %d: number of contacts */
            esc_html(_n('%d contact', '%d contacts', $total_contacts, 'default')),
            (int) $total_contacts
        );
        ?>
    </p>
    <?php
    get_template_part(
        'template-parts/crm/board-search-field',
        null,
        ['placeholder' => __('Rechercher un contact…', 'default')]
    );
    ?>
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
            <button
                type="button"
                class="contacts-board__mbox-import crm-modal__btn crm-modal__btn--ghost"
                data-contact-mbox-import-open
            >
                <?php esc_html_e('Importer Gmail (.mbox)', 'default'); ?>
            </button>
        <?php endif; ?>
        <?php if (current_user_can('edit_posts')) : ?>
            <button type="button" class="contacts-board__cta crm-modal__btn crm-modal__btn--primary" data-contact-create>
                <?php esc_html_e('Nouveau contact', 'default'); ?>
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

<?php if ($board_uses_demo_contacts) : ?>
    <p class="contacts-board__demo-banner" role="status">
        <?php esc_html_e('Contacts de démonstration : aucun contact en base. Les champs personnalisés sont enregistrés dans WordPress ; nom, e-mail, etc. restent fictifs. Créez de vrais contacts via Contacts CRM dans l’admin ou le script seed-contacts.', 'default'); ?>
    </p>
<?php endif; ?>

<div
    class="contacts-board"
    data-module="contactsBoard"
    data-empty-label="<?php esc_attr_e('Aucun contact', 'default'); ?>"
    data-delete-text-empty="<?php esc_attr_e('Voulez-vous supprimer la colonne « %s » ?', 'default'); ?>"
    data-delete-text-blocked="<?php esc_attr_e('La colonne « %s » contient %d contact(s). Retirez tous les contacts avant de la supprimer.', 'default'); ?>"
    data-default-column-label="<?php esc_attr_e('Nouvelle colonne', 'default'); ?>"
    data-board-revision="<?php echo esc_attr((string) $board_revision); ?>"
    data-count-singular="<?php echo esc_attr(__('%d contact', 'default')); ?>"
    data-count-plural="<?php echo esc_attr(__('%d contacts', 'default')); ?>"
    data-date-updated-label="<?php echo esc_attr(__('Mis à jour le %s', 'default')); ?>"
    data-custom-field-defs="<?php echo esc_attr(wp_json_encode($custom_field_defs)); ?>"
    data-custom-fields-admin="<?php echo $can_manage_custom_fields ? '1' : '0'; ?>"
    data-custom-field-tab-labels="<?php echo esc_attr(wp_json_encode($custom_field_tabs)); ?>"
    data-custom-field-type-labels="<?php echo esc_attr(wp_json_encode($custom_field_types)); ?>"
    data-column-page-size="<?php echo esc_attr((string) $board_column_page_size); ?>"
    data-lazy-sync="<?php echo $board_lazy_sync ? '1' : '0'; ?>"
    data-lazy-loading-label="<?php esc_attr_e('Chargement…', 'default'); ?>"
    data-mbox-max-upload-bytes="<?php echo esc_attr((string) $mbox_max_upload_bytes); ?>"
    data-mbox-ai-pipeline="<?php echo $mbox_ai_pipeline_enabled ? '1' : '0'; ?>"
    role="region"
    aria-label="<?php esc_attr_e('Pipeline des contacts', 'default'); ?>"
>
    <div class="contacts-board__sticky-head">
        <div class="contacts-board__h-scroll contacts-board__h-scroll--head">
            <div class="contacts-board__track contacts-board__track--headers">
                <?php foreach ($stages as $stage_slug => $stage_label) : ?>
                    <?php $column_total = (int) ($stage_counts[$stage_slug] ?? 0); ?>
                    <div class="contacts-board__column-header" data-stage="<?php echo esc_attr($stage_slug); ?>">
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
                            <button
                                type="button"
                                class="contacts-board__column-delete crm-tooltip"
                                data-stage="<?php echo esc_attr($stage_slug); ?>"
                                data-tooltip="<?php esc_attr_e('Supprimer la colonne', 'default'); ?>"
                                aria-label="<?php esc_attr_e('Supprimer la colonne', 'default'); ?>"
                            >
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="contacts-board__h-scroll contacts-board__h-scroll--body">
        <div class="contacts-board__track contacts-board__track--body">
            <?php foreach ($stages as $stage_slug => $stage_label) : ?>
                <?php
                $column_total = (int) ($stage_counts[$stage_slug] ?? 0);
                $column_contacts = harmony_crm_query_contacts_for_stage($stage_slug, 0, $board_column_page_size);
                $column_offset = count($column_contacts);
                ?>
                <section
                    class="contacts-board__column"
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
                        <?php if ($column_contacts === []) : ?>
                            <li class="contacts-board__empty"><?php esc_html_e('Aucun contact', 'default'); ?></li>
                        <?php else : ?>
                            <?php foreach ($column_contacts as $contact) : ?>
                                <?php harmony_crm_render_board_contact_card($contact); ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <?php if ($column_offset < $column_total) : ?>
                            <li class="contacts-board__lazy-sentinel" data-column-lazy-sentinel hidden aria-hidden="true"></li>
                        <?php endif; ?>
                    </ul>
                </section>
            <?php endforeach; ?>
        </div>
    </div>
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
            <?php esc_html_e('Supprimer le contact', 'default'); ?>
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

<?php
$contact_sources = harmony_crm_get_contact_sources();
$contact_priorities = harmony_crm_get_contact_priorities();
?>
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
                        <?php esc_html_e('Contact', 'default'); ?>
                    </h2>
                    <p class="contact-hero__role">
                        <span data-contact-hero-job></span>
                        <span class="contact-hero__role-sep" data-contact-hero-role-sep hidden aria-hidden="true">·</span>
                        <span data-contact-hero-company></span>
                    </p>
                    <div class="contact-hero__badges">
                        <span class="contact-hero__badge contact-hero__badge--stage" data-contact-hero-stage></span>
                        <span class="contact-hero__badge contact-hero__badge--priority" data-contact-hero-priority></span>
                    </div>
                    <p class="contact-hero__updated" data-contact-detail-updated></p>
                </div>
            </div>
            <div class="contact-hero__actions">
                <a class="contact-hero__action" data-contact-hero-email-link href="#" hidden>
                    <?php esc_html_e('E-mail', 'default'); ?>
                </a>
                <a class="contact-hero__action" data-contact-hero-phone-link href="#" hidden>
                    <?php esc_html_e('Appeler', 'default'); ?>
                </a>
                <a class="contact-hero__action" data-contact-hero-mobile-link href="#" hidden>
                    <?php esc_html_e('Mobile', 'default'); ?>
                </a>
            </div>
        </header>

        <p class="contact-detail-modal__demo-notice" data-contact-demo-notice hidden>
            <?php esc_html_e('Contact de démonstration : les champs personnalisés (dont documents) peuvent être enregistrés. Les autres informations ne sont pas persistées en base contact.', 'default'); ?>
        </p>
        <p class="contact-detail-modal__feedback" data-contact-detail-feedback hidden role="alert"></p>

        <div class="contact-tabs" role="tablist" aria-label="<?php esc_attr_e('Sections fiche contact', 'default'); ?>" data-contact-tabs>
            <button type="button" class="contact-tabs__tab contact-tabs__tab--active" role="tab" aria-selected="true" data-contact-tab="overview" id="contact-tab-overview">
                <?php esc_html_e('Synthèse', 'default'); ?>
            </button>
            <button type="button" class="contact-tabs__tab" role="tab" aria-selected="false" data-contact-tab="identity" id="contact-tab-identity">
                <?php esc_html_e('Identité', 'default'); ?>
            </button>
            <button type="button" class="contact-tabs__tab" role="tab" aria-selected="false" data-contact-tab="coordinates" id="contact-tab-coordinates">
                <?php esc_html_e('Coordonnées', 'default'); ?>
            </button>
            <button type="button" class="contact-tabs__tab" role="tab" aria-selected="false" data-contact-tab="commercial" id="contact-tab-commercial">
                <?php esc_html_e('Commercial', 'default'); ?>
            </button>
            <?php if ($can_view_finances) : ?>
                <button type="button" class="contact-tabs__tab" role="tab" aria-selected="false" data-contact-tab="finances" id="contact-tab-finances" data-contact-tab-saved-only>
                    <?php esc_html_e('Devis & factures', 'default'); ?>
                </button>
            <?php endif; ?>
            <button type="button" class="contact-tabs__tab" role="tab" aria-selected="false" data-contact-tab="tasks" id="contact-tab-tasks">
                <?php esc_html_e('Tâches', 'default'); ?>
            </button>
            <button type="button" class="contact-tabs__tab" role="tab" aria-selected="false" data-contact-tab="notes" id="contact-tab-notes">
                <?php esc_html_e('Notes', 'default'); ?>
            </button>
            <button type="button" class="contact-tabs__tab" role="tab" aria-selected="false" data-contact-tab="exchanges" id="contact-tab-exchanges" data-contact-tab-saved-only>
                <?php esc_html_e('Historique des échanges', 'default'); ?>
            </button>
        </div>

        <form class="contact-detail-form" data-contact-detail-form novalidate>
            <input type="hidden" name="contact_id" value="" data-contact-detail-id>

            <div class="contact-drawer__body">
                <section class="contact-tab-panel" role="tabpanel" aria-labelledby="contact-tab-overview" data-contact-tab-panel="overview">
                    <div class="contact-overview">
                        <div class="contact-overview__card contact-overview__card--highlight">
                            <h3 class="contact-overview__label"><?php esc_html_e('Prochaine tâche', 'default'); ?></h3>
                            <p class="contact-overview__value contact-overview__value--lg" data-contact-overview-next-action>—</p>
                            <p class="contact-overview__meta" data-contact-overview-next-date></p>
                            <p class="contact-overview__meta" data-contact-overview-tasks-count></p>
                        </div>
                        <div class="contact-overview__grid">
                            <div class="contact-overview__card">
                                <h3 class="contact-overview__label"><?php esc_html_e('Valeur estimée', 'default'); ?></h3>
                                <p class="contact-overview__value" data-contact-overview-deal>—</p>
                            </div>
                            <?php if ($can_view_finances) : ?>
                                <div class="contact-overview__card">
                                    <h3 class="contact-overview__label"><?php esc_html_e('Total factures', 'default'); ?></h3>
                                    <p class="contact-overview__value" data-contact-overview-invoices-total>—</p>
                                    <p class="contact-overview__meta"><?php esc_html_e('Montant TTC cumulé', 'default'); ?></p>
                                </div>
                            <?php endif; ?>
                            <div class="contact-overview__card">
                                <h3 class="contact-overview__label"><?php esc_html_e('Origine', 'default'); ?></h3>
                                <p class="contact-overview__value" data-contact-overview-source>—</p>
                            </div>
                            <div class="contact-overview__card">
                                <h3 class="contact-overview__label"><?php esc_html_e('Secteur', 'default'); ?></h3>
                                <p class="contact-overview__value" data-contact-overview-industry>—</p>
                            </div>
                            <div class="contact-overview__card">
                                <h3 class="contact-overview__label"><?php esc_html_e('Adresse', 'default'); ?></h3>
                                <p class="contact-overview__value" data-contact-overview-address>—</p>
                            </div>
                        </div>
                        <div class="contact-overview__grid contact-overview__grid--custom" data-contact-overview-custom-grid hidden></div>
                        <div class="contact-overview__card">
                            <h3 class="contact-overview__label"><?php esc_html_e('Notes (aperçu)', 'default'); ?></h3>
                            <p class="contact-overview__notes" data-contact-overview-notes>—</p>
                        </div>
                        <?php $render_contact_custom_fields_group('overview', 'contact-custom-fields-group--stack'); ?>
                    </div>
                </section>

                <section class="contact-tab-panel" role="tabpanel" aria-labelledby="contact-tab-identity" data-contact-tab-panel="identity" hidden>
                    <div class="contact-detail-form__grid">
                        <p class="crm-field crm-field--full">
                            <label class="crm-field__label" for="contact-detail-name"><?php esc_html_e('Nom complet', 'default'); ?></label>
                            <input class="crm-field__input" type="text" id="contact-detail-name" name="name" required maxlength="120" autocomplete="name" data-contact-live>
                        </p>
                        <p class="crm-field">
                            <label class="crm-field__label" for="contact-detail-job"><?php esc_html_e('Poste', 'default'); ?></label>
                            <input class="crm-field__input" type="text" id="contact-detail-job" name="job_title" maxlength="120" autocomplete="organization-title" data-contact-live>
                        </p>
                        <p class="crm-field">
                            <label class="crm-field__label" for="contact-detail-company"><?php esc_html_e('Entreprise', 'default'); ?></label>
                            <input class="crm-field__input" type="text" id="contact-detail-company" name="company" maxlength="120" autocomplete="organization" data-contact-live>
                        </p>
                        <p class="crm-field">
                            <label class="crm-field__label" for="contact-detail-website"><?php esc_html_e('Site web', 'default'); ?></label>
                            <input class="crm-field__input" type="url" id="contact-detail-website" name="website" maxlength="200" placeholder="https://" data-contact-live>
                        </p>
                        <p class="crm-field crm-field--full">
                            <label class="crm-field__label" for="contact-detail-stage"><?php esc_html_e('Étape du pipeline', 'default'); ?></label>
                            <select class="crm-field__input crm-field__select" id="contact-detail-stage" name="stage" data-contact-detail-stage data-contact-live></select>
                        </p>
                    </div>
                    <?php $render_contact_custom_fields_group('identity'); ?>
                </section>

                <section class="contact-tab-panel" role="tabpanel" aria-labelledby="contact-tab-coordinates" data-contact-tab-panel="coordinates" hidden>
                    <div class="contact-detail-form__grid">
                        <p class="crm-field">
                            <label class="crm-field__label" for="contact-detail-email"><?php esc_html_e('E-mail', 'default'); ?></label>
                            <input class="crm-field__input" type="email" id="contact-detail-email" name="email" maxlength="120" autocomplete="email" data-contact-live>
                        </p>
                        <p class="crm-field">
                            <label class="crm-field__label" for="contact-detail-phone"><?php esc_html_e('Téléphone', 'default'); ?></label>
                            <input class="crm-field__input" type="tel" id="contact-detail-phone" name="phone" maxlength="40" autocomplete="tel" data-contact-live>
                        </p>
                        <p class="crm-field">
                            <label class="crm-field__label" for="contact-detail-mobile"><?php esc_html_e('Mobile', 'default'); ?></label>
                            <input class="crm-field__input" type="tel" id="contact-detail-mobile" name="mobile" maxlength="40" autocomplete="tel" data-contact-live>
                        </p>
                        <p class="crm-field">
                            <label class="crm-field__label" for="contact-detail-linkedin"><?php esc_html_e('LinkedIn', 'default'); ?></label>
                            <input class="crm-field__input" type="url" id="contact-detail-linkedin" name="linkedin" maxlength="200" placeholder="https://">
                        </p>
                        <p class="crm-field crm-field--full">
                            <label class="crm-field__label" for="contact-detail-address"><?php esc_html_e('Adresse', 'default'); ?></label>
                            <input class="crm-field__input" type="text" id="contact-detail-address" name="address_line" maxlength="200" autocomplete="street-address" data-contact-live>
                        </p>
                        <p class="crm-field">
                            <label class="crm-field__label" for="contact-detail-postal"><?php esc_html_e('Code postal', 'default'); ?></label>
                            <input class="crm-field__input" type="text" id="contact-detail-postal" name="postal_code" maxlength="20" autocomplete="postal-code" data-contact-live>
                        </p>
                        <p class="crm-field">
                            <label class="crm-field__label" for="contact-detail-city"><?php esc_html_e('Ville', 'default'); ?></label>
                            <input class="crm-field__input" type="text" id="contact-detail-city" name="city" maxlength="80" autocomplete="address-level2" data-contact-live>
                        </p>
                        <p class="crm-field crm-field--full">
                            <label class="crm-field__label" for="contact-detail-country"><?php esc_html_e('Pays', 'default'); ?></label>
                            <input class="crm-field__input" type="text" id="contact-detail-country" name="country" maxlength="80" autocomplete="country-name" data-contact-live>
                        </p>
                    </div>
                    <?php $render_contact_custom_fields_group('coordinates'); ?>
                </section>

                <section class="contact-tab-panel" role="tabpanel" aria-labelledby="contact-tab-commercial" data-contact-tab-panel="commercial" hidden>
                    <div class="contact-detail-form__grid">
                        <p class="crm-field">
                            <label class="crm-field__label" for="contact-detail-industry"><?php esc_html_e('Secteur d\'activité', 'default'); ?></label>
                            <input class="crm-field__input" type="text" id="contact-detail-industry" name="industry" maxlength="120" data-contact-live>
                        </p>
                        <p class="crm-field">
                            <label class="crm-field__label" for="contact-detail-source"><?php esc_html_e('Origine du lead', 'default'); ?></label>
                            <select class="crm-field__input crm-field__select" id="contact-detail-source" name="source" data-contact-detail-source data-contact-live>
                                <option value=""><?php esc_html_e('Non renseigné', 'default'); ?></option>
                                <?php foreach ($contact_sources as $source_slug => $source_label) : ?>
                                    <option value="<?php echo esc_attr($source_slug); ?>"><?php echo esc_html($source_label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </p>
                        <p class="crm-field">
                            <label class="crm-field__label" for="contact-detail-priority"><?php esc_html_e('Priorité', 'default'); ?></label>
                            <select class="crm-field__input crm-field__select" id="contact-detail-priority" name="priority" data-contact-detail-priority data-contact-live>
                                <?php foreach ($contact_priorities as $priority_slug => $priority_label) : ?>
                                    <option value="<?php echo esc_attr($priority_slug); ?>"><?php echo esc_html($priority_label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </p>
                        <p class="crm-field crm-field--full">
                            <label class="crm-field__label" for="contact-detail-deal"><?php esc_html_e('Valeur estimée', 'default'); ?></label>
                            <input class="crm-field__input" type="text" id="contact-detail-deal" name="deal_value" maxlength="40" placeholder="ex. 12 000 €" data-contact-live>
                        </p>
                    </div>
                    <?php $render_contact_custom_fields_group('commercial'); ?>
                </section>

                <?php if ($can_view_finances) : ?>
                    <section class="contact-tab-panel" role="tabpanel" aria-labelledby="contact-tab-finances" data-contact-tab-panel="finances" hidden>
                        <div class="finances-embed finances-embed--contact" data-contact-finances-embed>
                            <p class="finances-embed__status" data-contact-finances-status hidden role="status"></p>
                            <div class="finances-embed__lists" data-contact-finances-lists hidden></div>
                            <p class="finances-embed__empty finances-embed__empty--panel" data-contact-finances-empty hidden>
                                <?php esc_html_e('Aucun devis ni facture pour ce contact.', 'default'); ?>
                            </p>
                            <div class="finances-embed__footer">
                                <a class="crm-modal__btn crm-modal__btn--ghost" data-contact-finances-open-board href="<?php echo esc_url(harmony_crm_get_finances_page_url()); ?>"><?php esc_html_e('Ouvrir la trésorerie', 'default'); ?></a>
                            </div>
                        </div>
                    </section>
                <?php endif; ?>

                <section class="contact-tab-panel" role="tabpanel" aria-labelledby="contact-tab-tasks" data-contact-tab-panel="tasks" hidden>
                    <div class="contact-tasks">
                        <div class="contact-tasks__toolbar">
                            <p class="contact-tasks__intro">
                                <?php esc_html_e('Suivez les prochaines actions : assignation, échéance, statut et commentaires.', 'default'); ?>
                            </p>
                            <button type="button" class="contact-tasks__add crm-modal__btn crm-modal__btn--ghost" data-contact-task-add>
                                <?php esc_html_e('Ajouter une tâche', 'default'); ?>
                            </button>
                        </div>
                        <p class="contact-tasks__empty" data-contact-tasks-empty hidden>
                            <?php esc_html_e('Aucune tâche pour ce contact.', 'default'); ?>
                        </p>
                        <div class="contact-tasks__list" data-contact-tasks-list></div>
                    </div>
                    <?php $render_contact_custom_fields_group('tasks', 'contact-custom-fields-group--after-tasks'); ?>
                </section>

                <section class="contact-tab-panel" role="tabpanel" aria-labelledby="contact-tab-notes" data-contact-tab-panel="notes" hidden>
                    <p class="crm-field crm-field--full">
                        <label class="crm-field__label" for="contact-detail-notes"><?php esc_html_e('Notes & historique', 'default'); ?></label>
                        <textarea class="crm-field__textarea" id="contact-detail-notes" name="notes" rows="14" maxlength="5000" placeholder="<?php esc_attr_e('Contexte, échanges, décisions, prochaines étapes…', 'default'); ?>" data-contact-live></textarea>
                    </p>
                    <?php $render_contact_custom_fields_group('notes'); ?>
                </section>

                <section class="contact-tab-panel" role="tabpanel" aria-labelledby="contact-tab-exchanges" data-contact-tab-panel="exchanges" hidden>
                    <div class="contact-mail-exchanges" data-contact-mail-exchanges>
                        <p class="contact-mail-exchanges__intro">
                            <?php esc_html_e('Conversations e-mail issues de votre import Gmail (.mbox). Seuls les fils où vous et le contact avez tous deux envoyé au moins un message sont affichés, avec un extrait du texte de chaque message. Si vous ne voyez que les dates, réimportez l’archive pour reconstruire l’index.', 'default'); ?>
                        </p>
                        <p class="contact-mail-exchanges__status" data-contact-mail-exchanges-status hidden></p>
                        <p class="contact-mail-exchanges__empty" data-contact-mail-exchanges-empty hidden>
                            <?php esc_html_e('Aucun échange bilatéral trouvé pour ce contact. Importez ou réimportez une archive .mbox pour alimenter l’historique.', 'default'); ?>
                        </p>
                        <div class="contact-mail-exchanges__list" data-contact-mail-exchanges-list></div>
                    </div>
                </section>
            </div>

            <footer class="contact-drawer__footer">
                <div class="crm-modal__actions contact-detail-form__actions">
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

        <template data-contact-task-template>
            <article class="contact-task" data-contact-task>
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
                        data-contact-live
                        maxlength="200"
                        placeholder="<?php esc_attr_e('Intitulé de la tâche', 'default'); ?>"
                        required
                    >
                    <button type="button" class="contact-task__remove" data-task-remove aria-label="<?php esc_attr_e('Supprimer la tâche', 'default'); ?>">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </header>
                <div class="contact-task__grid">
                    <p class="crm-field">
                        <span class="crm-field__label"><?php esc_html_e('Échéance', 'default'); ?></span>
                        <input type="date" class="crm-field__input" data-task-due data-contact-live>
                    </p>
                    <p class="crm-field">
                        <span class="crm-field__label"><?php esc_html_e('Assigné à', 'default'); ?></span>
                        <select class="crm-field__input crm-field__select" data-task-assignee data-contact-live></select>
                    </p>
                </div>
                <p class="crm-field crm-field--full">
                    <span class="crm-field__label"><?php esc_html_e('Commentaire', 'default'); ?></span>
                    <textarea class="crm-field__textarea contact-task__comment" data-task-comment data-contact-live rows="3" maxlength="2000" placeholder="<?php esc_attr_e('Détails, contexte, résultat attendu…', 'default'); ?>"></textarea>
                </p>
            </article>
        </template>
    </aside>
</div>

<?php if ($can_manage_custom_fields) : ?>
<div class="crm-modal crm-modal--contact crm-drawer" data-contact-custom-fields-manage-modal hidden>
    <div class="crm-modal__backdrop" data-contact-custom-fields-manage-close tabindex="-1" aria-hidden="true"></div>
    <aside
        class="crm-drawer__panel"
        role="dialog"
        aria-modal="true"
        aria-labelledby="contact-custom-fields-manage-title"
    >
        <button type="button" class="crm-drawer__close" data-contact-custom-fields-manage-close aria-label="<?php esc_attr_e('Fermer', 'default'); ?>">
            <span aria-hidden="true">&times;</span>
        </button>

        <header class="custom-fields-manage__header">
            <h2 class="custom-fields-manage__title" id="contact-custom-fields-manage-title">
                <?php esc_html_e('Gestion des champs personnalisés', 'default'); ?>
            </h2>
            <p class="custom-fields-manage__intro">
                <?php esc_html_e('Les champs créés apparaissent dans l’onglet choisi, après les champs standards, sur toutes les fiches contact.', 'default'); ?>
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
                    <label class="crm-field__label" for="contact-cf-manage-label"><?php esc_html_e('Libellé', 'default'); ?></label>
                    <input class="crm-field__input" type="text" id="contact-cf-manage-label" name="label" required maxlength="120" data-contact-custom-fields-manage-label>
                </p>
                <p class="crm-field">
                    <label class="crm-field__label" for="contact-cf-manage-tab"><?php esc_html_e('Onglet', 'default'); ?></label>
                    <select class="crm-field__input crm-field__select" id="contact-cf-manage-tab" name="tab" data-contact-custom-fields-manage-tab>
                        <?php foreach ($custom_field_tabs as $tab_slug => $tab_label) : ?>
                            <option value="<?php echo esc_attr($tab_slug); ?>"><?php echo esc_html($tab_label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>
                <p class="crm-field">
                    <label class="crm-field__label" for="contact-cf-manage-type"><?php esc_html_e('Type', 'default'); ?></label>
                    <select class="crm-field__input crm-field__select" id="contact-cf-manage-type" name="type" data-contact-custom-fields-manage-type>
                        <?php foreach ($custom_field_types as $type_slug => $type_label) : ?>
                            <option value="<?php echo esc_attr($type_slug); ?>"><?php echo esc_html($type_label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>
                <p class="crm-field crm-field--full" data-contact-custom-fields-manage-options-wrap hidden>
                    <label class="crm-field__label" for="contact-cf-manage-options"><?php esc_html_e('Options de la liste', 'default'); ?></label>
                    <textarea
                        class="crm-field__textarea"
                        id="contact-cf-manage-options"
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

<div class="crm-modal" data-contact-mbox-import-modal hidden>
    <div class="crm-modal__backdrop" data-contact-mbox-import-close tabindex="-1" aria-hidden="true"></div>
    <div
        class="crm-modal__dialog contacts-mbox-import"
        role="dialog"
        aria-modal="true"
        aria-labelledby="contact-mbox-import-title"
    >
        <h2 class="crm-modal__title" id="contact-mbox-import-title">
            <?php esc_html_e('Importer des contacts depuis Gmail', 'default'); ?>
        </h2>
        <p class="crm-modal__text">
            <?php esc_html_e('Choisissez un fichier .mbox issu de Google Takeout (service Mail). Seules les adresses avec au moins un échange bilatéral (vous et le contact avez tous deux envoyé un e-mail) sont importées comme contacts. Les doublons déjà en base sont ignorés.', 'default'); ?>
            <?php if ($mbox_max_upload_bytes > 0) : ?>
                <?php
                printf(
                    ' %s',
                    esc_html(
                        sprintf(
                            /* translators: %s: maximum upload size */
                            __('Taille maximale d’envoi : %s.', 'default'),
                            size_format($mbox_max_upload_bytes)
                        )
                    )
                );
                ?>
            <?php endif; ?>
        </p>
        <p class="contact-detail-modal__feedback" data-contact-mbox-import-feedback hidden role="alert"></p>
        <form class="contacts-mbox-import__form" data-contact-mbox-import-form novalidate>
            <p class="crm-field crm-field--full">
                <label class="crm-field__label" for="contact-mbox-import-file"><?php esc_html_e('Archive .mbox', 'default'); ?></label>
                <input
                    class="crm-field__input contacts-mbox-import__file"
                    type="file"
                    id="contact-mbox-import-file"
                    name="mbox"
                    accept=".mbox"
                    required
                    data-contact-mbox-import-file
                >
            </p>
            <?php if ($mbox_ai_pipeline_enabled) : ?>
                <p class="crm-field crm-field--full">
                    <label class="access-roles__perm-label contacts-mbox-import__ai-toggle">
                        <input
                            type="checkbox"
                            name="use_ai_classification"
                            value="1"
                            checked
                            data-contact-mbox-import-use-ai
                        >
                        <?php esc_html_e('Classer chaque contact avec ChatGPT selon les échanges e-mail', 'default'); ?>
                    </label>
                    <span class="contacts-mbox-import__ai-hint">
                        <?php esc_html_e('L’IA reçoit vos colonnes du pipeline et des extraits des fils où la discussion est lancée (échange bilatéral), puis choisit la colonne la plus adaptée à l’enregistrement en base.', 'default'); ?>
                    </span>
                </p>
            <?php endif; ?>
            <p class="crm-field crm-field--full">
                <label class="crm-field__label" for="contact-mbox-import-stage">
                    <?php
                    echo $mbox_ai_pipeline_enabled
                        ? esc_html__('Colonne par défaut (si l’IA ne répond pas)', 'default')
                        : esc_html__('Colonne du pipeline', 'default');
                    ?>
                </label>
                <select class="crm-field__input crm-field__select" id="contact-mbox-import-stage" name="stage" data-contact-mbox-import-stage>
                    <?php foreach ($stages as $stage_slug => $stage_label) : ?>
                        <option value="<?php echo esc_attr($stage_slug); ?>"><?php echo esc_html($stage_label); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
            <div class="crm-modal__actions">
                <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-contact-mbox-import-close>
                    <?php esc_html_e('Annuler', 'default'); ?>
                </button>
                <span class="crm-modal__actions-spacer" aria-hidden="true"></span>
                <button type="submit" class="crm-modal__btn crm-modal__btn--primary" data-contact-mbox-import-submit>
                    <?php esc_html_e('Lancer l’import', 'default'); ?>
                </button>
            </div>
        </form>
    </div>
</div>

<div class="crm-modal" data-contact-custom-field-delete-modal hidden>
    <div class="crm-modal__backdrop" data-contact-custom-field-delete-close tabindex="-1" aria-hidden="true"></div>
    <div
        class="crm-modal__dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="contact-custom-field-delete-title"
        aria-describedby="contact-custom-field-delete-desc"
    >
        <h2 class="crm-modal__title" id="contact-custom-field-delete-title">
            <?php esc_html_e('Supprimer le champ personnalisé', 'default'); ?>
        </h2>
        <p class="crm-modal__notice" id="contact-custom-field-delete-desc" data-contact-custom-field-delete-text></p>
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