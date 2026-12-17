"use strict";
(Array.isArray(self["webpackChunkwordpress_starter_kit"]) ? self["webpackChunkwordpress_starter_kit"] : (self["webpackChunkwordpress_starter_kit"] = [])).push([["assets_js_modules_dashboardBoard_js"],{

/***/ "./assets/js/modules/dashboardBoard.js":
/*!*********************************************!*\
  !*** ./assets/js/modules/dashboardBoard.js ***!
  \*********************************************/
/***/ (function(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": function() { return /* binding */ dashboardBoard; }
/* harmony export */ });
/* harmony import */ var _utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! ../utils/harmonyDates.js */ "./assets/js/utils/harmonyDates.js");


function dashboardBoard(board) {
    if (!board || !window.ParamsData?.harmony_contact_nonce) {
        return;
    }

    const $ = (sel) => board.querySelector(sel);

    const crmRequest = async (action, params = {}) => {
        const body = new FormData();
        body.append('action', action);
        body.append('nonce', ParamsData.harmony_contact_nonce);
        Object.entries(params).forEach(([key, value]) => {
            body.append(key, value === undefined || value === null ? '' : String(value));
        });
        const response = await fetch(ParamsData.wp_ajax_url, {
            method: 'POST',
            credentials: 'same-origin',
            body,
        });
        const raw = await response.text();
        let json;
        try {
            json = raw ? JSON.parse(raw) : null;
        } catch {
            const snippet = raw.replace(/\s+/g, ' ').trim().slice(0, 160);
            throw new Error(
                snippet
                    ? `Réponse serveur invalide : ${snippet}`
                    : 'Réponse serveur vide (erreur PHP ou action AJAX inconnue).'
            );
        }
        if (!json?.success) {
            throw new Error(json?.data?.message || 'Erreur');
        }

        return json.data;
    };

    const escapeHtml = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');

    const setText = (sel, text) => {
        const el = $(sel);
        if (el instanceof HTMLElement) {
            el.textContent = text;
        }
    };

    const setHref = (sel, href) => {
        board.querySelectorAll(sel).forEach((el) => {
            if (el instanceof HTMLAnchorElement && href) {
                el.href = href;
            }
        });
    };

    const show = (sel) => {
        const el = $(sel);
        if (el instanceof HTMLElement) {
            el.hidden = false;
        }
    };

    const render = (data) => {
        const urls = data.urls || {};
        const canFinances = Boolean(data.can_view_finances);
        const canTasks = Boolean(data.can_view_tasks);
        const canContacts = Boolean(data.can_view_contacts);
        const contactsUrl = String(urls.contacts || '').replace(/\/$/, '');

        if (canTasks) {
            setHref('[data-dashboard-link-tasks-inline]', urls.tasks);
            setHref('[data-dashboard-link-tasks-btn]', urls.tasks);
            show('[data-dashboard-panel-tasks]');
        }

        if (canFinances) {
            setHref('[data-dashboard-link-finances-inline]', urls.finances);
            setHref('[data-dashboard-link-finances-btn]', urls.finances);
            show('[data-dashboard-panel-invoices]');

            const finances = data.finances;
            const kpi = finances?.kpi || {};
            const periodLabel = finances?.period_label || '';
            setText('[data-dashboard-finance-period]', periodLabel);
            setText('[data-dashboard-kpi-quotes-count]', String(kpi.quotes_sent_count ?? '—'));
            const quotesHt = kpi.quotes_sent_ht_label
                ? `Soit ${kpi.quotes_sent_ht_label} HT au total`
                : '';
            setText('[data-dashboard-kpi-quotes-ht]', quotesHt);
            setText('[data-dashboard-kpi-invoiced]', kpi.invoiced_ht_label || '—');
            setText('[data-dashboard-kpi-collected]', kpi.collected_ttc_label || '—');
            setText('[data-dashboard-kpi-balance]', kpi.balance_ttc_label || '—');
            setText('[data-dashboard-kpi-overdue]', kpi.overdue_ttc_label || '—');
            const balanceAsOf = kpi.balance_as_of_display
                || (kpi.balance_as_of ? (0,_utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_0__.formatDateFr)(kpi.balance_as_of, { style: 'short' }) : '');
            setText(
                '[data-dashboard-finance-snapshot-date]',
                balanceAsOf ? `Au ${balanceAsOf}` : ''
            );
            show('[data-dashboard-finances]');
        }

        if (canContacts) {
            setHref('[data-dashboard-link-contacts]', urls.contacts);
            setHref('[data-dashboard-link-contacts-btn]', urls.contacts);

            const totalEl = $('[data-dashboard-contacts-total]');
            if (totalEl instanceof HTMLElement) {
                const total = Number(data.contacts_total) || 0;
                totalEl.textContent = new Intl.NumberFormat('fr-FR').format(total);
            }

            const pipelineList = $('[data-dashboard-pipeline-list]');
            const pipeline = data.pipeline || [];
            if (pipelineList instanceof HTMLElement) {
                const maxCount = Math.max(1, ...pipeline.map((col) => Number(col.count) || 0));
                pipelineList.innerHTML = pipeline.map((col) => {
                    const count = Number(col.count) || 0;
                    const barPct = Math.round((count / maxCount) * 100);
                    const sharePct = Number(col.percent) || 0;
                    const stageIndex = Number(col.index) || 0;
                    const emptyClass = count === 0 ? ' dashboard-pipeline-row--empty' : '';
                    return `<li class="dashboard-pipeline-row${emptyClass}" data-stage-index="${stageIndex}">
                        <span class="dashboard-pipeline-row__dot" data-stage-index="${stageIndex}" aria-hidden="true"></span>
                        <span class="dashboard-pipeline-row__label">${escapeHtml(col.label || '—')}</span>
                        <span class="dashboard-pipeline-row__meta">
                            <span class="dashboard-pipeline-row__count">${escapeHtml(new Intl.NumberFormat('fr-FR').format(count))}</span>
                            <span class="dashboard-pipeline-row__sep" aria-hidden="true">·</span>
                            <span class="dashboard-pipeline-row__percent">${escapeHtml(String(sharePct))}%</span>
                        </span>
                        <span class="dashboard-pipeline-row__track" aria-hidden="true">
                            <span class="dashboard-pipeline-row__fill" data-stage-index="${stageIndex}" style="width:${barPct}%"></span>
                        </span>
                    </li>`;
                }).join('');
            }

            const recentList = $('[data-dashboard-recent-contacts-list]');
            const recentEmpty = $('[data-dashboard-recent-contacts-empty]');
            const recentContacts = data.recent_contacts || [];
            if (recentList instanceof HTMLElement) {
                if (recentContacts.length === 0) {
                    recentList.innerHTML = '';
                    if (recentEmpty instanceof HTMLElement) {
                        recentEmpty.hidden = false;
                    }
                } else {
                    if (recentEmpty instanceof HTMLElement) {
                        recentEmpty.hidden = true;
                    }
                    recentList.innerHTML = recentContacts.map((contact) => {
                        const contactId = String(contact.id || '').trim();
                        const href = contactId && contactsUrl
                            ? `${contactsUrl}?harmony_contact=${encodeURIComponent(contactId)}`
                            : contactsUrl;
                        const priority = String(contact.priority || 'medium');
                        const priorityLabel = String(contact.priority_label || '');
                        const stageIndex = Number(contact.stage_index) || 0;
                        const subtitle = String(contact.subtitle || contact.company || '').trim();
                        const email = String(contact.email || '').trim();
                        const phone = String(contact.phone || '').trim();
                        const dealValue = String(contact.deal_value || '').trim();
                        const activityLabel = String(contact.activity_label || contact.date_display || '').trim();
                        const metaLines = [];
                        if (subtitle) {
                            metaLines.push(`<span class="dashboard-board__list-meta">${escapeHtml(subtitle)}</span>`);
                        }
                        if (email) {
                            metaLines.push(`<span class="dashboard-board__list-meta">${escapeHtml(email)}</span>`);
                        } else if (phone) {
                            metaLines.push(`<span class="dashboard-board__list-meta">${escapeHtml(phone)}</span>`);
                        }
                        const priorityBadge = priorityLabel
                            ? `<span class="dashboard-board__contact-priority" data-priority="${escapeHtml(priority)}">${escapeHtml(priorityLabel)}</span>`
                            : '';
                        const dealLine = dealValue
                            ? `<span class="dashboard-board__contact-deal">${escapeHtml(dealValue)}</span>`
                            : '';

                        return `<li class="dashboard-board__list-item dashboard-board__list-item--contact">
                            <a class="dashboard-board__list-link dashboard-board__list-link--contact" href="${escapeHtml(href)}">
                                <span class="dashboard-board__contact-avatar" data-stage-index="${stageIndex}" aria-hidden="true">${escapeHtml(contact.initials || '?')}</span>
                                <span class="dashboard-board__list-body">
                                    <span class="dashboard-board__list-title-line">
                                        <span class="dashboard-board__list-title">${escapeHtml(contact.name || '—')}</span>
                                        ${priorityBadge}
                                    </span>
                                    ${metaLines.join('')}
                                    <span class="dashboard-board__list-meta dashboard-board__list-meta--contact-tags">
                                        <span class="dashboard-board__contact-stage" data-stage-index="${stageIndex}">${escapeHtml(contact.stage_label || '—')}</span>
                                        ${dealLine}
                                        <time class="dashboard-board__contact-activity" datetime="${escapeHtml(String(contact.activity_ymd || ''))}">${escapeHtml(activityLabel)}</time>
                                    </span>
                                </span>
                                <span class="dashboard-board__list-chevron" aria-hidden="true">›</span>
                            </a>
                        </li>`;
                    }).join('');
                }
            }
            show('[data-dashboard-contacts]');
        }

        const tasksList = $('[data-dashboard-tasks-list]');
        const tasksEmpty = $('[data-dashboard-tasks-empty]');
        const urgent = data.tasks_urgent || [];
        if (tasksList instanceof HTMLElement && canTasks) {
            if (urgent.length === 0) {
                tasksList.innerHTML = '';
                if (tasksEmpty instanceof HTMLElement) {
                    tasksEmpty.hidden = false;
                }
            } else {
                if (tasksEmpty instanceof HTMLElement) {
                    tasksEmpty.hidden = true;
                }
                tasksList.innerHTML = urgent.map((task) => {
                    const contactId = String(task.contact_id || '').trim();
                    const href = contactId && contactsUrl
                        ? `${contactsUrl}?harmony_contact=${encodeURIComponent(contactId)}`
                        : urls.tasks;
                    const meta = [task.due_date_display, task.contact_name].filter(Boolean).join(' · ');
                    const overdueClass = task.overdue ? ' dashboard-board__list-item--overdue' : '';
                    return `<li class="dashboard-board__list-item${overdueClass}">
                        <a class="dashboard-board__list-link" href="${escapeHtml(href)}">
                            <span class="dashboard-board__list-body">
                                <span class="dashboard-board__list-title">${escapeHtml(task.title || '—')}</span>
                                <span class="dashboard-board__list-meta">${escapeHtml(meta || '—')}</span>
                            </span>
                            <span class="dashboard-board__list-chevron" aria-hidden="true">›</span>
                        </a>
                    </li>`;
                }).join('');
            }
        }

        const invoicesList = $('[data-dashboard-invoices-list]');
        const invoicesEmpty = $('[data-dashboard-invoices-empty]');
        const overdueInvoices = data.invoices_overdue || [];
        if (invoicesList instanceof HTMLElement && canFinances) {
            if (overdueInvoices.length === 0) {
                invoicesList.innerHTML = '';
                if (invoicesEmpty instanceof HTMLElement) {
                    invoicesEmpty.hidden = false;
                }
            } else {
                if (invoicesEmpty instanceof HTMLElement) {
                    invoicesEmpty.hidden = true;
                }
                const financesUrl = String(urls.finances || '#');
                invoicesList.innerHTML = overdueInvoices.map((inv) => {
                    const dueLabel = inv.due_date_display
                        || (inv.due_date ? (0,_utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_0__.formatDateFr)(inv.due_date, { style: 'short' }) : '');
                    const meta = [dueLabel, inv.client_label].filter(Boolean).join(' · ');
                    return `<li class="dashboard-board__list-item dashboard-board__list-item--overdue">
                        <a class="dashboard-board__list-link" href="${escapeHtml(financesUrl)}">
                            <span class="dashboard-board__list-body">
                                <span class="dashboard-board__list-title">${escapeHtml(inv.reference || '—')} · ${escapeHtml(inv.balance_label || '')}</span>
                                <span class="dashboard-board__list-meta">${escapeHtml(meta)}</span>
                            </span>
                            <span class="dashboard-board__list-chevron" aria-hidden="true">›</span>
                        </a>
                    </li>`;
                }).join('');
            }
        }

        show('[data-dashboard-columns]');
        show('[data-dashboard-shortcuts]');

        board.setAttribute('aria-busy', 'false');
        const loading = $('[data-dashboard-status]');
        const inner = $('[data-dashboard-inner]');
        if (loading instanceof HTMLElement) {
            loading.hidden = true;
        }
        if (inner instanceof HTMLElement) {
            inner.hidden = false;
        }
    };

    const load = async () => {
        const loading = $('[data-dashboard-status]');
        try {
            const data = await crmRequest('harmony_dashboard_summary');
            render(data);
        } catch (error) {
            board.setAttribute('aria-busy', 'false');
            if (loading instanceof HTMLElement) {
                loading.hidden = false;
                const spinner = loading.querySelector('.dashboard-board__spinner');
                if (spinner instanceof HTMLElement) {
                    spinner.hidden = true;
                }
                const message = loading.querySelector('p');
                if (message instanceof HTMLElement) {
                    message.textContent = error instanceof Error && error.message !== 'Erreur'
                        ? error.message
                        : 'Impossible de charger le tableau de bord.';
                }
            }
        }
    };

    load();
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
//# sourceMappingURL=1c1b8c430ef720a57a3b.js.map