<?php

declare(strict_types=1);

$can_edit = harmony_crm_current_user_can_edit_crm();
$can_view_finances = harmony_crm_current_user_can_view('finances');
$contacts_url = harmony_crm_get_contacts_page_url();
$organizations_url = harmony_crm_get_organizations_page_url();
$projects_url = function_exists('harmony_crm_get_projects_page_url') ? harmony_crm_get_projects_page_url() : '';
?>

<div
    class="finances-board"
    data-module="financesBoard"
    data-can-edit="<?php echo $can_edit ? '1' : '0'; ?>"
    data-contacts-url="<?php echo esc_url($contacts_url); ?>"
    data-organizations-url="<?php echo esc_url($organizations_url); ?>"
    data-projects-url="<?php echo esc_url($projects_url); ?>"
    role="region"
    aria-label="<?php esc_attr_e('Devis et factures', 'default'); ?>"
>
    <header class="finances-board__toolbar">
        <div class="finances-board__intro">
            <h2 class="finances-board__heading"><?php esc_html_e('Devis et factures', 'default'); ?></h2>
            <p class="finances-board__period-label" data-finances-period-label></p>
        </div>
        <div class="finances-board__toolbar-actions">
            <?php if ($can_edit) : ?>
                <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-finances-add-quote>
                    <?php esc_html_e('Ajouter un devis', 'default'); ?>
                </button>
                <button type="button" class="crm-modal__btn crm-modal__btn--primary" data-finances-add-invoice>
                    <?php esc_html_e('Ajouter une facture', 'default'); ?>
                </button>
                <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-finances-bulk-open>
                    <?php esc_html_e('Importer plusieurs PDF', 'default'); ?>
                </button>
            <?php elseif ($can_view_finances) : ?>
                <p class="finances-board__readonly-hint"><?php esc_html_e('Lecture seule — vous ne pouvez pas ajouter de documents.', 'default'); ?></p>
            <?php endif; ?>
        </div>
    </header>

    <div class="finances-board__filters">
        <div class="finances-board__filters-row">
            <div class="finances-board__period" role="group" aria-label="<?php esc_attr_e('Période', 'default'); ?>">
                <button type="button" class="finances-board__chip finances-board__chip--active" data-finances-period="this_year"><?php esc_html_e('Cette année', 'default'); ?></button>
                <button type="button" class="finances-board__chip" data-finances-period="prev_year"><?php esc_html_e('Année précédente', 'default'); ?></button>
                <button type="button" class="finances-board__chip" data-finances-period="all"><?php esc_html_e('Toutes les années', 'default'); ?></button>
                <button type="button" class="finances-board__chip" data-finances-period="custom"><?php esc_html_e('Période personnalisée', 'default'); ?></button>
            </div>
            <label class="finances-board__compare">
                <input type="checkbox" data-finances-compare>
                <span><?php esc_html_e('Comparer à la même période N-1', 'default'); ?></span>
            </label>
        </div>
        <div class="finances-board__custom-range" data-finances-custom-range hidden>
            <div class="finances-board__custom-range-inner">
                <p class="finances-board__custom-range-title"><?php esc_html_e('Intervalle personnalisé', 'default'); ?></p>
                <div class="finances-board__custom-range-fields">
                    <label class="finances-board__custom-field">
                        <span class="finances-board__custom-label"><?php esc_html_e('Date de début', 'default'); ?></span>
                        <input type="date" class="crm-field__input finances-board__custom-date" data-finances-from>
                    </label>
                    <span class="finances-board__custom-sep" aria-hidden="true">→</span>
                    <label class="finances-board__custom-field">
                        <span class="finances-board__custom-label"><?php esc_html_e('Date de fin', 'default'); ?></span>
                        <input type="date" class="crm-field__input finances-board__custom-date" data-finances-to>
                    </label>
                    <button type="button" class="crm-modal__btn crm-modal__btn--primary finances-board__custom-apply" data-finances-apply-custom><?php esc_html_e('Appliquer la période', 'default'); ?></button>
                </div>
            </div>
        </div>
    </div>

    <div class="finances-board__kpis finances-board__kpis--commercial">
        <article class="finances-kpi">
            <h3 class="finances-kpi__title"><?php esc_html_e('Devis envoyés', 'default'); ?></h3>
            <p class="finances-kpi__value" data-finances-kpi-quotes-count>—</p>
            <p class="finances-kpi__sub" data-finances-kpi-quotes-ht></p>
            <p class="finances-kpi__compare" data-finances-kpi-quotes-compare hidden></p>
        </article>
        <article class="finances-kpi">
            <h3 class="finances-kpi__title"><?php esc_html_e('Facturé HT (période)', 'default'); ?></h3>
            <p class="finances-kpi__value" data-finances-kpi-invoiced-ht>—</p>
            <p class="finances-kpi__compare" data-finances-kpi-invoiced-compare hidden></p>
        </article>
    </div>

    <section class="finances-situation" aria-label="<?php esc_attr_e('Situation des factures', 'default'); ?>">
        <header class="finances-situation__header">
            <h3 class="finances-situation__title"><?php esc_html_e('Factures — payé ou pas ?', 'default'); ?></h3>
            <p class="finances-situation__lead"><?php esc_html_e('Montants encore dus sur l’ensemble de vos factures (hors filtre de période). Les encaissements ci-dessous sont ceux reçus sur la période choisie.', 'default'); ?></p>
        </header>
        <div class="finances-situation__amounts">
            <article class="finances-situation__amount finances-situation__amount--due">
                <span class="finances-situation__amount-label"><?php esc_html_e('Reste à encaisser', 'default'); ?></span>
                <strong class="finances-situation__amount-value" data-finances-kpi-balance-ttc>—</strong>
                <span class="finances-situation__amount-meta" data-finances-kpi-balance-meta></span>
            </article>
            <article class="finances-situation__amount finances-situation__amount--collected">
                <span class="finances-situation__amount-label"><?php esc_html_e('Encaissé sur la période', 'default'); ?></span>
                <strong class="finances-situation__amount-value" data-finances-kpi-collected-ttc>—</strong>
                <span class="finances-situation__amount-meta finances-situation__amount-meta--muted"><?php esc_html_e('Somme des paiements enregistrés', 'default'); ?></span>
                <span class="finances-situation__compare" data-finances-kpi-collected-compare hidden></span>
            </article>
        </div>
        <div class="finances-situation__filters" role="group" aria-label="<?php esc_attr_e('Filtrer par état de paiement', 'default'); ?>">
            <button type="button" class="finances-situation__chip finances-situation__chip--active" data-finances-situation-filter="">
                <?php esc_html_e('Toutes', 'default'); ?>
                <span class="finances-situation__chip-count" data-finances-sit-count-all>0</span>
            </button>
            <button type="button" class="finances-situation__chip finances-situation__chip--paid" data-finances-situation-filter="paid">
                <?php esc_html_e('Payées', 'default'); ?>
                <span class="finances-situation__chip-count" data-finances-sit-count-paid>0</span>
            </button>
            <button type="button" class="finances-situation__chip finances-situation__chip--partial" data-finances-situation-filter="partial">
                <?php esc_html_e('Partielles', 'default'); ?>
                <span class="finances-situation__chip-count" data-finances-sit-count-partial>0</span>
            </button>
            <button type="button" class="finances-situation__chip finances-situation__chip--unpaid" data-finances-situation-filter="unpaid">
                <?php esc_html_e('À payer', 'default'); ?>
                <span class="finances-situation__chip-count" data-finances-sit-count-unpaid>0</span>
            </button>
            <button type="button" class="finances-situation__chip finances-situation__chip--overdue" data-finances-situation-filter="overdue">
                <?php esc_html_e('En retard', 'default'); ?>
                <span class="finances-situation__chip-count" data-finances-sit-count-overdue>0</span>
            </button>
        </div>
    </section>

    <div class="finances-board__chart-wrap">
        <div class="finances-board__chart-mode">
            <button type="button" class="finances-board__chip finances-board__chip--active" data-finances-chart-mode="activity"><?php esc_html_e('Activité commerciale', 'default'); ?></button>
            <button type="button" class="finances-board__chip" data-finances-chart-mode="collections"><?php esc_html_e('Encaissements', 'default'); ?></button>
            <button type="button" class="finances-board__chip" data-finances-chart-zoom="year"><?php esc_html_e('Vue annuelle', 'default'); ?></button>
        </div>
        <div class="finances-board__chart" data-finances-chart>
            <canvas class="finances-board__chart-canvas" data-finances-chart-canvas role="img" aria-label="<?php esc_attr_e('Graphique mensuel', 'default'); ?>"></canvas>
        </div>
    </div>

    <div class="finances-board__lists" data-finances-lists>
        <div class="finances-board__list-period" data-finances-list-period hidden>
            <p class="finances-board__list-period-text">
                <span data-finances-list-period-label></span>
            </p>
            <button type="button" class="crm-modal__btn crm-modal__btn--ghost finances-board__list-period-clear" data-finances-clear-month>
                <?php esc_html_e('Afficher toute la période', 'default'); ?>
            </button>
        </div>
        <div class="finances-board__list-toolbar">
            <div class="finances-board__list-toolbar-row finances-board__list-toolbar-row--primary">
                <div class="finances-board__tabs" role="tablist" aria-label="<?php esc_attr_e('Type de document', 'default'); ?>">
                    <button type="button" class="finances-board__tab finances-board__tab--active" data-finances-tab="quote" role="tab"><?php esc_html_e('Devis', 'default'); ?></button>
                    <button type="button" class="finances-board__tab" data-finances-tab="invoice" role="tab"><?php esc_html_e('Factures', 'default'); ?></button>
                </div>
                <div class="finances-board__list-filters">
                    <input type="search" class="crm-field__input finances-board__search" placeholder="<?php esc_attr_e('Référence ou client…', 'default'); ?>" data-finances-search>
                    <select class="crm-field__input crm-field__select finances-board__status" data-finances-doc-status aria-label="<?php esc_attr_e('État', 'default'); ?>">
                        <option value=""><?php esc_html_e('Tous les états', 'default'); ?></option>
                    </select>
                    <label class="finances-board__filter-check" data-finances-filter-relance-wrap hidden>
                        <input type="checkbox" data-finances-filter-relance>
                        <span><?php esc_html_e('À relancer', 'default'); ?></span>
                    </label>
                </div>
                <button type="button" class="crm-modal__btn crm-modal__btn--ghost finances-board__export" data-finances-export-csv><?php esc_html_e('Export CSV', 'default'); ?></button>
            </div>
            <p class="finances-board__list-hint"><?php esc_html_e('Le tableau liste tous les documents. Les indicateurs et le graphique respectent la période choisie en haut de page.', 'default'); ?></p>
            <p class="finances-board__list-count" data-finances-list-count aria-live="polite"></p>
        </div>
        <div class="finances-board__table-wrap">
            <table class="finances-board__table">
                <thead data-finances-thead></thead>
                <tbody data-finances-tbody></tbody>
            </table>
        </div>
    </div>

    <p class="finances-board__feedback" data-finances-feedback hidden role="status"></p>
