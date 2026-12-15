<?php

declare(strict_types=1);
?>

<div
    class="dashboard-board"
    data-module="dashboardBoard"
    role="region"
    aria-label="<?php esc_attr_e('Tableau de bord', 'default'); ?>"
    aria-busy="true"
>
    <div class="dashboard-board__loading" data-dashboard-status role="status">
        <span class="dashboard-board__spinner" aria-hidden="true"></span>
        <p><?php esc_html_e('Chargement du tableau de bord…', 'default'); ?></p>
    </div>

    <div class="dashboard-board__inner" data-dashboard-inner hidden>
        <nav class="dashboard-board__quick-nav" data-dashboard-shortcuts hidden aria-label="<?php esc_attr_e('Accès rapide', 'default'); ?>">
            <a class="dashboard-quick-link" data-dashboard-link-contacts-btn href="#">
                <span class="dashboard-quick-link__label"><?php esc_html_e('Contacts', 'default'); ?></span>
            </a>
            <a class="dashboard-quick-link" data-dashboard-link-tasks-btn href="#">
                <span class="dashboard-quick-link__label"><?php esc_html_e('Tâches', 'default'); ?></span>
            </a>
            <a class="dashboard-quick-link" data-dashboard-link-finances-btn href="#">
                <span class="dashboard-quick-link__label"><?php esc_html_e('Trésorerie', 'default'); ?></span>
            </a>
        </nav>

        <section class="dashboard-section dashboard-section--finances" data-dashboard-finances hidden>
            <header class="dashboard-section__head">
                <p class="dashboard-section__eyebrow"><?php esc_html_e('Trésorerie', 'default'); ?></p>
                <h2 class="dashboard-section__title"><?php esc_html_e('Synthèse du mois en cours', 'default'); ?></h2>
            </header>

            <div class="dashboard-kpi-bands">
                <div class="dashboard-kpi-band" aria-labelledby="dashboard-kpi-band-activity-title">
                    <header class="dashboard-kpi-band__head">
                        <h3 class="dashboard-kpi-band__title" id="dashboard-kpi-band-activity-title">
                            <?php esc_html_e('Ce mois-ci', 'default'); ?>
                        </h3>
                        <p class="dashboard-kpi-band__period" data-dashboard-finance-period></p>
                    </header>
                    <div class="dashboard-kpi-grid dashboard-kpi-grid--activity">
                        <article class="dashboard-kpi">
                            <h4 class="dashboard-kpi__label"><?php esc_html_e('Nombre de devis envoyés', 'default'); ?></h4>
                            <p class="dashboard-kpi__value" data-dashboard-kpi-quotes-count>—</p>
                            <p class="dashboard-kpi__hint" data-dashboard-kpi-quotes-ht></p>
                        </article>
                        <article class="dashboard-kpi">
                            <h4 class="dashboard-kpi__label"><?php esc_html_e('Montant facturé sur le mois (HT)', 'default'); ?></h4>
                            <p class="dashboard-kpi__value" data-dashboard-kpi-invoiced>—</p>
                        </article>
                        <article class="dashboard-kpi">
                            <h4 class="dashboard-kpi__label"><?php esc_html_e('Paiements reçus sur le mois (TTC)', 'default'); ?></h4>
                            <p class="dashboard-kpi__value" data-dashboard-kpi-collected>—</p>
                        </article>
                    </div>
                </div>

                <div class="dashboard-kpi-band dashboard-kpi-band--snapshot" aria-labelledby="dashboard-kpi-band-snapshot-title">
                    <header class="dashboard-kpi-band__head">
                        <h3 class="dashboard-kpi-band__title" id="dashboard-kpi-band-snapshot-title">
                            <?php esc_html_e('Situation actuelle', 'default'); ?>
                        </h3>
                        <p class="dashboard-kpi-band__period" data-dashboard-finance-snapshot-date></p>
                    </header>
                    <div class="dashboard-kpi-grid dashboard-kpi-grid--snapshot">
                        <article class="dashboard-kpi dashboard-kpi--balance">
                            <h4 class="dashboard-kpi__label"><?php esc_html_e('Reste à encaisser (toutes factures)', 'default'); ?></h4>
                            <p class="dashboard-kpi__value" data-dashboard-kpi-balance>—</p>
                        </article>
                        <article class="dashboard-kpi dashboard-kpi--alert">
                            <h4 class="dashboard-kpi__label"><?php esc_html_e('Dont factures en retard', 'default'); ?></h4>
                            <p class="dashboard-kpi__value" data-dashboard-kpi-overdue>—</p>
                        </article>
                    </div>
                </div>
            </div>
        </section>

        <div class="dashboard-board__split" data-dashboard-columns hidden>
            <section class="dashboard-section dashboard-section--panel" data-dashboard-panel-tasks hidden>
                <header class="dashboard-section__head dashboard-section__head--split">
                    <h2 class="dashboard-section__title dashboard-section__title--sm"><?php esc_html_e('Tâches prioritaires', 'default'); ?></h2>
                    <a class="dashboard-section__link" data-dashboard-link-tasks-inline href="#"><?php esc_html_e('Voir tout', 'default'); ?></a>
                </header>
                <ul class="dashboard-board__list" data-dashboard-tasks-list></ul>
                <p class="dashboard-board__empty" data-dashboard-tasks-empty hidden><?php esc_html_e('Aucune tâche ouverte.', 'default'); ?></p>
            </section>

            <section class="dashboard-section dashboard-section--panel" data-dashboard-panel-invoices hidden>
                <header class="dashboard-section__head dashboard-section__head--split">
                    <h2 class="dashboard-section__title dashboard-section__title--sm"><?php esc_html_e('Factures en retard', 'default'); ?></h2>
                    <a class="dashboard-section__link" data-dashboard-link-finances-inline href="#"><?php esc_html_e('Trésorerie', 'default'); ?></a>
                </header>
                <ul class="dashboard-board__list" data-dashboard-invoices-list></ul>
                <p class="dashboard-board__empty" data-dashboard-invoices-empty hidden><?php esc_html_e('Aucune facture en retard.', 'default'); ?></p>
            </section>
        </div>

        <section class="dashboard-section dashboard-section--commercial" data-dashboard-contacts hidden>
            <header class="dashboard-section__head dashboard-section__head--split">
                <div>
                    <p class="dashboard-section__eyebrow"><?php esc_html_e('Commercial', 'default'); ?></p>
                    <h2 class="dashboard-section__title"><?php esc_html_e('Pipeline contacts', 'default'); ?></h2>
                </div>
                <a class="dashboard-section__link" data-dashboard-link-contacts href="#"><?php esc_html_e('Ouvrir le pipeline', 'default'); ?></a>
            </header>

            <div class="dashboard-commercial">
                <aside class="dashboard-commercial__overview dashboard-commercial__panel" aria-labelledby="dashboard-pipeline-overview-title">
                    <div class="dashboard-commercial__stat">
                        <p class="dashboard-commercial__stat-value" data-dashboard-contacts-total>—</p>
                        <p class="dashboard-commercial__stat-label"><?php esc_html_e('Contacts au total', 'default'); ?></p>
                    </div>
                    <h3 class="dashboard-commercial__subhead" id="dashboard-pipeline-overview-title">
                        <?php esc_html_e('Répartition par étape', 'default'); ?>
                    </h3>
                    <ul class="dashboard-commercial__pipeline" data-dashboard-pipeline-list></ul>
                </aside>

                <div class="dashboard-commercial__feed dashboard-commercial__panel" aria-labelledby="dashboard-pipeline-feed-title">
                    <h3 class="dashboard-commercial__subhead" id="dashboard-pipeline-feed-title">
                        <?php esc_html_e('Dernière activité', 'default'); ?>
                    </h3>
                    <ul class="dashboard-board__list dashboard-board__list--contacts" data-dashboard-recent-contacts-list></ul>
                    <p class="dashboard-board__empty" data-dashboard-recent-contacts-empty hidden>
                        <?php esc_html_e('Aucun contact pour le moment.', 'default'); ?>
                    </p>
                </div>
            </div>
        </section>
    </div>
</div>