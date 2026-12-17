<?php

declare(strict_types=1);

$list = harmony_crm_query_organizations('', 1, HARMONY_CRM_ORGANIZATIONS_LIST_PAGE_SIZE, true);
$organizations = is_array($list['items'] ?? null) ? $list['items'] : [];
$total = (int) ($list['total'] ?? count($organizations));
$list_page = max(1, (int) ($list['page'] ?? 1));
$list_total_pages = max(1, (int) ($list['total_pages'] ?? 1));
$contacts_url = harmony_crm_get_contacts_page_url();
$can_view_finances = harmony_crm_current_user_can_view('finances');
$can_edit_crm = harmony_crm_current_user_can_edit_crm();
$contact_pipeline_stages = harmony_crm_get_contact_pipeline_stages();
$first_contact_stage = harmony_crm_get_first_pipeline_stage_slug();
?>

<div
    class="organizations-board"
    data-module="organizationsBoard"
    data-empty-label="<?php esc_attr_e('Aucune organisation avec échange bilatéral trouvée.', 'default'); ?>"
    data-empty-all-label="<?php esc_attr_e('Aucune organisation', 'default'); ?>"
    data-count-singular="<?php echo esc_attr(__('%d organisation', 'default')); ?>"
    data-count-plural="<?php echo esc_attr(__('%d organisations', 'default')); ?>"
    data-contacts-url="<?php echo esc_url($contacts_url); ?>"
    data-can-edit="<?php echo $can_edit_crm ? '1' : '0'; ?>"
    data-initial-page="<?php echo esc_attr((string) $list_page); ?>"
    data-total-pages="<?php echo esc_attr((string) $list_total_pages); ?>"
    role="region"
    aria-label="<?php esc_attr_e('Liste des organisations', 'default'); ?>"
>
    <header class="organizations-board__toolbar">
        <div class="organizations-board__toolbar-row organizations-board__toolbar-row--primary">
            <div class="organizations-board__summary">
                <p class="organizations-board__count" data-organizations-count>
                    <?php
                    printf(
                        esc_html(_n('%d organisation', '%d organisations', $total, 'default')),
                        $total
                    );
                    ?>
                </p>
                <label class="organizations-board__filter organizations-board__filter--all">
                    <input type="checkbox" class="organizations-board__show-all" data-organizations-show-all value="1">
                    <span><?php esc_html_e('Afficher toutes les organisations', 'default'); ?></span>
                </label>
            </div>
            <div class="organizations-board__toolbar-actions">
                <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-organizations-sync>
                    <?php esc_html_e('Synchronisation des organisations', 'default'); ?>
                </button>
                <button type="button" class="organizations-board__cta crm-modal__btn crm-modal__btn--primary" data-organization-create>
                    <?php esc_html_e('Nouvelle organisation', 'default'); ?>
                </button>
            </div>
        </div>
        <div class="organizations-board__toolbar-row organizations-board__toolbar-row--search">
            <label class="organizations-board__search">
                <span class="organizations-board__search-label"><?php esc_html_e('Rechercher', 'default'); ?></span>
                <input
                    class="crm-field__input organizations-board__search-input"
                    type="search"
                    name="q"
                    placeholder="<?php esc_attr_e('Nom, domaine, secteur, ville…', 'default'); ?>"
                    autocomplete="off"
                    data-organizations-search
                >
            </label>
        </div>
        <p class="organizations-board__sync-feedback contact-detail-modal__feedback contact-detail-modal__feedback--muted" data-organizations-sync-feedback hidden role="status"></p>
    </header>

    <div class="organizations-board__panel">
        <table class="organizations-board__table" data-organizations-table>
            <colgroup>
                <col class="organizations-board__col-org">
                <col class="organizations-board__col-coords">
                <col class="organizations-board__col-exchanges">
                <col class="organizations-board__col-contacts">
                <col class="organizations-board__col-date">
            </colgroup>
            <thead>
                <tr>
                    <th scope="col" class="organizations-board__col-org"><?php esc_html_e('Organisation', 'default'); ?></th>
                    <th scope="col" class="organizations-board__col-coords"><?php esc_html_e('Coordonnées', 'default'); ?></th>
                    <th scope="col" class="organizations-board__col-exchanges"><?php esc_html_e('Échanges', 'default'); ?></th>
                    <th scope="col" class="organizations-board__col-contacts"><?php esc_html_e('Contacts', 'default'); ?></th>
                    <th scope="col" class="organizations-board__col-date"><?php esc_html_e('Mis à jour', 'default'); ?></th>
                </tr>
            </thead>
            <tbody data-organizations-tbody>
                <?php if ($organizations === []) : ?>
                    <tr data-organizations-empty-row>
                        <td colspan="5" class="organizations-board__empty">
                            <?php esc_html_e('Aucune entreprise avec échange bilatéral. Importez un .mbox ou cochez « Afficher toutes les organisations ».', 'default'); ?>
                        </td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($organizations as $organization) : ?>
                        <?php
                        if (is_array($organization)) {
                            harmony_crm_render_organization_table_row($organization);
                        }
                        ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
        <p class="organizations-board__load-more-wrap" data-organizations-load-more-wrap<?php echo $list_total_pages > $list_page ? '' : ' hidden'; ?>>
            <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-organizations-load-more>
                <?php esc_html_e('Charger plus', 'default'); ?>
            </button>
        </p>
    </div>