</div>

<div class="crm-modal crm-modal--finances crm-drawer" data-finances-detail-modal hidden>
    <div class="crm-modal__backdrop" data-finances-detail-modal-close tabindex="-1" aria-hidden="true"></div>
    <aside
        class="crm-drawer__panel finances-drawer__panel finances-detail-drawer__panel"
        role="dialog"
        aria-modal="true"
        aria-labelledby="finances-detail-drawer-title"
    >
        <button type="button" class="crm-drawer__close" data-finances-detail-modal-close aria-label="<?php esc_attr_e('Fermer', 'default'); ?>">
            <span aria-hidden="true">&times;</span>
        </button>
        <header class="finances-drawer__header finances-detail-drawer__header">
            <div class="finances-detail-drawer__masthead">
                <p class="finances-detail-drawer__kind" data-finances-detail-kind></p>
                <span class="finances-detail-drawer__status" data-finances-detail-status></span>
            </div>
            <h2 class="finances-drawer__title" id="finances-detail-drawer-title" data-finances-detail-title><?php esc_html_e('Détail', 'default'); ?></h2>
            <p class="finances-detail-drawer__subtitle" data-finances-detail-subtitle hidden></p>
        </header>
        <div class="contact-drawer__body finances-detail-drawer__body">
            <div data-finances-detail-body></div>
        </div>
        <footer class="contact-drawer__footer finances-detail-drawer__footer" data-finances-detail-footer hidden>
            <div class="finances-detail-drawer__footer-actions" data-finances-detail-footer-actions></div>
        </footer>
    </aside>
