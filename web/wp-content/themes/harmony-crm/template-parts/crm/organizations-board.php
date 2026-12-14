<?php

declare(strict_types=1);

$list = harmony_crm_query_organizations('', 1, HARMONY_CRM_ORGANIZATIONS_LIST_PAGE_SIZE, true);
$organizations = is_array($list['items'] ?? null) ? $list['items'] : [];
$total = (int) ($list['total'] ?? count($organizations));
$contacts_url = harmony_crm_get_contacts_page_url();
?>

<div
    class="organizations-board"
    data-module="organizationsBoard"
    data-empty-label="<?php esc_attr_e('Aucune organisation avec échange bilatéral trouvée.', 'default'); ?>"
    data-empty-all-label="<?php esc_attr_e('Aucune organisation', 'default'); ?>"
    data-count-singular="<?php echo esc_attr(__('%d organisation', 'default')); ?>"
    data-count-plural="<?php echo esc_attr(__('%d organisations', 'default')); ?>"
    data-contacts-url="<?php echo esc_url($contacts_url); ?>"
    role="region"
    aria-label="<?php esc_attr_e('Liste des organisations', 'default'); ?>"
>
    <header class="organizations-board__toolbar">
        <div class="organizations-board__summary">
            <p class="organizations-board__count" data-organizations-count>
                <?php
                printf(
                    esc_html(_n('%d organisation', '%d organisations', $total, 'default')),
                    $total
                );
                ?>
            </p>
        </div>
        <div class="organizations-board__toolbar-actions">
            <label class="organizations-board__filter organizations-board__filter--all">
                <input type="checkbox" class="organizations-board__show-all" data-organizations-show-all value="1">
                <span><?php esc_html_e('Afficher toutes les organisations', 'default'); ?></span>
            </label>
            <label class="organizations-board__search">
                <span class="organizations-board__search-label"><?php esc_html_e('Rechercher', 'default'); ?></span>
                <input
                    class="crm-field__input organizations-board__search-input"
                    type="search"
                    name="q"
                    placeholder="<?php esc_attr_e('Nom, secteur, ville…', 'default'); ?>"
                    autocomplete="off"
                    data-organizations-search
                >
            </label>
            <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-organizations-sync>
                <?php esc_html_e('Synchronisation des organisations', 'default'); ?>
            </button>
            <button type="button" class="organizations-board__cta crm-modal__btn crm-modal__btn--primary" data-organization-create>
                <?php esc_html_e('Nouvelle organisation', 'default'); ?>
            </button>
        </div>
        <p class="organizations-board__sync-feedback contact-detail-modal__feedback contact-detail-modal__feedback--muted" data-organizations-sync-feedback hidden role="status"></p>
    </header>

    <div class="organizations-board__panel">
        <table class="organizations-board__table" data-organizations-table>
            <thead>
                <tr>
                    <th scope="col"><?php esc_html_e('Organisation', 'default'); ?></th>
                    <th scope="col"><?php esc_html_e('Secteur', 'default'); ?></th>
                    <th scope="col"><?php esc_html_e('Ville', 'default'); ?></th>
                    <th scope="col"><?php esc_html_e('Contacts', 'default'); ?></th>
                    <th scope="col"><?php esc_html_e('Mis à jour', 'default'); ?></th>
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
                        if (!is_array($organization)) {
                            continue;
                        }
                        $org_id = (string) ($organization['id'] ?? '');
                        $favicon_url = (string) ($organization['favicon_url'] ?? '');
                        ?>
                        <tr data-organization-row data-organization-id="<?php echo esc_attr($org_id); ?>" tabindex="0">
                            <td>
                                <div class="organizations-board__org-cell">
                                    <?php if ($favicon_url !== '') : ?>
                                        <img
                                            class="organizations-board__favicon"
                                            src="<?php echo esc_url($favicon_url); ?>"
                                            alt=""
                                            width="36"
                                            height="36"
                                            loading="lazy"
                                            decoding="async"
                                        >
                                    <?php else : ?>
                                        <span class="organizations-board__avatar" aria-hidden="true"><?php echo esc_html((string) ($organization['initials'] ?? '')); ?></span>
                                    <?php endif; ?>
                                    <span class="organizations-board__org-name"><?php echo esc_html((string) ($organization['name'] ?? '')); ?></span>
                                </div>
                            </td>
                            <td><?php echo esc_html((string) ($organization['sector'] ?? '')); ?></td>
                            <td><?php echo esc_html((string) ($organization['city'] ?? '')); ?></td>
                            <td><?php echo esc_html((string) ((int) ($organization['contacts_count'] ?? 0))); ?></td>
                            <td><?php echo esc_html((string) ($organization['date_display'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
        <p class="organizations-board__load-more-wrap" data-organizations-load-more-wrap hidden>
            <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-organizations-load-more>
                <?php esc_html_e('Charger plus', 'default'); ?>
            </button>
        </p>
    </div>
</div>

<div class="crm-modal crm-modal--contact crm-drawer" data-organization-detail-modal hidden>
    <div class="crm-modal__backdrop" data-organization-detail-close tabindex="-1" aria-hidden="true"></div>
    <div
        class="crm-modal__dialog organization-detail"
        role="dialog"
        aria-modal="true"
        aria-labelledby="organization-detail-title"
    >
        <header class="organization-detail__header">
            <div class="organization-detail__hero">
                <div class="organization-detail__hero-top">
                    <span class="organization-detail__avatar" data-organization-hero-initials aria-hidden="true"></span>
                    <div class="organization-detail__hero-text">
                        <h2 class="organization-detail__name" id="organization-detail-title" data-organization-hero-name></h2>
                        <p class="organization-detail__meta" data-organization-hero-meta hidden></p>
                    </div>
                </div>
            </div>
            <button type="button" class="crm-modal__close" data-organization-detail-close>
                <span class="sr-only"><?php esc_html_e('Fermer', 'default'); ?></span>
            </button>
        </header>

        <p class="contact-detail-modal__feedback" data-organization-detail-feedback hidden role="alert"></p>

        <form class="organization-detail__form" data-organization-detail-form novalidate>
            <input type="hidden" name="organization_id" value="" data-organization-id-input>
            <div class="organization-detail__fields">
                <p class="crm-field crm-field--full">
                    <label class="crm-field__label" for="organization-detail-name"><?php esc_html_e('Raison sociale', 'default'); ?></label>
                    <input class="crm-field__input" type="text" id="organization-detail-name" name="name" required maxlength="160" data-organization-field>
                </p>
                <p class="crm-field">
                    <label class="crm-field__label" for="organization-detail-sector"><?php esc_html_e('Secteur', 'default'); ?></label>
                    <input class="crm-field__input" type="text" id="organization-detail-sector" name="sector" maxlength="120" data-organization-field>
                </p>
                <p class="crm-field">
                    <label class="crm-field__label" for="organization-detail-city"><?php esc_html_e('Ville', 'default'); ?></label>
                    <input class="crm-field__input" type="text" id="organization-detail-city" name="city" maxlength="120" data-organization-field>
                </p>
                <p class="crm-field">
                    <label class="crm-field__label" for="organization-detail-email"><?php esc_html_e('E-mail', 'default'); ?></label>
                    <input class="crm-field__input" type="email" id="organization-detail-email" name="email" maxlength="160" autocomplete="email" data-organization-field>
                </p>
                <p class="crm-field">
                    <label class="crm-field__label" for="organization-detail-phone"><?php esc_html_e('Téléphone', 'default'); ?></label>
                    <input class="crm-field__input" type="tel" id="organization-detail-phone" name="phone" maxlength="40" autocomplete="tel" data-organization-field>
                </p>
                <p class="crm-field crm-field--full">
                    <label class="crm-field__label" for="organization-detail-website"><?php esc_html_e('Site web', 'default'); ?></label>
                    <input class="crm-field__input" type="url" id="organization-detail-website" name="website" maxlength="200" placeholder="https://" data-organization-field>
                </p>
                <p class="crm-field crm-field--full">
                    <label class="crm-field__label" for="organization-detail-notes"><?php esc_html_e('Notes', 'default'); ?></label>
                    <textarea class="crm-field__input crm-field__textarea" id="organization-detail-notes" name="notes" rows="4" data-organization-field></textarea>
                </p>
            </div>
            <div class="crm-modal__actions organization-detail__actions">
                <button type="button" class="crm-modal__btn crm-modal__btn--ghost crm-modal__btn--danger" data-organization-delete hidden>
                    <?php esc_html_e('Supprimer', 'default'); ?>
                </button>
                <span class="crm-modal__actions-spacer" aria-hidden="true"></span>
                <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-organization-detail-close>
                    <?php esc_html_e('Annuler', 'default'); ?>
                </button>
                <button type="submit" class="crm-modal__btn crm-modal__btn--primary" data-organization-save>
                    <?php esc_html_e('Enregistrer', 'default'); ?>
                </button>
            </div>
        </form>
    </div>
</div>