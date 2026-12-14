export default function organizationsBoard(board) {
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

    const detailModal = document.querySelector('[data-organization-detail-modal]');
    const detailForm = detailModal?.querySelector('[data-organization-detail-form]');
    const detailFeedback = detailModal?.querySelector('[data-organization-detail-feedback]');
    const idInput = detailModal?.querySelector('[data-organization-id-input]');
    const deleteBtn = detailModal?.querySelector('[data-organization-delete]');
    const saveBtn = detailModal?.querySelector('[data-organization-save]');
    const heroName = detailModal?.querySelector('[data-organization-hero-name]');
    const heroInitials = detailModal?.querySelector('[data-organization-hero-initials]');
    const heroMeta = detailModal?.querySelector('[data-organization-hero-meta]');

    const fieldNames = ['name', 'sector', 'city', 'email', 'phone', 'website', 'notes'];
    const emptyFilteredLabel = board.dataset.emptyLabel || 'Aucune organisation avec échange bilatéral trouvée.';
    const emptyAllLabel = board.dataset.emptyAllLabel || 'Aucune organisation';
    const countSingular = board.dataset.countSingular || '%d organisation';
    const countPlural = board.dataset.countPlural || '%d organisations';

    let searchTimer = null;
    let currentSearch = '';
    let currentPage = 1;
    let totalItems = parseInt(countEl?.textContent?.match(/\d+/)?.[0] || '0', 10);
    let totalPages = 1;
    let listLoading = false;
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

    const renderRow = (org) => {
        const id = String(org.id ?? '');
        return `
            <tr data-organization-row data-organization-id="${escapeHtml(id)}" tabindex="0">
                <td>
                    <div class="organizations-board__org-cell">
                        ${orgAvatarMarkup(org)}
                        <span class="organizations-board__org-name">${escapeHtml(org.name ?? '')}</span>
                    </div>
                </td>
                <td>${escapeHtml(org.sector ?? '')}</td>
                <td>${escapeHtml(org.city ?? '')}</td>
                <td>${escapeHtml(String(org.contacts_count ?? 0))}</td>
                <td>${escapeHtml(org.date_display ?? '')}</td>
            </tr>
        `;
    };

    const bindRow = (row) => {
        if (!(row instanceof HTMLTableRowElement)) {
            return;
        }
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

    const syncHero = (org) => {
        const name = org?.name ?? '';
        if (heroName instanceof HTMLElement) {
            heroName.textContent = name || 'Nouvelle organisation';
        }
        if (heroInitials instanceof HTMLElement) {
            const favicon = typeof org?.favicon_url === 'string' ? org.favicon_url.trim() : '';
            if (favicon !== '') {
                heroInitials.innerHTML = `<img src="${escapeHtml(favicon)}" alt="" width="48" height="48" loading="lazy" decoding="async">`;
                heroInitials.classList.add('organization-detail__avatar--favicon');
            } else {
                heroInitials.textContent = org?.initials ?? getInitials(name);
                heroInitials.classList.remove('organization-detail__avatar--favicon');
            }
        }
        if (heroMeta instanceof HTMLElement) {
            const parts = [org?.sector, org?.city].filter((v) => typeof v === 'string' && v.trim() !== '');
            if (parts.length) {
                heroMeta.textContent = parts.join(' · ');
                heroMeta.hidden = false;
            } else {
                heroMeta.hidden = true;
                heroMeta.textContent = '';
            }
        }
    };

    const fillForm = (org) => {
        if (!(detailForm instanceof HTMLFormElement)) {
            return;
        }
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
        syncHero(org);
    };

    const openOrganizationDetail = async (organizationId) => {
        setDetailFeedback();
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
            openCrmModal(detailModal, () => {
                detailForm?.querySelector('#organization-detail-name')?.focus();
            });
        } catch (error) {
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Organisation introuvable.';
            setDetailFeedback(message);
        }
    };

    const closeDetail = () => {
        closeCrmModal(detailModal, {
            onClosed: () => setDetailFeedback(),
        });
    };

    board.querySelectorAll('[data-organization-row]').forEach(bindRow);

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
}