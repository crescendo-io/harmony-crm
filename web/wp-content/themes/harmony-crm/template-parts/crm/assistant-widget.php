<?php

declare(strict_types=1);

if (!function_exists('harmony_crm_assistant_is_available') || !harmony_crm_assistant_is_available()) {
    return;
}

$assistant_perms = harmony_crm_assistant_widget_permissions();
?>
<div
    class="crm-assistant"
    data-module="crmAssistant"
    data-assistant-ready="1"
    aria-live="polite"
>
    <div class="crm-assistant__panel" id="crm-assistant-panel-region" data-crm-assistant-panel hidden>
        <header class="crm-assistant__header">
            <div class="crm-assistant__brand" aria-hidden="true">
                <span class="crm-assistant__brand-icon">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false">
                        <path d="M12 3a7 7 0 0 0-7 7v2.2c0 .9-.3 1.8-.9 2.5L3 17.5V19h18v-1.5l-1.1-2.8c-.6-.7-.9-1.6-.9-2.5V10a7 7 0 0 0-7-7Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
                        <path d="M9 19a3 3 0 0 0 6 0" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                    </svg>
                </span>
            </div>
            <div class="crm-assistant__header-text">
                <h2 class="crm-assistant__title"><?php esc_html_e('Assistant Harmony', 'default'); ?></h2>
                <p class="crm-assistant__subtitle">
                    <?php esc_html_e('Vos données CRM, en langage naturel', 'default'); ?>
                </p>
            </div>
            <button
                type="button"
                class="crm-assistant__close"
                data-crm-assistant-close
                aria-label="<?php esc_attr_e('Fermer l’assistant', 'default'); ?>"
            >
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">
                    <path d="M6 6l12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
            </button>
        </header>

        <div class="crm-assistant__messages" data-crm-assistant-messages role="log" aria-relevant="additions">
            <div class="crm-assistant__welcome" data-crm-assistant-welcome>
                <p class="crm-assistant__welcome-lead">
                    <?php esc_html_e('Bonjour. Je réponds à partir de vos contacts, projets, tâches et documents financiers visibles.', 'default'); ?>
                </p>
                <p class="crm-assistant__welcome-hint"><?php esc_html_e('Essayez par exemple :', 'default'); ?></p>
                <div class="crm-assistant__suggestions" role="list">
                    <button type="button" class="crm-assistant__suggestion" data-crm-assistant-suggestion role="listitem">
                        <?php esc_html_e('Factures impayées ?', 'default'); ?>
                    </button>
                    <button type="button" class="crm-assistant__suggestion" data-crm-assistant-suggestion role="listitem">
                        <?php esc_html_e('Tâches en retard', 'default'); ?>
                    </button>
                    <button type="button" class="crm-assistant__suggestion" data-crm-assistant-suggestion role="listitem">
                        <?php esc_html_e('Projets au plus gros budget', 'default'); ?>
                    </button>
                </div>
            </div>
            <?php if (!$assistant_perms['contacts'] && !$assistant_perms['projects'] && !$assistant_perms['tasks'] && !$assistant_perms['finances']) : ?>
                <p class="crm-assistant__notice"><?php esc_html_e('Vos droits limitent les données que l’assistant peut consulter.', 'default'); ?></p>
            <?php endif; ?>
        </div>

        <form class="crm-assistant__form" data-crm-assistant-form>
            <div class="crm-assistant__composer">
                <label class="screen-reader-text" for="crm-assistant-input"><?php esc_html_e('Votre message', 'default'); ?></label>
                <textarea
                    class="crm-assistant__input"
                    id="crm-assistant-input"
                    name="message"
                    rows="1"
                    maxlength="4000"
                    placeholder="<?php esc_attr_e('Posez votre question…', 'default'); ?>"
                    data-crm-assistant-input
                    required
                ></textarea>
                <button
                    type="submit"
                    class="crm-assistant__send"
                    data-crm-assistant-submit
                    aria-label="<?php esc_attr_e('Envoyer', 'default'); ?>"
                >
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">
                        <path d="M4 12h16M14 6l6 6-6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
            </div>
            <div class="crm-assistant__form-footer">
                <button type="button" class="crm-assistant__clear" data-crm-assistant-clear>
                    <?php esc_html_e('Effacer la conversation', 'default'); ?>
                </button>
            </div>
        </form>
        <p class="crm-assistant__status" data-crm-assistant-status hidden role="status"></p>
    </div>

    <button
        type="button"
        class="crm-assistant__fab"
        data-crm-assistant-toggle
        aria-expanded="false"
        aria-controls="crm-assistant-panel-region"
    >
        <span class="crm-assistant__fab-icon" aria-hidden="true">
            <svg class="crm-assistant__fab-svg crm-assistant__fab-svg--chat" width="24" height="24" viewBox="0 0 24 24" fill="none" focusable="false">
                <path d="M7 9h10M7 13h6M12 3a7 7 0 0 0-7 7c0 1.1.25 2.14.7 3.07L5 20l3.2-1.05A7 7 0 1 0 12 3Z" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"/>
            </svg>
            <svg class="crm-assistant__fab-svg crm-assistant__fab-svg--close" width="24" height="24" viewBox="0 0 24 24" fill="none" focusable="false">
                <path d="M6 6l12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
            </svg>
        </span>
        <span class="crm-assistant__fab-label"><?php esc_html_e('Assistant', 'default'); ?></span>
    </button>
</div>