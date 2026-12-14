<?php

declare(strict_types=1);

$stages = harmony_crm_get_contact_pipeline_stages();
$contacts_by_stage = harmony_crm_get_contacts_by_stage();
$total_contacts = count(harmony_crm_get_contacts());
$board_revision = harmony_crm_get_board_revision();
$gmail_configured = harmony_crm_gmail_is_configured();
$gmail_connected = harmony_crm_gmail_user_has_connection();
$gmail_action_url = $gmail_connected
    ? harmony_crm_gmail_sync_action_url()
    : harmony_crm_gmail_connect_action_url();
?>

<?php if (!empty($_GET['gmail_success'])) : ?>
    <?php
    $gmail_created = isset($_GET['created']) ? (int) $_GET['created'] : 0;
    $gmail_scanned = isset($_GET['scanned']) ? (int) $_GET['scanned'] : 0;
    ?>
    <div class="contacts-board__notice contacts-board__notice--success" role="status">
        <?php
        printf(
            esc_html__(
                'Gmail synchronisé : %1$d nouveau(x) contact(s) créé(s) à partir de %2$d e-mail(s) analysé(s).',
                'default'
            ),
            $gmail_created,
            $gmail_scanned
        );
        ?>
    </div>
<?php endif; ?>

<?php if (!empty($_GET['gmail_error'])) : ?>
    <?php
    $gmail_error_code = isset($_GET['code']) ? sanitize_key((string) wp_unslash($_GET['code'])) : 'unknown';
    $gmail_error_messages = [
        'not_configured' => __('Gmail n’est pas configuré sur le serveur (identifiants OAuth manquants).', 'default'),
        'not_connected'  => __('Connectez d’abord votre compte Gmail.', 'default'),
        'denied'         => __('Connexion Gmail annulée.', 'default'),
        'invalid_state'  => __('Session OAuth invalide. Réessayez.', 'default'),
        'token'          => __('Impossible d’obtenir l’accès Gmail.', 'default'),
        'import_failed'  => __('L’import Gmail a échoué.', 'default'),
    ];
    $gmail_error_message = $gmail_error_messages[$gmail_error_code] ?? __('Erreur Gmail.', 'default');
    ?>
    <div class="contacts-board__notice contacts-board__notice--error" role="alert">
        <?php echo esc_html($gmail_error_message); ?>
    </div>
<?php endif; ?>

<header class="contacts-board__toolbar">
    <div class="contacts-board__summary">
        <p class="contacts-board__count">
            <?php
            printf(
                /* translators: %d: number of contacts */
                esc_html(_n('%d contact', '%d contacts', $total_contacts, 'default')),
                (int) $total_contacts
            );
            ?>
        </p>
    </div>
    <div class="contacts-board__toolbar-actions">
        <?php if ($gmail_configured) : ?>
            <a
                class="contacts-board__gmail-sync crm-tooltip"
                href="<?php echo esc_url($gmail_action_url); ?>"
                data-tooltip="<?php echo esc_attr($gmail_connected
                    ? __('Réimporter les contacts depuis Gmail', 'default')
                    : __('Se connecter à Gmail et importer les contacts', 'default')); ?>"
            >
                <span class="contacts-board__gmail-icon" aria-hidden="true">@</span>
                <?php
                echo $gmail_connected
                    ? esc_html__('Synchroniser Gmail', 'default')
                    : esc_html__('Connecter Gmail', 'default');
                ?>
            </a>
        <?php endif; ?>
        <button class="contacts-board__cta" type="button" disabled>
            <?php esc_html_e('Nouveau contact', 'default'); ?>
        </button>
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
    data-module="contactsBoard"
    data-empty-label="<?php esc_attr_e('Aucun contact', 'default'); ?>"
    data-delete-text-empty="<?php esc_attr_e('Voulez-vous supprimer la colonne « %s » ?', 'default'); ?>"
    data-delete-text-blocked="<?php esc_attr_e('La colonne « %s » contient %d contact(s). Retirez tous les contacts avant de la supprimer.', 'default'); ?>"
    data-default-column-label="<?php esc_attr_e('Nouvelle colonne', 'default'); ?>"
    data-board-revision="<?php echo esc_attr((string) $board_revision); ?>"
    data-count-singular="<?php echo esc_attr(__('%d contact', 'default')); ?>"
    data-count-plural="<?php echo esc_attr(__('%d contacts', 'default')); ?>"
    data-date-updated-label="<?php echo esc_attr(__('Mis à jour le %s', 'default')); ?>"
    role="region"
    aria-label="<?php esc_attr_e('Pipeline des contacts', 'default'); ?>"
>
    <div class="contacts-board__sticky-head">
        <div class="contacts-board__h-scroll contacts-board__h-scroll--head">
            <div class="contacts-board__track contacts-board__track--headers">
                <?php foreach ($stages as $stage_slug => $stage_label) : ?>
                    <?php $column_contacts = $contacts_by_stage[$stage_slug] ?? []; ?>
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
                            ><?php echo esc_html((string) count($column_contacts)); ?></span>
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
                <?php $column_contacts = $contacts_by_stage[$stage_slug] ?? []; ?>
                <section
                    class="contacts-board__column"
                    data-stage="<?php echo esc_attr($stage_slug); ?>"
                    aria-labelledby="pipeline-<?php echo esc_attr($stage_slug); ?>"
                >
                    <ul class="contacts-board__cards" data-stage="<?php echo esc_attr($stage_slug); ?>">
                        <?php if ($column_contacts === []) : ?>
                            <li class="contacts-board__empty"><?php esc_html_e('Aucun contact', 'default'); ?></li>
                        <?php else : ?>
                            <?php foreach ($column_contacts as $contact) : ?>
                                <li
                                    class="contacts-board__card"
                                    data-contact-id="<?php echo esc_attr((string) $contact['id']); ?>"
                                    data-stage="<?php echo esc_attr($contact['stage']); ?>"
                                >
                                    <article class="contact-card">
                                        <div class="contact-card__top">
                                            <div class="contact-card__avatar" aria-hidden="true">
                                                <?php echo esc_html(harmony_crm_get_contact_initials($contact['name'])); ?>
                                            </div>
                                            <div class="contact-card__meta">
                                                <h3 class="contact-card__name"><?php echo esc_html($contact['name']); ?></h3>
                                                <?php if ($contact['company'] !== '') : ?>
                                                    <p class="contact-card__company"><?php echo esc_html($contact['company']); ?></p>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <?php if ($contact['email'] !== '') : ?>
                                            <p class="contact-card__email"><?php echo esc_html($contact['email']); ?></p>
                                        <?php endif; ?>
                                        <p class="contact-card__date">
                                            <?php
                                            printf(
                                                /* translators: %s: date */
                                                esc_html__('Mis à jour le %s', 'default'),
                                                esc_html(date_i18n('d/m/Y', strtotime($contact['updated_at'])))
                                            );
                                            ?>
                                        </p>
                                    </article>
                                </li>
                            <?php endforeach; ?>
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