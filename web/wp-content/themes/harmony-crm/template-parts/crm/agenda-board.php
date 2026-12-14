<?php

declare(strict_types=1);

$contacts_url = harmony_crm_get_contacts_page_url();
$today = gmdate('Y-m-d');
?>
<div
    class="agenda-board"
    data-module="agendaBoard"
    data-contacts-url="<?php echo esc_url($contacts_url); ?>"
    data-today="<?php echo esc_attr($today); ?>"
    role="region"
    aria-label="<?php esc_attr_e('Agenda des tâches', 'default'); ?>"
>
    <header class="agenda-board__toolbar">
        <div class="agenda-board__nav">
            <button type="button" class="crm-modal__btn crm-modal__btn--ghost agenda-board__today" data-agenda-today>
                <?php esc_html_e('Aujourd’hui', 'default'); ?>
            </button>
            <div class="agenda-board__arrows">
                <button type="button" class="agenda-board__arrow" data-agenda-prev aria-label="<?php esc_attr_e('Période précédente', 'default'); ?>">
                    <span aria-hidden="true">‹</span>
                </button>
                <button type="button" class="agenda-board__arrow" data-agenda-next aria-label="<?php esc_attr_e('Période suivante', 'default'); ?>">
                    <span aria-hidden="true">›</span>
                </button>
            </div>
            <h2 class="agenda-board__range-title" data-agenda-range-title></h2>
        </div>
        <div class="agenda-board__actions">
            <div class="agenda-board__summary" data-agenda-summary aria-live="polite"></div>
            <div
                class="agenda-board__filters-row"
                role="group"
                aria-label="<?php esc_attr_e('Filtres de l’agenda', 'default'); ?>"
            >
                <div class="tasks-board__user-filter-field agenda-board__user-filter-field">
                    <select
                        class="tasks-board__user-filter"
                        name="assignee_filter"
                        aria-label="<?php esc_attr_e('Filtrer par utilisateur', 'default'); ?>"
                        data-agenda-user-filter
                    >
                        <option value=""><?php esc_html_e('Tous les utilisateurs', 'default'); ?></option>
                    </select>
                </div>
                <label class="agenda-board__filter">
                    <input type="checkbox" value="1" data-agenda-mine-only>
                    <span><?php esc_html_e('Mes tâches', 'default'); ?></span>
                </label>
                <label class="agenda-board__filter">
                    <input type="checkbox" value="1" data-agenda-hide-done>
                    <span><?php esc_html_e('Masquer terminées', 'default'); ?></span>
                </label>
                <label class="agenda-board__filter agenda-board__filter--workweek" data-agenda-workweek-wrap hidden>
                    <input type="checkbox" value="1" data-agenda-work-week>
                    <span><?php esc_html_e('Semaine ouvrée', 'default'); ?></span>
                </label>
            </div>
            <div class="agenda-board__view-toggle" role="tablist" aria-label="<?php esc_attr_e('Type de vue', 'default'); ?>">
                <button type="button" class="agenda-board__view-btn agenda-board__view-btn--active" role="tab" aria-selected="true" data-agenda-view="week">
                    <?php esc_html_e('Semaine', 'default'); ?>
                </button>
                <button type="button" class="agenda-board__view-btn" role="tab" aria-selected="false" data-agenda-view="month">
                    <?php esc_html_e('Mois', 'default'); ?>
                </button>
            </div>
        </div>
    </header>

    <p class="agenda-board__status" data-agenda-status hidden role="status"></p>

    <div class="agenda-board__calendar" data-agenda-calendar>
        <div class="agenda-board__calendar-view" data-agenda-calendar-view>
            <div class="agenda-board__calendar-skeleton" aria-hidden="true"></div>
        </div>
    </div>

    <aside class="agenda-board__day-panel" data-agenda-day-panel hidden aria-labelledby="agenda-day-panel-title">
        <header class="agenda-board__day-panel-head">
            <h3 class="agenda-board__day-panel-title" id="agenda-day-panel-title" data-agenda-day-panel-title></h3>
            <button type="button" class="agenda-board__day-panel-close" data-agenda-day-panel-close aria-label="<?php esc_attr_e('Fermer', 'default'); ?>">
                <span aria-hidden="true">×</span>
            </button>
        </header>
        <ul class="agenda-board__day-panel-list" data-agenda-day-panel-list></ul>
    </aside>
</div>