</div>

<div class="crm-modal crm-modal--finances crm-drawer" data-finances-doc-modal hidden>
    <div class="crm-modal__backdrop" data-finances-doc-modal-close tabindex="-1" aria-hidden="true"></div>
    <aside
        class="crm-drawer__panel finances-drawer__panel"
        role="dialog"
        aria-modal="true"
        aria-labelledby="finances-doc-modal-title"
    >
        <button type="button" class="crm-drawer__close" data-finances-doc-modal-close aria-label="<?php esc_attr_e('Fermer', 'default'); ?>">
            <span aria-hidden="true">&times;</span>
        </button>
        <header class="finances-drawer__header">
            <h2 class="finances-drawer__title" id="finances-doc-modal-title" data-finances-doc-modal-title></h2>
        </header>
        <form class="finances-form finances-drawer__form" data-finances-doc-form>
            <input type="hidden" name="id" data-finances-field-id value="0">
            <input type="hidden" name="doc_type" data-finances-field-type value="quote">
            <div class="contact-drawer__body finances-drawer__body">
                <div class="finances-form__upload" data-finances-upload-step>
                    <p class="finances-form__upload-intro"><?php esc_html_e('Commencez par déposer le PDF : l’IA extrait référence, montants, dates et client, puis vous validez avant enregistrement.', 'default'); ?></p>
                    <div class="crm-file-drop finances-form__full" data-crm-file-drop>
                        <label class="sr-only" for="finances-doc-pdf-input"><?php esc_html_e('Document PDF', 'default'); ?></label>
                        <input
                            type="file"
                            id="finances-doc-pdf-input"
                            class="crm-file-drop__input"
                            name="pdf"
                            accept="application/pdf"
                            data-finances-field-pdf
                            required
                        >
                        <label class="crm-file-drop__surface" for="finances-doc-pdf-input" tabindex="0">
                            <span class="crm-file-drop__icon" aria-hidden="true"></span>
                            <span class="crm-file-drop__lead" data-crm-file-drop-lead><?php esc_html_e('Déposez votre PDF ici', 'default'); ?></span>
                            <span class="crm-file-drop__hint" data-crm-file-drop-hint><?php esc_html_e('ou cliquez pour parcourir — un fichier PDF', 'default'); ?></span>
                            <span class="crm-file-drop__file" data-crm-file-drop-name hidden></span>
                        </label>
                    </div>
                </div>
                <div class="finances-form__ai-loading" data-finances-pdf-parse-loading hidden aria-live="polite" aria-busy="false">
                    <div class="finances-form__ai-spinner" aria-hidden="true"></div>
                    <p class="finances-form__ai-loading-title"><?php esc_html_e('Extraction IA en cours…', 'default'); ?></p>
                    <p class="finances-form__ai-loading-hint"><?php esc_html_e('Référence, montants, dates et client sont détectés automatiquement depuis le PDF.', 'default'); ?></p>
                </div>
                <div class="finances-form__fields-block" data-finances-fields-step hidden>
                    <p class="finances-form__parse-status" data-finances-pdf-parse-status hidden role="status"></p>
                    <div class="finances-form__grid">
                    <label class="crm-field"><span><?php esc_html_e('Référence', 'default'); ?></span><input class="crm-field__input" name="reference" required data-finances-field-ref></label>
                    <label class="crm-field"><span><?php esc_html_e('Titre', 'default'); ?></span><input class="crm-field__input" name="title" data-finances-field-title></label>
                    <label class="crm-field"><span><?php esc_html_e('Montant HT', 'default'); ?></span><input class="crm-field__input" name="amount_ht" inputmode="decimal" data-finances-field-ht></label>
                    <label class="crm-field"><span><?php esc_html_e('Montant TTC', 'default'); ?></span><input class="crm-field__input" name="amount_ttc" inputmode="decimal" data-finances-field-ttc></label>
                    <label class="crm-field"><span><?php esc_html_e('Date d’émission', 'default'); ?></span><input type="date" class="crm-field__input" name="issue_date" data-finances-field-issue></label>
                    <label class="crm-field" data-finances-quote-only><span><?php esc_html_e('Date de création', 'default'); ?></span><input type="date" class="crm-field__input" name="created_date" data-finances-field-created></label>
                    <label class="crm-field" data-finances-quote-only><span><?php esc_html_e('Date d’envoi', 'default'); ?></span><input type="date" class="crm-field__input" name="sent_date" data-finances-field-sent></label>
                    <label class="crm-field" data-finances-quote-only><span><?php esc_html_e('Validité jusqu’au', 'default'); ?></span><input type="date" class="crm-field__input" name="valid_until" data-finances-field-valid></label>
                    <label class="crm-field" data-finances-quote-only><span><?php esc_html_e('Statut', 'default'); ?></span><select class="crm-field__input" name="status" data-finances-field-status></select></label>
                    <label class="crm-field" data-finances-invoice-only hidden><span><?php esc_html_e('Échéance', 'default'); ?></span><input type="date" class="crm-field__input" name="due_date" data-finances-field-due></label>
                    <label class="crm-field" data-finances-invoice-only hidden><span><?php esc_html_e('Devis d’origine (ID)', 'default'); ?></span><input class="crm-field__input" name="quote_id" inputmode="numeric" data-finances-field-quote-id></label>
                    <label class="crm-field finances-form__full">
                        <span><?php esc_html_e('Contact', 'default'); ?></span>
                        <input type="hidden" name="contact_id" data-finances-field-contact value="">
                        <input type="search" class="crm-field__input" autocomplete="off" placeholder="<?php esc_attr_e('Rechercher un contact…', 'default'); ?>" data-finances-contact-search>
                    </label>
                    <label class="crm-field finances-form__full">
                        <span><?php esc_html_e('Organisation', 'default'); ?></span>
                        <input type="hidden" name="organization_id" data-finances-field-org value="">
                        <input type="search" class="crm-field__input" autocomplete="off" placeholder="<?php esc_attr_e('Rechercher une organisation…', 'default'); ?>" data-finances-org-search>
                    </label>
                    <label class="crm-field finances-form__full crm-field--picker">
                        <span><?php esc_html_e('Projet', 'default'); ?></span>
                        <input type="hidden" name="project_id" data-finances-field-project value="">
                        <input type="search" class="crm-field__input" autocomplete="off" placeholder="<?php esc_attr_e('Rechercher un projet…', 'default'); ?>" data-finances-project-search>
                    </label>
                    <label class="crm-field"><span><?php esc_html_e('Dossier', 'default'); ?></span><input class="crm-field__input" name="dossier" data-finances-field-dossier></label>
                    <label class="crm-field finances-form__full"><span><?php esc_html_e('Notes internes', 'default'); ?></span><textarea class="crm-field__input" name="notes" rows="3" data-finances-field-notes></textarea></label>
                    </div>
                    <p class="crm-modal__notice crm-modal__notice--info" data-finances-doc-extraction-note hidden></p>
                    <p class="crm-modal__notice" data-finances-doc-warnings hidden></p>
                </div>
            </div>
            <footer class="contact-drawer__footer">
                <div class="crm-modal__actions contact-detail-form__actions">
                    <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-finances-doc-modal-close><?php esc_html_e('Annuler', 'default'); ?></button>
                    <span class="crm-modal__actions-spacer" aria-hidden="true"></span>
                    <button type="submit" class="crm-modal__btn crm-modal__btn--primary" data-finances-doc-submit disabled><?php esc_html_e('Enregistrer', 'default'); ?></button>
                </div>
            </footer>
        </form>
    </aside>
