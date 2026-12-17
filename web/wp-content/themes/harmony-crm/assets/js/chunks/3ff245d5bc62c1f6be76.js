"use strict";
(Array.isArray(self["webpackChunkwordpress_starter_kit"]) ? self["webpackChunkwordpress_starter_kit"] : (self["webpackChunkwordpress_starter_kit"] = [])).push([["assets_js_modules_agendaBoard_js"],{

/***/ "./assets/js/modules/agendaBoard.js":
/*!******************************************!*\
  !*** ./assets/js/modules/agendaBoard.js ***!
  \******************************************/
/***/ (function(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": function() { return /* binding */ agendaBoard; }
/* harmony export */ });
function agendaBoard(board) {
    if (!board || !window.ParamsData?.harmony_contact_nonce) {
        return;
    }

    const calendarEl = board.querySelector('[data-agenda-calendar]');
    const calendarView = board.querySelector('[data-agenda-calendar-view]');
    const rangeTitle = board.querySelector('[data-agenda-range-title]');
    const statusEl = board.querySelector('[data-agenda-status]');
    const summaryEl = board.querySelector('[data-agenda-summary]');
    const mineOnlyCheckbox = board.querySelector('[data-agenda-mine-only]');
    const hideDoneCheckbox = board.querySelector('[data-agenda-hide-done]');
    const workWeekCheckbox = board.querySelector('[data-agenda-work-week]');
    const workWeekWrap = board.querySelector('[data-agenda-workweek-wrap]');
    const userFilterSelect = board.querySelector('[data-agenda-user-filter]');
    const dayPanel = board.querySelector('[data-agenda-day-panel]');
    const dayPanelTitle = board.querySelector('[data-agenda-day-panel-title]');
    const dayPanelList = board.querySelector('[data-agenda-day-panel-list]');
    const todayYmd = board.dataset.today || '';

    const DAY_NAMES = ['lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'];
    const DAY_NAMES_FULL = [
        'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche',
    ];
    const MONTH_NAMES = [
        'janvier', 'février', 'mars', 'avril', 'mai', 'juin',
        'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre',
    ];
    const MONTH_EVENT_VISIBLE = 3;

    let viewMode = 'week';
    let anchorDate = parseYmd(todayYmd) || startOfDay(new Date());
    let tasksByDate = new Map();
    let periodTasks = [];
    let loadToken = 0;
    let calendarLoading = false;
    let assignableUsers = [];
    let userFilterId = '';
    let userFilterAllLabel = 'Tous les utilisateurs';
    if (userFilterSelect instanceof HTMLSelectElement) {
        const defaultOption = userFilterSelect.querySelector('option[value=""]');
        const label = defaultOption?.textContent?.trim();
        if (label) {
            userFilterAllLabel = label;
        }
    }

    const crmRequest = async (action, params = {}) => {
        const body = new URLSearchParams({
            action,
            nonce: window.ParamsData.harmony_contact_nonce,
            ...Object.fromEntries(
                Object.entries(params).map(([key, value]) => [key, String(value ?? '')]),
            ),
        });

        const response = await fetch(window.ParamsData.wp_ajax_url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body,
        });

        const payload = await response.json();
        if (!payload.success) {
            const message = payload?.data?.message || 'request_failed';
            throw new Error(message);
        }

        return payload.data;
    };

    function pad2(n) {
        return String(n).padStart(2, '0');
    }

    function formatYmd(date) {
        return `${date.getFullYear()}-${pad2(date.getMonth() + 1)}-${pad2(date.getDate())}`;
    }

    function parseYmd(value) {
        const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(value || '').trim());
        if (!m) {
            return null;
        }
        const date = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
        return Number.isNaN(date.getTime()) ? null : startOfDay(date);
    }

    function startOfDay(date) {
        const d = new Date(date.getTime());
        d.setHours(0, 0, 0, 0);
        return d;
    }

    function addDays(date, days) {
        const d = new Date(date.getTime());
        d.setDate(d.getDate() + days);
        return d;
    }

    function startOfWeekMonday(date) {
        const d = startOfDay(date);
        const day = d.getDay();
        const diff = day === 0 ? -6 : 1 - day;
        return addDays(d, diff);
    }

    function startOfMonth(date) {
        return startOfDay(new Date(date.getFullYear(), date.getMonth(), 1));
    }

    function endOfMonth(date) {
        return startOfDay(new Date(date.getFullYear(), date.getMonth() + 1, 0));
    }

    function isWeekendYmd(ymd) {
        const date = parseYmd(ymd);
        if (!date) {
            return false;
        }
        const dow = date.getDay();
        return dow === 0 || dow === 6;
    }

    function workWeekEnabled() {
        return viewMode === 'week'
            && workWeekCheckbox instanceof HTMLInputElement
            && workWeekCheckbox.checked;
    }

    function computeRange() {
        if (viewMode === 'month') {
            const first = startOfMonth(anchorDate);
            const gridStart = startOfWeekMonday(first);
            const last = endOfMonth(anchorDate);
            const gridEnd = addDays(startOfWeekMonday(addDays(last, 6)), 6);
            return { from: formatYmd(gridStart), to: formatYmd(gridEnd), gridStart, gridEnd };
        }

        const weekStart = startOfWeekMonday(anchorDate);
        const days = workWeekEnabled() ? 5 : 7;
        const weekEnd = addDays(weekStart, days - 1);
        return { from: formatYmd(weekStart), to: formatYmd(weekEnd), weekStart, weekEnd, days };
    }

    function weekDayYmds(range) {
        const start = parseYmd(range.from);
        const count = range.days || 7;
        if (!start) {
            return [];
        }
        const days = [];
        for (let i = 0; i < count; i += 1) {
            days.push(formatYmd(addDays(start, i)));
        }
        return days;
    }

    function formatRangeTitle(range) {
        if (viewMode === 'month') {
            const month = MONTH_NAMES[anchorDate.getMonth()] || '';
            return `${month.charAt(0).toUpperCase()}${month.slice(1)} ${anchorDate.getFullYear()}`;
        }

        const start = parseYmd(range.from);
        const end = parseYmd(range.to);
        if (!start || !end) {
            return '';
        }

        const prefix = workWeekEnabled() ? 'Semaine ouvrée · ' : '';

        if (start.getMonth() === end.getMonth() && start.getFullYear() === end.getFullYear()) {
            return `${prefix}${start.getDate()} – ${end.getDate()} ${MONTH_NAMES[start.getMonth()]} ${start.getFullYear()}`;
        }

        return `${prefix}${start.getDate()} ${MONTH_NAMES[start.getMonth()]} – ${end.getDate()} ${MONTH_NAMES[end.getMonth()]} ${end.getFullYear()}`;
    }

    function formatDayLabel(ymd) {
        const date = parseYmd(ymd);
        if (!date) {
            return ymd;
        }
        const dow = DAY_NAMES_FULL[(date.getDay() + 6) % 7];
        const month = MONTH_NAMES[date.getMonth()] || '';
        return `${dow.charAt(0).toUpperCase()}${dow.slice(1)} ${date.getDate()} ${month} ${date.getFullYear()}`;
    }

    function escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = value;
        return div.innerHTML;
    }

    function findTaskByIds(contactId, taskId) {
        return periodTasks.find(
            (t) => String(t.id) === String(taskId)
                && String(t.contact_id ?? '') === String(contactId ?? ''),
        );
    }

    function openTaskModal(task) {
        if (!task) {
            return;
        }
        const host = document.querySelector('[data-tasks-modal-host]');
        if (!(host instanceof HTMLElement)) {
            return;
        }
        host.dispatchEvent(new CustomEvent('harmony-open-task-modal', {
            detail: { task },
        }));
    }

    function taskOpenAttrs(task) {
        const contactId = escapeHtml(String(task.contact_id ?? ''));
        const taskId = escapeHtml(String(task.id ?? ''));
        const title = escapeHtml(task.title || 'Tâche');
        return `data-agenda-open-task data-contact-id="${contactId}" data-task-id="${taskId}" title="${title}"`;
    }

    function hideDoneTasks() {
        return hideDoneCheckbox instanceof HTMLInputElement && hideDoneCheckbox.checked;
    }

    function matchesUserFilter(task) {
        if (userFilterId === '') {
            return true;
        }
        return String(task.assignee_id ?? 0) === userFilterId;
    }

    function filterTasks(tasks) {
        let list = Array.isArray(tasks) ? [...tasks] : [];
        if (hideDoneTasks()) {
            list = list.filter((task) => !task.done);
        }
        list = list.filter((task) => matchesUserFilter(task));
        return list.sort((a, b) => {
            const aDone = a.done ? 1 : 0;
            const bDone = b.done ? 1 : 0;
            if (aDone !== bDone) {
                return aDone - bDone;
            }
            const aOver = !a.done && a.due_date && todayYmd && a.due_date < todayYmd ? 0 : 1;
            const bOver = !b.done && b.due_date && todayYmd && b.due_date < todayYmd ? 0 : 1;
            if (aOver !== bOver) {
                return aOver - bOver;
            }
            return String(a.title || '').localeCompare(String(b.title || ''), 'fr');
        });
    }

    function groupTasksByDate(tasks) {
        const map = new Map();
        (tasks || []).forEach((task) => {
            const key = String(task.due_date || '').trim();
            if (key === '') {
                return;
            }
            if (!map.has(key)) {
                map.set(key, []);
            }
            map.get(key).push(task);
        });
        map.forEach((list, key) => {
            map.set(key, filterTasks(list));
        });
        return map;
    }

    function updateSummary() {
        if (!(summaryEl instanceof HTMLElement)) {
            return;
        }

        const visible = filterTasks(periodTasks);
        const open = visible.filter((t) => !t.done).length;
        const done = visible.filter((t) => t.done).length;
        const overdue = visible.filter(
            (t) => !t.done && t.due_date && todayYmd && t.due_date < todayYmd,
        ).length;

        const chips = [
            `<span class="agenda-board__summary-chip"><strong>${open}</strong> ouvertes</span>`,
        ];
        if (overdue > 0) {
            chips.push(`<span class="agenda-board__summary-chip agenda-board__summary-chip--warn"><strong>${overdue}</strong> en retard</span>`);
        }
        if (!hideDoneTasks() && done > 0) {
            chips.push(`<span class="agenda-board__summary-chip agenda-board__summary-chip--muted"><strong>${done}</strong> terminées</span>`);
        }

        summaryEl.innerHTML = chips.join('');
    }

    function setStatus(message = '') {
        if (!(statusEl instanceof HTMLElement)) {
            return;
        }
        if (!message) {
            statusEl.hidden = true;
            statusEl.textContent = '';
            return;
        }
        statusEl.hidden = false;
        statusEl.textContent = message;
    }

    function setLoading(loading) {
        calendarLoading = loading;
        calendarEl?.classList.toggle('agenda-board__calendar--loading', loading);
    }

    function syncUserFilterVisual() {
        if (!(userFilterSelect instanceof HTMLSelectElement)) {
            return;
        }
        userFilterSelect.classList.toggle(
            'tasks-board__user-filter--placeholder',
            userFilterSelect.value === '',
        );
    }

    function syncUserFilterOptions() {
        if (!(userFilterSelect instanceof HTMLSelectElement)) {
            return;
        }
        const previous = userFilterSelect.value;
        const options = [`<option value="">${escapeHtml(userFilterAllLabel)}</option>`];
        assignableUsers.forEach((user) => {
            const id = String(user.id ?? '0');
            const name = user.name || '';
            options.push(`<option value="${escapeHtml(id)}">${escapeHtml(name)}</option>`);
        });
        userFilterSelect.innerHTML = options.join('');
        const hasPrevious = Array.from(userFilterSelect.options).some((opt) => opt.value === previous);
        userFilterSelect.value = hasPrevious ? previous : '';
        userFilterId = userFilterSelect.value;
        syncUserFilterVisual();
    }


    function renderTaskChip(task, { compact = false } = {}) {
        const title = escapeHtml(task.title || 'Tâche');
        const contact = escapeHtml(task.contact_name || '');
        const company = escapeHtml(task.contact_company || '');
        const stage = escapeHtml(task.contact_stage_label || task.contact_stage || '');
        const assignee = escapeHtml(task.assignee_name || '');
        const done = Boolean(task.done);
        const overdue = !done && task.due_date && todayYmd && task.due_date < todayYmd;

        const metaParts = [];
        if (contact !== '') {
            metaParts.push(contact);
        }
        if (company !== '') {
            metaParts.push(company);
        }
        if (!compact && stage !== '') {
            metaParts.push(stage);
        }
        const meta = metaParts.join(' · ');

        const classes = [
            'agenda-board__task',
            done ? 'agenda-board__task--done' : '',
            overdue ? 'agenda-board__task--overdue' : '',
        ].filter(Boolean).join(' ');

        const assigneeHtml = assignee !== ''
            ? `<span class="agenda-board__task-assignee" title="${assignee}">${assignee}</span>`
            : '';

        const inner = `
            <span class="agenda-board__task-row">
                <span class="agenda-board__task-title">${title}</span>
                ${assigneeHtml}
            </span>
            ${meta ? `<span class="agenda-board__task-meta">${meta}</span>` : ''}
        `;

        return `
            <button type="button" class="${classes}" ${taskOpenAttrs(task)}>
                ${inner}
            </button>
        `;
    }

    function renderMonthEvent(task) {
        const rawTitle = task.title || 'Tâche';
        const title = escapeHtml(rawTitle);
        const contact = String(task.contact_name || '').trim();
        const company = String(task.contact_company || '').trim();
        const done = Boolean(task.done);
        const overdue = !done && task.due_date && todayYmd && task.due_date < todayYmd;

        const tooltipParts = [rawTitle];
        if (contact !== '') {
            tooltipParts.push(contact);
        }
        if (company !== '') {
            tooltipParts.push(company);
        }
        const tooltip = escapeHtml(tooltipParts.join(' · '));

        const classes = [
            'agenda-board__month-event',
            done ? 'agenda-board__month-event--done' : '',
            overdue ? 'agenda-board__month-event--overdue' : '',
        ].filter(Boolean).join(' ');

        const inner = `<span class="agenda-board__month-event-title">${title}</span>`;

        return `
            <button type="button" class="${classes}" title="${tooltip}" ${taskOpenAttrs(task)}>
                ${inner}
            </button>
        `;
    }

    function renderMonthDayHeader(ymd, taskCount) {
        const date = parseYmd(ymd);
        const isToday = ymd === todayYmd;
        const weekend = isWeekendYmd(ymd);
        const dayNum = date ? date.getDate() : '';
        const label = formatDayLabel(ymd);
        const countLabel = taskCount > 0
            ? `, ${taskCount} tâche${taskCount > 1 ? 's' : ''}`
            : '';

        const classes = [
            'agenda-board__month-day',
            isToday ? 'agenda-board__month-day--today' : '',
            weekend ? 'agenda-board__month-day--weekend' : '',
        ].filter(Boolean).join(' ');

        return `
            <button
                type="button"
                class="${classes}"
                data-agenda-show-day="${escapeHtml(ymd)}"
                aria-label="${escapeHtml(`${label}${countLabel}`)}"
            >
                <span class="agenda-board__month-day-num">${escapeHtml(String(dayNum))}</span>
                ${taskCount > 0 ? `<span class="agenda-board__month-day-count">${taskCount}</span>` : ''}
            </button>
        `;
    }

    function renderDayHeader(ymd, taskCount, { interactive = false } = {}) {
        const date = parseYmd(ymd);
        const isToday = ymd === todayYmd;
        const weekend = isWeekendYmd(ymd);
        const weekday = date ? DAY_NAMES[(date.getDay() + 6) % 7] : '';
        const dayNum = date ? date.getDate() : '';

        const classes = [
            'agenda-board__day-head',
            isToday ? 'agenda-board__day-head--today' : '',
            weekend ? 'agenda-board__day-head--weekend' : '',
        ].filter(Boolean).join(' ');

        const tag = interactive ? 'button' : 'div';
        const attrs = interactive
            ? ` type="button" class="${classes}" data-agenda-jump-day="${escapeHtml(ymd)}"`
            : ` class="${classes}"`;

        return `
            <${tag}${attrs}>
                <span class="agenda-board__weekday">${escapeHtml(weekday)}</span>
                <span class="agenda-board__daynum">${escapeHtml(String(dayNum))}</span>
                ${taskCount > 0 ? `<span class="agenda-board__day-badge">${taskCount}</span>` : ''}
            </${tag}>
        `;
    }

    function renderDayBody(ymd, { compact = false, limit = null } = {}) {
        const tasks = tasksByDate.get(ymd) || [];
        const max = limit ?? (compact ? 3 : 80);
        const visible = tasks.slice(0, max);
        const hiddenCount = tasks.length - visible.length;
        const isToday = ymd === todayYmd;
        const weekend = isWeekendYmd(ymd);

        return `
            <div class="agenda-board__day-col${isToday ? ' agenda-board__day-col--today' : ''}${weekend ? ' agenda-board__day-col--weekend' : ''}" data-agenda-day="${escapeHtml(ymd)}">
                <div class="agenda-board__day-body">
                    ${visible.map((task) => renderTaskChip(task, { compact })).join('')}
                    ${hiddenCount > 0 ? `<button type="button" class="agenda-board__more" data-agenda-show-day="${escapeHtml(ymd)}">+${hiddenCount} autre${hiddenCount > 1 ? 's' : ''}</button>` : ''}
                    ${tasks.length === 0 ? '<p class="agenda-board__empty-day">Aucune tâche</p>' : ''}
                </div>
            </div>
        `;
    }

    function renderWeek(range) {
        const ymds = weekDayYmds(range);
        const colCount = ymds.length;

        const headers = ymds.map((ymd) => {
            const count = (tasksByDate.get(ymd) || []).length;
            return renderDayHeader(ymd, count);
        }).join('');

        const cols = ymds.map((ymd) => renderDayBody(ymd)).join('');

        return `
            <div class="agenda-board__week" style="--agenda-week-cols: ${colCount}">
                <div class="agenda-board__week-layout">
                    <div class="agenda-board__week-corner" aria-hidden="true"></div>
                    <div class="agenda-board__week-headers">${headers}</div>
                    <div class="agenda-board__week-gutter">
                        <span>Toute la journée</span>
                    </div>
                    <div class="agenda-board__week-cols">${cols}</div>
                </div>
            </div>
        `;
    }

    function renderMonth(range) {
        const start = parseYmd(range.from);
        const end = parseYmd(range.to);
        if (!start || !end) {
            return '';
        }

        const cells = [];
        let cursor = new Date(start.getTime());
        while (cursor <= end) {
            const ymd = formatYmd(cursor);
            const inMonth = cursor.getMonth() === anchorDate.getMonth();
            const tasks = tasksByDate.get(ymd) || [];
            const count = tasks.length;

            const visible = tasks.slice(0, MONTH_EVENT_VISIBLE);
            const hiddenCount = count - visible.length;

            cells.push(`
                <div class="agenda-board__month-cell${inMonth ? '' : ' agenda-board__month-cell--muted'}${ymd === todayYmd ? ' agenda-board__month-cell--today' : ''}">
                    ${renderMonthDayHeader(ymd, count)}
                    <div class="agenda-board__month-events"${count === 0 ? ' aria-hidden="true"' : ''}>
                        ${visible.map((task) => renderMonthEvent(task)).join('')}
                        ${hiddenCount > 0 ? `<button type="button" class="agenda-board__month-more" data-agenda-show-day="${escapeHtml(ymd)}">+${hiddenCount} autre${hiddenCount > 1 ? 's' : ''}</button>` : ''}
                    </div>
                </div>
            `);
            cursor = addDays(cursor, 1);
        }

        return `
            <div class="agenda-board__month">
                <div class="agenda-board__month-head">
                    ${DAY_NAMES.map((name) => `<span>${escapeHtml(name)}</span>`).join('')}
                </div>
                <div class="agenda-board__month-grid">
                    ${cells.join('')}
                </div>
            </div>
        `;
    }

    function renderEmptyPeriod() {
        return `
            <div class="agenda-board__empty-period">
                <p class="agenda-board__empty-period-title">Aucune tâche sur cette période</p>
                <p class="agenda-board__empty-period-text">Ajoutez une échéance dans l’onglet Tâches d’un contact pour la voir ici.</p>
            </div>
        `;
    }

    function renderCalendar() {
        if (!(calendarView instanceof HTMLElement)) {
            return;
        }

        const range = computeRange();
        if (rangeTitle instanceof HTMLElement) {
            rangeTitle.textContent = formatRangeTitle(range);
        }

        if (workWeekWrap instanceof HTMLElement) {
            workWeekWrap.hidden = viewMode !== 'week';
        }

        const gridHtml = viewMode === 'month' ? renderMonth(range) : renderWeek(range);
        const showEmptyPeriod = !calendarLoading && periodTasks.length === 0;

        calendarView.innerHTML = showEmptyPeriod
            ? `${gridHtml}${renderEmptyPeriod()}`
            : gridHtml;

        bindCalendarInteractions();
    }

    function openDayPanel(ymd) {
        if (!(dayPanel instanceof HTMLElement) || !(dayPanelList instanceof HTMLElement)) {
            return;
        }

        const tasks = tasksByDate.get(ymd) || [];
        if (dayPanelTitle instanceof HTMLElement) {
            dayPanelTitle.textContent = formatDayLabel(ymd);
        }

        if (tasks.length === 0) {
            dayPanelList.innerHTML = '<li class="agenda-board__day-panel-empty">Aucune tâche ce jour-là.</li>';
        } else {
            dayPanelList.innerHTML = tasks.map((task) => {
                const chip = renderTaskChip(task);
                return `<li class="agenda-board__day-panel-item">${chip}</li>`;
            }).join('');
        }

        dayPanel.hidden = false;
        board.classList.add('agenda-board--panel-open');
    }

    function closeDayPanel() {
        dayPanel?.setAttribute('hidden', '');
        if (dayPanel instanceof HTMLElement) {
            dayPanel.hidden = true;
        }
        board.classList.remove('agenda-board--panel-open');
    }

    function bindCalendarInteractions() {
        calendarView?.querySelectorAll('[data-agenda-show-day]').forEach((btn) => {
            btn.addEventListener('click', (event) => {
                event.stopPropagation();
                const ymd = btn.getAttribute('data-agenda-show-day');
                if (ymd) {
                    openDayPanel(ymd);
                }
            });
        });

        calendarView?.querySelectorAll('[data-agenda-jump-day]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const ymd = btn.getAttribute('data-agenda-jump-day');
                const date = ymd ? parseYmd(ymd) : null;
                if (!date) {
                    return;
                }
                anchorDate = date;
                viewMode = 'week';
                board.querySelectorAll('[data-agenda-view]').forEach((tab) => {
                    const isWeek = tab.getAttribute('data-agenda-view') === 'week';
                    tab.classList.toggle('agenda-board__view-btn--active', isWeek);
                    tab.setAttribute('aria-selected', isWeek ? 'true' : 'false');
                });
                refresh();
            });
        });
    }

    async function loadTasks({ quiet = false } = {}) {
        const range = computeRange();
        const token = ++loadToken;
        if (!quiet) {
            setStatus('Chargement des tâches…');
        }
        setLoading(true);

        const mineOnly = mineOnlyCheckbox instanceof HTMLInputElement && mineOnlyCheckbox.checked;

        try {
            const data = await crmRequest('harmony_get_agenda_tasks', {
                from: range.from,
                to: range.to,
                mine_only: mineOnly ? '1' : '0',
            });

            if (token !== loadToken) {
                return;
            }

            periodTasks = Array.isArray(data.tasks) ? data.tasks : [];
            if (data.data_scope_locked && mineOnlyCheckbox instanceof HTMLInputElement) {
                mineOnlyCheckbox.checked = false;
                mineOnlyCheckbox.disabled = true;
                const mineWrap = mineOnlyCheckbox.closest('label');
                if (mineWrap instanceof HTMLElement) {
                    mineWrap.hidden = true;
                }
            }
            if (Array.isArray(data.assignable_users)) {
                assignableUsers = data.assignable_users;
                syncUserFilterOptions();
            }
            tasksByDate = groupTasksByDate(periodTasks);
            updateSummary();
            renderCalendar();
            setStatus('');
        } catch (error) {
            if (token !== loadToken) {
                return;
            }
            periodTasks = [];
            tasksByDate = new Map();
            updateSummary();
            renderCalendar();
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Impossible de charger l’agenda.';
            setStatus(message);
        } finally {
            if (token === loadToken) {
                setLoading(false);
            }
        }
    }

    function refresh() {
        closeDayPanel();
        tasksByDate = new Map();
        setLoading(true);
        renderCalendar();
        loadTasks({ quiet: true });
    }

    function rerenderFilters() {
        tasksByDate = groupTasksByDate(periodTasks);
        updateSummary();
        renderCalendar();
    }

    board.querySelector('[data-agenda-today]')?.addEventListener('click', () => {
        anchorDate = parseYmd(todayYmd) || startOfDay(new Date());
        refresh();
    });

    board.querySelector('[data-agenda-prev]')?.addEventListener('click', () => {
        anchorDate = viewMode === 'month'
            ? startOfMonth(new Date(anchorDate.getFullYear(), anchorDate.getMonth() - 1, 1))
            : addDays(startOfWeekMonday(anchorDate), workWeekEnabled() ? -7 : -7);
        refresh();
    });

    board.querySelector('[data-agenda-next]')?.addEventListener('click', () => {
        anchorDate = viewMode === 'month'
            ? startOfMonth(new Date(anchorDate.getFullYear(), anchorDate.getMonth() + 1, 1))
            : addDays(startOfWeekMonday(anchorDate), 7);
        refresh();
    });

    mineOnlyCheckbox?.addEventListener('change', () => loadTasks());
    hideDoneCheckbox?.addEventListener('change', () => rerenderFilters());
    userFilterSelect?.addEventListener('change', () => {
        userFilterId = userFilterSelect instanceof HTMLSelectElement ? userFilterSelect.value : '';
        syncUserFilterVisual();
        rerenderFilters();
    });
    workWeekCheckbox?.addEventListener('change', () => refresh());

    board.querySelector('[data-agenda-day-panel-close]')?.addEventListener('click', closeDayPanel);

    board.addEventListener('click', (event) => {
        const opener = event.target instanceof Element
            ? event.target.closest('[data-agenda-open-task]')
            : null;
        if (!(opener instanceof HTMLButtonElement)) {
            return;
        }
        event.preventDefault();
        const contactId = opener.dataset.contactId ?? '';
        const taskId = opener.dataset.taskId ?? '';
        const task = findTaskByIds(contactId, taskId);
        if (task) {
            openTaskModal(task);
        }
    });

    document.addEventListener('harmony-tasks-updated', () => {
        loadTasks();
    });

    board.querySelectorAll('[data-agenda-view]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const next = btn.getAttribute('data-agenda-view');
            if (next !== 'week' && next !== 'month') {
                return;
            }
            viewMode = next;
            board.querySelectorAll('[data-agenda-view]').forEach((other) => {
                const active = other === btn;
                other.classList.toggle('agenda-board__view-btn--active', active);
                other.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            refresh();
        });
    });

    const startAgenda = () => {
        refresh();
    };

    if (typeof window.requestAnimationFrame === 'function') {
        window.requestAnimationFrame(() => {
            window.requestAnimationFrame(startAgenda);
        });
    } else {
        startAgenda();
    }
}

/***/ })

}]);
//# sourceMappingURL=3ff245d5bc62c1f6be76.js.map