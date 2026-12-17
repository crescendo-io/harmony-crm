"use strict";
(Array.isArray(self["webpackChunkwordpress_starter_kit"]) ? self["webpackChunkwordpress_starter_kit"] : (self["webpackChunkwordpress_starter_kit"] = [])).push([["assets_js_modules_financesBoard_js"],{

/***/ "./assets/js/modules/financesBoard.js":
/*!********************************************!*\
  !*** ./assets/js/modules/financesBoard.js ***!
  \********************************************/
/***/ (function(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": function() { return /* binding */ financesBoard; }
/* harmony export */ });
/* harmony import */ var chart_js__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! chart.js */ "./node_modules/chart.js/dist/chart.js");
/* harmony import */ var _utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ../utils/harmonyDates.js */ "./assets/js/utils/harmonyDates.js");



chart_js__WEBPACK_IMPORTED_MODULE_0__.Chart.register(chart_js__WEBPACK_IMPORTED_MODULE_0__.BarController, chart_js__WEBPACK_IMPORTED_MODULE_0__.BarElement, chart_js__WEBPACK_IMPORTED_MODULE_0__.CategoryScale, chart_js__WEBPACK_IMPORTED_MODULE_0__.LinearScale, chart_js__WEBPACK_IMPORTED_MODULE_0__.Tooltip, chart_js__WEBPACK_IMPORTED_MODULE_0__.Legend);

function financesBoard(board) {
    if (!board || !window.ParamsData?.harmony_contact_nonce) {
        return;
    }

    const canEdit = board.dataset.canEdit === '1';
    const contactsUrl = String(board.dataset.contactsUrl || '').replace(/\/$/, '');
    const organizationsUrl = String(board.dataset.organizationsUrl || '').replace(/\/$/, '');
    const projectsUrl = String(board.dataset.projectsUrl || '').replace(/\/$/, '');
    const CRM_MODAL_TRANSITION_MS = 300;
    const crmModalMotionReduced = () => (
        typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );
    const syncModalBodyLock = () => {
        const open = document.querySelector('.crm-modal:not([hidden])') instanceof HTMLElement;
        document.body.classList.toggle('crm-modal-open', open);
    };
    const openCrmModal = (modalEl, { onOpened } = {}) => {
        if (!(modalEl instanceof HTMLElement)) {
            return;
        }
        modalEl.hidden = false;
        modalEl.classList.remove('crm-modal--closing');
        if (crmModalMotionReduced()) {
            modalEl.classList.add('crm-modal--open');
            syncModalBodyLock();
            onOpened?.();
            return;
        }
        modalEl.classList.remove('crm-modal--open');
        requestAnimationFrame(() => {
            requestAnimationFrame(() => {
                modalEl.classList.add('crm-modal--open');
                syncModalBodyLock();
                onOpened?.();
            });
        });
    };
    const closeCrmModal = (modalEl, { onClosed } = {}) => {
        if (!(modalEl instanceof HTMLElement)) {
            onClosed?.();
            return;
        }
        if (modalEl.hidden) {
            onClosed?.();
            return;
        }
        const finish = () => {
            modalEl.hidden = true;
            modalEl.classList.remove('crm-modal--open', 'crm-modal--closing');
            syncModalBodyLock();
            onClosed?.();
        };
        if (crmModalMotionReduced() || !modalEl.classList.contains('crm-modal--open')) {
            finish();
            return;
        }
        modalEl.classList.remove('crm-modal--open');
        modalEl.classList.add('crm-modal--closing');
        window.setTimeout(finish, CRM_MODAL_TRANSITION_MS);
    };

    const isPdfFile = (file) => (
        file instanceof File
        && (file.type === 'application/pdf' || /\.pdf$/i.test(file.name))
    );

    const syncCrmFileDrop = (input) => {
        if (!(input instanceof HTMLInputElement)) {
            return;
        }
        const zone = input.closest('[data-crm-file-drop]');
        if (!(zone instanceof HTMLElement)) {
            return;
        }
        const nameEl = zone.querySelector('[data-crm-file-drop-name]');
        const leadEl = zone.querySelector('[data-crm-file-drop-lead]');
        const count = input.files?.length || 0;
        const has = count > 0;
        zone.classList.toggle('crm-file-drop--filled', has);
        if (nameEl instanceof HTMLElement) {
            if (has && input.files) {
                const names = Array.from(input.files).map((f) => f.name);
                nameEl.textContent = input.multiple ? names.join(' · ') : names[0];
                nameEl.hidden = false;
            } else {
                nameEl.textContent = '';
                nameEl.hidden = true;
            }
        }
        if (leadEl instanceof HTMLElement) {
            if (input.multiple) {
                leadEl.textContent = has ? `${count} fichier(s) sélectionné(s)` : 'Déposez vos PDF ici';
            } else {
                leadEl.textContent = has ? 'Fichier prêt pour l’analyse' : 'Déposez votre PDF ici';
            }
        }
    };

    const assignFilesToInput = (input, files) => {
        if (!(input instanceof HTMLInputElement) || !files?.length) {
            return false;
        }
        const dt = new DataTransfer();
        const picked = input.multiple ? files : files.slice(0, 1);
        picked.forEach((file) => {
            if (isPdfFile(file)) {
                dt.items.add(file);
            }
        });
        if (!dt.files.length) {
            return false;
        }
        input.files = dt.files;
        return true;
    };

    const bindCrmFileDrop = (zone) => {
        if (!(zone instanceof HTMLElement)) {
            return;
        }
        const input = zone.querySelector('.crm-file-drop__input');
        if (!(input instanceof HTMLInputElement)) {
            return;
        }
        let dragDepth = 0;
        const setDragOver = (active) => {
            zone.classList.toggle('crm-file-drop--dragover', active);
        };
        zone.addEventListener('dragenter', (event) => {
            event.preventDefault();
            dragDepth += 1;
            if (!input.disabled) {
                setDragOver(true);
            }
        });
        zone.addEventListener('dragover', (event) => {
            event.preventDefault();
            if (!input.disabled) {
                event.dataTransfer.dropEffect = 'copy';
                setDragOver(true);
            }
        });
        zone.addEventListener('dragleave', (event) => {
            event.preventDefault();
            dragDepth = Math.max(0, dragDepth - 1);
            if (dragDepth === 0) {
                setDragOver(false);
            }
        });
        zone.addEventListener('drop', (event) => {
            event.preventDefault();
            dragDepth = 0;
            setDragOver(false);
            if (input.disabled) {
                return;
            }
            const dropped = Array.from(event.dataTransfer?.files || []).filter(isPdfFile);
            if (!assignFilesToInput(input, dropped)) {
                return;
            }
            syncCrmFileDrop(input);
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
        input.addEventListener('change', () => syncCrmFileDrop(input));
        syncCrmFileDrop(input);
    };

    board.querySelectorAll('[data-crm-file-drop]').forEach(bindCrmFileDrop);

    const state = {
        periodPreset: 'this_year',
        periodFrom: '',
        periodTo: '',
        compare: false,
        month: '',
        tab: 'quote',
        chartMode: 'activity',
        chartZoomYear: false,
        quotes: [],
        invoices: [],
        series: {},
        period: { from: '', to: '' },
        quoteStatuses: {},
        invoiceStates: {},
        kpiPrevious: null,
        periodPreviousLabel: '',
        selectedId: null,
        selectedDoc: null,
        bulkRunning: false,
        situationFilter: '',
    };

    const FINANCES_BULK_MAX_FILES = 25;
    let financesChart = null;

    const $ = (sel) => board.querySelector(sel) || document.querySelector(sel);

    const crmRequest = async (action, params = {}, fileField = null) => {
        const body = new FormData();
        body.append('action', action);
        body.append('nonce', ParamsData.harmony_contact_nonce);
        Object.entries(params).forEach(([key, value]) => {
            body.append(key, value === undefined || value === null ? '' : String(value));
        });
        if (fileField instanceof File) {
            body.append('pdf', fileField);
        }
        const response = await fetch(ParamsData.wp_ajax_url, {
            method: 'POST',
            credentials: 'same-origin',
            body,
        });
        const json = await response.json();
        if (!json?.success) {
            throw new Error(json?.data?.message || 'Erreur');
        }

        return json.data;
    };

    const setFeedback = (msg, isError = false) => {
        const el = $('[data-finances-feedback]');
        if (!(el instanceof HTMLElement)) {
            return;
        }
        if (!msg) {
            el.hidden = true;
            el.textContent = '';
            return;
        }
        el.hidden = false;
        el.textContent = msg;
        el.classList.toggle('finances-board__feedback--error', isError);
    };

    const applySituationFilterToForm = () => {
        const select = $('[data-finances-doc-status]');
        const relance = $('[data-finances-filter-relance]');
        if (state.situationFilter === 'overdue') {
            if (relance instanceof HTMLInputElement) {
                relance.checked = true;
            }
            if (select instanceof HTMLSelectElement) {
                select.value = '';
            }
        } else {
            if (relance instanceof HTMLInputElement) {
                relance.checked = false;
            }
            if (select instanceof HTMLSelectElement) {
                select.value = state.situationFilter;
            }
        }
    };

    const syncSituationChipUi = () => {
        board.querySelectorAll('[data-finances-situation-filter]').forEach((btn) => {
            const value = btn.getAttribute('data-finances-situation-filter') ?? '';
            const active = value === state.situationFilter;
            btn.classList.toggle('finances-situation__chip--active', active);
        });
    };

    const dashboardParams = () => {
        const relanceEl = $('[data-finances-filter-relance]');
        const docStatusEl = $('[data-finances-doc-status]');
        return {
            period_preset: state.periodPreset,
            period_from: state.periodFrom,
            period_to: state.periodTo,
            compare_prev: state.compare ? '1' : '',
            month: state.month,
            list_month_basis: state.chartMode === 'collections' ? 'collections' : 'activity',
            search: ($('[data-finances-search]')?.value || '').trim(),
            filter_relance: relanceEl?.checked ? '1' : '',
            doc_status: (docStatusEl?.value || '').trim(),
            tab: state.tab,
        };
    };

    const loadDashboard = async () => {
        setFeedback('Chargement…');
        try {
            const data = await crmRequest('harmony_finances_dashboard', dashboardParams());
            state.quotes = data.quotes || [];
            state.invoices = data.invoices || [];
            state.series = data.series || {};
            state.period = data.period || { from: '', to: '' };
            if (typeof data.period?.month === 'string') {
                state.month = data.period.month;
            }
            state.listMonthLabel = data.list_month_label || '';
            state.listMonthBasisLabel = data.list_month_basis_label || '';
            state.quoteStatuses = data.quote_statuses || {};
            state.invoiceStates = data.invoice_states || {};
            state.kpiPrevious = data.kpi_previous || null;
            state.periodPreviousLabel = data.period_previous_label || '';
            renderPeriodLabel(data.period_label);
            renderKpis(data.kpi || {}, state.kpiPrevious);
            syncSituationChipUi();
            populateStatusFilter();
            renderChart();
            renderListPeriodFilter();
            renderTable();
            setFeedback('');
        } catch (err) {
            setFeedback(err.message || 'Chargement impossible', true);
        }
    };

    const renderPeriodLabel = (label) => {
        const el = $('[data-finances-period-label]');
        if (el) {
            el.textContent = label || '';
        }
    };

    const renderListPeriodFilter = () => {
        const wrap = $('[data-finances-list-period]');
        const labelEl = $('[data-finances-list-period-label]');
        if (!(wrap instanceof HTMLElement) || !(labelEl instanceof HTMLElement)) {
            return;
        }
        if (!state.month) {
            wrap.hidden = true;
            labelEl.textContent = '';
            return;
        }
        const monthLabel = state.listMonthLabel || state.month;
        const basis = state.listMonthBasisLabel || (state.chartMode === 'collections' ? 'encaissements du mois' : 'activité du mois');
        wrap.hidden = false;
        labelEl.textContent = `Tableau filtré sur ${monthLabel} (${basis}).`;
    };

    const scrollToFinancesList = () => {
        $('[data-finances-lists]')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    };

    const renderKpis = (kpi, kpiPrev) => {
        const showCompare = state.compare && kpiPrev;
        const q = $('[data-finances-kpi-quotes-count]');
        const qh = $('[data-finances-kpi-quotes-ht]');
        if (q) {
            q.textContent = String(kpi.quotes_sent_count ?? '0');
        }
        if (qh) {
            qh.textContent = kpi.quotes_sent_ht_label ? `HT ${kpi.quotes_sent_ht_label}` : '';
        }
        const inv = $('[data-finances-kpi-invoiced-ht]');
        if (inv) {
            inv.textContent = kpi.invoiced_ht_label || '—';
        }
        const col = $('[data-finances-kpi-collected-ttc]');
        if (col) {
            col.textContent = kpi.collected_ttc_label || '—';
        }
        const bal = $('[data-finances-kpi-balance-ttc]');
        if (bal) {
            bal.textContent = kpi.balance_ttc_label || '—';
        }
        const meta = $('[data-finances-kpi-balance-meta]');
        if (meta) {
            const overdueAmt = kpi.overdue_ttc_label || '';
            const overdueN = kpi.invoices_overdue_count ?? 0;
            const parts = [];
            if (overdueN > 0 && overdueAmt) {
                parts.push(`${overdueN} facture${overdueN > 1 ? 's' : ''} en retard · ${overdueAmt}`);
            } else {
                parts.push('Aucun retard signalé');
            }
            meta.textContent = parts.join('');
        }
        const setCount = (sel, n) => {
            const el = $(sel);
            if (el) {
                el.textContent = String(n ?? 0);
            }
        };
        const paid = kpi.invoices_paid_count ?? 0;
        const partial = kpi.invoices_partial_count ?? 0;
        const unpaid = kpi.invoices_unpaid_count ?? 0;
        const overdue = kpi.invoices_overdue_count ?? 0;
        setCount('[data-finances-sit-count-paid]', paid);
        setCount('[data-finances-sit-count-partial]', partial);
        setCount('[data-finances-sit-count-unpaid]', unpaid);
        setCount('[data-finances-sit-count-overdue]', overdue);
        setCount('[data-finances-sit-count-all]', paid + partial + unpaid);
        const collectedCompare = $('[data-finances-kpi-collected-compare]');
        if (collectedCompare instanceof HTMLElement) {
            if (showCompare && kpiPrev?.collected_ttc_label) {
                collectedCompare.hidden = false;
                collectedCompare.textContent = `N-1 : ${kpiPrev.collected_ttc_label}`;
            } else {
                collectedCompare.hidden = true;
                collectedCompare.textContent = '';
            }
        }
        const setCompare = (sel, text) => {
            const el = $(sel);
            if (!(el instanceof HTMLElement)) {
                return;
            }
            if (!showCompare || !text) {
                el.hidden = true;
                el.textContent = '';
                return;
            }
            el.hidden = false;
            el.textContent = text;
        };
        if (showCompare) {
            setCompare('[data-finances-kpi-quotes-compare]', `N-1 : ${kpiPrev.quotes_sent_count} devis · HT ${kpiPrev.quotes_sent_ht_label || ''}`);
            setCompare('[data-finances-kpi-invoiced-compare]', `N-1 : HT ${kpiPrev.invoiced_ht_label || '—'}`);
        } else {
            setCompare('[data-finances-kpi-quotes-compare]', '');
            setCompare('[data-finances-kpi-invoiced-compare]', '');
        }
    };

    const invoicePaymentBadge = (doc) => {
        const stateKey = doc.payment_state || 'unpaid';
        let label = doc.payment_state_label
            || state.invoiceStates[stateKey]
            || stateKey;
        let mod = 'unpaid';
        if (stateKey === 'paid') {
            mod = 'paid';
        } else if (stateKey === 'partial') {
            mod = 'partial';
        }
        if (doc.overdue && (doc.balance_cents || 0) > 0) {
            mod = 'overdue';
            label = stateKey === 'partial' ? 'Partiel · en retard' : 'En retard';
        }
        return `<span class="finances-pay-badge finances-pay-badge--${mod}">${escapeHtml(label)}</span>`;
    };

    const quoteStatusLabel = (status) => state.quoteStatuses[status] || status || '—';

    const quoteStatusBadge = (status) => {
        const key = String(status || 'draft').trim().toLowerCase();
        const label = quoteStatusLabel(key);
        const modByStatus = {
            draft: 'draft',
            sent: 'sent',
            accepted: 'accepted',
            refused: 'refused',
            expired: 'expired',
        };
        const mod = modByStatus[key] || 'draft';
        return `<span class="finances-pay-badge finances-pay-badge--${mod}">${escapeHtml(label)}</span>`;
    };

    const populateStatusFilter = () => {
        const select = $('[data-finances-doc-status]');
        if (!(select instanceof HTMLSelectElement)) {
            return;
        }
        const current = select.value;
        const options = [{ value: '', label: 'Tous les états' }];
        if (state.tab === 'quote') {
            Object.entries(state.quoteStatuses).forEach(([value, label]) => options.push({ value, label }));
        } else {
            Object.entries(state.invoiceStates).forEach(([value, label]) => options.push({ value, label }));
        }
        select.innerHTML = options.map((o) => `<option value="${o.value}">${o.label}</option>`).join('');
        select.value = options.some((o) => o.value === current) ? current : '';
    };

    const FINANCES_MONTHS_FR = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

    const monthKeysBetween = (from, to) => {
        const keys = [];
        if (!/^\d{4}-\d{2}-\d{2}$/.test(from) || !/^\d{4}-\d{2}-\d{2}$/.test(to) || from > to) {
            return keys;
        }
        let y = parseInt(from.slice(0, 4), 10);
        let m = parseInt(from.slice(5, 7), 10);
        const yEnd = parseInt(to.slice(0, 4), 10);
        const mEnd = parseInt(to.slice(5, 7), 10);
        while (y < yEnd || (y === yEnd && m <= mEnd)) {
            keys.push(`${y}-${String(m).padStart(2, '0')}`);
            m += 1;
            if (m > 12) {
                m = 1;
                y += 1;
            }
        }
        return keys;
    };

    const monthKeysForChart = () => {
        const keys = [];
        const from = state.period.from || '';
        const to = state.period.to || '';
        if (from !== '' && to !== '' && from <= to) {
            keys.push(...monthKeysBetween(from, to));
        }
        if (keys.length === 0) {
            const merged = new Set();
            const push = (obj) => Object.keys(obj || {}).forEach((k) => merged.add(k));
            push(state.series.quotes_ht);
            push(state.series.invoices_ht);
            push(state.series.payments_ttc);
            if (merged.size === 0) {
                const y = new Date().getFullYear();
                for (let m = 1; m <= 12; m += 1) {
                    merged.add(`${y}-${String(m).padStart(2, '0')}`);
                }
            }
            return Array.from(merged).sort();
        }

        return keys;
    };

    const centsToEuro = (cents) => (Number(cents || 0) / 100).toLocaleString('fr-FR', { minimumFractionDigits: 0 });
    const eurosFromCents = (cents) => Number(cents || 0) / 100;
    const formatEuroAxis = (value) => {
        if (typeof value !== 'number' || Number.isNaN(value)) {
            return '';
        }
        return `${value.toLocaleString('fr-FR', { maximumFractionDigits: 0 })} €`;
    };
    const formatEuroTooltip = (value) => `${Number(value).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} €`;

    const destroyFinancesChart = () => {
        if (financesChart) {
            financesChart.destroy();
            financesChart = null;
        }
    };

    const chartMonthLabel = (mk, monthCount, yearSpan) => {
        const monthIndex = parseInt(mk.slice(5, 7), 10) - 1;
        const name = FINANCES_MONTHS_FR[monthIndex] || mk.slice(5, 7);
        if (yearSpan > 1 || monthCount > 14) {
            return `${name} ${mk.slice(0, 4)}`;
        }
        return name;
    };

    const applyYearZoomFromChart = (year) => {
        state.chartZoomYear = false;
        state.month = '';
        state.period = { from: `${year}-01-01`, to: `${year}-12-31` };
        state.periodPreset = 'custom';
        state.periodFrom = state.period.from;
        state.periodTo = state.period.to;
        const custom = $('[data-finances-custom-range]');
        if (custom) {
            custom.hidden = false;
        }
        const fromInput = $('[data-finances-from]');
        const toInput = $('[data-finances-to]');
        if (fromInput instanceof HTMLInputElement) {
            fromInput.value = state.period.from;
        }
        if (toInput instanceof HTMLInputElement) {
            toInput.value = state.period.to;
        }
        board.querySelectorAll('[data-finances-chart-zoom]').forEach((b) => b.classList.remove('finances-board__chip--active'));
        loadDashboard();
    };

    const renderChart = () => {
        const canvas = $('[data-finances-chart-canvas]');
        if (!(canvas instanceof HTMLCanvasElement)) {
            return;
        }
        let chartKeys = monthKeysForChart();
        if (state.chartZoomYear) {
            const byYear = {};
            chartKeys.forEach((mk) => {
                const y = mk.slice(0, 4);
                byYear[y] = true;
            });
            chartKeys = Object.keys(byYear).sort();
        }
        const monthKeysAll = monthKeysForChart();
        const years = new Set(chartKeys.map((mk) => (state.chartZoomYear ? mk : mk.slice(0, 4))));
        const yearSpan = years.size;
        const labels = chartKeys.map((mk) => (
            state.chartZoomYear ? mk : chartMonthLabel(mk, chartKeys.length, yearSpan)
        ));
        state.chartKeys = chartKeys;

        const quotesEuros = chartKeys.map((mk) => {
            if (state.chartZoomYear) {
                const y = mk;
                return eurosFromCents(monthKeysAll.filter((k) => k.startsWith(y)).reduce((s, k) => s + (state.series.quotes_ht?.[k] || 0), 0));
            }
            return eurosFromCents(state.series.quotes_ht?.[mk] || 0);
        });
        const invoicesEuros = chartKeys.map((mk) => {
            if (state.chartZoomYear) {
                const y = mk;
                return eurosFromCents(monthKeysAll.filter((k) => k.startsWith(y)).reduce((s, k) => s + (state.series.invoices_ht?.[k] || 0), 0));
            }
            return eurosFromCents(state.series.invoices_ht?.[mk] || 0);
        });
        const paymentsEuros = chartKeys.map((mk) => {
            if (state.chartZoomYear) {
                const y = mk;
                return eurosFromCents(monthKeysAll.filter((k) => k.startsWith(y)).reduce((s, k) => s + (state.series.payments_ttc?.[k] || 0), 0));
            }
            return eurosFromCents(state.series.payments_ttc?.[mk] || 0);
        });

        const highlight = (mk, base, active) => (state.chartZoomYear || state.month !== mk ? base : active);
        const isActivity = state.chartMode === 'activity';
        const datasets = isActivity
            ? [
                {
                    label: 'Devis HT',
                    data: quotesEuros,
                    backgroundColor: chartKeys.map((mk) => highlight(mk, 'rgba(59, 130, 246, 0.85)', 'rgba(29, 78, 216, 1)')),
                    borderColor: chartKeys.map((mk) => highlight(mk, 'rgba(59, 130, 246, 1)', 'rgba(29, 78, 216, 1)')),
                    borderWidth: 1,
                    stack: 'activity',
                },
                {
                    label: 'Factures HT',
                    data: invoicesEuros,
                    backgroundColor: chartKeys.map((mk) => highlight(mk, 'rgba(99, 102, 241, 0.85)', 'rgba(67, 56, 202, 1)')),
                    borderColor: chartKeys.map((mk) => highlight(mk, 'rgba(99, 102, 241, 1)', 'rgba(67, 56, 202, 1)')),
                    borderWidth: 1,
                    stack: 'activity',
                },
            ]
            : [{
                label: 'Encaissements TTC',
                data: paymentsEuros,
                backgroundColor: chartKeys.map((mk) => highlight(mk, 'rgba(13, 148, 136, 0.85)', 'rgba(15, 118, 110, 1)')),
                borderColor: chartKeys.map((mk) => highlight(mk, 'rgba(13, 148, 136, 1)', 'rgba(15, 118, 110, 1)')),
                borderWidth: 1,
            }];

        destroyFinancesChart();
        const yTitle = isActivity ? 'Montants HT (€)' : 'Montants TTC (€)';
        financesChart = new chart_js__WEBPACK_IMPORTED_MODULE_0__.Chart(canvas, {
            type: 'bar',
            data: { labels, datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                onClick: (_event, elements) => {
                    if (!elements?.length || !state.chartKeys?.length) {
                        return;
                    }
                    const idx = elements[0].index;
                    const key = state.chartKeys[idx];
                    if (!key) {
                        return;
                    }
                    if (state.chartZoomYear) {
                        applyYearZoomFromChart(key);
                        return;
                    }
                    state.month = state.month === key ? '' : key;
                    loadDashboard().then(() => {
                        if (state.month) {
                            scrollToFinancesList();
                        }
                    });
                },
                plugins: {
                    legend: {
                        display: true,
                        position: 'bottom',
                        labels: { boxWidth: 12, padding: 14, font: { size: 12 } },
                    },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => `${ctx.dataset.label || ''}: ${formatEuroTooltip(ctx.parsed.y)}`,
                        },
                    },
                },
                scales: {
                    x: {
                        stacked: isActivity,
                        grid: { display: false },
                        ticks: { maxRotation: 0, autoSkip: chartKeys.length > 18, font: { size: 11 } },
                    },
                    y: {
                        stacked: isActivity,
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: yTitle,
                            font: { size: 12 },
                        },
                        ticks: {
                            callback: (value) => formatEuroAxis(Number(value)),
                        },
                    },
                },
            },
        });
    };

    const currentRows = () => (state.tab === 'quote' ? state.quotes : state.invoices);

    const renderTable = () => {
        const thead = $('[data-finances-thead]');
        const tbody = $('[data-finances-tbody]');
        const relanceWrap = $('[data-finances-filter-relance-wrap]');
        if (relanceWrap) {
            relanceWrap.hidden = state.tab !== 'invoice';
        }
        if (thead) {
            thead.innerHTML = state.tab === 'quote'
                ? '<tr><th>Réf.</th><th>Client</th><th>Envoi</th><th>HT</th><th>Statut</th></tr>'
                : '<tr><th>Réf.</th><th>Client</th><th>Émission</th><th>TTC</th><th>État</th><th>Reste TTC</th></tr>';
        }
        if (!tbody) {
            return;
        }
        const rows = currentRows();
        const colSpan = state.tab === 'quote' ? 5 : 6;
        if (rows.length === 0) {
            tbody.innerHTML = `<tr><td colspan="${colSpan}">Aucun document pour ces filtres.</td></tr>`;
            return;
        }
        tbody.innerHTML = rows.map((doc) => {
            const client = escapeHtml([doc.contact_name, doc.organization_name].filter(Boolean).join(' · ') || '—');
            const rowSelected = state.selectedId === doc.id ? ' finances-board__row--selected' : '';
            if (state.tab === 'quote') {
                return `<tr class="finances-board__row${rowSelected}" data-finances-row data-id="${doc.id}" tabindex="0">
                    <td>${escapeHtml(doc.reference)}</td><td>${client}</td><td>${escapeHtml((0,_utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_1__.financeDocDateLabel)(doc, 'sent_date'))}</td>
                    <td>${escapeHtml(doc.amount_ht_label || '')}</td><td>${quoteStatusBadge(doc.status)}</td></tr>`;
            }
            const rest = (doc.balance_cents || 0) > 0 ? (doc.balance_label || '—') : '—';
            return `<tr class="finances-board__row${rowSelected}" data-finances-row data-id="${doc.id}" tabindex="0">
                <td>${escapeHtml(doc.reference)}</td><td>${client}</td><td>${escapeHtml((0,_utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_1__.financeDocDateLabel)(doc, 'issue_date'))}</td>
                <td>${escapeHtml(doc.amount_ttc_label || '')}</td>
                <td>${invoicePaymentBadge(doc)}</td>
                <td class="finances-board__cell-rest">${escapeHtml(rest)}</td></tr>`;
        }).join('');
        tbody.querySelectorAll('[data-finances-row]').forEach((row) => {
            row.addEventListener('click', () => showDetail(Number(row.getAttribute('data-id'))));
        });
        const countEl = $('[data-finances-list-count]');
        if (countEl instanceof HTMLElement) {
            if (rows.length === 0) {
                countEl.textContent = '';
            } else {
                const noun = state.tab === 'quote' ? 'devis' : 'factures';
                const suffix = rows.length > 1 ? 's' : '';
                countEl.textContent = `${rows.length} ${noun} affichée${suffix}`;
            }
        }
    };

    const escapeHtml = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');

    const buildContactDetailUrl = (contactId) => {
        const id = Number(contactId);
        if (!contactsUrl || id <= 0) {
            return '';
        }
        try {
            const url = new URL(contactsUrl, window.location.origin);
            url.searchParams.set('harmony_contact', String(id));
            return url.toString();
        } catch {
            return '';
        }
    };

    const buildProjectDetailUrl = (projectId) => {
        const id = Number(projectId);
        if (!projectsUrl || id <= 0) {
            return '';
        }
        try {
            const url = new URL(projectsUrl, window.location.origin);
            url.searchParams.set('harmony_project', String(id));
            return url.toString();
        } catch {
            return '';
        }
    };

    const buildOrganizationDetailUrl = (organizationId) => {
        const id = Number(organizationId);
        if (!organizationsUrl || id <= 0) {
            return '';
        }
        try {
            const url = new URL(organizationsUrl, window.location.origin);
            url.searchParams.set('harmony_organization', String(id));
            return url.toString();
        } catch {
            return '';
        }
    };

    const renderClientMetaHtml = (doc) => {
        const contactName = String(doc.contact_name || '').trim();
        const orgName = String(doc.organization_name || '').trim();
        const contactHref = buildContactDetailUrl(doc.contact_id);
        const orgHref = buildOrganizationDetailUrl(doc.organization_id);
        const segments = [];
        if (contactName) {
            segments.push(contactHref
                ? `<a class="finances-detail__meta-link" href="${escapeHtml(contactHref)}">${escapeHtml(contactName)}</a>`
                : escapeHtml(contactName));
        }
        if (orgName) {
            segments.push(orgHref
                ? `<a class="finances-detail__meta-link" href="${escapeHtml(orgHref)}">${escapeHtml(orgName)}</a>`
                : escapeHtml(orgName));
        }
        if (segments.length === 0) {
            return '—';
        }
        return segments.join('<span class="finances-detail__meta-sep" aria-hidden="true"> · </span>');
    };

    const formatHistoryAt = (iso) => {
        const formatted = (0,_utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_1__.formatDateTimeFr)(iso);
        return formatted || '—';
    };

    const formatPaymentMethodLabel = (method) => {
        const key = String(method || '').trim().toLowerCase();
        const map = {
            mark_paid: 'Marquage manuel',
            virement: 'Virement',
            carte: 'Carte bancaire',
            cheque: 'Chèque',
            especes: 'Espèces',
            espèces: 'Espèces',
            cash: 'Espèces',
            prelevement: 'Prélèvement',
            stripe: 'Stripe',
            paypal: 'PayPal',
            test: 'Test',
        };
        if (key === '') {
            return '';
        }
        if (map[key]) {
            return map[key];
        }
        return key.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
    };

    const paymentActionIconEdit = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10" /></svg>';

    const paymentActionIconRemove = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>';

    const formatHistoryAction = (entry) => {
        const action = entry.action || '';
        const map = {
            quote_created: 'Devis créé',
            quote_updated: 'Devis modifié',
            invoice_created: 'Facture créée',
            invoice_updated: 'Facture modifiée',
            pdf_uploaded: 'PDF ajouté',
            pdf_replaced: 'PDF remplacé',
            payment_recorded: 'Paiement enregistré',
            payment_adjusted: 'Paiement corrigé',
            payment_removed: 'Paiement supprimé',
            payments_cleared: 'Encaissements annulés — facture à payer',
            document_trashed: 'Document supprimé',
            linked_to_project: 'Rattaché à un projet',
            unlinked_from_project: 'Retiré du projet',
        };

        return map[action] || action;
    };

    const closeFinancePickerList = (input) => {
        input?.parentElement?.querySelector('.finances-picker__list')?.remove();
    };

    const bindFinanceProjectSearch = (input, hidden, { onSelect, onClearInput } = {}) => {
        if (!(input instanceof HTMLInputElement) || !(hidden instanceof HTMLInputElement)) {
            return () => {};
        }
        let timer = null;
        const runSearch = async (query) => {
            closeFinancePickerList(input);
            try {
                const data = await crmRequest('harmony_finances_search_projects', {
                    q: query,
                    limit: 10,
                });
                const rows = (data.projects || []).map((row) => ({
                    id: row.id,
                    label: row.label || String(row.id),
                }));
                if (!rows.length) {
                    return;
                }
                const list = document.createElement('ul');
                list.className = 'finances-picker__list';
                rows.forEach((row) => {
                    const li = document.createElement('li');
                    li.className = 'finances-picker__item';
                    li.textContent = row.label;
                    li.addEventListener('mousedown', (e) => {
                        e.preventDefault();
                        hidden.value = String(row.id);
                        input.value = row.label;
                        closeFinancePickerList(input);
                        onSelect?.(row);
                    });
                    list.appendChild(li);
                });
                input.parentElement?.appendChild(list);
            } catch {
                closeFinancePickerList(input);
            }
        };
        const onInput = () => {
            hidden.value = '';
            onClearInput?.();
            clearTimeout(timer);
            timer = setTimeout(() => {
                const q = input.value.trim();
                if (q.length < 1) {
                    closeFinancePickerList(input);
                    return;
                }
                runSearch(q);
            }, 220);
        };
        const onFocus = () => {
            if (input.value.trim() === '') {
                runSearch('');
            }
        };
        const onBlur = () => setTimeout(() => closeFinancePickerList(input), 160);
        input.addEventListener('input', onInput);
        input.addEventListener('focus', onFocus);
        input.addEventListener('blur', onBlur);

        return () => {
            clearTimeout(timer);
            input.removeEventListener('input', onInput);
            input.removeEventListener('focus', onFocus);
            input.removeEventListener('blur', onBlur);
            closeFinancePickerList(input);
        };
    };

    const renderProjectDetailSectionHtml = (doc) => {
        const projectId = Number(doc.project_id) || 0;
        const projectName = String(doc.project_name || '').trim();
        const projectHref = buildProjectDetailUrl(projectId);

        if (!canEdit) {
            if (projectId <= 0 || projectName === '') {
                return '';
            }
            const label = projectHref
                ? `<a class="finances-detail__meta-link" href="${escapeHtml(projectHref)}">${escapeHtml(projectName)}</a>`
                : escapeHtml(projectName);

            return `
                <section class="finances-detail-card">
                    <h3 class="finances-detail-card__title">Projet</h3>
                    <dl class="finances-detail__meta finances-detail__meta--card">
                        <div class="finances-detail__meta-row finances-detail__meta-row--wide"><dt>Projet</dt><dd>${label}</dd></div>
                    </dl>
                </section>
            `;
        }

        const openProjectLink = projectHref
            ? `<a class="crm-modal__btn crm-modal__btn--ghost" href="${escapeHtml(projectHref)}">Ouvrir le projet</a>`
            : '';

        return `
            <section class="finances-detail-card finances-detail-card--project">
                <h3 class="finances-detail-card__title">Projet</h3>
                <p class="crm-field crm-field--picker finances-detail__project-field">
                    <input type="hidden" data-finances-detail-project-id value="${projectId > 0 ? String(projectId) : ''}">
                    <input
                        type="search"
                        class="crm-field__input"
                        data-finances-detail-project-search
                        value="${escapeHtml(projectName)}"
                        placeholder="Rechercher un projet…"
                        autocomplete="off"
                    >
                </p>
                <div class="finances-detail__project-actions">
                    ${openProjectLink}
                    ${projectId > 0 ? '<button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-finances-detail-project-clear>Retirer du projet</button>' : ''}
                </div>
            </section>
        `;
    };

    const wireDetailProjectPicker = (root, doc) => {
        if (!canEdit || !doc?.id) {
            return;
        }
        const input = root.querySelector('[data-finances-detail-project-search]');
        const hidden = root.querySelector('[data-finances-detail-project-id]');
        const persistProject = async (projectId) => {
            await crmRequest('harmony_finances_update_document_project', {
                document_id: doc.id,
                project_id: projectId,
            });
            await loadDashboard();
            await showDetail(doc.id);
        };
        bindFinanceProjectSearch(input, hidden, {
            onSelect: (row) => {
                persistProject(Number(row.id) || 0).catch((err) => {
                    setFeedback(err.message, true);
                });
            },
        });
        root.querySelector('[data-finances-detail-project-clear]')?.addEventListener('click', () => {
            persistProject(0).catch((err) => {
                setFeedback(err.message, true);
            });
        });
    };

    const wireDetailDrawerActions = (root, doc, data) => {
        root.querySelectorAll('[data-finances-delete-payment]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const paymentId = btn.getAttribute('data-payment-id');
                if (paymentId) {
                    deletePayment(doc.id, paymentId);
                }
            });
        });
        root.querySelectorAll('[data-finances-adjust-payment]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const paymentId = btn.getAttribute('data-payment-id');
                const payment = (data.payments || []).find((p) => p.id === paymentId);
                if (payment) {
                    adjustPayment(doc.id, payment);
                }
            });
        });
        root.querySelector('[data-finances-edit-doc]')?.addEventListener('click', () => {
            closeDetailModal();
            openDocModal(doc.type, doc);
        });
        root.querySelector('[data-finances-delete-doc]')?.addEventListener('click', () => deleteDocument(doc.id));
        root.querySelector('[data-finances-mark-paid]')?.addEventListener('click', () => markPaid(doc.id));
        root.querySelector('[data-finances-mark-unpaid]')?.addEventListener('click', () => markUnpaid(doc.id));
        root.querySelector('[data-finances-add-payment]')?.addEventListener('click', () => addPayment(doc.id, doc.balance_cents));
    };

    const showDetail = async (id) => {
        state.selectedId = id;
        const detailModalEl = $('[data-finances-detail-modal]');
        const body = detailModalEl?.querySelector('[data-finances-detail-body]');
        const titleEl = detailModalEl?.querySelector('[data-finances-detail-title]');
        const footer = detailModalEl?.querySelector('[data-finances-detail-footer]');
        if (!(detailModalEl instanceof HTMLElement) || !(body instanceof HTMLElement)) {
            return;
        }
        openCrmModal(detailModalEl);
        if (titleEl instanceof HTMLElement) {
            titleEl.textContent = 'Chargement…';
        }
        if (footer instanceof HTMLElement) {
            footer.hidden = true;
        }
        body.innerHTML = '<p class="finances-detail__loading">Chargement du document…</p>';
        renderTable();
        try {
            const data = await crmRequest('harmony_finances_get_document', { id });
            const doc = data.document;
            state.selectedDoc = doc;
            const pdfUrl = doc.has_pdf
                ? `${ParamsData.wp_ajax_url}?action=harmony_finances_download_pdf&nonce=${encodeURIComponent(ParamsData.harmony_contact_nonce)}&id=${doc.id}`
                : '';
            const paymentRows = (data.payments || []).map((p) => {
                const amountLabel = `${(p.amount_cents / 100).toLocaleString('fr-FR', { minimumFractionDigits: 2 })} €`;
                const dateLabel = (0,_utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_1__.formatDateFr)(p.received_date, { style: 'short' });
                const methodKey = String(p.method || '').trim().toLowerCase();
                const methodLabel = formatPaymentMethodLabel(p.method);
                const ref = String(p.reference || '').trim();
                const captionParts = [
                    `<time class="finances-detail__payment-date" datetime="${escapeHtml(p.received_date)}">${escapeHtml(dateLabel)}</time>`,
                ];
                if (methodLabel) {
                    const methodClass = methodKey === 'mark_paid'
                        ? 'finances-detail__payment-kind finances-detail__payment-kind--manual'
                        : 'finances-detail__payment-kind';
                    captionParts.push(`<span class="${methodClass}">${escapeHtml(methodLabel)}</span>`);
                }
                if (ref) {
                    captionParts.push(`<span class="finances-detail__payment-ref">Réf. ${escapeHtml(ref)}</span>`);
                }
                const actions = canEdit
                    ? `<div class="finances-detail__payment-toolbar" role="group" aria-label="Actions sur l’encaissement">
                    <button type="button" class="finances-detail__payment-icon-btn" data-finances-adjust-payment data-payment-id="${escapeHtml(p.id)}" title="Modifier" aria-label="Modifier l’encaissement">${paymentActionIconEdit}</button>
                    <button type="button" class="finances-detail__payment-icon-btn finances-detail__payment-icon-btn--danger" data-finances-delete-payment data-payment-id="${escapeHtml(p.id)}" title="Retirer" aria-label="Retirer l’encaissement">${paymentActionIconRemove}</button>
                </div>`
                    : '';
                return `<li class="finances-detail__payment-row">
                    <div class="finances-detail__payment-body">
                        <div class="finances-detail__payment-top">
                            <span class="finances-detail__payment-amount">${escapeHtml(amountLabel)}</span>
                            ${actions}
                        </div>
                        <p class="finances-detail__payment-caption">${captionParts.join('<span class="finances-detail__payment-sep" aria-hidden="true">·</span>')}</p>
                    </div>
                </li>`;
            }).join('');
            const paymentCount = (data.payments || []).length;
            const invoiceHasBalance = (doc.balance_cents || 0) > 0;
            const invoiceHasPayments = (doc.paid_cents || 0) > 0;
            const invoiceActionButtons = doc.type === 'invoice' && canEdit ? `
                ${invoiceHasBalance ? '<button type="button" class="crm-modal__btn crm-modal__btn--primary" data-finances-add-payment>Enregistrer un paiement</button>' : ''}
                ${invoiceHasBalance ? '<button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-finances-mark-paid>Marquer comme payée</button>' : ''}
                ${invoiceHasPayments ? '<button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-finances-mark-unpaid>Marquer comme non payée</button>' : ''}
            ` : '';
            const historyRows = (data.history || []).slice().reverse().slice(0, 12).map((h) => {
                const label = formatHistoryAction(h);
                const when = formatHistoryAt(h.at);
                const atRaw = String(h.at || '').trim();
                return `<li class="finances-detail__history-item">
                    <time class="finances-detail__history-date" datetime="${escapeHtml(atRaw)}">${escapeHtml(when)}</time>
                    <span class="finances-detail__history-label">${escapeHtml(label)}</span>
                </li>`;
            }).join('');
            const ttcCents = Math.max(0, Number(doc.amount_ttc_cents || 0));
            const paidCents = Math.max(0, Number(doc.paid_cents || 0));
            const paidPct = ttcCents > 0 ? Math.min(100, Math.round((paidCents / ttcCents) * 100)) : (paidCents > 0 ? 100 : 0);
            const invoicePaymentBlock = doc.type === 'invoice' ? `
                <section class="finances-detail-card finances-detail__pay" data-finances-detail-pay aria-labelledby="finances-detail-pay-title">
                    <h3 class="finances-detail-card__title" id="finances-detail-pay-title">Encaissement</h3>
                    <div class="finances-detail__pay-totals">
                        <div class="finances-detail__pay-stat">
                            <span class="finances-detail__pay-stat-label">Encaissé</span>
                            <span class="finances-detail__pay-stat-value">${escapeHtml(doc.paid_label || '0,00 €')}</span>
                        </div>
                        <div class="finances-detail__pay-stat">
                            <span class="finances-detail__pay-stat-label">TTC facturé</span>
                            <span class="finances-detail__pay-stat-value">${escapeHtml(doc.amount_ttc_label || '—')}</span>
                        </div>
                    </div>
                    <div class="finances-detail__pay-track" role="presentation" aria-hidden="true">
                        <span class="finances-detail__pay-fill" style="width:${paidPct}%"></span>
                    </div>
                    <p class="finances-detail__pay-rest">${(doc.balance_cents || 0) > 0
        ? `Reste à encaisser : <strong>${escapeHtml(doc.balance_label || '')}</strong>`
        : 'Facture soldée.'}</p>
                    <div class="finances-detail__pay-ledger">
                        <p class="finances-detail__pay-ledger-head">
                            <span class="finances-detail__pay-ledger-title">Détail des encaissements</span>
                            ${paymentCount > 0 ? `<span class="finances-detail__pay-ledger-count">${paymentCount}</span>` : ''}
                        </p>
                        ${paymentRows
        ? `<ul class="finances-detail__payments">${paymentRows}</ul>`
        : '<p class="finances-detail__payments-empty">Aucun encaissement enregistré pour le moment.</p>'}
                    </div>
                </section>
            ` : '';
            const docKindLabel = doc.type === 'quote' ? 'Devis' : 'Facture';
            const statusBadge = doc.type === 'invoice'
                ? invoicePaymentBadge(doc)
                : quoteStatusBadge(doc.status);
            const clientMetaHtml = renderClientMetaHtml(doc);
            const metaAmounts = doc.type === 'quote'
                ? `
                    <div class="finances-detail__meta-row"><dt>HT</dt><dd>${escapeHtml(doc.amount_ht_label || '—')}</dd></div>
                    <div class="finances-detail__meta-row"><dt>TTC</dt><dd>${escapeHtml(doc.amount_ttc_label || '—')}</dd></div>
                    ${doc.sent_date ? `<div class="finances-detail__meta-row"><dt>Envoi</dt><dd>${escapeHtml((0,_utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_1__.formatDateFr)(doc.sent_date, { style: 'short' }))}</dd></div>` : ''}
                `
                : `
                    <div class="finances-detail__meta-row"><dt>Émission</dt><dd>${escapeHtml((0,_utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_1__.formatDateFr)(doc.issue_date, { style: 'short' }))}</dd></div>
                    ${doc.due_date ? `<div class="finances-detail__meta-row"><dt>Échéance</dt><dd>${escapeHtml((0,_utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_1__.formatDateFr)(doc.due_date, { style: 'short' }))}</dd></div>` : ''}
                    <div class="finances-detail__meta-row"><dt>TTC</dt><dd>${escapeHtml(doc.amount_ttc_label || '—')}</dd></div>
                `;
            const quoteLink = doc.quote_id
                ? `<div class="finances-detail__meta-row"><dt>Devis lié</dt><dd>#${doc.quote_id}</dd></div>`
                : '';
            const kindEl = detailModalEl.querySelector('[data-finances-detail-kind]');
            const statusEl = detailModalEl.querySelector('[data-finances-detail-status]');
            const drawerTitleEl = detailModalEl.querySelector('[data-finances-detail-title]');
            const subtitleEl = detailModalEl.querySelector('[data-finances-detail-subtitle]');
            const footerEl = detailModalEl.querySelector('[data-finances-detail-footer]');
            const footerActions = detailModalEl.querySelector('[data-finances-detail-footer-actions]');
            if (kindEl instanceof HTMLElement) {
                kindEl.textContent = docKindLabel;
            }
            if (statusEl instanceof HTMLElement) {
                statusEl.innerHTML = statusBadge;
            }
            if (drawerTitleEl instanceof HTMLElement) {
                drawerTitleEl.textContent = doc.reference || '—';
            }
            if (subtitleEl instanceof HTMLElement) {
                if (doc.title) {
                    subtitleEl.textContent = doc.title;
                    subtitleEl.hidden = false;
                } else {
                    subtitleEl.textContent = '';
                    subtitleEl.hidden = true;
                }
            }
            body.innerHTML = `
                <div class="finances-detail finances-detail--drawer">
                    ${pdfUrl ? `
                        <section class="finances-detail-card finances-detail-card--pdf">
                            <a class="crm-modal__btn crm-modal__btn--ghost finances-detail__pdf-btn" href="${pdfUrl}" target="_blank" rel="noopener" data-finances-detail-pdf>
                                Voir le document PDF
                            </a>
                        </section>
                    ` : ''}
                    <section class="finances-detail-card">
                        <h3 class="finances-detail-card__title">Informations</h3>
                        <dl class="finances-detail__meta finances-detail__meta--card finances-detail__meta--grid">
                            <div class="finances-detail__meta-row finances-detail__meta-row--wide"><dt>Client</dt><dd>${clientMetaHtml}</dd></div>
                            ${doc.dossier ? `<div class="finances-detail__meta-row finances-detail__meta-row--wide"><dt>Dossier</dt><dd>${escapeHtml(doc.dossier)}</dd></div>` : ''}
                            ${metaAmounts}
                            ${quoteLink}
                        </dl>
                    </section>
                    ${renderProjectDetailSectionHtml(doc)}
                    ${invoicePaymentBlock}
                    <details class="finances-detail-card finances-detail-card--history">
                        <summary class="finances-detail-card__summary">Historique</summary>
                        <ul class="finances-detail__history-list">${historyRows || '<li>Aucun événement</li>'}</ul>
                    </details>
                </div>
            `;
            if (footerEl instanceof HTMLElement && footerActions instanceof HTMLElement) {
                if (canEdit) {
                    footerEl.hidden = false;
                    footerActions.innerHTML = `
                        ${invoiceActionButtons ? `<div class="finances-detail__footer-primary">${invoiceActionButtons}</div>` : ''}
                        <div class="finances-detail__footer-row">
                            <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-finances-edit-doc>Modifier la fiche</button>
                            <button type="button" class="crm-modal__btn crm-modal__btn--ghost finances-detail__btn--danger" data-finances-delete-doc>Supprimer</button>
                        </div>
                    `;
                } else {
                    footerEl.hidden = true;
                    footerActions.innerHTML = '';
                }
            }
            wireDetailDrawerActions(detailModalEl, doc, data);
            wireDetailProjectPicker(body, doc);
        } catch (err) {
            body.innerHTML = `<p>${escapeHtml(err.message)}</p>`;
        }
    };

    const deleteDocument = async (docId) => {
        if (!window.confirm('Supprimer ce document ?')) {
            return;
        }
        try {
            await crmRequest('harmony_finances_delete_document', { id: docId });
            closeDetailModal();
            await loadDashboard();
        } catch (err) {
            setFeedback(err.message, true);
        }
    };

    const markPaid = async (invoiceId) => {
        const date = window.prompt('Date du règlement (AAAA-MM-JJ)', new Date().toISOString().slice(0, 10));
        if (!date) {
            return;
        }
        try {
            await crmRequest('harmony_finances_mark_paid', { invoice_id: invoiceId, received_date: date });
            await loadDashboard();
            showDetail(invoiceId);
        } catch (err) {
            setFeedback(err.message, true);
        }
    };

    const markUnpaid = async (invoiceId) => {
        if (!window.confirm('Annuler tous les encaissements enregistrés sur cette facture ? Elle repassera en « à payer » (historique conservé).')) {
            return;
        }
        try {
            await crmRequest('harmony_finances_mark_unpaid', { invoice_id: invoiceId });
            await loadDashboard();
            showDetail(invoiceId);
        } catch (err) {
            setFeedback(err.message, true);
        }
    };

    const deletePayment = async (invoiceId, paymentId) => {
        if (!window.confirm('Supprimer ce paiement ?')) {
            return;
        }
        try {
            await crmRequest('harmony_finances_delete_payment', { invoice_id: invoiceId, payment_id: paymentId });
            await loadDashboard();
            showDetail(invoiceId);
        } catch (err) {
            setFeedback(err.message, true);
        }
    };

    const addPayment = async (invoiceId, balanceCents) => {
        const amount = window.prompt('Montant TTC (€)', balanceCents ? String(balanceCents / 100) : '');
        if (!amount) {
            return;
        }
        const date = window.prompt('Date de réception (AAAA-MM-JJ)', new Date().toISOString().slice(0, 10));
        if (!date) {
            return;
        }
        const method = window.prompt('Moyen de paiement (optionnel)', '') || '';
        const reference = window.prompt('Référence (optionnel)', '') || '';
        const paymentKey = `pay-${Date.now()}`;
        try {
            await crmRequest('harmony_finances_record_payment', {
                invoice_id: invoiceId,
                amount,
                received_date: date,
                method,
                reference,
                payment_key: paymentKey,
            });
            await loadDashboard();
            showDetail(invoiceId);
        } catch (err) {
            setFeedback(err.message, true);
        }
    };

    const adjustPayment = async (invoiceId, payment) => {
        const amount = window.prompt('Nouveau montant TTC (€)', String((payment.amount_cents || 0) / 100));
        if (!amount) {
            return;
        }
        const date = window.prompt('Date de réception (AAAA-MM-JJ)', payment.received_date || '');
        if (!date) {
            return;
        }
        const methodRaw = window.prompt('Moyen', payment.method || '');
        const method = methodRaw === null ? (payment.method || '') : methodRaw;
        const referenceRaw = window.prompt('Référence', payment.reference || '');
        const reference = referenceRaw === null ? (payment.reference || '') : referenceRaw;
        try {
            await crmRequest('harmony_finances_adjust_payment', {
                invoice_id: invoiceId,
                payment_id: payment.id,
                amount,
                received_date: date,
                method,
                reference,
            });
            await loadDashboard();
            showDetail(invoiceId);
        } catch (err) {
            setFeedback(err.message, true);
        }
    };

    const modal = $('[data-finances-doc-modal]');
    const bulkModal = $('[data-finances-bulk-modal]');
    const detailModal = $('[data-finances-detail-modal]');

    const closeDetailModal = () => {
        state.selectedId = null;
        renderTable();
        closeCrmModal(detailModal);
    };

    document.querySelectorAll('[data-finances-detail-modal-close]').forEach((el) => {
        el.addEventListener('click', closeDetailModal);
    });

    const referenceFromFilename = (file) => String(file?.name || 'document')
        .replace(/\.pdf$/i, '')
        .trim()
        .slice(0, 120) || 'document';

    const buildSaveParamsFromSuggestions = (suggestions, file) => {
        const type = suggestions?.detected_type === 'quote' || suggestions?.detected_type === 'invoice'
            ? suggestions.detected_type
            : 'invoice';
        const reference = (suggestions?.reference || referenceFromFilename(file)).trim();
        const base = {
            id: '0',
            reference,
            title: suggestions?.title || '',
            amount_ht: suggestions?.amount_ht || '',
            amount_ttc: suggestions?.amount_ttc || '',
            issue_date: suggestions?.issue_date || '',
            contact_id: suggestions?.contact_id ? String(suggestions.contact_id) : '',
            organization_id: suggestions?.organization_id ? String(suggestions.organization_id) : '',
            dossier: '',
            notes: suggestions?.extraction_note
                ? String(suggestions.extraction_note).slice(0, 500)
                : '',
        };
        if (type === 'quote') {
            return {
                ...base,
                created_date: suggestions?.issue_date || '',
                sent_date: suggestions?.sent_date || '',
                valid_until: suggestions?.valid_until || '',
                status: suggestions?.sent_date ? 'sent' : 'draft',
            };
        }

        return {
            ...base,
            due_date: suggestions?.due_date || '',
            quote_id: '',
        };
    };

    const saveFinanceDocumentWithPdf = async (file, suggestions) => {
        const type = suggestions?.detected_type === 'quote' ? 'quote' : 'invoice';
        const params = buildSaveParamsFromSuggestions(suggestions, file);
        const action = type === 'quote' ? 'harmony_finances_save_quote' : 'harmony_finances_save_invoice';
        const saved = await crmRequest(action, params);
        if (saved.document?.id) {
            await crmRequest('harmony_finances_upload_pdf', { id: saved.document.id }, file);
        }

        return saved;
    };

    const setDocFormSteps = ({ fieldsVisible, submitEnabled, pdfRequired }) => {
        const fieldsStep = $('[data-finances-fields-step]');
        const submitBtn = $('[data-finances-doc-submit]');
        const pdfInput = $('[data-finances-field-pdf]');
        if (fieldsStep instanceof HTMLElement) {
            fieldsStep.hidden = !fieldsVisible;
        }
        if (submitBtn instanceof HTMLButtonElement) {
            submitBtn.disabled = !submitEnabled;
        }
        if (pdfInput instanceof HTMLInputElement) {
            pdfInput.required = Boolean(pdfRequired);
        }
    };

    const setPdfParseLoading = (active) => {
        const loader = $('[data-finances-pdf-parse-loading]');
        const pdfInput = $('[data-finances-field-pdf]');
        const dropZone = pdfInput?.closest('[data-crm-file-drop]');
        if (loader instanceof HTMLElement) {
            loader.hidden = !active;
            loader.setAttribute('aria-busy', active ? 'true' : 'false');
        }
        if (pdfInput instanceof HTMLInputElement) {
            pdfInput.disabled = active;
        }
        if (dropZone instanceof HTMLElement) {
            dropZone.classList.toggle('crm-file-drop--busy', active);
        }
    };

    const clearPdfParseUi = () => {
        setPdfParseLoading(false);
        const status = $('[data-finances-pdf-parse-status]');
        const note = $('[data-finances-doc-extraction-note]');
        if (status instanceof HTMLElement) {
            status.hidden = true;
            status.textContent = '';
        }
        if (note instanceof HTMLElement) {
            note.hidden = true;
            note.textContent = '';
        }
    };

    const configureDocModalType = (form, type) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        const typeInput = form.querySelector('[data-finances-field-type]');
        if (typeInput instanceof HTMLInputElement) {
            typeInput.value = type;
        } else {
            typeInput?.setAttribute('value', type);
        }
        form.querySelectorAll('[data-finances-quote-only]').forEach((el) => {
            el.hidden = type !== 'quote';
        });
        form.querySelectorAll('[data-finances-invoice-only]').forEach((el) => {
            el.hidden = type !== 'invoice';
        });
    };

    const applyPdfSuggestions = (suggestions) => {
        const form = $('[data-finances-doc-form]');
        if (!(form instanceof HTMLFormElement) || !suggestions) {
            return;
        }
        if (suggestions.detected_type === 'quote' || suggestions.detected_type === 'invoice') {
            configureDocModalType(form, suggestions.detected_type);
            const title = $('[data-finances-doc-modal-title]');
            if (title) {
                const t = suggestions.detected_type;
                title.textContent = t === 'quote' ? 'Ajouter un devis' : 'Ajouter une facture';
            }
        }
        const assign = (sel, val) => {
            if (val === undefined || val === null || val === '') {
                return;
            }
            const input = form.querySelector(sel);
            if (input instanceof HTMLInputElement || input instanceof HTMLTextAreaElement || input instanceof HTMLSelectElement) {
                input.value = String(val);
            }
        };
        assign('[data-finances-field-ref]', suggestions.reference);
        assign('[data-finances-field-title]', suggestions.title);
        assign('[data-finances-field-ht]', suggestions.amount_ht);
        assign('[data-finances-field-ttc]', suggestions.amount_ttc);
        assign('[data-finances-field-issue]', suggestions.issue_date);
        assign('[data-finances-field-due]', suggestions.due_date);
        assign('[data-finances-field-sent]', suggestions.sent_date);
        assign('[data-finances-field-valid]', suggestions.valid_until);
        assign('[data-finances-field-contact]', suggestions.contact_id);
        assign('[data-finances-field-org]', suggestions.organization_id);
        const contactSearch = form.querySelector('[data-finances-contact-search]');
        if (contactSearch instanceof HTMLInputElement && suggestions.contact_name) {
            contactSearch.value = suggestions.contact_name;
        }
        const orgSearch = form.querySelector('[data-finances-org-search]');
        if (orgSearch instanceof HTMLInputElement && suggestions.organization_name) {
            orgSearch.value = suggestions.organization_name;
        }
        if (suggestions.detected_type === 'quote' && suggestions.sent_date) {
            assign('[data-finances-field-status]', 'sent');
        }
        const note = $('[data-finances-doc-extraction-note]');
        if (note instanceof HTMLElement && suggestions.extraction_note) {
            note.hidden = false;
            note.textContent = suggestions.extraction_note;
        }
    };

    const runPdfParse = async (file) => {
        const status = $('[data-finances-pdf-parse-status]');
        const form = $('[data-finances-doc-form]');
        const docType = form?.querySelector('[data-finances-field-type]')?.value || 'quote';
        const note = $('[data-finances-doc-extraction-note]');
        const warnings = $('[data-finances-doc-warnings]');
        if (note instanceof HTMLElement) {
            note.hidden = true;
            note.textContent = '';
        }
        if (warnings instanceof HTMLElement) {
            warnings.hidden = true;
            warnings.textContent = '';
        }
        if (status instanceof HTMLElement) {
            status.hidden = true;
            status.textContent = '';
        }
        setDocFormSteps({ fieldsVisible: false, submitEnabled: false, pdfRequired: true });
        setPdfParseLoading(true);
        try {
            const data = await crmRequest('harmony_finances_parse_pdf', { doc_type: docType }, file);
            applyPdfSuggestions(data.suggestions);
            setDocFormSteps({ fieldsVisible: true, submitEnabled: true, pdfRequired: true });
            if (status instanceof HTMLElement) {
                status.hidden = false;
                const method = data.extraction_method || '';
                if (method === 'openai_pdf' || method === 'openai_text' || method === 'openai_vision') {
                    status.textContent = 'Analyse IA terminée — vérifiez les champs pré-remplis.';
                } else if (method === 'heuristic') {
                    status.textContent = 'Analyse locale (secours) — vérifiez chaque champ.';
                } else {
                    status.textContent = 'Analyse terminée — vérifiez les champs pré-remplis.';
                }
            }
        } catch (err) {
            setDocFormSteps({ fieldsVisible: true, submitEnabled: true, pdfRequired: true });
            if (status instanceof HTMLElement) {
                status.hidden = false;
                status.textContent = err.message || 'Analyse impossible — complétez les champs manuellement.';
            }
        } finally {
            setPdfParseLoading(false);
        }
    };

    const fillDocModalForm = (type, doc = null) => {
        const isNew = !doc?.id;
        const title = $('[data-finances-doc-modal-title]');
        if (title) {
            title.textContent = type === 'quote' ? (doc ? 'Modifier le devis' : 'Ajouter un devis') : (doc ? 'Modifier la facture' : 'Ajouter une facture');
        }
        const form = $('[data-finances-doc-form]');
        configureDocModalType(form, type);
        const statusSelect = form?.querySelector('[data-finances-field-status]');
        if (statusSelect instanceof HTMLSelectElement) {
            const statuses = Object.keys(state.quoteStatuses).length
                ? state.quoteStatuses
                : { draft: 'Brouillon', sent: 'Envoyé', accepted: 'Accepté', refused: 'Refusé', expired: 'Expiré' };
            statusSelect.innerHTML = Object.entries(statuses).map(([k, v]) => `<option value="${k}">${v}</option>`).join('');
        }
        const set = (sel, val) => {
            const input = form?.querySelector(sel);
            if (input instanceof HTMLInputElement || input instanceof HTMLTextAreaElement || input instanceof HTMLSelectElement) {
                input.value = val ?? '';
            }
        };
        set('[data-finances-field-id]', doc?.id || '0');
        set('[data-finances-field-ref]', doc?.reference || '');
        set('[data-finances-field-title]', doc?.title || '');
        set('[data-finances-field-ht]', doc ? (doc.amount_ht_cents / 100).toFixed(2) : '');
        set('[data-finances-field-ttc]', doc ? (doc.amount_ttc_cents / 100).toFixed(2) : '');
        set('[data-finances-field-issue]', doc?.issue_date || '');
        set('[data-finances-field-created]', doc?.created_date || '');
        set('[data-finances-field-sent]', doc?.sent_date || '');
        set('[data-finances-field-valid]', doc?.valid_until || '');
        set('[data-finances-field-status]', doc?.status || 'draft');
        set('[data-finances-field-due]', doc?.due_date || '');
        set('[data-finances-field-quote-id]', doc?.quote_id || '');
        set('[data-finances-field-contact]', doc?.contact_id || '');
        set('[data-finances-field-org]', doc?.organization_id || '');
        set('[data-finances-field-project]', doc?.project_id || '');
        set('[data-finances-field-dossier]', doc?.dossier || '');
        set('[data-finances-field-notes]', doc?.notes || '');
        const contactSearch = form?.querySelector('[data-finances-contact-search]');
        if (contactSearch instanceof HTMLInputElement) {
            contactSearch.value = doc?.contact_name || '';
        }
        const orgSearch = form?.querySelector('[data-finances-org-search]');
        if (orgSearch instanceof HTMLInputElement) {
            orgSearch.value = doc?.organization_name || '';
        }
        const projectSearch = form?.querySelector('[data-finances-project-search]');
        if (projectSearch instanceof HTMLInputElement) {
            projectSearch.value = doc?.project_name || '';
        }
        const pdfInput = form?.querySelector('[data-finances-field-pdf]');
        if (pdfInput instanceof HTMLInputElement && isNew) {
            pdfInput.value = '';
            syncCrmFileDrop(pdfInput);
        }
        clearPdfParseUi();
        if (isNew) {
            setDocFormSteps({ fieldsVisible: false, submitEnabled: false, pdfRequired: true });
        } else {
            setDocFormSteps({ fieldsVisible: true, submitEnabled: true, pdfRequired: false });
        }
    };

    const openDocModal = (type, doc = null) => {
        if (!(modal instanceof HTMLElement)) {
            return;
        }
        const warnings = $('[data-finances-doc-warnings]');
        if (warnings instanceof HTMLElement) {
            warnings.hidden = true;
            warnings.textContent = '';
        }
        fillDocModalForm(type, doc);
        openCrmModal(modal, () => {
            const pdfInput = $('[data-finances-field-pdf]');
            const refInput = $('[data-finances-field-ref]');
            if (!doc?.id && pdfInput instanceof HTMLInputElement) {
                pdfInput.closest('[data-crm-file-drop]')
                    ?.querySelector('.crm-file-drop__surface')
                    ?.focus?.();
            } else if (refInput instanceof HTMLInputElement) {
                refInput.focus();
            }
        });
    };

    const bindEntitySearch = (inputSel, hiddenSel, action, mapRow) => {
        const input = $(inputSel);
        const hidden = $(hiddenSel);
        if (!(input instanceof HTMLInputElement) || !(hidden instanceof HTMLInputElement)) {
            return;
        }
        let timer = null;
        let list = null;
        const closeList = () => {
            if (list) {
                list.remove();
                list = null;
            }
        };
        input.addEventListener('input', () => {
            hidden.value = '';
            clearTimeout(timer);
            timer = setTimeout(async () => {
                const q = input.value.trim();
                if (q.length < 1) {
                    closeList();
                    return;
                }
                try {
                    const data = await crmRequest(action, { q, limit: 8 });
                    const rows = mapRow(data);
                    closeList();
                    if (!rows.length) {
                        return;
                    }
                    list = document.createElement('ul');
                    list.className = 'finances-picker__list';
                    rows.forEach((row) => {
                        const li = document.createElement('li');
                        li.className = 'finances-picker__item';
                        li.textContent = row.label;
                        li.addEventListener('mousedown', (e) => {
                            e.preventDefault();
                            hidden.value = String(row.id);
                            input.value = row.label;
                            closeList();
                        });
                        list.appendChild(li);
                    });
                    input.parentElement?.appendChild(list);
                } catch {
                    closeList();
                }
            }, 250);
        });
        input.addEventListener('blur', () => setTimeout(closeList, 150));
    };

    const closeDocModal = () => {
        closeCrmModal(modal);
    };

    const closeBulkModal = () => {
        if (state.bulkRunning) {
            return;
        }
        closeCrmModal(bulkModal);
    };

    const openBulkModal = () => {
        if (!(bulkModal instanceof HTMLElement)) {
            return;
        }
        const list = $('[data-finances-bulk-list]');
        const summary = $('[data-finances-bulk-summary]');
        const startBtn = $('[data-finances-bulk-start]');
        const fileInput = $('[data-finances-bulk-files]');
        if (list instanceof HTMLElement) {
            list.hidden = true;
            list.innerHTML = '';
        }
        if (summary instanceof HTMLElement) {
            summary.hidden = true;
            summary.textContent = '';
        }
        if (startBtn instanceof HTMLButtonElement) {
            startBtn.disabled = true;
        }
        if (fileInput instanceof HTMLInputElement) {
            fileInput.value = '';
            syncCrmFileDrop(fileInput);
        }
        openCrmModal(bulkModal);
    };

    const renderBulkList = (files) => {
        const list = $('[data-finances-bulk-list]');
        if (!(list instanceof HTMLElement)) {
            return;
        }
        list.innerHTML = Array.from(files).map((file, index) => `
            <li class="finances-bulk-modal__item" data-finances-bulk-item="${index}">
                <span class="finances-bulk-modal__name">${escapeHtml(file.name)}</span>
                <span class="finances-bulk-modal__status" data-finances-bulk-status>${index === 0 && state.bulkRunning ? 'En attente…' : 'En attente…'}</span>
            </li>
        `).join('');
        list.hidden = false;
    };

    const setBulkItemStatus = (index, message, variant = '') => {
        const row = document.querySelector(`[data-finances-bulk-item="${index}"]`);
        if (!(row instanceof HTMLElement)) {
            return;
        }
        row.classList.remove('finances-bulk-modal__item--ok', 'finances-bulk-modal__item--error');
        if (variant === 'ok') {
            row.classList.add('finances-bulk-modal__item--ok');
        }
        if (variant === 'error') {
            row.classList.add('finances-bulk-modal__item--error');
        }
        const status = row.querySelector('[data-finances-bulk-status]');
        if (status) {
            status.textContent = message;
        }
    };

    const runBulkImport = async (fileList) => {
        if (state.bulkRunning) {
            return;
        }
        const files = Array.from(fileList || []).filter((f) => f instanceof File);
        if (files.length === 0) {
            return;
        }
        if (files.length > FINANCES_BULK_MAX_FILES) {
            setFeedback(`Maximum ${FINANCES_BULK_MAX_FILES} fichiers par import.`, true);
            return;
        }

        state.bulkRunning = true;
        const startBtn = $('[data-finances-bulk-start]');
        const fileInput = $('[data-finances-bulk-files]');
        if (startBtn instanceof HTMLButtonElement) {
            startBtn.disabled = true;
        }
        if (fileInput instanceof HTMLInputElement) {
            fileInput.disabled = true;
        }

        renderBulkList(files);
        let ok = 0;
        let failed = 0;

        for (let i = 0; i < files.length; i += 1) {
            const file = files[i];
            setBulkItemStatus(i, 'Analyse IA…');
            let suggestions = {
                detected_type: 'invoice',
                reference: referenceFromFilename(file),
            };
            try {
                const data = await crmRequest('harmony_finances_parse_pdf', { doc_type: 'auto' }, file);
                suggestions = { ...suggestions, ...(data.suggestions || {}) };
            } catch {
                setBulkItemStatus(i, 'IA indisponible — enregistrement minimal…');
            }
            setBulkItemStatus(i, 'Enregistrement…');
            try {
                await saveFinanceDocumentWithPdf(file, suggestions);
                ok += 1;
                setBulkItemStatus(i, 'Importé', 'ok');
            } catch (err) {
                failed += 1;
                setBulkItemStatus(i, err.message || 'Échec', 'error');
            }
        }

        state.bulkRunning = false;
        if (fileInput instanceof HTMLInputElement) {
            fileInput.disabled = false;
        }
        if (startBtn instanceof HTMLButtonElement) {
            startBtn.disabled = false;
        }
        const summary = $('[data-finances-bulk-summary]');
        if (summary instanceof HTMLElement) {
            summary.hidden = false;
            summary.textContent = `${ok} importé(s), ${failed} en échec. Vous pouvez corriger les fiches dans la liste.`;
        }
        await loadDashboard();
    };

    $('[data-finances-bulk-open]')?.addEventListener('click', openBulkModal);
    document.querySelectorAll('[data-finances-bulk-modal-close]').forEach((el) => {
        el.addEventListener('click', closeBulkModal);
    });

    $('[data-finances-bulk-files]')?.addEventListener('change', (event) => {
        const input = event.target;
        if (!(input instanceof HTMLInputElement) || !input.files?.length) {
            return;
        }
        const startBtn = $('[data-finances-bulk-start]');
        renderBulkList(input.files);
        if (startBtn instanceof HTMLButtonElement) {
            startBtn.disabled = state.bulkRunning;
        }
    });

    $('[data-finances-bulk-start]')?.addEventListener('click', () => {
        const input = $('[data-finances-bulk-files]');
        if (input instanceof HTMLInputElement && input.files?.length) {
            runBulkImport(input.files);
        }
    });

    $('[data-finances-add-quote]')?.addEventListener('click', () => openDocModal('quote'));
    $('[data-finances-add-invoice]')?.addEventListener('click', () => openDocModal('invoice'));

    $('[data-finances-field-pdf]')?.addEventListener('change', (event) => {
        const input = event.target;
        if (!(input instanceof HTMLInputElement) || !input.files?.[0]) {
            return;
        }
        runPdfParse(input.files[0]);
    });
    document.querySelectorAll('[data-finances-doc-modal-close]').forEach((el) => {
        el.addEventListener('click', closeDocModal);
    });

    $('[data-finances-doc-form]')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        const type = form.querySelector('[data-finances-field-type]')?.value || 'quote';
        const action = type === 'quote' ? 'harmony_finances_save_quote' : 'harmony_finances_save_invoice';
        const params = Object.fromEntries(new FormData(form).entries());
        const pdfInput = form.querySelector('[data-finances-field-pdf]');
        const file = pdfInput instanceof HTMLInputElement && pdfInput.files?.[0] ? pdfInput.files[0] : null;
        try {
            const saved = await crmRequest(action, params);
            if (saved.warnings?.length) {
                const w = $('[data-finances-doc-warnings]');
                if (w) {
                    w.hidden = false;
                    w.textContent = saved.warnings.join(' ');
                }
            }
            if (file && saved.document?.id) {
                await crmRequest('harmony_finances_upload_pdf', { id: saved.document.id }, file);
            }
            closeDocModal();
            await loadDashboard();
        } catch (err) {
            setFeedback(err.message, true);
        }
    });

    board.querySelectorAll('[data-finances-period]').forEach((btn) => {
        btn.addEventListener('click', () => {
            state.periodPreset = btn.getAttribute('data-finances-period') || 'this_year';
            state.month = '';
            board.querySelectorAll('[data-finances-period]').forEach((b) => b.classList.remove('finances-board__chip--active'));
            btn.classList.add('finances-board__chip--active');
            const custom = $('[data-finances-custom-range]');
            if (custom) {
                custom.hidden = state.periodPreset !== 'custom';
            }
            if (state.periodPreset !== 'custom') {
                loadDashboard();
            }
        });
    });

    $('[data-finances-apply-custom]')?.addEventListener('click', () => {
        state.periodFrom = $('[data-finances-from]')?.value || '';
        state.periodTo = $('[data-finances-to]')?.value || '';
        state.month = '';
        loadDashboard();
    });

    $('[data-finances-clear-month]')?.addEventListener('click', () => {
        state.month = '';
        loadDashboard();
    });

    $('[data-finances-compare]')?.addEventListener('change', (e) => {
        state.compare = e.target.checked;
        loadDashboard();
    });

    board.querySelectorAll('[data-finances-tab]').forEach((tab) => {
        tab.addEventListener('click', () => {
            state.tab = tab.getAttribute('data-finances-tab') || 'quote';
            board.querySelectorAll('[data-finances-tab]').forEach((t) => t.classList.remove('finances-board__tab--active'));
            tab.classList.add('finances-board__tab--active');
            populateStatusFilter();
            loadDashboard();
        });
    });

    $('[data-finances-doc-status]')?.addEventListener('change', (e) => {
        const value = e.target?.value || '';
        const relance = $('[data-finances-filter-relance]');
        if (value && relance instanceof HTMLInputElement) {
            relance.checked = false;
        }
        state.situationFilter = value;
        if (relance instanceof HTMLInputElement && relance.checked) {
            state.situationFilter = 'overdue';
        }
        syncSituationChipUi();
        loadDashboard();
    });

    board.querySelectorAll('[data-finances-situation-filter]').forEach((btn) => {
        btn.addEventListener('click', () => {
            state.situationFilter = btn.getAttribute('data-finances-situation-filter') ?? '';
            state.tab = 'invoice';
            board.querySelectorAll('[data-finances-tab]').forEach((t) => {
                t.classList.toggle('finances-board__tab--active', t.getAttribute('data-finances-tab') === 'invoice');
            });
            applySituationFilterToForm();
            syncSituationChipUi();
            loadDashboard();
        });
    });

    $('[data-finances-search]')?.addEventListener('input', () => {
        clearTimeout(board._searchTimer);
        board._searchTimer = setTimeout(() => loadDashboard(), 300);
    });

    $('[data-finances-filter-relance]')?.addEventListener('change', (e) => {
        if (e.target?.checked) {
            state.situationFilter = 'overdue';
        } else if (state.situationFilter === 'overdue') {
            state.situationFilter = '';
        }
        applySituationFilterToForm();
        syncSituationChipUi();
        loadDashboard();
    });

    board.querySelectorAll('[data-finances-chart-mode]').forEach((btn) => {
        btn.addEventListener('click', () => {
            state.chartMode = btn.getAttribute('data-finances-chart-mode') || 'activity';
            board.querySelectorAll('[data-finances-chart-mode]').forEach((b) => b.classList.remove('finances-board__chip--active'));
            btn.classList.add('finances-board__chip--active');
            renderChart();
        });
    });

    board.querySelectorAll('[data-finances-chart-zoom]').forEach((btn) => {
        btn.addEventListener('click', () => {
            state.chartZoomYear = !state.chartZoomYear;
            board.querySelectorAll('[data-finances-chart-zoom]').forEach((b) => {
                b.classList.toggle('finances-board__chip--active', state.chartZoomYear);
            });
            renderChart();
        });
    });

    $('[data-finances-export-csv]')?.addEventListener('click', async () => {
        try {
            const data = await crmRequest('harmony_finances_export_csv', { tab: state.tab, ...dashboardParams() });
            const blob = new Blob([data.csv], { type: 'text/csv;charset=utf-8' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = data.filename || 'export.csv';
            a.click();
            URL.revokeObjectURL(a.href);
        } catch (err) {
            setFeedback(err.message, true);
        }
    });

    bindEntitySearch(
        '[data-finances-contact-search]',
        '[data-finances-field-contact]',
        'harmony_finances_search_contacts',
        (data) => (data.contacts || []).map((c) => ({
            id: c.id,
            label: [c.name, c.company].filter(Boolean).join(' — ') || String(c.id),
        })),
    );
    bindEntitySearch(
        '[data-finances-org-search]',
        '[data-finances-field-org]',
        'harmony_finances_search_organizations',
        (data) => (data.organizations || []).map((o) => ({
            id: o.id,
            label: o.name || String(o.id),
        })),
    );
    bindFinanceProjectSearch(
        document.querySelector('[data-finances-project-search]'),
        document.querySelector('[data-finances-field-project]'),
    );

    const deepLinkFinanceDoc = new URLSearchParams(window.location.search).get('harmony_finance_doc');
    if (deepLinkFinanceDoc) {
        const docId = Number(deepLinkFinanceDoc);
        if (docId > 0) {
            showDetail(docId);
            try {
                const url = new URL(window.location.href);
                url.searchParams.delete('harmony_finance_doc');
                window.history.replaceState({}, '', url.toString());
            } catch {
                // ignore
            }
        }
    }

    loadDashboard();
}

/***/ }),