</div>

<div class="crm-modal crm-modal--contact crm-modal--organization crm-drawer" data-organization-detail-modal hidden>
    <div class="crm-modal__backdrop" data-organization-detail-close tabindex="-1" aria-hidden="true"></div>
    <aside
        class="crm-drawer__panel"
        role="dialog"
        aria-modal="true"
        aria-labelledby="organization-detail-title"
    >
        <button type="button" class="crm-drawer__close" data-organization-detail-close aria-label="<?php esc_attr_e('Fermer', 'default'); ?>">
            <span aria-hidden="true">&times;</span>
        </button>

        <header class="contact-hero contact-hero--organization">
            <div class="contact-hero__main">
                <div class="contact-hero__avatar" data-organization-hero-avatar aria-hidden="true"></div>
                <div class="contact-hero__identity">
                    <h2 class="contact-hero__name" id="organization-detail-title" data-organization-hero-name>
                        <?php esc_html_e('Organisation', 'default'); ?>
                    </h2>
                    <p class="contact-hero__role" data-organization-hero-meta></p>
                    <p class="contact-hero__updated" data-organization-hero-updated></p>
                </div>
            </div>
            <div class="contact-hero__actions">
                <a class="contact-hero__action" data-organization-hero-email-link href="#" hidden>
                    <?php esc_html_e('E-mail', 'default'); ?>
                </a>
                <a class="contact-hero__action" data-organization-hero-phone-link href="#" hidden>
                    <?php esc_html_e('Appeler', 'default'); ?>
                </a>
                <a class="contact-hero__action" data-organization-hero-website-link href="#" target="_blank" rel="noopener noreferrer" hidden>
                    <?php esc_html_e('Site web', 'default'); ?>
                </a>
            </div>
        </header>

        <p class="contact-detail-modal__feedback" data-organization-detail-feedback hidden role="alert"></p>

        <div class="contact-tabs" role="tablist" aria-label="<?php esc_attr_e('Sections fiche organisation', 'default'); ?>" data-organization-tabs>
            <button type="button" class="contact-tabs__tab contact-tabs__tab--active" role="tab" aria-selected="true" data-organization-tab="overview" id="organization-tab-overview">
                <?php esc_html_e('Synthèse', 'default'); ?>
            </button>
            <button type="button" class="contact-tabs__tab" role="tab" aria-selected="false" data-organization-tab="profile" id="organization-tab-profile">
                <?php esc_html_e('Fiche', 'default'); ?>
            </button>
            <button type="button" class="contact-tabs__tab" role="tab" aria-selected="false" data-organization-tab="contacts" id="organization-tab-contacts" data-organization-tab-saved-only>
                <?php esc_html_e('Contacts', 'default'); ?>
            </button>
            <?php if ($can_view_finances) : ?>
                <button type="button" class="contact-tabs__tab" role="tab" aria-selected="false" data-organization-tab="finances" id="organization-tab-finances" data-organization-tab-saved-only>
                    <?php esc_html_e('Devis & factures', 'default'); ?>
                </button>
            <?php endif; ?>
            <button type="button" class="contact-tabs__tab" role="tab" aria-selected="false" data-organization-tab="exchanges" id="organization-tab-exchanges" data-organization-tab-saved-only>
                <?php esc_html_e('Historique des échanges', 'default'); ?>
            </button>
        </div>

        <form class="contact-detail-form organization-detail-form" data-organization-detail-form novalidate>
            <input type="hidden" name="organization_id" value="" data-organization-id-input>

            <div class="contact-drawer__body">
                <section class="contact-tab-panel" role="tabpanel" aria-labelledby="organization-tab-overview" data-organization-tab-panel="overview">
                    <div class="contact-overview">
                        <div class="contact-overview__grid">
                            <div class="contact-overview__card contact-overview__card--highlight">
                                <h3 class="contact-overview__label"><?php esc_html_e('Contacts liés', 'default'); ?></h3>
                                <p class="contact-overview__value contact-overview__value--lg" data-organization-overview-contacts>—</p>
                            </div>
                            <?php if ($can_view_finances) : ?>
                                <div class="contact-overview__card">
                                    <h3 class="contact-overview__label"><?php esc_html_e('Budget', 'default'); ?></h3>
                                    <p class="contact-overview__value" data-organization-overview-budget>—</p>
                                    <p class="contact-overview__meta" data-organization-overview-budget-meta><?php esc_html_e('Total HT des devis rattachés', 'default'); ?></p>
                                </div>
                                <div class="contact-overview__card">
                                    <h3 class="contact-overview__label"><?php esc_html_e('Total factures', 'default'); ?></h3>
                                    <p class="contact-overview__value" data-organization-overview-invoices-total>—</p>
                                    <p class="contact-overview__meta"><?php esc_html_e('Montant TTC cumulé', 'default'); ?></p>
                                </div>
                            <?php endif; ?>
                            <div class="contact-overview__card">
                                <h3 class="contact-overview__label"><?php esc_html_e('Domaine e-mail', 'default'); ?></h3>
                                <p class="contact-overview__value" data-organization-overview-domain>—</p>
                            </div>
                            <div class="contact-overview__card">
                                <h3 class="contact-overview__label"><?php esc_html_e('Secteur', 'default'); ?></h3>
                                <p class="contact-overview__value" data-organization-overview-sector>—</p>
                            </div>
                            <div class="contact-overview__card">
                                <h3 class="contact-overview__label"><?php esc_html_e('Ville', 'default'); ?></h3>
                                <p class="contact-overview__value" data-organization-overview-city>—</p>
                            </div>
                        </div>
                        <div class="contact-overview__card">
                            <h3 class="contact-overview__label"><?php esc_html_e('Notes (aperçu)', 'default'); ?></h3>
                            <p class="contact-overview__notes" data-organization-overview-notes>—</p>
                        </div>
                    </div>
                </section>

                <section class="contact-tab-panel" role="tabpanel" aria-labelledby="organization-tab-profile" data-organization-tab-panel="profile" hidden>
                    <div class="contact-detail-form__grid organization-detail-form__grid">
                        <p class="crm-field crm-field--full">
                            <label class="crm-field__label" for="organization-detail-name"><?php esc_html_e('Raison sociale', 'default'); ?></label>
                            <input class="crm-field__input" type="text" id="organization-detail-name" name="name" required maxlength="160" data-organization-field data-organization-live>
                        </p>
                        <p class="crm-field">
                            <label class="crm-field__label" for="organization-detail-sector"><?php esc_html_e('Secteur', 'default'); ?></label>
                            <input class="crm-field__input" type="text" id="organization-detail-sector" name="sector" maxlength="120" data-organization-field data-organization-live>
                        </p>
                        <p class="crm-field">
                            <label class="crm-field__label" for="organization-detail-city"><?php esc_html_e('Ville', 'default'); ?></label>
                            <input class="crm-field__input" type="text" id="organization-detail-city" name="city" maxlength="120" data-organization-field data-organization-live>
                        </p>
                        <p class="crm-field">
                            <label class="crm-field__label" for="organization-detail-email"><?php esc_html_e('E-mail', 'default'); ?></label>
                            <input class="crm-field__input" type="email" id="organization-detail-email" name="email" maxlength="160" autocomplete="email" data-organization-field data-organization-live>
                        </p>
                        <p class="crm-field">
                            <label class="crm-field__label" for="organization-detail-phone"><?php esc_html_e('Téléphone', 'default'); ?></label>
                            <input class="crm-field__input" type="tel" id="organization-detail-phone" name="phone" maxlength="40" autocomplete="tel" data-organization-field data-organization-live>
                        </p>
                        <p class="crm-field crm-field--full">
                            <label class="crm-field__label" for="organization-detail-website"><?php esc_html_e('Site web', 'default'); ?></label>
                            <input class="crm-field__input" type="url" id="organization-detail-website" name="website" maxlength="200" placeholder="https://" data-organization-field data-organization-live>
                        </p>
                        <p class="crm-field crm-field--full">
                            <label class="crm-field__label" for="organization-detail-notes"><?php esc_html_e('Notes', 'default'); ?></label>
                            <textarea class="crm-field__input crm-field__textarea" id="organization-detail-notes" name="notes" rows="8" data-organization-field data-organization-live></textarea>
                        </p>
                    </div>
                </section>

                <section class="contact-tab-panel" role="tabpanel" aria-labelledby="organization-tab-contacts" data-organization-tab-panel="contacts" hidden>
                    <div class="organization-contacts" data-organization-contacts>
                        <p class="organization-contacts__intro">
                            <?php esc_html_e('Contacts rattachés par lien organisation, entreprise ou domaine d’e-mail professionnel.', 'default'); ?>
                        </p>
                        <?php if ($can_edit_crm) : ?>
                            <p class="organization-contacts__create-hint" data-organization-contact-create-hint>
                                <?php esc_html_e('Enregistrez l’organisation avant de créer un contact rattaché.', 'default'); ?>
                            </p>
                        <?php endif; ?>
                        <p class="organization-contacts__status" data-organization-contacts-status hidden></p>
                        <p class="organization-contacts__empty" data-organization-contacts-empty hidden>
                            <?php esc_html_e('Aucun contact lié à cette organisation pour le moment.', 'default'); ?>
                        </p>
                        <ul class="organization-contacts__list" data-organization-contacts-list></ul>
                        <?php if ($can_edit_crm) : ?>
                            <button
                                type="button"
                                class="organization-contacts__add-contact"
                                data-organization-contact-create-open
                                hidden
                            >
                                <span class="organization-contacts__add-contact-label"><?php esc_html_e('Ajouter un contact', 'default'); ?></span>
                                <span class="organization-contacts__add-contact-icon" aria-hidden="true">+</span>
                            </button>
                            <div class="organization-contacts__create" data-organization-contact-create-panel hidden>
                                <h3 class="organization-contacts__create-title"><?php esc_html_e('Nouveau contact', 'default'); ?></h3>
                                <div class="organization-contacts__create-form" data-organization-contact-create-form>
                                    <div class="organization-contacts__create-grid">
                                        <p class="crm-field crm-field--full">
                                            <label class="crm-field__label" for="organization-contact-create-name"><?php esc_html_e('Nom complet', 'default'); ?></label>
                                            <input class="crm-field__input" type="text" id="organization-contact-create-name" maxlength="120" autocomplete="name" data-organization-contact-create-name required>
                                        </p>
                                        <p class="crm-field">
                                            <label class="crm-field__label" for="organization-contact-create-email"><?php esc_html_e('E-mail', 'default'); ?></label>
                                            <input class="crm-field__input" type="email" id="organization-contact-create-email" maxlength="120" autocomplete="email" data-organization-contact-create-email>
                                        </p>
                                        <p class="crm-field">
                                            <label class="crm-field__label" for="organization-contact-create-phone"><?php esc_html_e('Téléphone', 'default'); ?></label>
                                            <input class="crm-field__input" type="tel" id="organization-contact-create-phone" maxlength="40" autocomplete="tel" data-organization-contact-create-phone>
                                        </p>
                                        <p class="crm-field crm-field--full">
                                            <label class="crm-field__label" for="organization-contact-create-stage"><?php esc_html_e('Étape du pipeline', 'default'); ?></label>
                                            <select class="crm-field__input crm-field__select" id="organization-contact-create-stage" data-organization-contact-create-stage>
                                                <?php foreach ($contact_pipeline_stages as $stage_slug => $stage_label) : ?>
                                                    <option value="<?php echo esc_attr($stage_slug); ?>"<?php selected($stage_slug, $first_contact_stage); ?>>
                                                        <?php echo esc_html($stage_label); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </p>
                                    </div>
                                    <p class="organization-contacts__create-actions">
                                        <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-organization-contact-create-cancel>
                                            <?php esc_html_e('Annuler', 'default'); ?>
                                        </button>
                                        <button type="button" class="crm-modal__btn crm-modal__btn--primary" data-organization-contact-create-submit>
                                            <?php esc_html_e('Créer le contact', 'default'); ?>
                                        </button>
                                    </p>
                                    <p class="contact-detail-modal__feedback" data-organization-contact-create-feedback hidden role="alert"></p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

                <?php if ($can_view_finances) : ?>
                    <section class="contact-tab-panel" role="tabpanel" aria-labelledby="organization-tab-finances" data-organization-tab-panel="finances" hidden>
                        <div class="finances-embed finances-embed--contact" data-organization-finances-embed>
                            <p class="finances-embed__status" data-organization-finances-status hidden role="status"></p>
                            <div class="finances-embed__lists" data-organization-finances-lists hidden></div>
                            <p class="finances-embed__empty finances-embed__empty--panel" data-organization-finances-empty hidden>
                                <?php esc_html_e('Aucun devis ni facture pour cette organisation.', 'default'); ?>
                            </p>
                            <div class="finances-embed__footer">
                                <a class="crm-modal__btn crm-modal__btn--ghost" href="<?php echo esc_url(harmony_crm_get_finances_page_url()); ?>"><?php esc_html_e('Ouvrir la trésorerie', 'default'); ?></a>
                            </div>
                        </div>
                    </section>
                <?php endif; ?>

                <section class="contact-tab-panel" role="tabpanel" aria-labelledby="organization-tab-exchanges" data-organization-tab-panel="exchanges" hidden>
                    <div class="contact-mail-exchanges" data-organization-mail-exchanges>
                        <p class="contact-mail-exchanges__intro">
                            <?php esc_html_e('Échanges e-mail agrégés pour tous les contacts de l’organisation (fils bilatéraux issus de l’import .mbox), avec un extrait du texte de chaque message. Réimportez l’archive si seules les dates s’affichent.', 'default'); ?>
                        </p>
                        <p class="contact-mail-exchanges__status" data-organization-mail-exchanges-status hidden></p>
                        <p class="contact-mail-exchanges__empty" data-organization-mail-exchanges-empty hidden>
                            <?php esc_html_e('Aucun échange bilatéral trouvé pour cette organisation.', 'default'); ?>
                        </p>
                        <div class="contact-mail-exchanges__list" data-organization-mail-exchanges-list></div>
                    </div>
                </section>
            </div>

            <footer class="contact-drawer__footer">
                <div class="crm-modal__actions contact-detail-form__actions">
                    <button type="button" class="crm-modal__btn crm-modal__btn--ghost crm-modal__btn--danger" data-organization-delete hidden>
                        <?php esc_html_e('Supprimer', 'default'); ?>
                    </button>
                    <span class="crm-modal__actions-spacer" aria-hidden="true"></span>
                    <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-organization-detail-close>
                        <?php esc_html_e('Fermer', 'default'); ?>
                    </button>
                    <button type="submit" class="crm-modal__btn crm-modal__btn--primary" data-organization-save>
                        <?php esc_html_e('Enregistrer', 'default'); ?>
                    </button>
                </div>
            </footer>
        </form>
    </aside>
</div>