</div>

<div class="crm-modal crm-modal--finances crm-drawer" data-finances-bulk-modal hidden>
    <div class="crm-modal__backdrop" data-finances-bulk-modal-close tabindex="-1" aria-hidden="true"></div>
    <aside
        class="crm-drawer__panel finances-drawer__panel"
        role="dialog"
        aria-modal="true"
        aria-labelledby="finances-bulk-modal-title"
    >
        <button type="button" class="crm-drawer__close" data-finances-bulk-modal-close aria-label="<?php esc_attr_e('Fermer', 'default'); ?>">
            <span aria-hidden="true">&times;</span>
        </button>
        <header class="finances-drawer__header">
            <h2 class="finances-drawer__title" id="finances-bulk-modal-title"><?php esc_html_e('Importer plusieurs PDF', 'default'); ?></h2>
        </header>
        <div class="finances-drawer__form finances-bulk-modal__form">
            <div class="contact-drawer__body finances-drawer__body">
                <p class="finances-bulk-modal__intro"><?php esc_html_e('Sélectionnez un ou plusieurs PDF. Chaque fichier est analysé par l’IA puis enregistré comme devis ou facture (référence minimale = nom du fichier si besoin).', 'default'); ?></p>
                <div class="crm-file-drop finances-form__full" data-crm-file-drop>
                    <label class="sr-only" for="finances-bulk-pdf-input"><?php esc_html_e('Fichiers PDF', 'default'); ?></label>
                    <input
                        type="file"
                        id="finances-bulk-pdf-input"
                        class="crm-file-drop__input"
                        accept="application/pdf"
                        multiple
                        data-finances-bulk-files
                    >
                    <label class="crm-file-drop__surface" for="finances-bulk-pdf-input" tabindex="0">
                        <span class="crm-file-drop__icon" aria-hidden="true"></span>
                        <span class="crm-file-drop__lead" data-crm-file-drop-lead><?php esc_html_e('Déposez vos PDF ici', 'default'); ?></span>
                        <span class="crm-file-drop__hint" data-crm-file-drop-hint><?php esc_html_e('ou cliquez pour parcourir — plusieurs fichiers possibles', 'default'); ?></span>
                        <span class="crm-file-drop__file" data-crm-file-drop-name hidden></span>
                    </label>
                </div>
                <ul class="finances-bulk-modal__list" data-finances-bulk-list hidden></ul>
                <p class="finances-bulk-modal__summary" data-finances-bulk-summary hidden></p>
            </div>
            <footer class="contact-drawer__footer">
                <div class="crm-modal__actions contact-detail-form__actions">
                    <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-finances-bulk-modal-close><?php esc_html_e('Fermer', 'default'); ?></button>
                    <span class="crm-modal__actions-spacer" aria-hidden="true"></span>
                    <button type="button" class="crm-modal__btn crm-modal__btn--primary" data-finances-bulk-start disabled><?php esc_html_e('Lancer l’import', 'default'); ?></button>
                </div>
            </footer>
        </div>
    </aside>
</div>