/***/ "./assets/js/utils/harmonyDates.js":
/*!*****************************************!*\
  !*** ./assets/js/utils/harmonyDates.js ***!
  \*****************************************/
/***/ (function(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   financeDocDateLabel: function() { return /* binding */ financeDocDateLabel; },
/* harmony export */   formatDateFr: function() { return /* binding */ formatDateFr; },
/* harmony export */   formatDateTimeFr: function() { return /* binding */ formatDateTimeFr; },
/* harmony export */   parseIsoDate: function() { return /* binding */ parseIsoDate; }
/* harmony export */ });
const DATE_LOCALE = (typeof ParamsData !== 'undefined' && ParamsData?.date_locale) || 'fr-FR';

function parseIsoDate(iso) {
    const raw = String(iso ?? '').trim();
    if (raw === '') {
        return null;
    }

    const ymd = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (ymd) {
        const date = new Date(Number(ymd[1]), Number(ymd[2]) - 1, Number(ymd[3]));
        return Number.isNaN(date.getTime()) ? null : date;
    }

    const date = new Date(raw);
    return Number.isNaN(date.getTime()) ? null : date;
}

function formatDateFr(iso, { style = 'medium' } = {}) {
    const date = parseIsoDate(iso);
    if (!date) {
        return '';
    }

    if (style === 'short') {
        return date.toLocaleDateString(DATE_LOCALE, {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
        });
    }

    return date.toLocaleDateString(DATE_LOCALE, {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

function formatDateTimeFr(iso) {
    const raw = String(iso ?? '').trim();
    if (raw === '') {
        return '';
    }

    const date = new Date(raw);
    if (Number.isNaN(date.getTime())) {
        return formatDateFr(raw, { style: 'short' });
    }

    return date.toLocaleString(DATE_LOCALE, {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    });
}

function financeDocDateLabel(doc, field) {
    if (!doc || typeof doc !== 'object') {
        return '—';
    }
    const display = doc[`${field}_display`];
    if (display) {
        return String(display);
    }
    const raw = doc[field];
    if (!raw) {
        return '—';
    }
    const formatted = formatDateFr(raw, { style: 'short' });
    return formatted || String(raw);
}

/***/ })

}]);
//# sourceMappingURL=a082b07eb0dda47cbb4d.js.map