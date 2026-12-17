"use strict";
(Array.isArray(self["webpackChunkwordpress_starter_kit"]) ? self["webpackChunkwordpress_starter_kit"] : (self["webpackChunkwordpress_starter_kit"] = [])).push([["assets_js_modules_organizationsBoard_js"],{

/***/ "./assets/js/modules/organizationsBoard.js":
/*!*************************************************!*\
  !*** ./assets/js/modules/organizationsBoard.js ***!
  \*************************************************/
/***/ (function(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": function() { return /* binding */ organizationsBoard; }
/* harmony export */ });
/* harmony import */ var _utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! ../utils/harmonyDates.js */ "./assets/js/utils/harmonyDates.js");


function organizationsBoard(board) {
    if (!board || !window.ParamsData?.harmony_contact_nonce) {
        return;
    }

    const tbody = board.querySelector('[data-organizations-tbody]');
    const countEl = board.querySelector('[data-organizations-count]');
    const searchInput = board.querySelector('[data-organizations-search]');
    const loadMoreWrap = board.querySelector('[data-organizations-load-more-wrap]');
    const loadMoreBtn = board.querySelector('[data-organizations-load-more]');
    const createBtn = board.querySelector('[data-organization-create]');
    const syncBtn = board.querySelector('[data-organizations-sync]');
    const syncFeedback = board.querySelector('[data-organizations-sync-feedback]');
    const showAllCheckbox = board.querySelector('[data-organizations-show-all]');
    const contactsUrl = (board.dataset.contactsUrl || '').replace(/\/$/, '');

    const detailModal = document.querySelector('[data-organization-detail-modal]');
    const detailForm = detailModal?.querySelector('[data-organization-detail-form]');
    const detailFeedback = detailModal?.querySelector('[data-organization-detail-feedback]');
    const idInput = detailModal?.querySelector('[data-organization-id-input]');
    const deleteBtn = detailModal?.querySelector('[data-organization-delete]');
    const saveBtn = detailModal?.querySelector('[data-organization-save]');
    const heroName = detailModal?.querySelector('[data-organization-hero-name]');
    const heroAvatar = detailModal?.querySelector('[data-organization-hero-avatar]');
    const heroMeta = detailModal?.querySelector('[data-organization-hero-meta]');
    const heroUpdated = detailModal?.querySelector('[data-organization-hero-updated]');
    const heroEmailLink = detailModal?.querySelector('[data-organization-hero-email-link]');
    const heroPhoneLink = detailModal?.querySelector('[data-organization-hero-phone-link]');
    const heroWebsiteLink = detailModal?.querySelector('[data-organization-hero-website-link]');

    const overviewContacts = detailModal?.querySelector('[data-organization-overview-contacts]');
    const overviewDomain = detailModal?.querySelector('[data-organization-overview-domain]');
    const overviewSector = detailModal?.querySelector('[data-organization-overview-sector]');
    const overviewCity = detailModal?.querySelector('[data-organization-overview-city]');
    const overviewNotes = detailModal?.querySelector('[data-organization-overview-notes]');
    const overviewBudget = detailModal?.querySelector('[data-organization-overview-budget]');
    const overviewBudgetMeta = detailModal?.querySelector('[data-organization-overview-budget-meta]');
    const overviewInvoicesTotal = detailModal?.querySelector('[data-organization-overview-invoices-total]');

    const contactsList = detailModal?.querySelector('[data-organization-contacts-list]');
    const contactsEmpty = detailModal?.querySelector('[data-organization-contacts-empty]');
    const contactsStatus = detailModal?.querySelector('[data-organization-contacts-status]');
    const canEditCrm = board.dataset.canEdit === '1';
    const contactCreateOpenBtn = detailModal?.querySelector('[data-organization-contact-create-open]');
    const contactCreatePanel = detailModal?.querySelector('[data-organization-contact-create-panel]');
    const contactCreateHint = detailModal?.querySelector('[data-organization-contact-create-hint]');
    const contactCreateForm = detailModal?.querySelector('[data-organization-contact-create-form]');
    const contactCreateFeedback = detailModal?.querySelector('[data-organization-contact-create-feedback]');
    const contactCreateSubmitBtn = detailModal?.querySelector('[data-organization-contact-create-submit]');
    const contactCreateCancelBtn = detailModal?.querySelector('[data-organization-contact-create-cancel]');

    const mailExchangesList = detailModal?.querySelector('[data-organization-mail-exchanges-list]');
    const mailExchangesEmpty = detailModal?.querySelector('[data-organization-mail-exchanges-empty]');
    const mailExchangesStatus = detailModal?.querySelector('[data-organization-mail-exchanges-status]');
    const orgFinancesStatus = detailModal?.querySelector('[data-organization-finances-status]');
    const orgFinancesLists = detailModal?.querySelector('[data-organization-finances-lists]');
    const orgFinancesEmpty = detailModal?.querySelector('[data-organization-finances-empty]');
    const canViewFinances = Boolean(ParamsData?.can_view_finances);

    const fieldNames = ['name', 'sector', 'city', 'email', 'phone', 'website', 'notes'];
    const emptyFilteredLabel = board.dataset.emptyLabel || 'Aucune organisation avec échange bilatéral trouvée.';
    const emptyAllLabel = board.dataset.emptyAllLabel || 'Aucune organisation';
    const countSingular = board.dataset.countSingular || '%d organisation';
    const countPlural = board.dataset.countPlural || '%d organisations';

    let searchTimer = null;
    let currentSearch = '';
    let currentPage = Math.max(1, parseInt(board.dataset.initialPage || '1', 10) || 1);
    let totalItems = parseInt(countEl?.textContent?.match(/\d+/)?.[0] || '0', 10);
    let totalPages = Math.max(1, parseInt(board.dataset.totalPages || '1', 10) || 1);
    let listLoading = false;
    let currentOrganization = null;
    let contactsLoadedForId = '';
    let contactsLoadToken = 0;
    let mailExchangesLoadedForId = '';
    let orgFinancesLoadToken = 0;
    let orgFinancesLoadedForId = '';
    let cachedFinanceOverviewTotals = {
        quotesCount: 0,
        quotesHtLabel: '',
        invoicesCount: 0,
        invoicesTtcLabel: '',
    };
    let mailExchangesLoadToken = 0;
    let activeTab = 'overview';

    const showAllOrganizations = () => showAllCheckbox instanceof HTMLInputElement && showAllCheckbox.checked;
    const activeEmptyLabel = () => (showAllOrganizations() ? emptyAllLabel : emptyFilteredLabel);

    const CRM_MODAL_TRANSITION_MS = 300;

    const crmModalMotionReduced = () => (
        typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );

    const anyModalOpen = () => (
        document.querySelector('.crm-modal:not([hidden])') instanceof HTMLElement
    );

    const syncModalBodyLock = () => {
        document.body.classList.toggle('crm-modal-open', anyModalOpen());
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
        let payload;
        try {
            payload = JSON.parse(raw);
        } catch {
            throw new Error('Réponse serveur invalide.');
        }
        if (!payload.success) {
            throw new Error(payload.data?.message || 'request_failed');
        }
        return payload.data;
    };

    const formatCount = (n) => {
        const template = n === 1 ? countSingular : countPlural;
        return template.replace('%d', String(n));
    };

    const setCount = (n) => {
        totalItems = n;
        if (countEl instanceof HTMLElement) {
            countEl.textContent = formatCount(n);
        }
    };

    const escapeHtml = (value) => {
        const div = document.createElement('div');
        div.textContent = value;
        return div.innerHTML;
    };

    const orgAvatarMarkup = (org) => {
        const favicon = typeof org.favicon_url === 'string' ? org.favicon_url.trim() : '';
        if (favicon !== '') {
            return `<img class="organizations-board__favicon" src="${escapeHtml(favicon)}" alt="" width="36" height="36" loading="lazy" decoding="async">`;
        }

        return `<span class="organizations-board__avatar" aria-hidden="true">${escapeHtml(org.initials ?? '')}</span>`;
    };

    const websiteLabel = (org) => {
        const label = typeof org.website_label === 'string' ? org.website_label.trim() : '';
        if (label !== '') {
            return label;
        }
        const website = typeof org.website === 'string' ? org.website.trim() : '';
        if (website === '') {
            return '';
        }
        try {
            return new URL(website).host || website;
        } catch {
            return website;
        }
    };

    const renderContactLines = (org) => {
        const email = typeof org.email === 'string' ? org.email.trim() : '';
        const phone = typeof org.phone === 'string' ? org.phone.trim() : '';
        const website = typeof org.website === 'string' ? org.website.trim() : '';
        const webLabel = websiteLabel(org);
        const items = [];

        if (email !== '') {
            items.push(`<li><a class="organizations-board__meta-link" href="mailto:${escapeHtml(email)}" data-organization-row-link>${escapeHtml(email)}</a></li>`);
        }
        if (phone !== '') {
            const tel = phone.replace(/\s+/g, '');
            items.push(`<li><a class="organizations-board__meta-link" href="tel:${escapeHtml(tel)}" data-organization-row-link>${escapeHtml(phone)}</a></li>`);
        }
        if (website !== '' && webLabel !== '') {
            items.push(`<li><a class="organizations-board__meta-link" href="${escapeHtml(website)}" target="_blank" rel="noopener noreferrer" data-organization-row-link>${escapeHtml(webLabel)}</a></li>`);
        }
        if (items.length === 0) {
            return '<ul class="organizations-board__meta-list"><li><span class="organizations-board__meta-muted">—</span></li></ul>';
        }

        return `<ul class="organizations-board__meta-list">${items.join('')}</ul>`;
    };

    const renderExchangeCell = (org) => {
        if (!org.has_exchange) {
            return '<span class="organizations-board__meta-muted">—</span>';
        }

        return '<span class="organizations-board__badge organizations-board__badge--exchange">Échanges</span>';
    };

    const renderContactsCountCell = (rawCount) => {
        const count = Math.max(0, Number(rawCount) || 0);
        const emptyClass = count > 0 ? '' : ' organizations-board__contacts-stat--empty';
        const label = count === 1 ? '1 contact lié' : `${count} contacts liés`;
        const display = count > 0 ? escapeHtml(String(count)) : '—';

        return `<span class="organizations-board__contacts-stat${emptyClass}" aria-label="${escapeHtml(label)}">
            <span class="organizations-board__contacts-count" aria-hidden="true">${display}</span>
        </span>`;
    };

    const renderRow = (org) => {
        const id = String(org.id ?? '');
        const domain = typeof org.domain === 'string' ? org.domain.trim() : '';
        const notesPreview = typeof org.notes_preview === 'string' ? org.notes_preview.trim() : '';

        return `
            <tr data-organization-row data-organization-id="${escapeHtml(id)}" tabindex="0">
                <td class="organizations-board__cell organizations-board__cell--org organizations-board__col-org">
                    <div class="organizations-board__org-cell">
                        ${orgAvatarMarkup(org)}
                        <div class="organizations-board__org-body">
                            <span class="organizations-board__org-name">${escapeHtml(org.name ?? '')}</span>
                            ${domain !== '' ? `<span class="organizations-board__org-domain">${escapeHtml(domain)}</span>` : ''}
                            ${notesPreview !== '' ? `<span class="organizations-board__org-notes">${escapeHtml(notesPreview)}</span>` : ''}
                        </div>
                    </div>
                </td>
                <td class="organizations-board__cell organizations-board__cell--contact organizations-board__col-coords">
                    ${renderContactLines(org)}
                </td>
                <td class="organizations-board__cell organizations-board__cell--location organizations-board__col-exchanges">
                    ${renderExchangeCell(org)}
                </td>
                <td class="organizations-board__cell organizations-board__cell--stats organizations-board__col-contacts">
                    ${renderContactsCountCell(org.contacts_count)}
                </td>
                <td class="organizations-board__cell organizations-board__cell--date organizations-board__col-date">${escapeHtml(org.date_display ?? '')}</td>
            </tr>
        `;
    };

    const bindRow = (row) => {
        if (!(row instanceof HTMLTableRowElement)) {
            return;
        }
        row.querySelectorAll('[data-organization-row-link]').forEach((link) => {
            link.addEventListener('click', (event) => {
                event.stopPropagation();
            });
        });
        row.addEventListener('click', () => {
            const id = row.dataset.organizationId;
            if (id) {
                openOrganizationDetail(id);
            }
        });
        row.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                row.click();
            }
        });
    };

    const updateLoadMore = () => {
        if (!(loadMoreWrap instanceof HTMLElement)) {
            return;
        }
        loadMoreWrap.hidden = currentPage >= totalPages;
    };

    const renderList = (items, { append = false } = {}) => {
        if (!(tbody instanceof HTMLElement)) {
            return;
        }
        if (!append) {
            tbody.innerHTML = '';
        }
        if (!items.length && !append) {
            tbody.innerHTML = `
                <tr data-organizations-empty-row>
                    <td colspan="5" class="organizations-board__empty">${escapeHtml(activeEmptyLabel())}</td>
                </tr>
            `;
            return;
        }
        const fragment = document.createDocumentFragment();
        items.forEach((org) => {
            const wrap = document.createElement('tbody');
            wrap.innerHTML = renderRow(org);
            const row = wrap.querySelector('tr');
            if (row) {
                bindRow(row);
                fragment.appendChild(row);
            }
        });
        tbody.appendChild(fragment);
    };

    const fetchList = async ({ page = 1, append = false, search = currentSearch } = {}) => {
        if (listLoading) {
            return;
        }
        listLoading = true;
        if (loadMoreBtn instanceof HTMLButtonElement) {
            loadMoreBtn.disabled = true;
        }
        try {
            const data = await crmRequest('harmony_list_organizations', {
                page,
                search,
                show_all: showAllOrganizations() ? '1' : '0',
            });
            const items = Array.isArray(data.items) ? data.items : [];
            currentPage = data.page ?? page;
            totalPages = data.total_pages ?? 1;
            setCount(data.total ?? items.length);
            if (append) {
                renderList(items, { append: true });
            } else {
                renderList(items);
            }
            updateLoadMore();
        } catch (error) {
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Chargement impossible.';
            if (!append && tbody instanceof HTMLElement) {
                tbody.innerHTML = `
                    <tr><td colspan="5" class="organizations-board__empty">${escapeHtml(message)}</td></tr>
                `;
            }
        } finally {
            listLoading = false;
            if (loadMoreBtn instanceof HTMLButtonElement) {
                loadMoreBtn.disabled = false;
            }
        }
    };

    const setDetailFeedback = (message = '', variant = 'error') => {
        if (!(detailFeedback instanceof HTMLElement)) {
            return;
        }
        if (!message) {
            detailFeedback.hidden = true;
            detailFeedback.textContent = '';
            detailFeedback.classList.remove('contact-detail-modal__feedback--success');
            return;
        }
        detailFeedback.hidden = false;
        detailFeedback.textContent = message;
        detailFeedback.classList.toggle('contact-detail-modal__feedback--success', variant === 'success');
    };

    const getInitials = (name) => {
        const parts = name.trim().split(/\s+/).filter(Boolean);
        let initials = parts.slice(0, 2).map((p) => p.charAt(0).toUpperCase()).join('');
        if (!initials && name.trim()) {
            initials = name.trim().slice(0, 2).toUpperCase();
        }
        return initials || '?';
    };

    const truncateNotesPreview = (notes) => {
        const text = String(notes || '').trim();
        if (text === '') {
            return '—';
        }
        return text.length > 280 ? `${text.slice(0, 277)}…` : text;
    };

    const setLinkVisible = (link, href, visible) => {
        if (!(link instanceof HTMLAnchorElement)) {
            return;
        }
        if (!visible) {
            link.hidden = true;
            link.removeAttribute('href');
            return;
        }
        link.hidden = false;
        link.href = href;
    };

    const readFormOrganization = () => {
        if (!(detailForm instanceof HTMLFormElement)) {
            return currentOrganization ?? {};
        }
        const data = { ...(currentOrganization ?? {}) };
        fieldNames.forEach((name) => {
            const input = detailForm.elements.namedItem(name);
            if (input instanceof HTMLInputElement || input instanceof HTMLTextAreaElement) {
                data[name] = input.value;
            }
        });
        if (idInput instanceof HTMLInputElement && idInput.value) {
            data.id = idInput.value;
        }
        return data;
    };

    const syncOverview = (org) => {
        const snapshot = org ?? readFormOrganization();
        const contactsCount = snapshot.contacts_count ?? 0;
        if (overviewContacts instanceof HTMLElement) {
            overviewContacts.textContent = String(contactsCount);
        }
        const domain = typeof snapshot.domain === 'string' ? snapshot.domain.trim() : '';
        if (overviewDomain instanceof HTMLElement) {
            overviewDomain.textContent = domain !== '' ? domain : '—';
        }
        const sector = String(snapshot.sector ?? '').trim();
        if (overviewSector instanceof HTMLElement) {
            overviewSector.textContent = sector !== '' ? sector : '—';
        }
        const city = String(snapshot.city ?? '').trim();
        if (overviewCity instanceof HTMLElement) {
            overviewCity.textContent = city !== '' ? city : '—';
        }
        if (overviewNotes instanceof HTMLElement) {
            overviewNotes.textContent = truncateNotesPreview(snapshot.notes);
        }
    };

    const syncHero = (org) => {
        const snapshot = org ?? readFormOrganization();
        const name = snapshot?.name ?? '';
        if (heroName instanceof HTMLElement) {
            heroName.textContent = name || 'Nouvelle organisation';
        }
        if (heroAvatar instanceof HTMLElement) {
            const favicon = typeof snapshot?.favicon_url === 'string' ? snapshot.favicon_url.trim() : '';
            if (favicon !== '') {
                heroAvatar.innerHTML = `<img src="${escapeHtml(favicon)}" alt="" width="48" height="48" loading="lazy" decoding="async">`;
                heroAvatar.classList.add('contact-hero__avatar--favicon');
            } else {
                heroAvatar.textContent = snapshot?.initials ?? getInitials(name);
                heroAvatar.classList.remove('contact-hero__avatar--favicon');
            }
        }
        if (heroMeta instanceof HTMLElement) {
            const parts = [snapshot?.sector, snapshot?.city].filter((v) => typeof v === 'string' && v.trim() !== '');
            heroMeta.textContent = parts.length ? parts.join(' · ') : '';
            heroMeta.hidden = parts.length === 0;
        }
        if (heroUpdated instanceof HTMLElement) {
            const updated = snapshot?.date_display
                || (0,_utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_0__.formatDateFr)(snapshot?.updated_at, { style: 'short' })
                || '';
            heroUpdated.textContent = updated ? `Mis à jour le ${updated}` : '';
            heroUpdated.hidden = updated === '';
        }

        const email = String(snapshot?.email ?? '').trim();
        setLinkVisible(heroEmailLink, email ? `mailto:${email}` : '', email !== '');

        const phone = String(snapshot?.phone ?? '').trim();
        setLinkVisible(heroPhoneLink, phone ? `tel:${phone.replace(/\s/g, '')}` : '', phone !== '');

        let website = String(snapshot?.website ?? '').trim();
        if (website !== '' && !/^https?:\/\//i.test(website)) {
            website = `https://${website}`;
        }
        setLinkVisible(heroWebsiteLink, website, website !== '');
    };

    const syncSavedOnlyTabs = (hasId) => {
        detailModal?.querySelectorAll('[data-organization-tab-saved-only]').forEach((btn) => {
            if (!(btn instanceof HTMLButtonElement)) {
                return;
            }
            btn.hidden = !hasId;
            btn.disabled = !hasId;
        });
    };

    const setContactCreateFeedback = (message = '', variant = 'error') => {
        if (!(contactCreateFeedback instanceof HTMLElement)) {
            return;
        }
        if (!message) {
            contactCreateFeedback.hidden = true;
            contactCreateFeedback.textContent = '';
            contactCreateFeedback.classList.remove('contact-detail-modal__feedback--success');
            return;
        }
        contactCreateFeedback.hidden = false;
        contactCreateFeedback.textContent = message;
        contactCreateFeedback.classList.toggle('contact-detail-modal__feedback--success', variant === 'success');
    };

    const resetOrganizationContactCreateForm = () => {
        if (contactCreateForm instanceof HTMLElement) {
            contactCreateForm.querySelectorAll('input, select, textarea').forEach((field) => {
                if (field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement) {
                    field.value = '';
                } else if (field instanceof HTMLSelectElement && field.options.length > 0) {
                    field.selectedIndex = 0;
                }
            });
        }
        setContactCreateFeedback();
    };

    const closeOrganizationContactCreate = () => {
        if (contactCreatePanel instanceof HTMLElement) {
            contactCreatePanel.hidden = true;
        }
        if (contactCreateOpenBtn instanceof HTMLButtonElement) {
            const orgId = idInput instanceof HTMLInputElement ? idInput.value.trim() : '';
            contactCreateOpenBtn.hidden = orgId === '';
        }
        resetOrganizationContactCreateForm();
    };

    const openOrganizationContactCreate = () => {
        if (contactCreatePanel instanceof HTMLElement) {
            contactCreatePanel.hidden = false;
        }
        if (contactCreateOpenBtn instanceof HTMLButtonElement) {
            contactCreateOpenBtn.hidden = true;
        }
        contactCreateForm?.querySelector('[data-organization-contact-create-name]')?.focus();
    };

    const syncOrganizationContactCreatePanel = (org) => {
        if (!canEditCrm) {
            return;
        }
        const orgId = org?.id ? String(org.id).trim() : '';
        const hasId = orgId !== '';
        closeOrganizationContactCreate();
        if (contactCreateOpenBtn instanceof HTMLButtonElement) {
            contactCreateOpenBtn.hidden = !hasId;
        }
        if (contactCreateHint instanceof HTMLElement) {
            contactCreateHint.hidden = hasId;
        }
    };

    const resetContactsPanel = () => {
        contactsLoadedForId = '';
        if (contactsList instanceof HTMLElement) {
            contactsList.innerHTML = '';
        }
        if (contactsEmpty instanceof HTMLElement) {
            contactsEmpty.hidden = true;
        }
        if (contactsStatus instanceof HTMLElement) {
            contactsStatus.hidden = true;
            contactsStatus.textContent = '';
        }
        resetOrganizationContactCreateForm();
    };

    const formatEurosFromCents = (cents) => {
        const value = Math.max(0, Number(cents) || 0) / 100;
        return new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' }).format(value);
    };

    const sumFinanceOverviewTotals = (quotes, invoices) => {
        const quoteList = Array.isArray(quotes) ? quotes : [];
        const invoiceList = Array.isArray(invoices) ? invoices : [];
        let quotesHtCents = 0;
        quoteList.forEach((doc) => {
            quotesHtCents += Math.max(0, Number(doc?.amount_ht_cents) || 0);
        });
        let invoicesTtcCents = 0;
        invoiceList.forEach((doc) => {
            invoicesTtcCents += Math.max(0, Number(doc?.amount_ttc_cents) || 0);
        });
        return {
            quotesCount: quoteList.length,
            quotesHtLabel: quoteList.length > 0 ? formatEurosFromCents(quotesHtCents) : '',
            invoicesCount: invoiceList.length,
            invoicesTtcLabel: invoiceList.length > 0 ? formatEurosFromCents(invoicesTtcCents) : '',
        };
    };

    const setFinanceOverviewTotalsFromOrganization = (org) => {
        cachedFinanceOverviewTotals = {
            quotesCount: Math.max(0, Number(org?.quotes_count) || 0),
            quotesHtLabel: String(org?.quotes_total_ht_label || '').trim(),
            invoicesCount: Math.max(0, Number(org?.invoices_count) || 0),
            invoicesTtcLabel: String(org?.invoices_total_ttc_label || '').trim(),
        };
    };

    const syncOrganizationOverviewBudget = () => {
        if (!canViewFinances) {
            return;
        }
        const { quotesCount, quotesHtLabel } = cachedFinanceOverviewTotals;
        if (overviewBudget instanceof HTMLElement) {
            overviewBudget.textContent = quotesCount > 0 && quotesHtLabel ? quotesHtLabel : '—';
        }
        if (overviewBudgetMeta instanceof HTMLElement) {
            if (quotesCount > 0) {
                overviewBudgetMeta.textContent = quotesCount === 1
                    ? 'Total HT des devis rattachés · 1 devis'
                    : `Total HT des devis rattachés · ${quotesCount} devis`;
            } else {
                overviewBudgetMeta.textContent = 'Total HT des devis rattachés';
            }
        }
    };

    const applyFinanceOverviewToDom = () => {
        if (!canViewFinances) {
            return;
        }
        const { invoicesCount, invoicesTtcLabel } = cachedFinanceOverviewTotals;
        if (overviewInvoicesTotal instanceof HTMLElement) {
            if (invoicesCount > 0 && invoicesTtcLabel) {
                overviewInvoicesTotal.textContent = invoicesCount === 1
                    ? `${invoicesTtcLabel} · 1 facture`
                    : `${invoicesTtcLabel} · ${invoicesCount} factures`;
            } else {
                overviewInvoicesTotal.textContent = '—';
            }
        }
        syncOrganizationOverviewBudget();
    };

    const resetOrgFinancesPanel = () => {
        orgFinancesLoadedForId = '';
        cachedFinanceOverviewTotals = {
            quotesCount: 0,
            quotesHtLabel: '',
            invoicesCount: 0,
            invoicesTtcLabel: '',
        };
        applyFinanceOverviewToDom();
        if (orgFinancesLists instanceof HTMLElement) {
            orgFinancesLists.hidden = true;
            orgFinancesLists.innerHTML = '';
        }
        if (orgFinancesEmpty instanceof HTMLElement) {
            orgFinancesEmpty.hidden = true;
        }
        if (orgFinancesStatus instanceof HTMLElement) {
            orgFinancesStatus.hidden = true;
            orgFinancesStatus.textContent = '';
        }
    };

    const orgFinanceDocMetaParts = (doc, kind) => {
        const parts = [];
        const dateKey = kind === 'quote' ? 'sent_date' : 'issue_date';
        const dateLabel = (0,_utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_0__.financeDocDateLabel)(doc, dateKey);
        if (dateLabel && dateLabel !== '—') {
            parts.push(dateLabel);
        }
        const amount = kind === 'quote' ? (doc.amount_ht_label || '') : (doc.amount_ttc_label || '');
        if (amount) {
            parts.push(amount);
        }
        if (kind === 'invoice' && doc.balance_label) {
            parts.push(`Solde ${doc.balance_label}`);
        }

        return parts;
    };

    const buildFinanceDocumentDetailUrl = (documentId) => {
        const financesUrl = String(ParamsData?.finances_page_url || '').replace(/\/$/, '');
        const id = Number(documentId);
        if (!financesUrl || id <= 0) {
            return '';
        }
        try {
            const url = new URL(financesUrl, window.location.origin);
            url.searchParams.set('harmony_finance_doc', String(id));

            return url.toString();
        } catch {
            return '';
        }
    };

    const renderFinanceEmbedDocRow = (doc, kind) => {
        const kindLabel = kind === 'quote' ? 'Devis' : 'Facture';
        const kindModifier = kind === 'quote' ? 'quote' : 'invoice';
        const metaParts = orgFinanceDocMetaParts(doc, kind);
        const title = String(doc.title || '').trim();
        const metaHtml = metaParts.length
            ? `<p class="finances-embed__doc-meta">${metaParts.map((part) => escapeHtml(part)).join('<span class="finances-embed__doc-sep" aria-hidden="true">·</span>')}</p>`
            : '';
        const titleHtml = title !== ''
            ? `<p class="finances-embed__doc-title">${escapeHtml(title)}</p>`
            : '';
        const detailUrl = buildFinanceDocumentDetailUrl(doc.id);
        const reference = escapeHtml(doc.reference || '—');
        const refHtml = detailUrl
            ? `<a class="finances-embed__doc-ref finances-embed__doc-link" href="${escapeHtml(detailUrl)}">${reference}</a>`
            : `<span class="finances-embed__doc-ref">${reference}</span>`;

        return `<li class="finances-embed__doc finances-embed__doc--readonly" data-finance-doc-id="${escapeHtml(String(doc.id))}">
            <div class="finances-embed__doc-body">
                <div class="finances-embed__doc-head">
                    <span class="finances-embed__doc-kind finances-embed__doc-kind--${kindModifier}">${kindLabel}</span>
                    ${refHtml}
                </div>
                ${titleHtml}
                ${metaHtml}
            </div>
        </li>`;
    };

    const renderOrgFinancesLists = (quotes, invoices) => {
        if (!(orgFinancesLists instanceof HTMLElement)) {
            return;
        }
        const section = (title, rows, kind) => {
            if (!rows.length) {
                return '';
            }
            const count = rows.length;
            return `<section class="finances-embed__block">
                <h4 class="finances-embed__block-title">
                    <span>${title}</span>
                    <span class="finances-embed__block-count">${count}</span>
                </h4>
                <ul class="finances-embed__docs">${rows.map((doc) => renderFinanceEmbedDocRow(doc, kind)).join('')}</ul>
            </section>`;
        };
        const qHtml = section('Devis', quotes || [], 'quote');
        const iHtml = section('Factures', invoices || [], 'invoice');
        orgFinancesLists.innerHTML = qHtml + iHtml;
        const hasDocs = orgFinancesLists.innerHTML !== '';
        orgFinancesLists.hidden = !hasDocs;
        if (orgFinancesEmpty instanceof HTMLElement) {
            orgFinancesEmpty.hidden = hasDocs;
        }
    };

    const loadOrganizationFinances = async (organizationId) => {
        if (!canViewFinances) {
            return;
        }
        const id = String(organizationId || '').trim();
        if (id === '' || id === '0') {
            resetOrgFinancesPanel();
            if (orgFinancesEmpty instanceof HTMLElement) {
                orgFinancesEmpty.hidden = false;
            }
            return;
        }
        if (id === orgFinancesLoadedForId && orgFinancesLists instanceof HTMLElement && orgFinancesLists.innerHTML !== '') {
            return;
        }
        const token = ++orgFinancesLoadToken;
        if (orgFinancesStatus instanceof HTMLElement) {
            orgFinancesStatus.hidden = false;
            orgFinancesStatus.textContent = 'Chargement…';
        }
        try {
            const data = await crmRequest('harmony_finances_list_for_organization', { organization_id: id });
            if (token !== orgFinancesLoadToken) {
                return;
            }
            orgFinancesLoadedForId = id;
            if (orgFinancesStatus instanceof HTMLElement) {
                orgFinancesStatus.hidden = true;
            }
            const quotes = Array.isArray(data.quotes) ? data.quotes : [];
            const invoices = Array.isArray(data.invoices) ? data.invoices : [];
            renderOrgFinancesLists(quotes, invoices);
            cachedFinanceOverviewTotals = sumFinanceOverviewTotals(quotes, invoices);
            applyFinanceOverviewToDom();
        } catch {
            if (token !== orgFinancesLoadToken) {
                return;
            }
            if (orgFinancesStatus instanceof HTMLElement) {
                orgFinancesStatus.textContent = 'Impossible de charger les documents.';
            }
        }
    };

    const resetMailExchangesPanel = () => {
        mailExchangesLoadedForId = '';
        if (mailExchangesList instanceof HTMLElement) {
            mailExchangesList.innerHTML = '';
        }
        if (mailExchangesEmpty instanceof HTMLElement) {
            mailExchangesEmpty.hidden = true;
        }
        if (mailExchangesStatus instanceof HTMLElement) {
            mailExchangesStatus.hidden = true;
            mailExchangesStatus.textContent = '';
        }
    };

    const contactDetailUrl = (contactId) => {
        if (!contactsUrl || !contactId) {
            return '#';
        }
        const url = new URL(contactsUrl, window.location.origin);
        url.searchParams.set('harmony_contact', String(contactId));
        return url.toString();
    };

    const renderOrganizationContacts = (contacts) => {
        if (!(contactsList instanceof HTMLElement)) {
            return;
        }
        contactsList.innerHTML = '';
        if (!Array.isArray(contacts) || contacts.length === 0) {
            if (contactsEmpty instanceof HTMLElement) {
                contactsEmpty.hidden = false;
            }
            return;
        }
        if (contactsEmpty instanceof HTMLElement) {
            contactsEmpty.hidden = true;
        }

        contacts.forEach((contact) => {
            const li = document.createElement('li');
            li.className = 'organization-contacts__item';

            const link = document.createElement('a');
            link.className = 'organization-contacts__link';
            link.href = contactDetailUrl(contact.id);
            const metaParts = [
                contact.email,
                contact.stage_label,
            ].filter((v) => typeof v === 'string' && v.trim() !== '');

            link.innerHTML = `
                <span class="organization-contacts__avatar" aria-hidden="true">${escapeHtml(contact.initials ?? '?')}</span>
                <span class="organization-contacts__body">
                    <span class="organization-contacts__name">${escapeHtml(contact.name ?? '')}</span>
                    <span class="organization-contacts__meta">${escapeHtml(metaParts.join(' · '))}</span>
                </span>
            `;
            li.appendChild(link);
            contactsList.appendChild(li);
        });
    };

    const renderMailExchangeThreads = (threads) => {
        if (!(mailExchangesList instanceof HTMLElement)) {
            return;
        }
        mailExchangesList.innerHTML = '';
        if (!Array.isArray(threads) || threads.length === 0) {
            if (mailExchangesEmpty instanceof HTMLElement) {
                mailExchangesEmpty.hidden = false;
            }
            return;
        }
        if (mailExchangesEmpty instanceof HTMLElement) {
            mailExchangesEmpty.hidden = true;
        }

        threads.forEach((thread) => {
            const article = document.createElement('article');
            article.className = 'contact-mail-thread';

            const subject = document.createElement('h3');
            subject.className = 'contact-mail-thread__subject';
            subject.textContent = thread.subject || '(sans objet)';

            const meta = document.createElement('p');
            meta.className = 'contact-mail-thread__meta';
            meta.textContent = [
                thread.last_date_display,
                thread.message_count ? `${thread.message_count} message(s)` : '',
                thread.contact_email ? thread.contact_email : '',
            ].filter(Boolean).join(' · ');

            const list = document.createElement('ol');
            list.className = 'contact-mail-thread__messages';

            (thread.messages || []).forEach((message) => {
                const item = document.createElement('li');
                item.className = 'contact-mail-thread__message';
                item.classList.toggle(
                    'contact-mail-thread__message--out',
                    message.direction === 'out',
                );
                item.classList.toggle(
                    'contact-mail-thread__message--in',
                    message.direction !== 'out',
                );

                const head = document.createElement('p');
                head.className = 'contact-mail-thread__message-head';
                const who = message.direction === 'out' ? 'Vous' : (message.from || 'Contact');
                head.textContent = `${who} · ${message.date_display || ''}`;

                item.appendChild(head);

                const previewText = String(message.preview || '').trim();
                if (previewText !== '') {
                    const body = document.createElement('p');
                    body.className = 'contact-mail-thread__message-body';
                    body.textContent = previewText;
                    item.appendChild(body);
                }

                list.appendChild(item);
            });

            article.appendChild(subject);
            article.appendChild(meta);
            article.appendChild(list);
            mailExchangesList.appendChild(article);
        });
    };

    const loadOrganizationContacts = async (organizationId) => {
        const id = String(organizationId || '').trim();
        if (id === '') {
            resetContactsPanel();
            return;
        }
        if (id === contactsLoadedForId && contactsList instanceof HTMLElement && contactsList.childElementCount > 0) {
            return;
        }

        const token = ++contactsLoadToken;
        if (contactsStatus instanceof HTMLElement) {
            contactsStatus.hidden = false;
            contactsStatus.textContent = 'Chargement des contacts…';
        }
        if (contactsEmpty instanceof HTMLElement) {
            contactsEmpty.hidden = true;
        }

        try {
            const data = await crmRequest('harmony_get_organization_contacts', { organization_id: id });
            if (token !== contactsLoadToken) {
                return;
            }
            contactsLoadedForId = id;
            if (contactsStatus instanceof HTMLElement) {
                contactsStatus.hidden = true;
            }
            renderOrganizationContacts(data.contacts);
        } catch {
            if (token !== contactsLoadToken) {
                return;
            }
            if (contactsStatus instanceof HTMLElement) {
                contactsStatus.textContent = 'Impossible de charger les contacts.';
            }
        }
    };

    const loadOrganizationMailExchanges = async (organizationId) => {
        const id = String(organizationId || '').trim();
        if (id === '') {
            resetMailExchangesPanel();
            return;
        }
        if (id === mailExchangesLoadedForId && mailExchangesList instanceof HTMLElement && mailExchangesList.childElementCount > 0) {
            return;
        }

        const token = ++mailExchangesLoadToken;
        if (mailExchangesStatus instanceof HTMLElement) {
            mailExchangesStatus.hidden = false;
            mailExchangesStatus.textContent = 'Chargement des échanges…';
        }
        if (mailExchangesEmpty instanceof HTMLElement) {
            mailExchangesEmpty.hidden = true;
        }

        try {
            const data = await crmRequest('harmony_get_organization_mail_exchanges', { organization_id: id });
            if (token !== mailExchangesLoadToken) {
                return;
            }
            mailExchangesLoadedForId = id;
            if (mailExchangesStatus instanceof HTMLElement) {
                mailExchangesStatus.hidden = true;
            }
            renderMailExchangeThreads(data.threads);
        } catch {
            if (token !== mailExchangesLoadToken) {
                return;
            }
            if (mailExchangesStatus instanceof HTMLElement) {
                mailExchangesStatus.textContent = 'Impossible de charger l’historique des échanges.';
            }
        }
    };

    const activateOrganizationTab = (tabId) => {
        if (!detailModal) {
            return;
        }
        const safeId = String(tabId || 'overview');
        activeTab = safeId;

        detailModal.querySelectorAll('[data-organization-tab]').forEach((btn) => {
            if (!(btn instanceof HTMLButtonElement) || btn.hidden) {
                return;
            }
            const active = btn.dataset.organizationTab === safeId;
            btn.classList.toggle('contact-tabs__tab--active', active);
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        detailModal.querySelectorAll('[data-organization-tab-panel]').forEach((panel) => {
            if (!(panel instanceof HTMLElement)) {
                return;
            }
            panel.hidden = panel.dataset.organizationTabPanel !== safeId;
        });

        const orgId = idInput instanceof HTMLInputElement ? idInput.value : '';
        if (safeId === 'contacts') {
            loadOrganizationContacts(orgId);
        }
        if (safeId === 'exchanges') {
            loadOrganizationMailExchanges(orgId);
        }
        if ((safeId === 'overview' || safeId === 'finances') && canViewFinances && orgId !== '' && orgId !== '0') {
            loadOrganizationFinances(orgId);
        }
    };

    const fillForm = (org) => {
        if (!(detailForm instanceof HTMLFormElement)) {
            return;
        }
        currentOrganization = org ?? null;
        const id = org?.id ? String(org.id) : '';
        if (idInput instanceof HTMLInputElement) {
            idInput.value = id;
        }
        fieldNames.forEach((name) => {
            const input = detailForm.elements.namedItem(name);
            if (input instanceof HTMLInputElement || input instanceof HTMLTextAreaElement) {
                input.value = org?.[name] ?? '';
            }
        });
        if (deleteBtn instanceof HTMLButtonElement) {
            deleteBtn.hidden = !id;
        }
        syncSavedOnlyTabs(Boolean(id));
        resetContactsPanel();
        syncOrganizationContactCreatePanel(org);
        syncHero(org);
        syncOverview(org);
        resetMailExchangesPanel();
        resetOrgFinancesPanel();
        if (canViewFinances && org) {
            setFinanceOverviewTotalsFromOrganization(org);
            applyFinanceOverviewToDom();
        }
    };

    const openOrganizationDetail = async (organizationId) => {
        setDetailFeedback();
        activateOrganizationTab('overview');

        if (organizationId === 'new') {
            fillForm({ name: '' });
            openCrmModal(detailModal, () => {
                detailForm?.querySelector('#organization-detail-name')?.focus();
            });
            return;
        }

        try {
            const data = await crmRequest('harmony_get_organization', { organization_id: organizationId });
            fillForm(data.organization);
            openCrmModal(detailModal);
        } catch (error) {
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Organisation introuvable.';
            setDetailFeedback(message);
        }
    };

    const closeDetail = () => {
        closeCrmModal(detailModal, {
            onClosed: () => {
                setDetailFeedback();
                currentOrganization = null;
            },
        });
    };

    board.querySelectorAll('[data-organization-row]').forEach(bindRow);

    detailModal?.querySelectorAll('[data-organization-tab]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!(btn instanceof HTMLButtonElement) || btn.disabled || btn.hidden) {
                return;
            }
            activateOrganizationTab(btn.dataset.organizationTab);
        });
    });

    detailForm?.querySelectorAll('[data-organization-live]').forEach((input) => {
        input.addEventListener('input', () => {
            syncHero();
            syncOverview();
        });
    });

    const setSyncFeedback = (message = '', variant = 'info') => {
        if (!(syncFeedback instanceof HTMLElement)) {
            return;
        }
        if (!message) {
            syncFeedback.hidden = true;
            syncFeedback.textContent = '';
            syncFeedback.classList.remove('contact-detail-modal__feedback--success');
            syncFeedback.classList.remove('contact-detail-modal__feedback--muted');
            return;
        }
        syncFeedback.hidden = false;
        syncFeedback.textContent = message;
        syncFeedback.classList.toggle('contact-detail-modal__feedback--success', variant === 'success');
        syncFeedback.classList.toggle('contact-detail-modal__feedback--muted', variant === 'info');
        if (variant === 'error') {
            syncFeedback.classList.remove('contact-detail-modal__feedback--muted');
        }
    };

    createBtn?.addEventListener('click', () => {
        openOrganizationDetail('new');
    });

    syncBtn?.addEventListener('click', async () => {
        // eslint-disable-next-line no-alert
        if (!window.confirm(
            'Analyser tous les contacts et créer une organisation par domaine d’e-mail professionnel (hors Gmail, Outlook, etc.) ?',
        )) {
            return;
        }

        setSyncFeedback();
        if (syncBtn instanceof HTMLButtonElement) {
            syncBtn.disabled = true;
        }
        if (createBtn instanceof HTMLButtonElement) {
            createBtn.disabled = true;
        }

        try {
            let data = await crmRequest('harmony_sync_organizations_from_contacts', {});

            while (data && data.done === false && typeof data.sync_id === 'string' && data.sync_id !== '') {
                const progress = typeof data.progress === 'string' && data.progress !== ''
                    ? data.progress
                    : 'Synchronisation en cours…';
                setSyncFeedback(progress, 'info');
                // eslint-disable-next-line no-await-in-loop
                data = await crmRequest('harmony_sync_organizations_from_contacts', {
                    sync_id: data.sync_id,
                });
            }

            const msg = typeof data.message === 'string' && data.message !== ''
                ? data.message
                : 'Synchronisation terminée.';
            setSyncFeedback(msg, 'success');
            await fetchList({ page: 1, search: currentSearch });
        } catch (error) {
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Synchronisation impossible.';
            setSyncFeedback(message, 'error');
        } finally {
            if (syncBtn instanceof HTMLButtonElement) {
                syncBtn.disabled = false;
            }
            if (createBtn instanceof HTMLButtonElement) {
                createBtn.disabled = false;
            }
        }
    });

    showAllCheckbox?.addEventListener('change', () => {
        currentPage = 1;
        fetchList({ page: 1, search: currentSearch });
    });

    searchInput?.addEventListener('input', () => {
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(() => {
            currentSearch = searchInput instanceof HTMLInputElement ? searchInput.value.trim() : '';
            currentPage = 1;
            fetchList({ page: 1, search: currentSearch });
        }, 320);
    });

    loadMoreBtn?.addEventListener('click', () => {
        if (currentPage < totalPages) {
            fetchList({ page: currentPage + 1, append: true, search: currentSearch });
        }
    });

    detailModal?.querySelectorAll('[data-organization-detail-close]').forEach((el) => {
        el.addEventListener('click', closeDetail);
    });

    detailForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!(detailForm instanceof HTMLFormElement)) {
            return;
        }
        setDetailFeedback();
        if (saveBtn instanceof HTMLButtonElement) {
            saveBtn.disabled = true;
        }
        const payload = {};
        fieldNames.forEach((name) => {
            const input = detailForm.elements.namedItem(name);
            if (input instanceof HTMLInputElement || input instanceof HTMLTextAreaElement) {
                payload[name] = input.value;
            }
        });
        if (idInput instanceof HTMLInputElement && idInput.value) {
            payload.organization_id = idInput.value;
        }
        try {
            const data = await crmRequest('harmony_save_organization', payload);
            fillForm(data.organization);
            setDetailFeedback(data.message || 'Organisation enregistrée.', 'success');
            if (activeTab === 'contacts' || activeTab === 'exchanges') {
                contactsLoadedForId = '';
                mailExchangesLoadedForId = '';
                activateOrganizationTab(activeTab);
            }
            await fetchList({ page: 1, search: currentSearch });
        } catch (error) {
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Enregistrement impossible.';
            setDetailFeedback(message);
        } finally {
            if (saveBtn instanceof HTMLButtonElement) {
                saveBtn.disabled = false;
            }
        }
    });

    const submitOrganizationContactCreate = async () => {
        if (!(contactCreateForm instanceof HTMLElement)) {
            return;
        }
        if (!(idInput instanceof HTMLInputElement) || !idInput.value.trim()) {
            setContactCreateFeedback('Enregistrez l’organisation avant de créer un contact.');
            return;
        }

        const nameInput = contactCreateForm.querySelector('[data-organization-contact-create-name]');
        const emailInput = contactCreateForm.querySelector('[data-organization-contact-create-email]');
        const phoneInput = contactCreateForm.querySelector('[data-organization-contact-create-phone]');
        const stageInput = contactCreateForm.querySelector('[data-organization-contact-create-stage]');
        const name = nameInput instanceof HTMLInputElement ? nameInput.value.trim() : '';
        if (name === '') {
            setContactCreateFeedback('Le nom est obligatoire.');
            nameInput?.focus();
            return;
        }

        setContactCreateFeedback();
        if (contactCreateSubmitBtn instanceof HTMLButtonElement) {
            contactCreateSubmitBtn.disabled = true;
        }

        try {
            const data = await crmRequest('harmony_create_contact', {
                organization_id: idInput.value.trim(),
                name,
                email: emailInput instanceof HTMLInputElement ? emailInput.value.trim() : '',
                phone: phoneInput instanceof HTMLInputElement ? phoneInput.value.trim() : '',
                stage: stageInput instanceof HTMLSelectElement ? stageInput.value : '',
            });
            closeOrganizationContactCreate();
            setDetailFeedback(data.message || 'Contact créé.', 'success');
            contactsLoadedForId = '';
            await loadOrganizationContacts(idInput.value.trim());
            try {
                const orgData = await crmRequest('harmony_get_organization', { organization_id: idInput.value.trim() });
                if (orgData.organization) {
                    currentOrganization = orgData.organization;
                    syncOverview(orgData.organization);
                }
            } catch {
                // ignore overview refresh errors
            }
        } catch (error) {
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Création impossible.';
            setContactCreateFeedback(message);
        } finally {
            if (contactCreateSubmitBtn instanceof HTMLButtonElement) {
                contactCreateSubmitBtn.disabled = false;
            }
        }
    };

    contactCreateOpenBtn?.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        openOrganizationContactCreate();
    });

    contactCreateCancelBtn?.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        closeOrganizationContactCreate();
    });

    contactCreateSubmitBtn?.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        submitOrganizationContactCreate();
    });

    contactCreateForm?.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || !(event.target instanceof HTMLInputElement)) {
            return;
        }
        event.preventDefault();
        submitOrganizationContactCreate();
    });

    deleteBtn?.addEventListener('click', async () => {
        if (!(idInput instanceof HTMLInputElement) || !idInput.value) {
            return;
        }
        // eslint-disable-next-line no-alert
        if (!window.confirm('Supprimer cette organisation ?')) {
            return;
        }
        setDetailFeedback();
        try {
            await crmRequest('harmony_delete_organization', { organization_id: idInput.value });
            closeDetail();
            await fetchList({ page: 1, search: currentSearch });
        } catch (error) {
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Suppression impossible.';
            setDetailFeedback(message);
        }
    });

    updateLoadMore();

    const deepLinkOrganizationId = new URLSearchParams(window.location.search).get('harmony_organization');
    if (deepLinkOrganizationId) {
        openOrganizationDetail(deepLinkOrganizationId);
    }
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
//# sourceMappingURL=87886768e6ab61619096.js.map