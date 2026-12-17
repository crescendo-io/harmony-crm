"use strict";
(Array.isArray(self["webpackChunkwordpress_starter_kit"]) ? self["webpackChunkwordpress_starter_kit"] : (self["webpackChunkwordpress_starter_kit"] = [])).push([["assets_js_modules_contactsBoard_js"],{

/***/ "./assets/js/modules/contactsBoard.js":
/*!********************************************!*\
  !*** ./assets/js/modules/contactsBoard.js ***!
  \********************************************/
/***/ (function(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": function() { return /* binding */ contactsBoard; }
/* harmony export */ });
/* harmony import */ var _utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! ../utils/harmonyDates.js */ "./assets/js/utils/harmonyDates.js");


function contactsBoard(board) {
    if (!board || !window.ParamsData?.harmony_contact_nonce) {
        return;
    }

    const isProjectBoard = board.dataset.boardKind === 'project';
    const crmPageRoot = board.closest('.contacts-page, .projects-page') || document.body;
    const entityIdParam = isProjectBoard ? 'project_id' : 'contact_id';
    const pipelineApi = isProjectBoard
        ? {
            updateStage: 'harmony_update_project_stage',
            getBoard: 'harmony_get_projects_board',
            columnChunk: 'harmony_get_projects_column_chunk',
            getDetail: 'harmony_get_project',
            create: 'harmony_create_project',
            update: 'harmony_update_project',
            delete: 'harmony_delete_project',
            renameStage: 'harmony_rename_project_pipeline_stage',
            addStage: 'harmony_add_project_pipeline_stage',
            deleteStage: 'harmony_delete_project_pipeline_stage',
            archive: 'harmony_archive_project',
        }
        : {
            updateStage: 'harmony_update_contact_stage',
            getBoard: 'harmony_get_contacts_board',
            columnChunk: 'harmony_get_contacts_column_chunk',
            getDetail: 'harmony_get_contact',
            create: 'harmony_create_contact',
            update: 'harmony_update_contact',
            delete: 'harmony_delete_contact',
            renameStage: 'harmony_rename_pipeline_stage',
            addStage: 'harmony_add_pipeline_stage',
            deleteStage: 'harmony_delete_pipeline_stage',
        };
    const pickBoardEntity = (data) => (isProjectBoard ? data?.project : data?.contact);
    const pickBoardEntityList = (data) => {
        const list = isProjectBoard ? data?.projects : data?.contacts;
        return Array.isArray(list) ? list : [];
    };

    const projectArchiveStage = board.dataset.projectArchiveStage || 'archive';
    let showArchivedProjects = false;
    const isProjectArchiveStage = (slug) => isProjectBoard && String(slug || '') === projectArchiveStage;

    let mountProjectArchiveColumnRef = () => {};
    let unmountProjectArchiveColumnRef = () => {};

    const projectArchiveColumnIsMounted = () => Boolean(
        board.querySelector(`.contacts-board__column-header[data-stage="${CSS.escape(projectArchiveStage)}"]`),
    );

    const setArchiveColumnsVisible = (visible) => {
        if (!isProjectBoard) {
            return;
        }
        showArchivedProjects = Boolean(visible);
        board.dataset.archivedColumnsVisible = showArchivedProjects ? '1' : '0';
        if (showArchivedCheckbox instanceof HTMLInputElement) {
            showArchivedCheckbox.checked = showArchivedProjects;
        }
        if (showArchivedProjects) {
            mountProjectArchiveColumnRef();
        } else {
            unmountProjectArchiveColumnRef();
        }
    };

    const updateArchivedProjectsCountBadge = (count) => {
        if (!isProjectBoard) {
            return;
        }
        const badge = crmPageRoot.querySelector('[data-projects-archived-count]');
        if (!(badge instanceof HTMLElement)) {
            return;
        }
        const safe = Math.max(0, Number(count) || 0);
        if (safe > 0) {
            badge.textContent = String(safe);
            badge.hidden = false;
        } else {
            badge.textContent = '';
            badge.hidden = true;
        }
    };

    const reconcileProjectCardAfterArchiveChange = (entity, { removedFromBoard = false } = {}) => {
        if (!isProjectBoard || !entity) {
            return;
        }
        const archived = isProjectArchiveStage(entity.stage);
        if (archived && !showArchivedProjects) {
            removeContactFromBoard(entity.id);
            return;
        }
        if (!removedFromBoard) {
            applyContactToBoard(entity);
        }
    };

    let draggedCard = null;
    let sourceList = null;
    let pointerOnCard = false;
    let blockCardClick = false;

    const clearDragoverStates = () => {
        board.querySelectorAll('.contacts-board__cards--dragover').forEach((el) => {
            el.classList.remove('contacts-board__cards--dragover');
        });
    };

    /** Chromium : après un HTML5 DnD, la molette reste parfois inactive jusqu’à un clic. */
    const releasePageAfterDrag = () => {
        document.documentElement.removeAttribute('style');
        document.body.removeAttribute('style');
        window.getSelection()?.removeAllRanges();

        board.querySelectorAll('.contacts-board__card').forEach((el) => {
            el.setAttribute('draggable', 'true');
            el.classList.remove('contacts-board__card--dragging');
        });

        const { activeElement } = document;
        if (activeElement instanceof HTMLElement && activeElement !== document.body) {
            activeElement.blur();
        }

        requestAnimationFrame(() => {
            const pointerOpts = {
                bubbles: true,
                cancelable: true,
                view: window,
            };
            document.body.dispatchEvent(new MouseEvent('mouseup', pointerOpts));
            document.body.dispatchEvent(new MouseEvent('click', pointerOpts));
        });
    };

    const syncHorizontalScroll = (headScroller, bodyScroller) => {
        let lock = false;

        const mirror = (source, target) => {
            if (lock) {
                return;
            }
            lock = true;
            target.scrollLeft = source.scrollLeft;
            lock = false;
        };

        headScroller.addEventListener('scroll', () => mirror(headScroller, bodyScroller), { passive: true });
        bodyScroller.addEventListener('scroll', () => mirror(bodyScroller, headScroller), { passive: true });
    };

    const headScroller = board.querySelector('.contacts-board__h-scroll--head');
    const bodyScroller = board.querySelector('.contacts-board__h-scroll--body');
    if (headScroller && bodyScroller) {
        syncHorizontalScroll(headScroller, bodyScroller);
    }

    let dragScrollFrame = 0;
    let dragScrollVelocity = 0;

    const stopPipelineDragScroll = () => {
        dragScrollVelocity = 0;
        if (dragScrollFrame) {
            window.cancelAnimationFrame(dragScrollFrame);
            dragScrollFrame = 0;
        }
    };

    const stepPipelineDragScroll = () => {
        if (!(bodyScroller instanceof HTMLElement) || dragScrollVelocity === 0) {
            dragScrollFrame = 0;
            return;
        }
        bodyScroller.scrollLeft += dragScrollVelocity;
        dragScrollFrame = window.requestAnimationFrame(stepPipelineDragScroll);
    };

    const updatePipelineDragScrollFromPointer = (clientX) => {
        if (!(bodyScroller instanceof HTMLElement) || !draggedCard) {
            stopPipelineDragScroll();
            return;
        }

        const rect = bodyScroller.getBoundingClientRect();
        const edge = 80;
        const maxSpeed = 22;
        let velocity = 0;

        if (clientX < rect.left + edge) {
            const intensity = (rect.left + edge - clientX) / edge;
            velocity = -maxSpeed * Math.min(1, Math.max(0, intensity));
        } else if (clientX > rect.right - edge) {
            const intensity = (clientX - (rect.right - edge)) / edge;
            velocity = maxSpeed * Math.min(1, Math.max(0, intensity));
        }

        dragScrollVelocity = velocity;
        if (velocity !== 0 && !dragScrollFrame) {
            dragScrollFrame = window.requestAnimationFrame(stepPipelineDragScroll);
        }
        if (velocity === 0) {
            stopPipelineDragScroll();
        }
    };

    const onPipelineDragOver = (event) => {
        if (!draggedCard) {
            return;
        }
        updatePipelineDragScrollFromPointer(event.clientX);
    };

    const onWheelDuringCardDrag = (event) => {
        if (!draggedCard || !(bodyScroller instanceof HTMLElement)) {
            return;
        }

        let delta = event.deltaX;
        if (delta === 0 && event.shiftKey && event.deltaY !== 0) {
            delta = event.deltaY;
        }
        if (delta === 0) {
            return;
        }

        event.preventDefault();
        bodyScroller.scrollLeft += delta;
    };

    const enablePipelineDragScrollAssist = () => {
        document.addEventListener('dragover', onPipelineDragOver);
        bodyScroller?.addEventListener('wheel', onWheelDuringCardDrag, { passive: false });
        headScroller?.addEventListener('wheel', onWheelDuringCardDrag, { passive: false });
    };

    const disablePipelineDragScrollAssist = () => {
        document.removeEventListener('dragover', onPipelineDragOver);
        bodyScroller?.removeEventListener('wheel', onWheelDuringCardDrag);
        headScroller?.removeEventListener('wheel', onWheelDuringCardDrag);
        stopPipelineDragScroll();
    };

    const initFloatingTooltips = (root) => {
        let floatingTooltip = document.querySelector('.crm-floating-tooltip');
        if (!floatingTooltip) {
            floatingTooltip = document.createElement('div');
            floatingTooltip.className = 'crm-floating-tooltip';
            floatingTooltip.hidden = true;
            floatingTooltip.setAttribute('role', 'tooltip');
            document.body.appendChild(floatingTooltip);
        }

        let activeEl = null;

        const hide = () => {
            floatingTooltip.hidden = true;
            activeEl = null;
        };

        const show = (el) => {
            const text = el.dataset.tooltip;
            if (!text) {
                hide();
                return;
            }

            activeEl = el;
            floatingTooltip.textContent = text;
            floatingTooltip.hidden = false;

            const rect = el.getBoundingClientRect();
            floatingTooltip.style.left = `${rect.left + rect.width / 2}px`;
            floatingTooltip.style.top = `${rect.top}px`;

            requestAnimationFrame(() => {
                const tipRect = floatingTooltip.getBoundingClientRect();
                let left = rect.left + rect.width / 2;

                if (tipRect.left < 8) {
                    left += 8 - tipRect.left;
                }
                if (tipRect.right > window.innerWidth - 8) {
                    left -= tipRect.right - (window.innerWidth - 8);
                }

                floatingTooltip.style.left = `${left}px`;
            });
        };

        root.addEventListener('mouseover', (event) => {
            if (!(event.target instanceof Element)) {
                return;
            }

            const el = event.target.closest('.crm-tooltip');
            if (!(el instanceof HTMLElement)) {
                return;
            }

            if (event.relatedTarget instanceof Node && el.contains(event.relatedTarget)) {
                return;
            }

            show(el);
        });

        root.addEventListener('mouseout', (event) => {
            if (!(event.target instanceof Element) || activeEl === null) {
                return;
            }

            const el = event.target.closest('.crm-tooltip');
            if (el !== activeEl) {
                return;
            }

            if (event.relatedTarget instanceof Node && activeEl.contains(event.relatedTarget)) {
                return;
            }

            hide();
        });

        root.addEventListener('focusin', (event) => {
            const el = event.target instanceof Element ? event.target.closest('.crm-tooltip') : null;
            if (el instanceof HTMLElement) {
                show(el);
            }
        });

        root.addEventListener('focusout', (event) => {
            if (activeEl === null) {
                return;
            }
            if (event.target === activeEl || activeEl.contains(event.target)) {
                hide();
            }
        });

        [headScroller, bodyScroller].forEach((scroller) => {
            scroller?.addEventListener('scroll', hide, { passive: true });
        });
        window.addEventListener('scroll', hide, { passive: true });
        window.addEventListener('resize', hide);
    };

    initFloatingTooltips(crmPageRoot);

    const getColumnLazyTotal = (list) => {
        if (!(list instanceof HTMLElement)) {
            return 0;
        }
        if (list.dataset.lazyTotal !== undefined && list.dataset.lazyTotal !== '') {
            const total = parseInt(list.dataset.lazyTotal, 10);
            if (!Number.isNaN(total)) {
                return total;
            }
        }
        return list.querySelectorAll('.contacts-board__card').length;
    };

    const bumpColumnLazyTotal = (list, delta) => {
        if (!(list instanceof HTMLElement)) {
            return;
        }
        const next = Math.max(0, getColumnLazyTotal(list) + delta);
        list.dataset.lazyTotal = String(next);
        updateColumnBadge(list);
    };

    const updateColumnBadge = (list) => {
        const stage = list.dataset.stage;
        const badge = stage
            ? board.querySelector(`.contacts-board__column-badge[data-stage="${CSS.escape(stage)}"]`)
            : null;
        const total = getColumnLazyTotal(list);
        const cards = list.querySelectorAll('.contacts-board__card');
        if (badge) {
            badge.textContent = String(total);
        }

        let emptyState = list.querySelector('.contacts-board__empty');
        if (total === 0 && cards.length === 0 && !emptyState) {
            emptyState = document.createElement('li');
            emptyState.className = 'contacts-board__empty';
            emptyState.textContent = board.dataset.emptyLabel || 'Aucun contact';
            list.appendChild(emptyState);
        } else if ((cards.length > 0 || total > 0) && emptyState) {
            emptyState.remove();
        }
    };

    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const snapshotCardTops = (list) => {
        const tops = new Map();
        list.querySelectorAll('.contacts-board__card').forEach((card) => {
            tops.set(card, card.getBoundingClientRect().top);
        });
        return tops;
    };

    const insertCardAtTop = (list, card) => {
        const firstCard = list.querySelector('.contacts-board__card');
        const emptyState = list.querySelector('.contacts-board__empty');

        if (firstCard && firstCard !== card) {
            list.insertBefore(card, firstCard);
            return;
        }
        if (emptyState) {
            list.insertBefore(card, emptyState);
            return;
        }
        list.appendChild(card);
    };

    const playReflowAnimation = (list, topsBefore) => {
        if (prefersReducedMotion) {
            return;
        }

        list.querySelectorAll('.contacts-board__card').forEach((card) => {
            const prevTop = topsBefore.get(card);
            if (prevTop === undefined) {
                return;
            }

            const deltaY = prevTop - card.getBoundingClientRect().top;
            if (Math.abs(deltaY) < 1) {
                return;
            }

            card.style.transition = 'none';
            card.style.transform = `translateY(${deltaY}px)`;

            requestAnimationFrame(() => {
                requestAnimationFrame(() => {
                    card.style.transition = 'transform 0.28s cubic-bezier(0.25, 0.8, 0.25, 1)';
                    card.style.transform = '';

                    const onEnd = (event) => {
                        if (event.propertyName !== 'transform') {
                            return;
                        }
                        card.style.transition = '';
                        card.style.transform = '';
                        card.removeEventListener('transitionend', onEnd);
                    };
                    card.addEventListener('transitionend', onEnd);
                });
            });
        });
    };

    const markCardLanded = (card) => {
        if (prefersReducedMotion) {
            return;
        }

        card.classList.add('contacts-board__card--landed');
        card.addEventListener(
            'animationend',
            () => card.classList.remove('contacts-board__card--landed'),
            { once: true },
        );
    };

    let boardRevision = Number.parseInt(board.dataset.boardRevision || '0', 10) || 0;
    let syncInFlight = false;

    const adoptRevision = (revision) => {
        const next = Number(revision);
        if (!Number.isNaN(next)) {
            boardRevision = next;
            board.dataset.boardRevision = String(next);
        }
    };

    const appendCrmRequestField = (body, key, value) => {
        if (value instanceof File) {
            body.append(key, value);
            return;
        }
        if (
            key === 'custom_fields'
            && value !== null
            && typeof value === 'object'
            && !Array.isArray(value)
        ) {
            body.append('custom_fields', JSON.stringify(value));
            return;
        }
        body.append(key, value === undefined || value === null ? '' : String(value));
    };

    const crmRequest = async (action, params = {}) => {
        const body = new FormData();
        body.append('action', action);
        body.append('nonce', ParamsData.harmony_contact_nonce);
        Object.entries(params).forEach(([key, value]) => {
            appendCrmRequestField(body, key, value);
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
            if (response.status === 413) {
                throw new Error(
                    'Fichier trop volumineux pour le serveur. Réduisez l’export Gmail ou augmentez la limite d’upload (nginx / PHP).',
                );
            }
            if (response.status === 403 || response.status === 401) {
                throw new Error('Session expirée ou accès refusé. Rechargez la page et réessayez.');
            }
            if (response.status >= 502) {
                throw new Error(
                    'Le serveur a mis trop de temps ou est indisponible. L’import par lots devrait limiter ce cas — réessayez.',
                );
            }
            const compact = raw.replace(/\s+/g, ' ').trim();
            if (compact.startsWith('<')) {
                throw new Error(
                    'Le serveur a renvoyé une page HTML au lieu d’une réponse JSON (souvent erreur PHP, 413 ou timeout). Consultez les logs serveur.',
                );
            }
            throw new Error('Réponse serveur invalide.');
        }

        if (!payload.success) {
            throw new Error(payload.data?.message || 'request_failed');
        }

        if (payload.data?.revision !== undefined) {
            adoptRevision(payload.data.revision);
        }

        return payload.data;
    };

    const boardColumnPageSize = () => {
        const size = parseInt(board.dataset.columnPageSize || '40', 10);
        return Number.isNaN(size) ? 40 : Math.max(1, Math.min(80, size));
    };

    const boardLazySyncEnabled = () => board.dataset.lazySync === '1';

    const getColumnLazySentinel = (list) => (
        list instanceof HTMLElement
            ? list.querySelector('[data-column-lazy-sentinel]')
            : null
    );

    const LAZY_SPINNER_SVG = '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-dasharray="14 42" /></svg>';

    const ensureLazySentinelMarkup = (sentinel) => {
        if (!(sentinel instanceof HTMLElement)) {
            return;
        }
        if (sentinel.querySelector('[data-column-lazy-load]')) {
            return;
        }
        sentinel.innerHTML = `
            <div class="contacts-board__lazy-load" data-column-lazy-load hidden>
                <span class="contacts-board__lazy-spinner">${LAZY_SPINNER_SVG}</span>
                <span class="contacts-board__lazy-label" data-column-lazy-label></span>
            </div>
        `;
    };

    const setColumnLazyLoading = (list, loading) => {
        const sentinel = getColumnLazySentinel(list);
        if (!(sentinel instanceof HTMLElement)) {
            return;
        }

        ensureLazySentinelMarkup(sentinel);
        const panel = sentinel.querySelector('[data-column-lazy-load]');
        const label = sentinel.querySelector('[data-column-lazy-label]');

        if (loading) {
            if (label instanceof HTMLElement) {
                label.textContent = board.dataset.lazyLoadingLabel || 'Chargement…';
            }
            if (panel instanceof HTMLElement) {
                panel.hidden = false;
            }
            sentinel.classList.add('contacts-board__lazy-sentinel--loading');
            sentinel.removeAttribute('aria-hidden');
            sentinel.setAttribute('role', 'status');
        } else {
            if (panel instanceof HTMLElement) {
                panel.hidden = true;
            }
            sentinel.classList.remove('contacts-board__lazy-sentinel--loading');
            sentinel.setAttribute('aria-hidden', 'true');
            sentinel.removeAttribute('role');
        }
    };

    const syncColumnLazySentinel = (list) => {
        if (!(list instanceof HTMLElement)) {
            return;
        }

        const offset = parseInt(list.dataset.lazyOffset || '0', 10);
        const total = getColumnLazyTotal(list);
        const hasMore = !Number.isNaN(offset) && offset < total;
        let sentinel = getColumnLazySentinel(list);

        if (!hasMore) {
            sentinel?.remove();
            return;
        }

        if (!sentinel) {
            sentinel = document.createElement('li');
            sentinel.className = 'contacts-board__lazy-sentinel';
            sentinel.dataset.columnLazySentinel = 'true';
            sentinel.setAttribute('aria-hidden', 'true');
            ensureLazySentinelMarkup(sentinel);
            list.append(sentinel);
        }

        sentinel.hidden = false;
        list.append(sentinel);
    };

    const appendContactsToList = (list, contacts) => {
        if (!(list instanceof HTMLElement) || !Array.isArray(contacts)) {
            return;
        }

        const sentinel = getColumnLazySentinel(list);
        const emptyState = list.querySelector('.contacts-board__empty');
        emptyState?.remove();

        contacts.forEach((contact) => {
            if (!contact?.id) {
                return;
            }
            let card = findContactCard(contact.id);
            if (!(card instanceof HTMLElement)) {
                card = createContactCard(contact);
            } else {
                updateContactCardContent(card, contact);
                card.dataset.stage = contact.stage;
            }
            if (sentinel instanceof HTMLElement) {
                list.insertBefore(card, sentinel);
            } else {
                list.append(card);
            }
        });

        ensureAllCardsDraggable();
    };

    const loadMoreColumnContacts = async (list) => {
        if (!(list instanceof HTMLElement) || list.dataset.lazyLoading === '1') {
            return;
        }

        const stage = list.dataset.stage;
        if (!stage) {
            return;
        }

        const offset = parseInt(list.dataset.lazyOffset || '0', 10);
        const total = getColumnLazyTotal(list);
        if (Number.isNaN(offset) || offset >= total) {
            syncColumnLazySentinel(list);
            return;
        }

        list.dataset.lazyLoading = '1';
        setColumnLazyLoading(list, true);

        try {
            const data = await crmRequest(pipelineApi.columnChunk, {
                stage,
                offset: String(offset),
                limit: String(boardColumnPageSize()),
            });

            const chunk = pickBoardEntityList(data);
            appendContactsToList(list, chunk);

            const nextOffset = typeof data.next_offset === 'number'
                ? data.next_offset
                : offset + chunk.length;
            list.dataset.lazyOffset = String(nextOffset);

            if (typeof data.stage_total === 'number') {
                list.dataset.lazyTotal = String(data.stage_total);
            }

            updateColumnBadge(list);
            syncColumnLazySentinel(list);
        } catch {
            // réessai au prochain scroll
        } finally {
            list.dataset.lazyLoading = '0';
            setColumnLazyLoading(list, false);
        }
    };

    const reloadColumnFirstPage = async (stage) => {
        const list = board.querySelector(`.contacts-board__cards[data-stage="${CSS.escape(stage)}"]`);
        if (!(list instanceof HTMLElement)) {
            return;
        }

        list.dataset.lazyLoading = '1';
        list.querySelectorAll('.contacts-board__card').forEach((card) => card.remove());
        list.querySelector('.contacts-board__empty')?.remove();

        try {
            const data = await crmRequest(pipelineApi.columnChunk, {
                stage,
                offset: '0',
                limit: String(boardColumnPageSize()),
            });

            const chunk = pickBoardEntityList(data);
            appendContactsToList(list, chunk);
            list.dataset.lazyOffset = String(chunk.length);
            if (typeof data.stage_total === 'number') {
                list.dataset.lazyTotal = String(data.stage_total);
            } else {
                list.dataset.lazyTotal = String(chunk.length);
            }

            if (chunk.length === 0) {
                const empty = document.createElement('li');
                empty.className = 'contacts-board__empty';
                empty.textContent = board.dataset.emptyLabel || 'Aucun contact';
                list.append(empty);
            }

            updateColumnBadge(list);
            syncColumnLazySentinel(list);
        } catch {
            // laisser la colonne vide ; prochain poll réessaiera
        } finally {
            list.dataset.lazyLoading = '0';
        }
    };

    const columnLazyObservers = new WeakMap();

    const observeColumnLazyList = (list) => {
        if (!(list instanceof HTMLElement) || columnLazyObservers.has(list)) {
            return;
        }

        syncColumnLazySentinel(list);
        const sentinel = getColumnLazySentinel(list);
        if (!(sentinel instanceof HTMLElement)) {
            return;
        }

        const observer = new IntersectionObserver(
            (entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        loadMoreColumnContacts(list);
                    }
                });
            },
            {
                root: null,
                rootMargin: '320px 0px',
                threshold: 0,
            },
        );

        observer.observe(sentinel);
        columnLazyObservers.set(list, observer);
    };

    const initColumnLazyLoad = () => {
        board.querySelectorAll('.contacts-board__cards[data-stage]').forEach((list) => {
            if (!(list instanceof HTMLElement)) {
                return;
            }
            updateColumnBadge(list);
            syncColumnLazySentinel(list);
            observeColumnLazyList(list);
        });
    };

    const persistStage = async (contactId, stage) => {
        const id = String(contactId || '').trim();
        if (id === '') {
            return;
        }

        await crmRequest(pipelineApi.updateStage, {
            [entityIdParam]: id,
            stage,
        });
    };

    const bindCardDrag = (card) => {
        if (!(card instanceof HTMLElement) || card.dataset.dragBound === 'true') {
            return;
        }
        card.dataset.dragBound = 'true';
        card.setAttribute('draggable', 'true');

        card.addEventListener('dragstart', (event) => {
            blockCardClick = true;
            draggedCard = card;
            sourceList = card.closest('.contacts-board__cards');
            card.classList.add('contacts-board__card--dragging');
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', card.dataset.contactId || '');
            enablePipelineDragScrollAssist();
        });

        card.addEventListener('dragend', () => {
            disablePipelineDragScrollAssist();
            clearDragoverStates();
            draggedCard = null;
            sourceList = null;
            releasePageAfterDrag();
            window.setTimeout(() => {
                blockCardClick = false;
            }, 200);
        });
    };

    const ensureAllCardsDraggable = () => {
        board.querySelectorAll('.contacts-board__card').forEach(bindCardDrag);
    };

    board.addEventListener('pointerdown', (event) => {
        if (event.target instanceof Element && event.target.closest('.contacts-board__card')) {
            pointerOnCard = true;
        }
    }, true);

    board.addEventListener('pointerup', () => {
        pointerOnCard = false;
    }, true);

    board.addEventListener('pointercancel', () => {
        pointerOnCard = false;
    }, true);

    const bindCardsList = (list) => {
        if (list.dataset.bound === 'true') {
            return;
        }
        list.dataset.bound = 'true';

        list.addEventListener('dragover', (event) => {
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
            list.classList.add('contacts-board__cards--dragover');
        });

        list.addEventListener('dragleave', (event) => {
            if (event.relatedTarget instanceof Node && list.contains(event.relatedTarget)) {
                return;
            }
            list.classList.remove('contacts-board__cards--dragover');
        });

        list.addEventListener('drop', async (event) => {
            event.preventDefault();
            list.classList.remove('contacts-board__cards--dragover');

            if (!draggedCard || !sourceList) {
                return;
            }

            const stage = list.dataset.stage;
            const contactId = draggedCard.dataset.contactId;

            if (!stage || list === sourceList) {
                return;
            }

            const previousParent = sourceList;
            const topsTargetBefore = snapshotCardTops(list);
            const topsSourceBefore = snapshotCardTops(sourceList);

            insertCardAtTop(list, draggedCard);
            draggedCard.dataset.stage = stage;
            playReflowAnimation(list, topsTargetBefore);
            if (sourceList !== list) {
                playReflowAnimation(sourceList, topsSourceBefore);
            }
            markCardLanded(draggedCard);

            const movedBetweenColumns = sourceList !== list;
            if (movedBetweenColumns) {
                bumpColumnLazyTotal(sourceList, -1);
                bumpColumnLazyTotal(list, 1);
            } else {
                updateColumnBadge(sourceList);
                updateColumnBadge(list);
            }

            try {
                await persistStage(contactId, stage);
                if (isProjectArchiveStage(stage) && !showArchivedProjects) {
                    removeContactFromBoard(contactId);
                    const match = crmPageRoot.querySelector('[data-projects-archived-count]');
                    if (match instanceof HTMLElement) {
                        const prev = parseInt(match.textContent.trim(), 10);
                        updateArchivedProjectsCountBadge((Number.isFinite(prev) ? prev : 0) + 1);
                    }
                } else if (isProjectBoard && isProjectArchiveStage(stage) && showArchivedProjects) {
                    updateColumnBadge(list);
                }
            } catch (error) {
                previousParent.appendChild(draggedCard);
                draggedCard.dataset.stage = previousParent.dataset.stage || '';
                if (movedBetweenColumns) {
                    bumpColumnLazyTotal(sourceList, 1);
                    bumpColumnLazyTotal(list, -1);
                } else {
                    updateColumnBadge(list);
                    updateColumnBadge(previousParent);
                }
            }
        });

        list.querySelectorAll('.contacts-board__card').forEach(bindCardDrag);
    };

    const bindRenameInput = (input) => {
        if (!(input instanceof HTMLInputElement) || input.dataset.renameBound === 'true') {
            return;
        }
        input.dataset.renameBound = 'true';
        input.dataset.initialLabel = input.value.trim();

        const saveLabel = async () => {
            const label = input.value.trim();
            const previous = input.dataset.initialLabel || '';

            if (label === '' || label === previous) {
                input.value = previous;
                return;
            }

            input.disabled = true;
            try {
                const data = await crmRequest(pipelineApi.renameStage, {
                    stage: input.dataset.stage || '',
                    label,
                });
                input.dataset.initialLabel = data.label || label;
                input.value = input.dataset.initialLabel;
            } catch (error) {
                input.value = previous;
            } finally {
                input.disabled = false;
            }
        };

        input.addEventListener('blur', saveLabel);
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                input.blur();
            }
            if (event.key === 'Escape') {
                input.value = input.dataset.initialLabel || input.value;
                input.blur();
            }
        });
        input.addEventListener('mousedown', (event) => {
            event.stopPropagation();
        });
    };

    const applyFormat = (template, label, count = 0) => {
        const values = [label, String(count)];
        let index = 0;

        return template.replace(/%[sd]/g, () => values[index++] ?? '');
    };

    const getColumnLabel = (stage) => {
        const input = board.querySelector(
            `.contacts-board__column-title-input[data-stage="${CSS.escape(stage)}"]`,
        );
        return input instanceof HTMLInputElement ? input.value.trim() : stage;
    };

    const getColumnContactCount = (stage) => {
        const list = board.querySelector(`.contacts-board__cards[data-stage="${CSS.escape(stage)}"]`);
        if (!(list instanceof HTMLElement)) {
            return 0;
        }
        return getColumnLazyTotal(list);
    };

    const deleteModal = board.nextElementSibling?.matches('[data-pipeline-delete-modal]')
        ? board.nextElementSibling
        : document.querySelector('[data-pipeline-delete-modal]');
    const contactDetailModal = document.querySelector('[data-contact-detail-modal]');
    const contactForm = contactDetailModal?.querySelector('[data-contact-detail-form]');
    const contactStageSelect = contactDetailModal?.querySelector('[data-contact-detail-stage]');
    const contactDemoNotice = contactDetailModal?.querySelector('[data-contact-demo-notice]');
    const contactFeedback = contactDetailModal?.querySelector('[data-contact-detail-feedback]');
    const contactSaveBtn = contactDetailModal?.querySelector('[data-contact-detail-save]');
    const contactDeleteBtn = contactDetailModal?.querySelector('[data-contact-delete]');
    const projectArchiveBtn = contactDetailModal?.querySelector('[data-project-archive]');
    const projectUnarchiveBtn = contactDetailModal?.querySelector('[data-project-unarchive]');
    const showArchivedCheckbox = crmPageRoot.querySelector('[data-projects-show-archived]');
    const contactHiddenId = contactDetailModal?.querySelector('[data-contact-detail-id]');
    const contactDeleteModal = document.querySelector('[data-contact-delete-modal]');
    const contactTabsRoot = contactDetailModal?.querySelector('[data-contact-tabs]');
    const mailExchangesList = contactDetailModal?.querySelector('[data-contact-mail-exchanges-list]');
    const contactFinancesStatus = contactDetailModal?.querySelector('[data-contact-finances-status]');
    const contactFinancesLists = contactDetailModal?.querySelector('[data-contact-finances-lists]');
    const contactFinancesEmpty = contactDetailModal?.querySelector('[data-contact-finances-empty]');
    const projectFinanceAttach = contactDetailModal?.querySelector('[data-project-finance-attach]');
    const projectFinanceLinkSearch = contactDetailModal?.querySelector('[data-project-finance-link-search]');
    const projectFinanceLinkEmpty = contactDetailModal?.querySelector('[data-project-finance-link-empty]');
    const canViewFinances = Boolean(ParamsData?.can_view_finances);
    const canEditCrm = ParamsData?.access_mode !== 'read_only';
    let projectFinanceLinkTimer = null;
    const mailExchangesEmpty = contactDetailModal?.querySelector('[data-contact-mail-exchanges-empty]');
    const mailExchangesStatus = contactDetailModal?.querySelector('[data-contact-mail-exchanges-status]');
    const contactHeroName = contactDetailModal?.querySelector('[data-contact-hero-name]');
    const contactHeroAvatar = contactDetailModal?.querySelector('[data-contact-detail-avatar]');
    const contactHeroJob = contactDetailModal?.querySelector('[data-contact-hero-job]');
    const contactHeroCompany = contactDetailModal?.querySelector('[data-contact-hero-company]');
    const contactHeroRoleSep = contactDetailModal?.querySelector('[data-contact-hero-role-sep]');
    const contactHeroStage = contactDetailModal?.querySelector('[data-contact-hero-stage]');
    const contactHeroPriority = contactDetailModal?.querySelector('[data-contact-hero-priority]');
    const contactHeroUpdated = contactDetailModal?.querySelector('[data-contact-detail-updated]');
    const contactHeroEmailLink = contactDetailModal?.querySelector('[data-contact-hero-email-link]');
    const contactHeroPhoneLink = contactDetailModal?.querySelector('[data-contact-hero-phone-link]');
    const contactHeroMobileLink = contactDetailModal?.querySelector('[data-contact-hero-mobile-link]');
    const contactProfileFieldNames = [
        'job_title',
        'mobile',
        'linkedin',
        'website',
        'address_line',
        'postal_code',
        'city',
        'country',
        'industry',
        'source',
        'priority',
        'deal_value',
    ];
    const contactTasksList = contactDetailModal?.querySelector('[data-contact-tasks-list]');
    const contactTasksEmpty = contactDetailModal?.querySelector('[data-contact-tasks-empty]');
    const contactTaskAdd = contactDetailModal?.querySelector('[data-contact-task-add]');
    const contactTaskTemplate = contactDetailModal?.querySelector('[data-contact-task-template]');
    let cachedAssignableUsers = [];
    const modalText = deleteModal?.querySelector('[data-modal-text]');
    const modalConfirm = deleteModal?.querySelector('[data-modal-confirm]');
    let pendingDeleteStage = null;
    let lastModalFocus = null;
    let lastContactModalFocus = null;
    let contactLoadToken = 0;
    let contactFeedbackTimer = null;
    let mailExchangesLoadToken = 0;
    let mailExchangesLoadedForId = '';
    let contactFinancesLoadToken = 0;
    let contactFinancesLoadedForId = '';
    let cachedFinanceOverviewTotals = {
        quotesCount: 0,
        quotesHtLabel: '',
        invoicesCount: 0,
        invoicesTtcLabel: '',
    };

    const customFieldDeleteModal = crmPageRoot.querySelector('[data-contact-custom-field-delete-modal]');
    const customFieldsManageModal = crmPageRoot.querySelector('[data-contact-custom-fields-manage-modal]');
    const customFieldsManageOpen = crmPageRoot.querySelector('[data-contact-custom-fields-manage-open]');
    const customFieldApi = {
        saveDef: isProjectBoard ? 'harmony_save_project_custom_field_def' : 'harmony_save_contact_custom_field_def',
        deleteDef: isProjectBoard ? 'harmony_delete_project_custom_field_def' : 'harmony_delete_contact_custom_field_def',
        uploadFile: isProjectBoard ? 'harmony_upload_project_custom_field_file' : 'harmony_upload_contact_custom_field_file',
    };
    const customFieldsEntityLabel = isProjectBoard ? 'projet' : 'contact';
    const mboxImportModal = document.querySelector('[data-contact-mbox-import-modal]');
    const mboxImportOpen = document.querySelector('[data-contact-mbox-import-open]');
    const mboxImportForm = mboxImportModal?.querySelector('[data-contact-mbox-import-form]');
    const mboxImportFeedback = mboxImportModal?.querySelector('[data-contact-mbox-import-feedback]');
    const mboxImportSubmit = mboxImportModal?.querySelector('[data-contact-mbox-import-submit]');
    const canManageCustomFields = board.dataset.customFieldsAdmin === '1';
    let pendingCustomFieldDeleteId = null;
    let selectedCustomFieldManageId = null;
    let customFieldsManageFeedbackTimer = null;

    let customFieldTabLabels = {};
    let customFieldTypeLabels = {};
    try {
        customFieldTabLabels = JSON.parse(board.dataset.customFieldTabLabels || '{}');
        customFieldTypeLabels = JSON.parse(board.dataset.customFieldTypeLabels || '{}');
    } catch {
        customFieldTabLabels = {};
        customFieldTypeLabels = {};
    }

    const CRM_MODAL_TRANSITION_MS = 300;

    const crmModalMotionReduced = () => (
        typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );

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

    const syncModalBodyLock = () => {
        const open = (deleteModal instanceof HTMLElement && !deleteModal.hidden)
            || (contactDetailModal instanceof HTMLElement && !contactDetailModal.hidden)
            || (contactDeleteModal instanceof HTMLElement && !contactDeleteModal.hidden)
            || (customFieldDeleteModal instanceof HTMLElement && !customFieldDeleteModal.hidden)
            || (customFieldsManageModal instanceof HTMLElement && !customFieldsManageModal.hidden)
            || (mboxImportModal instanceof HTMLElement && !mboxImportModal.hidden);
        document.body.classList.toggle('crm-modal-open', open);
    };

    const setMboxImportFeedback = (message = '', variant = 'error') => {
        if (!(mboxImportFeedback instanceof HTMLElement)) {
            return;
        }
        if (!message) {
            mboxImportFeedback.hidden = true;
            mboxImportFeedback.textContent = '';
            mboxImportFeedback.classList.remove('contact-detail-modal__feedback--success');
            mboxImportFeedback.classList.remove('contact-detail-modal__feedback--muted');
            return;
        }
        mboxImportFeedback.hidden = false;
        mboxImportFeedback.textContent = message;
        mboxImportFeedback.classList.toggle('contact-detail-modal__feedback--success', variant === 'success');
        mboxImportFeedback.classList.toggle('contact-detail-modal__feedback--muted', variant === 'info');
    };

    const openMboxImportModal = () => {
        if (!(mboxImportModal instanceof HTMLElement)) {
            return;
        }
        setMboxImportFeedback();
        mboxImportForm?.reset();
        openCrmModal(mboxImportModal, {
            onOpened: () => mboxImportModal.querySelector('[data-contact-mbox-import-file]')?.focus(),
        });
    };

    const closeMboxImportModal = () => {
        if (!(mboxImportModal instanceof HTMLElement)) {
            return;
        }
        closeCrmModal(mboxImportModal, {
            onClosed: () => setMboxImportFeedback(),
        });
    };

    const closeDeleteModal = () => {
        if (!(deleteModal instanceof HTMLElement)) {
            return;
        }
        closeCrmModal(deleteModal, {
            onClosed: () => {
                pendingDeleteStage = null;
                if (modalConfirm instanceof HTMLButtonElement) {
                    modalConfirm.disabled = true;
                }
                if (lastModalFocus instanceof HTMLElement) {
                    lastModalFocus.focus();
                }
            },
        });
    };

    const openDeleteModal = (stage, trigger) => {
        if (!(deleteModal instanceof HTMLElement) || !(modalText instanceof HTMLElement)) {
            return;
        }

        const label = getColumnLabel(stage);
        const count = getColumnContactCount(stage);
        const emptyTemplate = board.dataset.deleteTextEmpty || 'Voulez-vous supprimer la colonne « %s » ?';
        const blockedTemplate = board.dataset.deleteTextBlocked
            || 'La colonne « %s » contient %d contact(s). Retirez tous les contacts avant de la supprimer.';

        pendingDeleteStage = stage;
        lastModalFocus = trigger instanceof HTMLElement ? trigger : null;
        modalText.textContent = count > 0
            ? applyFormat(blockedTemplate, label, count)
            : applyFormat(emptyTemplate, label);

        if (modalConfirm instanceof HTMLButtonElement) {
            modalConfirm.disabled = count > 0;
        }

        openCrmModal(deleteModal, {
            onOpened: () => deleteModal.querySelector('.crm-modal__btn--ghost')?.focus(),
        });
    };

    const CONTACT_FEEDBACK_ANIM_MS = 280;

    const resetFeedbackElement = (feedbackEl) => {
        feedbackEl.hidden = true;
        feedbackEl.textContent = '';
        feedbackEl.classList.remove(
            'contact-detail-modal__feedback--success',
            'contact-detail-modal__feedback--enter',
            'contact-detail-modal__feedback--exit',
        );
    };

    const hideFeedbackElement = (feedbackEl, { animateSuccess = false } = {}) => {
        if (!(feedbackEl instanceof HTMLElement) || feedbackEl.hidden) {
            return;
        }

        const isSuccess = feedbackEl.classList.contains('contact-detail-modal__feedback--success');
        if (!animateSuccess || !isSuccess || crmModalMotionReduced()) {
            resetFeedbackElement(feedbackEl);
            return;
        }

        feedbackEl.classList.remove('contact-detail-modal__feedback--enter');
        feedbackEl.classList.add('contact-detail-modal__feedback--exit');
        window.setTimeout(() => resetFeedbackElement(feedbackEl), CONTACT_FEEDBACK_ANIM_MS);
    };

    const showFeedbackElement = (feedbackEl, message, variant) => {
        feedbackEl.classList.remove('contact-detail-modal__feedback--exit');
        feedbackEl.hidden = false;
        feedbackEl.textContent = message;
        feedbackEl.classList.toggle('contact-detail-modal__feedback--success', variant === 'success');

        if (variant === 'success' && !crmModalMotionReduced()) {
            feedbackEl.classList.remove('contact-detail-modal__feedback--enter');
            requestAnimationFrame(() => {
                requestAnimationFrame(() => {
                    feedbackEl.classList.add('contact-detail-modal__feedback--enter');
                });
            });
        } else {
            feedbackEl.classList.remove('contact-detail-modal__feedback--enter');
        }
    };

    const setContactFeedback = (message = '', variant = 'error') => {
        if (contactFeedbackTimer !== null) {
            window.clearTimeout(contactFeedbackTimer);
            contactFeedbackTimer = null;
        }

        if (!(contactFeedback instanceof HTMLElement)) {
            return;
        }
        if (!message) {
            hideFeedbackElement(contactFeedback, { animateSuccess: true });
            return;
        }

        showFeedbackElement(contactFeedback, message, variant);

        if (variant === 'success') {
            contactFeedbackTimer = window.setTimeout(() => {
                contactFeedbackTimer = null;
                hideFeedbackElement(contactFeedback, { animateSuccess: true });
            }, 3000);
        }
    };

    const getActiveContactTab = () => {
        const active = contactDetailModal?.querySelector('[data-contact-tab].contact-tabs__tab--active');
        return active instanceof HTMLButtonElement
            ? (active.dataset.contactTab || 'overview')
            : 'overview';
    };

    const populateStageSelect = (stages, currentStage) => {
        if (!(contactStageSelect instanceof HTMLSelectElement)) {
            return;
        }
        contactStageSelect.replaceChildren();
        Object.entries(stages || {}).forEach(([slug, label]) => {
            if (
                isProjectBoard
                && !showArchivedProjects
                && isProjectArchiveStage(slug)
                && slug !== currentStage
            ) {
                return;
            }
            const option = document.createElement('option');
            option.value = slug;
            option.textContent = label;
            contactStageSelect.append(option);
        });
        contactStageSelect.value = currentStage || contactStageSelect.options[0]?.value || '';
    };

    const displayOrDash = (value) => {
        const text = String(value || '').trim();
        return text !== '' ? text : '—';
    };

    const contactInitialsFromName = (name) => {
        const parts = String(name || '').trim().split(/\s+/).filter(Boolean).slice(0, 2);
        const initials = parts.map((part) => part.charAt(0).toUpperCase()).join('');
        return initials || '?';
    };

    const formatOverviewDate = (isoDate) => (0,_utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_0__.formatDateFr)(isoDate, { style: 'short' });

    const buildAddressDisplay = () => {
        if (!(contactForm instanceof HTMLFormElement)) {
            return '';
        }
        const line = contactForm.querySelector('[name="address_line"]');
        const postal = contactForm.querySelector('[name="postal_code"]');
        const city = contactForm.querySelector('[name="city"]');
        const country = contactForm.querySelector('[name="country"]');
        const parts = [];
        if (line instanceof HTMLInputElement && line.value.trim()) {
            parts.push(line.value.trim());
        }
        const cityLine = [
            postal instanceof HTMLInputElement ? postal.value.trim() : '',
            city instanceof HTMLInputElement ? city.value.trim() : '',
        ].filter(Boolean).join(' ');
        if (cityLine) {
            parts.push(cityLine);
        }
        if (country instanceof HTMLInputElement && country.value.trim()) {
            parts.push(country.value.trim());
        }
        return parts.join(', ');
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

    const setFinanceOverviewTotalsFromContact = (contact) => {
        cachedFinanceOverviewTotals = {
            quotesCount: Math.max(0, Number(contact?.quotes_count) || 0),
            quotesHtLabel: String(contact?.quotes_total_ht_label || '').trim(),
            invoicesCount: Math.max(0, Number(contact?.invoices_count) || 0),
            invoicesTtcLabel: String(contact?.invoices_total_ttc_label || '').trim(),
        };
    };

    const syncProjectOverviewBudget = () => {
        if (!isProjectBoard || !canViewFinances || !(contactDetailModal instanceof HTMLElement)) {
            return;
        }
        const overviewBudget = contactDetailModal.querySelector('[data-contact-overview-budget]');
        const overviewBudgetMeta = contactDetailModal.querySelector('[data-contact-overview-budget-meta]');
        const dealInput = contactForm?.querySelector('[name="deal_value"]');
        const dealDisplay = displayOrDash(
            dealInput instanceof HTMLInputElement ? dealInput.value : '',
        );
        const { quotesCount, quotesHtLabel } = cachedFinanceOverviewTotals;

        if (overviewBudget instanceof HTMLElement) {
            if (quotesCount > 0 && quotesHtLabel) {
                overviewBudget.textContent = quotesHtLabel;
            } else {
                overviewBudget.textContent = dealDisplay;
            }
        }
        if (overviewBudgetMeta instanceof HTMLElement) {
            if (quotesCount > 0) {
                overviewBudgetMeta.textContent = quotesCount === 1
                    ? 'Total HT des devis rattachés · 1 devis'
                    : `Total HT des devis rattachés · ${quotesCount} devis`;
            } else {
                overviewBudgetMeta.textContent = 'Comme dans l’onglet Détails';
            }
        }
    };

    const applyFinanceOverviewToDom = () => {
        if (!canViewFinances || !(contactDetailModal instanceof HTMLElement)) {
            return;
        }
        const overviewInvoicesTotal = contactDetailModal.querySelector('[data-contact-overview-invoices-total]');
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
        syncProjectOverviewBudget();
    };

    const resetContactFinancesPanel = () => {
        contactFinancesLoadedForId = '';
        cachedFinanceOverviewTotals = {
            quotesCount: 0,
            quotesHtLabel: '',
            invoicesCount: 0,
            invoicesTtcLabel: '',
        };
        applyFinanceOverviewToDom();
        if (contactFinancesLists instanceof HTMLElement) {
            contactFinancesLists.hidden = true;
            contactFinancesLists.innerHTML = '';
        }
        if (contactFinancesEmpty instanceof HTMLElement) {
            contactFinancesEmpty.hidden = true;
        }
        if (contactFinancesStatus instanceof HTMLElement) {
            contactFinancesStatus.hidden = true;
            contactFinancesStatus.textContent = '';
        }
        if (projectFinanceLinkSearch instanceof HTMLInputElement) {
            projectFinanceLinkSearch.value = '';
        }
        closeProjectFinancePickerList(projectFinanceLinkSearch);
        if (projectFinanceLinkEmpty instanceof HTMLElement) {
            projectFinanceLinkEmpty.hidden = true;
        }
    };

    const projectFinanceDocMetaParts = (doc, kind) => {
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

    const renderFinanceEmbedDocRow = (doc, kind, { showDetach = false } = {}) => {
        const kindLabel = kind === 'quote' ? 'Devis' : 'Facture';
        const kindModifier = kind === 'quote' ? 'quote' : 'invoice';
        const metaParts = projectFinanceDocMetaParts(doc, kind);
        const title = String(doc.title || '').trim();
        const metaHtml = metaParts.length
            ? `<p class="finances-embed__doc-meta">${metaParts.map((part) => escapeHtml(part)).join('<span class="finances-embed__doc-sep" aria-hidden="true">·</span>')}</p>`
            : '';
        const titleHtml = title !== ''
            ? `<p class="finances-embed__doc-title">${escapeHtml(title)}</p>`
            : '';
        const detachHtml = showDetach
            ? `<button type="button" class="finances-embed__doc-detach crm-modal__btn crm-modal__btn--ghost" data-project-finance-unlink>
                Détacher
            </button>`
            : '';
        const detailUrl = buildFinanceDocumentDetailUrl(doc.id);
        const reference = escapeHtml(doc.reference || '—');
        const refHtml = detailUrl
            ? `<a class="finances-embed__doc-ref finances-embed__doc-link" href="${escapeHtml(detailUrl)}">${reference}</a>`
            : `<span class="finances-embed__doc-ref">${reference}</span>`;

        return `<li class="finances-embed__doc${showDetach ? '' : ' finances-embed__doc--readonly'}" data-finance-doc-id="${escapeHtml(String(doc.id))}">
            <div class="finances-embed__doc-body">
                <div class="finances-embed__doc-head">
                    <span class="finances-embed__doc-kind finances-embed__doc-kind--${kindModifier}">${kindLabel}</span>
                    ${refHtml}
                </div>
                ${titleHtml}
                ${metaHtml}
            </div>
            ${detachHtml}
        </li>`;
    };

    const renderFinancesEmbedLists = (quotes, invoices, { showDetach = false } = {}) => {
        if (!(contactFinancesLists instanceof HTMLElement)) {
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
                <ul class="finances-embed__docs">${rows.map((doc) => renderFinanceEmbedDocRow(doc, kind, { showDetach })).join('')}</ul>
            </section>`;
        };
        const qHtml = section('Devis', quotes || [], 'quote');
        const iHtml = section('Factures', invoices || [], 'invoice');
        contactFinancesLists.innerHTML = qHtml + iHtml;
        const hasDocs = contactFinancesLists.innerHTML !== '';
        contactFinancesLists.hidden = !hasDocs;
        if (contactFinancesEmpty instanceof HTMLElement) {
            contactFinancesEmpty.hidden = hasDocs;
        }
    };

    const renderContactFinancesLists = (quotes, invoices) => {
        renderFinancesEmbedLists(quotes, invoices, { showDetach: false });
    };

    const renderProjectFinancesLists = (quotes, invoices) => {
        renderFinancesEmbedLists(quotes, invoices, { showDetach: true });
    };

    const loadContactFinances = async (entityId) => {
        if (!canViewFinances) {
            return;
        }
        const id = String(entityId || '').trim();
        if (id === '' || id.startsWith('demo-')) {
            resetContactFinancesPanel();
            if (contactFinancesEmpty instanceof HTMLElement) {
                contactFinancesEmpty.hidden = false;
            }
            if (projectFinanceAttach instanceof HTMLElement) {
                projectFinanceAttach.hidden = true;
            }
            return;
        }
        if (projectFinanceAttach instanceof HTMLElement) {
            projectFinanceAttach.hidden = !canEditCrm;
        }
        if (id === contactFinancesLoadedForId && contactFinancesLists instanceof HTMLElement && contactFinancesLists.innerHTML !== '') {
            return;
        }
        const token = ++contactFinancesLoadToken;
        if (contactFinancesStatus instanceof HTMLElement) {
            contactFinancesStatus.hidden = false;
            contactFinancesStatus.textContent = 'Chargement…';
        }
        try {
            const ajaxAction = isProjectBoard ? 'harmony_finances_list_for_project' : 'harmony_finances_list_for_contact';
            const ajaxPayload = isProjectBoard ? { project_id: id } : { contact_id: id };
            const data = await crmRequest(ajaxAction, ajaxPayload);
            if (token !== contactFinancesLoadToken) {
                return;
            }
            contactFinancesLoadedForId = id;
            if (contactFinancesStatus instanceof HTMLElement) {
                contactFinancesStatus.hidden = true;
            }
            const quotes = Array.isArray(data.quotes) ? data.quotes : [];
            const invoices = Array.isArray(data.invoices) ? data.invoices : [];
            if (isProjectBoard) {
                renderProjectFinancesLists(quotes, invoices);
            } else {
                renderContactFinancesLists(quotes, invoices);
            }
            cachedFinanceOverviewTotals = sumFinanceOverviewTotals(quotes, invoices);
            applyFinanceOverviewToDom();
        } catch {
            if (token !== contactFinancesLoadToken) {
                return;
            }
            if (contactFinancesStatus instanceof HTMLElement) {
                contactFinancesStatus.textContent = 'Impossible de charger les documents.';
            }
        }
    };

    let projectClientSelectedLabel = '';
    let projectClientMatches = [];
    let projectClientHighlightIndex = -1;
    let projectClientSearchTimer = 0;
    let projectClientSearchToken = 0;

    const getProjectClientFieldElements = () => {
        if (!(contactForm instanceof HTMLFormElement)) {
            return null;
        }

        const combobox = contactForm.querySelector('[data-project-field-client-combobox]');
        const input = contactForm.querySelector('[data-project-field-client-search]');
        const listbox = contactForm.querySelector('[data-project-field-client-listbox]');
        const contactId = contactForm.querySelector('[data-project-field-contact-id]');
        const organizationId = contactForm.querySelector('[data-project-field-organization-id]');

        if (
            !(combobox instanceof HTMLElement)
            || !(input instanceof HTMLInputElement)
            || !(listbox instanceof HTMLElement)
            || !(contactId instanceof HTMLInputElement)
            || !(organizationId instanceof HTMLInputElement)
        ) {
            return null;
        }

        return { combobox, input, listbox, contactId, organizationId };
    };

    const setProjectClientSelection = (selection, { displayLabel = '' } = {}) => {
        const fields = getProjectClientFieldElements();
        if (!fields) {
            return;
        }

        const kind = selection?.kind === 'organization' ? 'organization' : (selection?.kind === 'contact' ? 'contact' : '');
        if (kind === 'organization') {
            const orgId = Number(selection.organization_id) || 0;
            fields.organizationId.value = orgId > 0 ? String(orgId) : '';
            fields.contactId.value = '';
        } else if (kind === 'contact') {
            const contactIdNum = Number(selection.contact_id) || 0;
            fields.contactId.value = contactIdNum > 0 ? String(contactIdNum) : '';
            const orgId = Number(selection.organization_id) || 0;
            fields.organizationId.value = orgId > 0 ? String(orgId) : '';
        } else {
            fields.contactId.value = '';
            fields.organizationId.value = '';
        }

        const label = String(displayLabel || selection?.search_label || selection?.label || '').trim();
        fields.input.value = label;
        projectClientSelectedLabel = label;
        refreshContactPresentation();
    };

    const clearProjectClientSelection = () => {
        const fields = getProjectClientFieldElements();
        if (!fields) {
            return;
        }
        fields.contactId.value = '';
        fields.organizationId.value = '';
        projectClientSelectedLabel = '';
        refreshContactPresentation();
    };

    const setProjectClientComboboxExpanded = (expanded) => {
        const fields = getProjectClientFieldElements();
        if (!fields) {
            return;
        }
        fields.input.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    };

    const closeProjectClientListbox = () => {
        const fields = getProjectClientFieldElements();
        if (!fields) {
            return;
        }
        fields.listbox.hidden = true;
        fields.listbox.replaceChildren();
        setProjectClientComboboxExpanded(false);
        projectClientHighlightIndex = -1;
        fields.input.removeAttribute('aria-activedescendant');
    };

    const openProjectClientListbox = () => {
        const fields = getProjectClientFieldElements();
        if (!fields) {
            return;
        }
        fields.listbox.hidden = false;
        setProjectClientComboboxExpanded(true);
    };

    const syncProjectClientComboboxHighlight = () => {
        const fields = getProjectClientFieldElements();
        if (!fields) {
            return;
        }

        fields.listbox.querySelectorAll('[data-project-client-option]').forEach((el) => {
            if (!(el instanceof HTMLElement)) {
                return;
            }
            const index = Number.parseInt(el.dataset.optionIndex ?? '', 10);
            const active = index === projectClientHighlightIndex;
            el.classList.toggle('crm-client-combobox__option--active', active);
            el.setAttribute('aria-selected', active ? 'true' : 'false');
            if (active) {
                fields.input.setAttribute('aria-activedescendant', el.id);
                el.scrollIntoView({ block: 'nearest' });
            }
        });

        if (projectClientHighlightIndex < 0) {
            fields.input.removeAttribute('aria-activedescendant');
        }
    };

    const renderProjectClientComboboxList = () => {
        const fields = getProjectClientFieldElements();
        if (!fields) {
            return;
        }

        if (projectClientMatches.length === 0) {
            fields.listbox.innerHTML = `
                <li class="crm-client-combobox__option crm-client-combobox__option--empty" role="presentation">
                    Aucun client trouvé
                </li>
            `;
            return;
        }

        fields.listbox.innerHTML = projectClientMatches.map((row, index) => {
            const label = String(row.search_label || row.label || '').trim();
            return `
                <li
                    id="project-client-opt-${index}"
                    class="crm-client-combobox__option"
                    role="option"
                    data-project-client-option
                    data-option-index="${index}"
                    aria-selected="false"
                >
                    ${escapeHtml(label)}
                </li>
            `;
        }).join('');

        syncProjectClientComboboxHighlight();
    };

    const runProjectClientComboboxSearch = async ({ immediate = false } = {}) => {
        const fields = getProjectClientFieldElements();
        if (!fields) {
            return;
        }

        const exec = async () => {
            const token = ++projectClientSearchToken;
            const query = fields.input.value.trim();

            if (query !== projectClientSelectedLabel) {
                clearProjectClientSelection();
            }

            try {
                const data = await crmRequest('harmony_search_project_picker_clients', {
                    q: query,
                    limit: '10',
                    kind: 'client',
                });
                if (token !== projectClientSearchToken) {
                    return;
                }
                projectClientMatches = Array.isArray(data.clients) ? data.clients : [];
                projectClientHighlightIndex = projectClientMatches.length > 0 ? 0 : -1;
                renderProjectClientComboboxList();
                openProjectClientListbox();
            } catch {
                if (token !== projectClientSearchToken) {
                    return;
                }
                projectClientMatches = [];
                projectClientHighlightIndex = -1;
                renderProjectClientComboboxList();
                openProjectClientListbox();
            }
        };

        if (immediate) {
            if (projectClientSearchTimer) {
                window.clearTimeout(projectClientSearchTimer);
                projectClientSearchTimer = 0;
            }
            await exec();
            return;
        }

        if (projectClientSearchTimer) {
            window.clearTimeout(projectClientSearchTimer);
        }
        projectClientSearchTimer = window.setTimeout(() => {
            projectClientSearchTimer = 0;
            exec();
        }, 250);
    };

    const selectProjectClientMatch = (row) => {
        if (!row || typeof row !== 'object') {
            return;
        }
        const kind = row.kind === 'organization' ? 'organization' : 'contact';
        const displayLabel = kind === 'organization'
            ? String(row.label || '').trim()
            : String(row.search_label || row.label || '').trim();
        setProjectClientSelection({ ...row, kind }, { displayLabel });
        closeProjectClientListbox();
    };

    const bindProjectClientCombobox = () => {
        const fields = getProjectClientFieldElements();
        if (!fields) {
            return;
        }

        fields.input.addEventListener('input', () => {
            runProjectClientComboboxSearch();
        });

        fields.input.addEventListener('focus', () => {
            runProjectClientComboboxSearch({ immediate: true });
        });

        fields.input.addEventListener('keydown', (event) => {
            const listOpen = !fields.listbox.hidden;
            if (event.key === 'ArrowDown') {
                if (!listOpen) {
                    runProjectClientComboboxSearch({ immediate: true });
                    return;
                }
                event.preventDefault();
                if (projectClientMatches.length > 0) {
                    projectClientHighlightIndex = Math.min(
                        projectClientMatches.length - 1,
                        projectClientHighlightIndex + 1,
                    );
                    syncProjectClientComboboxHighlight();
                }
                return;
            }
            if (event.key === 'ArrowUp' && listOpen) {
                event.preventDefault();
                if (projectClientMatches.length > 0) {
                    projectClientHighlightIndex = Math.max(0, projectClientHighlightIndex - 1);
                    syncProjectClientComboboxHighlight();
                }
                return;
            }
            if (event.key === 'Enter' && listOpen) {
                event.preventDefault();
                const pick = projectClientMatches[projectClientHighlightIndex];
                if (pick) {
                    selectProjectClientMatch(pick);
                }
                return;
            }
            if (event.key === 'Escape' && listOpen) {
                event.preventDefault();
                closeProjectClientListbox();
            }
        });

        fields.input.addEventListener('blur', () => {
            window.setTimeout(() => {
                const focused = document.activeElement;
                if (focused instanceof Node && fields.combobox.contains(focused)) {
                    return;
                }
                if (fields.input.value.trim() !== projectClientSelectedLabel) {
                    fields.input.value = projectClientSelectedLabel;
                    if (projectClientSelectedLabel === '') {
                        clearProjectClientSelection();
                    }
                }
                closeProjectClientListbox();
            }, 150);
        });

        fields.listbox.addEventListener('mousedown', (event) => {
            const option = event.target instanceof Element
                ? event.target.closest('[data-project-client-option]')
                : null;
            if (!(option instanceof HTMLElement)) {
                return;
            }
            event.preventDefault();
            const index = Number.parseInt(option.dataset.optionIndex ?? '', 10);
            const pick = projectClientMatches[index];
            if (pick) {
                selectProjectClientMatch(pick);
                fields.input.focus();
            }
        });
    };

    const closeProjectFinancePickerList = (input) => {
        const wrap = input?.parentElement;
        wrap?.querySelector('.finances-picker__list[data-project-finance-picker]')?.remove();
    };

    const renderProjectFinancePickerList = (input, docs) => {
        if (!(input instanceof HTMLInputElement)) {
            return;
        }
        closeProjectFinancePickerList(input);
        if (projectFinanceLinkEmpty instanceof HTMLElement) {
            projectFinanceLinkEmpty.hidden = docs.length > 0;
        }
        if (!docs.length) {
            return;
        }
        const projectId = contactHiddenId instanceof HTMLInputElement ? contactHiddenId.value.trim() : '';
        if (projectId === '') {
            return;
        }
        const list = document.createElement('ul');
        list.className = 'finances-picker__list';
        list.dataset.projectFinancePicker = '1';
        docs.forEach((doc) => {
            const li = document.createElement('li');
            li.className = 'finances-picker__item finances-embed__picker-item';
            const kind = doc.type === 'invoice' ? 'Facture' : 'Devis';
            const kindModifier = doc.type === 'invoice' ? 'invoice' : 'quote';
            const amount = doc.type === 'invoice' ? (doc.amount_ttc_label || '') : (doc.amount_ht_label || '');
            const ref = escapeHtml(doc.reference || '—');
            const title = escapeHtml(String(doc.title || '').trim());
            const amountHtml = amount ? escapeHtml(amount) : '';
            li.innerHTML = `<span class="finances-embed__picker-row">
                <span class="finances-embed__doc-kind finances-embed__doc-kind--${kindModifier}">${kind}</span>
                <strong class="finances-embed__picker-ref">${ref}</strong>
                ${amountHtml ? `<span class="finances-embed__picker-amount">${amountHtml}</span>` : ''}
            </span>${title ? `<span class="finances-embed__picker-title">${title}</span>` : ''}`;
            li.addEventListener('mousedown', async (e) => {
                e.preventDefault();
                try {
                    await crmRequest('harmony_finances_link_document_to_project', {
                        project_id: projectId,
                        document_id: doc.id,
                    });
                    contactFinancesLoadedForId = '';
                    input.value = '';
                    closeProjectFinancePickerList(input);
                    if (projectFinanceLinkEmpty instanceof HTMLElement) {
                        projectFinanceLinkEmpty.hidden = true;
                    }
                    await loadContactFinances(projectId);
                } catch (error) {
                    if (contactFinancesStatus instanceof HTMLElement) {
                        contactFinancesStatus.hidden = false;
                        contactFinancesStatus.textContent = error instanceof Error
                            ? error.message
                            : 'Impossible de rattacher ce document.';
                    }
                }
            });
            list.appendChild(li);
        });
        input.parentElement?.appendChild(list);
    };

    const searchProjectFinanceLinkables = async (query) => {
        const projectId = contactHiddenId instanceof HTMLInputElement ? contactHiddenId.value.trim() : '';
        if (projectId === '' || !(projectFinanceLinkSearch instanceof HTMLInputElement)) {
            return;
        }
        if (contactFinancesStatus instanceof HTMLElement) {
            contactFinancesStatus.hidden = true;
            contactFinancesStatus.textContent = '';
        }
        try {
            const data = await crmRequest('harmony_finances_search_linkable_for_project', {
                project_id: projectId,
                q: query,
                limit: 12,
            });
            const docs = Array.isArray(data.documents) ? data.documents : [];
            renderProjectFinancePickerList(projectFinanceLinkSearch, docs);
        } catch (error) {
            closeProjectFinancePickerList(projectFinanceLinkSearch);
            if (contactFinancesStatus instanceof HTMLElement) {
                contactFinancesStatus.hidden = false;
                contactFinancesStatus.textContent = error instanceof Error
                    ? error.message
                    : 'Recherche impossible.';
            }
        }
    };

    const bindProjectFinanceLinkPicker = (input) => {
        if (!(input instanceof HTMLInputElement)) {
            return;
        }
        input.addEventListener('focus', () => {
            const q = input.value.trim();
            searchProjectFinanceLinkables(q);
        });
        input.addEventListener('input', () => {
            clearTimeout(projectFinanceLinkTimer);
            projectFinanceLinkTimer = setTimeout(() => {
                searchProjectFinanceLinkables(input.value.trim());
            }, 220);
        });
        input.addEventListener('blur', () => setTimeout(() => closeProjectFinancePickerList(input), 180));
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

    const loadContactMailExchanges = async (contactId) => {
        const id = String(contactId || '').trim();
        if (id === '' || id.startsWith('demo-')) {
            resetMailExchangesPanel();
            if (mailExchangesEmpty instanceof HTMLElement) {
                mailExchangesEmpty.hidden = false;
            }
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
            const data = await crmRequest('harmony_get_contact_mail_exchanges', { contact_id: id });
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

    const syncContactSavedOnlyTabs = (hasId) => {
        contactDetailModal?.querySelectorAll('[data-contact-tab-saved-only]').forEach((btn) => {
            if (!(btn instanceof HTMLButtonElement)) {
                return;
            }
            btn.hidden = !hasId;
            btn.disabled = !hasId;
        });
    };

    const syncContactSaveLabel = (isNew) => {
        if (contactSaveBtn instanceof HTMLButtonElement) {
            contactSaveBtn.textContent = isNew
                ? (isProjectBoard ? 'Créer le projet' : 'Créer le contact')
                : 'Enregistrer';
        }
    };

    const projectClientDisplayFromForm = () => {
        if (!(contactForm instanceof HTMLFormElement)) {
            return '';
        }
        const clientSearch = contactForm.querySelector('[data-project-field-client-search]');
        return clientSearch instanceof HTMLInputElement ? clientSearch.value.trim() : '';
    };

    const activateContactTab = (tabId) => {
        if (!contactDetailModal) {
            return;
        }
        const safeId = String(tabId || 'overview');
        contactDetailModal.querySelectorAll('[data-contact-tab]').forEach((btn) => {
            if (!(btn instanceof HTMLButtonElement)) {
                return;
            }
            const active = btn.dataset.contactTab === safeId;
            btn.classList.toggle('contact-tabs__tab--active', active);
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        contactDetailModal.querySelectorAll('[data-contact-tab-panel]').forEach((panel) => {
            if (!(panel instanceof HTMLElement)) {
                return;
            }
            panel.hidden = panel.dataset.contactTabPanel !== safeId;
        });

        if (safeId === 'exchanges' && contactHiddenId instanceof HTMLInputElement) {
            loadContactMailExchanges(contactHiddenId.value);
        }
        if ((safeId === 'overview' || safeId === 'finances') && contactHiddenId instanceof HTMLInputElement && canViewFinances) {
            const financesProjectId = contactHiddenId.value.trim();
            if (financesProjectId !== '' && !financesProjectId.startsWith('demo-')) {
                loadContactFinances(financesProjectId);
            }
        }
        if (safeId === 'finances' && contactHiddenId instanceof HTMLInputElement) {
            const financesProjectId = contactHiddenId.value.trim();
            if (
                isProjectBoard
                && canEditCrm
                && financesProjectId !== ''
                && projectFinanceAttach instanceof HTMLElement
            ) {
                projectFinanceAttach.hidden = false;
            }
        }
    };

    const syncHeroAvatarTint = (contact) => {
        if (!(contactHeroAvatar instanceof HTMLElement)) {
            return;
        }

        const card = findContactCard(contact.id);
        const column = card instanceof HTMLElement ? card.closest('.contacts-board__column') : null;
        if (column instanceof HTMLElement) {
            const styles = getComputedStyle(column);
            const bg = styles.getPropertyValue('--column-tint-avatar-bg').trim();
            const fg = styles.getPropertyValue('--column-tint-avatar-fg').trim();
            if (bg) {
                contactHeroAvatar.style.setProperty('--contact-avatar-bg', bg);
            }
            if (fg) {
                contactHeroAvatar.style.setProperty('--contact-avatar-fg', fg);
            }
            return;
        }

        contactHeroAvatar.style.removeProperty('--contact-avatar-bg');
        contactHeroAvatar.style.removeProperty('--contact-avatar-fg');
    };

    const generateContactTaskId = () => {
        if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
            return `task_${crypto.randomUUID()}`;
        }

        return `task_${Date.now()}`;
    };

    const populateTaskAssigneeSelect = (select, users, selectedId = '0') => {
        if (!(select instanceof HTMLSelectElement)) {
            return;
        }

        select.replaceChildren();
        users.forEach((user) => {
            const option = document.createElement('option');
            option.value = String(user.id ?? '0');
            option.textContent = user.name || '';
            select.append(option);
        });
        select.value = String(selectedId ?? '0');
    };

    const updateContactTaskRowState = (row) => {
        if (!(row instanceof HTMLElement)) {
            return;
        }
        const doneInput = row.querySelector('[data-task-done]');
        const isDone = doneInput instanceof HTMLInputElement && doneInput.checked;
        row.classList.toggle('contact-task--done', isDone);
    };

    const summarizeContactTasks = (tasks) => {
        const open = tasks.filter((task) => !task.done);
        open.sort((a, b) => {
            const aDate = a.due_date || '9999-12-31';
            const bDate = b.due_date || '9999-12-31';
            if (aDate === bDate) {
                return (a.title || '').localeCompare(b.title || '');
            }
            return aDate.localeCompare(bDate);
        });

        const next = open[0];
        const assigneeLabel = next?.assignee_id && String(next.assignee_id) !== '0'
            ? (cachedAssignableUsers.find((u) => String(u.id) === String(next.assignee_id))?.name || '')
            : '';

        return {
            openCount: open.length,
            nextTitle: next?.title || '',
            nextDueLabel: next?.due_date ? formatOverviewDate(next.due_date) : '',
            nextAssignee: assigneeLabel,
        };
    };

    const updateContactTasksEmptyState = () => {
        if (!(contactTasksList instanceof HTMLElement) || !(contactTasksEmpty instanceof HTMLElement)) {
            return;
        }
        const count = contactTasksList.querySelectorAll('[data-contact-task]').length;
        contactTasksEmpty.hidden = count > 0;
    };

    const createContactTaskRow = (task, users) => {
        if (!(contactTaskTemplate instanceof HTMLTemplateElement)) {
            return null;
        }

        const fragment = contactTaskTemplate.content.cloneNode(true);
        const row = fragment.querySelector('[data-contact-task]');
        if (!(row instanceof HTMLElement)) {
            return null;
        }

        const idInput = row.querySelector('[data-task-id]');
        const titleInput = row.querySelector('[data-task-title]');
        const dueInput = row.querySelector('[data-task-due]');
        const assigneeSelect = row.querySelector('[data-task-assignee]');
        const doneInput = row.querySelector('[data-task-done]');
        const commentInput = row.querySelector('[data-task-comment]');

        if (idInput instanceof HTMLInputElement) {
            idInput.value = task.id || generateContactTaskId();
        }
        if (titleInput instanceof HTMLInputElement) {
            titleInput.value = task.title || '';
        }
        if (dueInput instanceof HTMLInputElement) {
            dueInput.value = task.due_date || '';
        }
        if (commentInput instanceof HTMLTextAreaElement) {
            commentInput.value = task.comment || '';
        }
        if (doneInput instanceof HTMLInputElement) {
            doneInput.checked = Boolean(task.done);
        }

        populateTaskAssigneeSelect(
            assigneeSelect,
            users,
            String(task.assignee_id ?? '0'),
        );
        updateContactTaskRowState(row);

        return row;
    };

    const renderContactTasks = (tasks, users) => {
        if (!(contactTasksList instanceof HTMLElement)) {
            return;
        }

        cachedAssignableUsers = Array.isArray(users) ? users : cachedAssignableUsers;
        contactTasksList.replaceChildren();

        const safeTasks = Array.isArray(tasks) ? tasks : [];
        safeTasks.forEach((task) => {
            const row = createContactTaskRow(task, cachedAssignableUsers);
            if (row) {
                contactTasksList.append(row);
            }
        });

        updateContactTasksEmptyState();
        refreshContactPresentation();
    };

    const collectContactTasks = () => {
        if (!(contactTasksList instanceof HTMLElement)) {
            return [];
        }

        const tasks = [];
        contactTasksList.querySelectorAll('[data-contact-task]').forEach((row) => {
            if (!(row instanceof HTMLElement)) {
                return;
            }

            const idInput = row.querySelector('[data-task-id]');
            const titleInput = row.querySelector('[data-task-title]');
            const dueInput = row.querySelector('[data-task-due]');
            const assigneeSelect = row.querySelector('[data-task-assignee]');
            const doneInput = row.querySelector('[data-task-done]');
            const commentInput = row.querySelector('[data-task-comment]');

            const title = titleInput instanceof HTMLInputElement ? titleInput.value.trim() : '';
            if (title === '') {
                return;
            }

            tasks.push({
                id: idInput instanceof HTMLInputElement && idInput.value
                    ? idInput.value
                    : generateContactTaskId(),
                title,
                due_date: dueInput instanceof HTMLInputElement ? dueInput.value : '',
                assignee_id: assigneeSelect instanceof HTMLSelectElement
                    ? Number.parseInt(assigneeSelect.value, 10) || 0
                    : 0,
                done: doneInput instanceof HTMLInputElement ? doneInput.checked : false,
                comment: commentInput instanceof HTMLTextAreaElement ? commentInput.value : '',
            });
        });

        return tasks;
    };

    const syncSelectPlaceholderState = () => {
        if (!(contactForm instanceof HTMLFormElement)) {
            return;
        }

        contactForm.querySelectorAll('select.crm-field__select').forEach((select) => {
            if (!(select instanceof HTMLSelectElement)) {
                return;
            }
            select.classList.toggle('crm-field__select--empty', select.value === '');
        });
    };

    const refreshContactPresentation = () => {
        if (!(contactForm instanceof HTMLFormElement)) {
            return;
        }

        const nameInput = contactForm.querySelector('#contact-detail-name');
        const companyInput = contactForm.querySelector('#contact-detail-company');
        const jobInput = contactForm.querySelector('#contact-detail-job');
        const emailInput = contactForm.querySelector('#contact-detail-email');
        const phoneInput = contactForm.querySelector('#contact-detail-phone');
        const mobileInput = contactForm.querySelector('#contact-detail-mobile');
        const sourceSelect = contactForm.querySelector('[name="source"]');
        const prioritySelect = contactForm.querySelector('[name="priority"]');
        const industryInput = contactForm.querySelector('[name="industry"]');
        const dealInput = contactForm.querySelector('[name="deal_value"]');
        const notesInput = contactForm.querySelector('#contact-detail-notes');

        const name = nameInput instanceof HTMLInputElement ? nameInput.value.trim() : '';
        const job = jobInput instanceof HTMLInputElement ? jobInput.value.trim() : '';
        const company = isProjectBoard
            ? projectClientDisplayFromForm()
            : (companyInput instanceof HTMLInputElement ? companyInput.value.trim() : '');

        if (contactHeroName) {
            contactHeroName.textContent = name || (isProjectBoard ? 'Projet' : 'Contact');
        }
        if (contactHeroAvatar) {
            contactHeroAvatar.textContent = contactInitialsFromName(name);
        }
        if (contactHeroJob) {
            contactHeroJob.textContent = job;
        }
        if (contactHeroCompany) {
            contactHeroCompany.textContent = company;
        }
        if (contactHeroRoleSep instanceof HTMLElement) {
            contactHeroRoleSep.hidden = !(job && company);
        }

        if (contactHeroStage) {
            const stageLabel = contactStageSelect instanceof HTMLSelectElement
                ? contactStageSelect.selectedOptions[0]?.textContent?.trim() || ''
                : '';
            contactHeroStage.textContent = stageLabel || '—';
        }

        if (contactHeroPriority instanceof HTMLElement) {
            const priorityLabel = prioritySelect instanceof HTMLSelectElement
                ? prioritySelect.selectedOptions[0]?.textContent?.trim() || ''
                : '';
            const priorityValue = prioritySelect instanceof HTMLSelectElement ? prioritySelect.value : 'medium';
            contactHeroPriority.textContent = priorityLabel || '—';
            contactHeroPriority.dataset.priority = priorityValue;
        }

        const email = emailInput instanceof HTMLInputElement ? emailInput.value.trim() : '';
        const phone = phoneInput instanceof HTMLInputElement ? phoneInput.value.trim() : '';
        const mobile = mobileInput instanceof HTMLInputElement ? mobileInput.value.trim() : '';

        setLinkVisible(contactHeroEmailLink, `mailto:${email}`, email !== '');
        setLinkVisible(contactHeroPhoneLink, `tel:${phone.replace(/\s/g, '')}`, phone !== '');
        setLinkVisible(contactHeroMobileLink, `tel:${mobile.replace(/\s/g, '')}`, mobile !== '');

        const overviewNext = contactDetailModal?.querySelector('[data-contact-overview-next-action]');
        const overviewNextDate = contactDetailModal?.querySelector('[data-contact-overview-next-date]');
        const overviewTasksCount = contactDetailModal?.querySelector('[data-contact-overview-tasks-count]');
        const overviewDeal = contactDetailModal?.querySelector('[data-contact-overview-deal]');
        const overviewSource = contactDetailModal?.querySelector('[data-contact-overview-source]');
        const overviewIndustry = contactDetailModal?.querySelector('[data-contact-overview-industry]');
        const overviewAddress = contactDetailModal?.querySelector('[data-contact-overview-address]');
        const overviewNotes = contactDetailModal?.querySelector('[data-contact-overview-notes]');

        const taskSummary = summarizeContactTasks(collectContactTasks());

        if (overviewNext) {
            overviewNext.textContent = displayOrDash(taskSummary.nextTitle);
        }
        if (overviewNextDate instanceof HTMLElement) {
            const parts = [];
            if (taskSummary.nextDueLabel) {
                parts.push(`Échéance : ${taskSummary.nextDueLabel}`);
            }
            if (taskSummary.nextAssignee) {
                parts.push(`Assigné à ${taskSummary.nextAssignee}`);
            }
            if (parts.length > 0) {
                overviewNextDate.textContent = parts.join(' · ');
                overviewNextDate.hidden = false;
            } else {
                overviewNextDate.textContent = '';
                overviewNextDate.hidden = true;
            }
        }
        if (overviewTasksCount instanceof HTMLElement) {
            if (taskSummary.openCount > 0) {
                overviewTasksCount.textContent = taskSummary.openCount === 1
                    ? '1 tâche en cours'
                    : `${taskSummary.openCount} tâches en cours`;
                overviewTasksCount.hidden = false;
            } else {
                overviewTasksCount.textContent = '';
                overviewTasksCount.hidden = true;
            }
        }
        const overviewBudget = contactDetailModal?.querySelector('[data-contact-overview-budget]');
        const dealDisplay = displayOrDash(
            dealInput instanceof HTMLInputElement ? dealInput.value : '',
        );
        if (overviewDeal) {
            if (!isProjectBoard || !canViewFinances) {
                overviewDeal.textContent = dealDisplay;
            }
        }
        if (overviewBudget instanceof HTMLElement) {
            if (isProjectBoard && canViewFinances) {
                syncProjectOverviewBudget();
            } else {
                overviewBudget.textContent = dealDisplay;
            }
        }
        if (overviewSource) {
            const sourceLabel = sourceSelect instanceof HTMLSelectElement
                ? sourceSelect.selectedOptions[0]?.textContent?.trim() || ''
                : '';
            overviewSource.textContent = displayOrDash(sourceLabel === 'Non renseigné' ? '' : sourceLabel);
        }
        if (overviewIndustry) {
            overviewIndustry.textContent = displayOrDash(
                industryInput instanceof HTMLInputElement ? industryInput.value : '',
            );
        }
        if (overviewAddress) {
            overviewAddress.textContent = displayOrDash(buildAddressDisplay());
        }
        if (overviewNotes) {
            overviewNotes.textContent = truncateNotesPreview(
                notesInput instanceof HTMLTextAreaElement ? notesInput.value : '',
            );
        }
        const overviewCompany = contactDetailModal?.querySelector('[data-contact-overview-company]');
        const overviewClientName = contactDetailModal?.querySelector('[data-contact-overview-client-name]');
        if (overviewCompany instanceof HTMLElement) {
            if (isProjectBoard) {
                const orgIdField = contactForm.querySelector('[data-project-field-organization-id]');
                const contactIdField = contactForm.querySelector('[data-project-field-contact-id]');
                const clientInput = contactForm.querySelector('[data-project-field-client-search]');
                const raw = clientInput instanceof HTMLInputElement ? clientInput.value.trim() : '';
                let orgLabel = '';
                if (orgIdField instanceof HTMLInputElement && orgIdField.value.trim() !== '') {
                    if (contactIdField instanceof HTMLInputElement && contactIdField.value.trim() !== '' && raw.includes(' — ')) {
                        orgLabel = raw.split(' — ').pop()?.trim() || '';
                    } else {
                        orgLabel = raw;
                    }
                }
                overviewCompany.textContent = displayOrDash(orgLabel);
            } else {
                overviewCompany.textContent = displayOrDash(
                    companyInput instanceof HTMLInputElement ? companyInput.value.trim() : '',
                );
            }
        }
        if (overviewClientName instanceof HTMLElement && isProjectBoard) {
            const contactIdField = contactForm.querySelector('[data-project-field-contact-id]');
            const clientInput = contactForm.querySelector('[data-project-field-client-search]');
            const hasContact = contactIdField instanceof HTMLInputElement && contactIdField.value.trim() !== '';
            let contactLabel = '';
            if (hasContact && clientInput instanceof HTMLInputElement) {
                const raw = clientInput.value.trim();
                contactLabel = raw.includes(' — ') ? raw.split(' — ')[0].trim() : raw;
            }
            overviewClientName.textContent = displayOrDash(contactLabel);
        }

        refreshOverviewCustomFields();
        syncSelectPlaceholderState();
    };

    const isContactCustomFieldControl = (el) => {
        if (!(el instanceof HTMLElement)) {
            return false;
        }
        return el.hasAttribute('data-custom-field-input')
            || el.dataset.customFieldFilePicker !== undefined
            || el.dataset.contactCustomFieldFileRemove !== undefined
            || Boolean(el.closest('[data-contact-custom-fields-group]'));
    };

    const setContactFormReadonly = (readonly, { allowCustomFields = false } = {}) => {
        if (!(contactForm instanceof HTMLFormElement)) {
            return;
        }
        contactForm.querySelectorAll('input, textarea, select, button').forEach((el) => {
            if (!(el instanceof HTMLElement)) {
                return;
            }
            if (el.hasAttribute('data-contact-admin-control')) {
                return;
            }
            if (readonly && allowCustomFields && isContactCustomFieldControl(el)) {
                return;
            }
            el.toggleAttribute('disabled', readonly);
        });
        if (contactTaskAdd instanceof HTMLButtonElement) {
            contactTaskAdd.disabled = readonly;
        }
        if (contactSaveBtn instanceof HTMLButtonElement) {
            contactSaveBtn.disabled = readonly && !allowCustomFields;
        }
    };

    const fillContactForm = (contact, options = {}) => {
        const preserveTab = Boolean(options.preserveTab);

        if (!(contactForm instanceof HTMLFormElement)) {
            return;
        }

        populateStageSelect(contact.stages, contact.stage);
        if (isProjectBoard) {
            lastProjectStagesForSelect = contact.stages || {};
        }

        const nameInput = contactForm.querySelector('#contact-detail-name');
        const companyInput = contactForm.querySelector('#contact-detail-company');
        const emailInput = contactForm.querySelector('#contact-detail-email');
        const phoneInput = contactForm.querySelector('#contact-detail-phone');
        const notesInput = contactForm.querySelector('#contact-detail-notes');

        if (contactHiddenId instanceof HTMLInputElement) {
            contactHiddenId.value = contact.id || '';
        }
        if (nameInput instanceof HTMLInputElement) {
            nameInput.value = contact.name || '';
        }
        if (companyInput instanceof HTMLInputElement && !isProjectBoard) {
            companyInput.value = contact.company || '';
        }
        if (isProjectBoard) {
            const orgId = contactForm.querySelector('[data-project-field-organization-id]');
            const contactId = contactForm.querySelector('[data-project-field-contact-id]');
            const clientSearch = contactForm.querySelector('[data-project-field-client-search]');
            if (orgId instanceof HTMLInputElement) {
                orgId.value = contact.organization_id ? String(contact.organization_id) : '';
            }
            if (contactId instanceof HTMLInputElement) {
                contactId.value = contact.contact_id ? String(contact.contact_id) : '';
            }
            const clientLabel = String(
                contact.client_label
                || (contact.contact_id
                    ? (contact.contact_label || '')
                    : (contact.organization_label || ''))
                || '',
            ).trim();
            if (clientSearch instanceof HTMLInputElement) {
                clientSearch.value = clientLabel;
            }
            projectClientSelectedLabel = clientLabel;
            closeProjectClientListbox();
            if (projectFinanceAttach instanceof HTMLElement) {
                const saved = String(contact.id || '').trim() !== '';
                projectFinanceAttach.hidden = !saved || !canEditCrm;
            }
            resetContactFinancesPanel();
        }
        if (emailInput instanceof HTMLInputElement) {
            emailInput.value = contact.email || '';
        }
        if (phoneInput instanceof HTMLInputElement) {
            phoneInput.value = contact.phone || '';
        }
        if (notesInput instanceof HTMLTextAreaElement) {
            notesInput.value = contact.notes || '';
        }

        contactProfileFieldNames.forEach((fieldName) => {
            const field = contactForm.querySelector(`[name="${fieldName}"]`);
            if (field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement || field instanceof HTMLSelectElement) {
                field.value = contact[fieldName] || (fieldName === 'priority' ? 'medium' : '');
            }
        });

        loadedCustomFieldsSnapshot = normalizeCustomFieldsRecord(contact.custom_fields || {});
        resetTouchedCustomFields();
        renderCustomFieldMounts(loadedCustomFieldsSnapshot);

        if (contactHeroAvatar) {
            contactHeroAvatar.textContent = contact.initials || '?';
        }
        syncHeroAvatarTint(contact);
        if (contactHeroUpdated) {
            contactHeroUpdated.textContent = formatContactDate(contact);
        }

        cachedAssignableUsers = Array.isArray(contact.assignable_users) ? contact.assignable_users : [];
        renderContactTasks(Array.isArray(contact.tasks) ? contact.tasks : [], cachedAssignableUsers);

        refreshContactPresentation();
        if (canViewFinances) {
            setFinanceOverviewTotalsFromContact(contact);
            applyFinanceOverviewToDom();
        }
        if (!preserveTab) {
            activateContactTab('overview');
        }

        const isDemo = Boolean(contact.is_demo);
        const isNew = String(contact.id || '').trim() === '';
        if (contactDemoNotice instanceof HTMLElement) {
            contactDemoNotice.hidden = !isDemo;
        }
        if (contactDeleteBtn instanceof HTMLButtonElement) {
            const id = String(contact.id || '').trim();
            const canDelete = !isDemo && id !== '' && !id.startsWith('demo-');
            contactDeleteBtn.hidden = !canDelete;
        }
        if (isProjectBoard && !isDemo) {
            const id = String(contact.id || '').trim();
            const canManage = id !== '' && !isNew;
            const archived = isProjectArchiveStage(contact.stage);
            if (projectArchiveBtn instanceof HTMLButtonElement) {
                projectArchiveBtn.hidden = !canManage || archived;
            }
            if (projectUnarchiveBtn instanceof HTMLButtonElement) {
                projectUnarchiveBtn.hidden = !canManage || !archived;
            }
        } else {
            projectArchiveBtn?.setAttribute('hidden', '');
            projectUnarchiveBtn?.setAttribute('hidden', '');
        }
        syncContactSavedOnlyTabs(!isNew);
        syncContactSaveLabel(isNew);
        setContactFormReadonly(isDemo && !isNew, { allowCustomFields: isDemo });
        if (isNew) {
            setContactFormReadonly(false);
            if (contactHeroName) {
                contactHeroName.textContent = isProjectBoard ? 'Nouveau projet' : 'Nouveau contact';
            }
            if (contactHeroUpdated) {
                contactHeroUpdated.textContent = '';
            }
        }
    };

    const removeContactFromBoard = (contactId) => {
        const id = String(contactId || '').trim();
        if (id === '') {
            return;
        }
        const card = findContactCard(id);
        if (card instanceof HTMLElement) {
            const list = card.closest('.contacts-board__cards');
            const topsBefore = list instanceof HTMLElement ? snapshotCardTops(list) : null;
            card.remove();
            if (list instanceof HTMLElement) {
                if (topsBefore) {
                    playReflowAnimation(list, topsBefore);
                }
                updateColumnBadge(list);
            }
        }
        if (countEl) {
            const match = countEl.textContent?.match(/\d+/);
            const current = match ? parseInt(match[0], 10) : 0;
            if (Number.isFinite(current) && current > 0) {
                updateTotalCount(current - 1);
            }
        }
    };

    const closeContactDeleteModal = () => {
        closeCrmModal(contactDeleteModal);
    };

    const openContactDeleteModal = () => {
        if (!(contactDeleteModal instanceof HTMLElement) || !(contactDeleteBtn instanceof HTMLButtonElement)) {
            return;
        }
        if (contactDeleteBtn.hidden) {
            return;
        }

        const contactId = contactHiddenId instanceof HTMLInputElement ? contactHiddenId.value.trim() : '';
        if (contactId === '' || contactId.startsWith('demo-')) {
            return;
        }

        const nameInput = contactForm?.querySelector('#contact-detail-name');
        const name = nameInput instanceof HTMLInputElement ? nameInput.value.trim() : '';
        const textEl = contactDeleteModal.querySelector('[data-contact-delete-modal-text]');
        if (textEl instanceof HTMLElement) {
            textEl.textContent = name !== ''
                ? `Voulez-vous supprimer définitivement le contact « ${name} » ? Cette action est irréversible.`
                : 'Voulez-vous supprimer définitivement ce contact ? Cette action est irréversible.';
        }

        openCrmModal(contactDeleteModal, {
            onOpened: () => contactDeleteModal.querySelector('[data-contact-delete-modal-confirm]')?.focus(),
        });
    };

    const confirmContactDelete = async () => {
        const contactId = contactHiddenId instanceof HTMLInputElement ? contactHiddenId.value.trim() : '';
        if (contactId === '' || contactId.startsWith('demo-')) {
            return;
        }

        const confirmBtn = contactDeleteModal?.querySelector('[data-contact-delete-modal-confirm]');
        if (confirmBtn instanceof HTMLButtonElement) {
            confirmBtn.disabled = true;
        }
        if (contactDeleteBtn instanceof HTMLButtonElement) {
            contactDeleteBtn.disabled = true;
        }

        try {
            await crmRequest(pipelineApi.delete, { [entityIdParam]: contactId });
            closeContactDeleteModal();
            closeContactDetailModal();
            removeContactFromBoard(contactId);
        } catch (error) {
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Suppression impossible.';
            setContactFeedback(message);
            closeContactDeleteModal();
        } finally {
            if (confirmBtn instanceof HTMLButtonElement) {
                confirmBtn.disabled = false;
            }
            if (contactDeleteBtn instanceof HTMLButtonElement) {
                contactDeleteBtn.disabled = false;
            }
        }
    };

    const closeContactDetailModal = () => {
        if (!(contactDetailModal instanceof HTMLElement)) {
            return;
        }
        closeCrmModal(contactDetailModal, {
            onClosed: () => {
                setContactFeedback();
                contactLoadToken += 1;
                if (lastContactModalFocus instanceof HTMLElement) {
                    lastContactModalFocus.focus();
                }
                lastContactModalFocus = null;
            },
        });
    };

    const openNewContactModal = async (prefill = {}, trigger = null) => {
        if (!(contactDetailModal instanceof HTMLElement)) {
            return;
        }

        lastContactModalFocus = trigger instanceof HTMLElement ? trigger : null;
        const loadToken = ++contactLoadToken;

        openCrmModal(contactDetailModal);
        setContactFeedback();
        if (contactDeleteBtn instanceof HTMLButtonElement) {
            contactDeleteBtn.hidden = true;
        }
        if (contactDemoNotice instanceof HTMLElement) {
            contactDemoNotice.hidden = true;
        }
        activateContactTab('identity');
        resetMailExchangesPanel();
        resetContactFinancesPanel();

        try {
            const data = await crmRequest(pipelineApi.getDetail, { [entityIdParam]: 'new' });
            if (loadToken !== contactLoadToken || contactDetailModal.hidden) {
                return;
            }
            const draftEntity = pickBoardEntity(data);
            if (!draftEntity) {
                throw new Error('contact_missing');
            }
            fillContactForm({ ...draftEntity, ...prefill });
            contactForm?.querySelector('#contact-detail-name')?.focus();
        } catch (error) {
            if (loadToken !== contactLoadToken) {
                return;
            }
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Impossible d’ouvrir le formulaire.';
            setContactFeedback(message);
            setContactFormReadonly(true);
        }
    };

    const openContactDetailModal = async (contactId, trigger) => {
        if (!(contactDetailModal instanceof HTMLElement) || !contactId) {
            return;
        }

        const id = String(contactId).trim();
        lastContactModalFocus = trigger instanceof HTMLElement ? trigger : null;
        const loadToken = ++contactLoadToken;

        openCrmModal(contactDetailModal);
        setContactFeedback();
        setContactFormReadonly(true);
        if (contactDeleteBtn instanceof HTMLButtonElement) {
            contactDeleteBtn.hidden = true;
        }
        if (contactDemoNotice instanceof HTMLElement) {
            contactDemoNotice.hidden = true;
        }
        if (contactHeroName) {
            contactHeroName.textContent = '…';
        }
        if (contactHeroUpdated) {
            contactHeroUpdated.textContent = '';
        }
        activateContactTab('overview');
        resetMailExchangesPanel();
        resetContactFinancesPanel();

        try {
            const data = await crmRequest(pipelineApi.getDetail, { [entityIdParam]: id });
            if (loadToken !== contactLoadToken || contactDetailModal.hidden) {
                return;
            }
            const loadedEntity = pickBoardEntity(data);
            if (!loadedEntity) {
                throw new Error('contact_missing');
            }
            fillContactForm(loadedEntity);
            contactForm?.querySelector('#contact-detail-name')?.focus();
        } catch (error) {
            if (loadToken !== contactLoadToken) {
                return;
            }
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : (isProjectBoard ? 'Impossible de charger ce projet.' : 'Impossible de charger ce contact.');
            setContactFeedback(message);
            setContactFormReadonly(true);
        }
    };

    const applyContactToBoard = (contact) => {
        const targetList = board.querySelector(
            `.contacts-board__cards[data-stage="${CSS.escape(contact.stage)}"]`,
        );
        if (!targetList) {
            return;
        }

        let card = findContactCard(contact.id);
        const isNewCard = !(card instanceof HTMLElement);
        if (isNewCard) {
            targetList.querySelector('.contacts-board__empty')?.remove();
            card = createContactCard(contact);
            const topsTarget = snapshotCardTops(targetList);
            insertCardAtTop(targetList, card);
            playReflowAnimation(targetList, topsTarget);
            markCardLanded(card);
            updateColumnBadge(targetList);
            incrementTotalCount();
            return;
        }

        const fromList = card.closest('.contacts-board__cards');
        const stageChanged = card.dataset.stage !== contact.stage;

        updateContactCardContent(card, contact);
        card.dataset.stage = contact.stage;
        if (contact.name) {
            card.setAttribute('aria-label', `Ouvrir la fiche de ${contact.name}`);
        }

        if (stageChanged && fromList instanceof HTMLElement && fromList !== targetList) {
            const topsTarget = snapshotCardTops(targetList);
            const topsSource = snapshotCardTops(fromList);
            insertCardAtTop(targetList, card);
            playReflowAnimation(targetList, topsTarget);
            playReflowAnimation(fromList, topsSource);
            markCardLanded(card);
            updateColumnBadge(fromList);
        }
        updateColumnBadge(targetList);
    };

    const removeColumnFromDom = (stage) => {
        board.querySelector(`.contacts-board__column-header[data-stage="${CSS.escape(stage)}"]`)?.remove();
        board.querySelector(`.contacts-board__column[data-stage="${CSS.escape(stage)}"]`)?.remove();
        scheduleSyncPipelineColumnWidths();
    };

    const bindDeleteButton = (button) => {
        if (!(button instanceof HTMLButtonElement) || button.dataset.deleteBound === 'true') {
            return;
        }
        button.dataset.deleteBound = 'true';

        button.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            const stage = button.dataset.stage;
            if (!stage) {
                return;
            }
            openDeleteModal(stage, button);
        });
        button.addEventListener('mousedown', (event) => {
            event.stopPropagation();
        });
    };

    const createDeleteButton = (slug) => {
        const sample = board.querySelector('.contacts-board__column-delete');
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'contacts-board__column-delete crm-tooltip';
        button.dataset.stage = slug;
        if (sample?.dataset.tooltip) {
            button.dataset.tooltip = sample.dataset.tooltip;
        }
        button.setAttribute(
            'aria-label',
            sample?.getAttribute('aria-label') || 'Supprimer la colonne',
        );
        button.innerHTML = '<span aria-hidden="true">&times;</span>';
        bindDeleteButton(button);
        return button;
    };

    const createColumnElements = (slug, label) => {
        const header = document.createElement('div');
        header.className = 'contacts-board__column-header';
        header.dataset.stage = slug;

        const titleWrap = document.createElement('label');
        titleWrap.className = 'contacts-board__column-title-wrap';
        const srOnly = document.createElement('span');
        srOnly.className = 'screen-reader-text';
        srOnly.textContent = 'Nom de la colonne';
        const input = document.createElement('input');
        input.type = 'text';
        input.className = 'contacts-board__column-title-input';
        input.id = `pipeline-${slug}`;
        input.dataset.stage = slug;
        input.value = label;
        input.maxLength = 80;
        titleWrap.append(srOnly, input);

        const actions = document.createElement('div');
        actions.className = 'contacts-board__column-header-actions';

        const badge = document.createElement('span');
        badge.className = 'contacts-board__column-badge';
        badge.dataset.columnBadge = '';
        badge.dataset.stage = slug;
        badge.textContent = '0';

        if (!isProjectArchiveStage(slug)) {
            actions.append(badge, createDeleteButton(slug));
        } else {
            actions.append(badge);
        }
        header.append(titleWrap, actions);
        if (isProjectArchiveStage(slug)) {
            header.classList.add('contacts-board__column-header--archive');
        }
        bindRenameInput(input);

        const section = document.createElement('section');
        section.className = isProjectArchiveStage(slug)
            ? 'contacts-board__column contacts-board__column--archive'
            : 'contacts-board__column';
        section.dataset.stage = slug;
        section.setAttribute('aria-labelledby', input.id);

        const list = document.createElement('ul');
        list.className = 'contacts-board__cards';
        list.dataset.stage = slug;
        list.dataset.lazyOffset = '0';
        list.dataset.lazyTotal = '0';
        list.dataset.lazyLoading = '0';

        const empty = document.createElement('li');
        empty.className = 'contacts-board__empty';
        empty.textContent = board.dataset.emptyLabel || 'Aucun contact';
        list.append(empty);

        section.append(list);
        bindCardsList(list);
        observeColumnLazyList(list);

        if (isProjectArchiveStage(slug) && !showArchivedProjects) {
            header.hidden = true;
            section.hidden = true;
        }

        return { header, section };
    };

    const headTrack = board.querySelector('.contacts-board__track--headers');
    const bodyTrack = board.querySelector('.contacts-board__track--body');
    const countEl = crmPageRoot.querySelector('.contacts-board__count');

    let lastProjectStagesForSelect = {};

    let syncPipelineWidthsFrame = 0;

    const syncPipelineColumnWidths = () => {
        if (!(headTrack instanceof HTMLElement) || !(bodyTrack instanceof HTMLElement)) {
            return;
        }

        const headers = [...headTrack.querySelectorAll(':scope > .contacts-board__column-header')];
        const columns = [...bodyTrack.querySelectorAll(':scope > .contacts-board__column')];

        headTrack.style.removeProperty('grid-template-columns');
        bodyTrack.style.removeProperty('grid-template-columns');
        headTrack.style.removeProperty('width');
        bodyTrack.style.removeProperty('width');

        if (headers.length === 0 || headers.length !== columns.length) {
            return;
        }

        const columnPairs = headers.map((header, index) => ({
            header,
            column: columns[index],
        })).filter(({ header }) => {
            if (isProjectBoard && isProjectArchiveStage(header.dataset.stage) && !showArchivedProjects) {
                return false;
            }
            if (header.hidden) {
                return false;
            }
            return true;
        });

        if (columnPairs.length === 0) {
            return;
        }

        headers.forEach((el) => el.style.removeProperty('width'));
        columns.forEach((el) => el.style.removeProperty('width'));

        const minColumnPx = 260;
        const widths = columnPairs.map(({ header, column }) => {
            const headerWidth = header.getBoundingClientRect().width;
            const columnWidth = column.getBoundingClientRect().width;
            return Math.ceil(Math.max(headerWidth, columnWidth, minColumnPx));
        });

        const scrollBody = bodyTrack.parentElement;
        const availableWidth = scrollBody instanceof HTMLElement ? scrollBody.clientWidth : 0;
        const gapValue = getComputedStyle(headTrack).columnGap || getComputedStyle(headTrack).gap || '0';
        const gapPx = Number.parseFloat(gapValue) || 0;
        const columnCount = widths.length;
        const gapsTotal = gapPx * Math.max(0, columnCount - 1);
        let totalWidth = widths.reduce((sum, width) => sum + width, 0) + gapsTotal;

        let finalWidths = widths;
        if (availableWidth > 0 && columnCount > 0 && totalWidth < availableWidth) {
            const extra = availableWidth - totalWidth;
            const share = extra / columnCount;
            finalWidths = widths.map((width) => Math.floor(width + share));
            const distributed = finalWidths.reduce((sum, width) => sum + width, 0) + gapsTotal;
            const remainder = availableWidth - distributed;
            if (remainder !== 0) {
                finalWidths[columnCount - 1] += remainder;
            }
            headTrack.style.width = '100%';
            bodyTrack.style.width = '100%';
        }

        const template = finalWidths.map((width) => `${width}px`).join(' ');
        headTrack.style.gridTemplateColumns = template;
        bodyTrack.style.gridTemplateColumns = template;
    };

    const scheduleSyncPipelineColumnWidths = () => {
        window.cancelAnimationFrame(syncPipelineWidthsFrame);
        syncPipelineWidthsFrame = requestAnimationFrame(() => {
            syncPipelineColumnWidths();
        });
    };

    if (typeof ResizeObserver === 'function') {
        const pipelineResizeObserver = new ResizeObserver(() => {
            scheduleSyncPipelineColumnWidths();
        });
        if (headTrack instanceof HTMLElement) {
            pipelineResizeObserver.observe(headTrack);
        }
        if (bodyTrack instanceof HTMLElement) {
            pipelineResizeObserver.observe(bodyTrack);
        }
        if (board instanceof HTMLElement) {
            pipelineResizeObserver.observe(board);
        }
    }

    window.addEventListener('resize', scheduleSyncPipelineColumnWidths, { passive: true });

    if (isProjectBoard) {
        unmountProjectArchiveColumnRef = () => {
            board.querySelectorAll(
                `.contacts-board__column-header[data-stage="${CSS.escape(projectArchiveStage)}"],`
                + `.contacts-board__column[data-stage="${CSS.escape(projectArchiveStage)}"]`,
            ).forEach((el) => el.remove());
            scheduleSyncPipelineColumnWidths();
        };

        mountProjectArchiveColumnRef = () => {
            if (projectArchiveColumnIsMounted()) {
                return;
            }

            const headerTpl = board.querySelector('[data-projects-archive-header-template]');
            const bodyTpl = board.querySelector('[data-projects-archive-body-template]');
            if (!(headerTpl instanceof HTMLTemplateElement) || !(bodyTpl instanceof HTMLTemplateElement)) {
                return;
            }

            const headerClone = headerTpl.content.firstElementChild;
            const sectionClone = bodyTpl.content.firstElementChild;
            if (headerClone instanceof HTMLElement && headTrack instanceof HTMLElement) {
                headTrack.append(headerClone.cloneNode(true));
                const mountedHeader = headTrack.querySelector(
                    `.contacts-board__column-header[data-stage="${CSS.escape(projectArchiveStage)}"]`,
                );
                const titleInput = mountedHeader?.querySelector('.contacts-board__column-title-input');
                if (titleInput instanceof HTMLInputElement) {
                    bindRenameInput(titleInput);
                }
            }

            if (sectionClone instanceof HTMLElement && bodyTrack instanceof HTMLElement) {
                bodyTrack.append(sectionClone.cloneNode(true));
                const list = bodyTrack.querySelector(
                    `.contacts-board__cards[data-stage="${CSS.escape(projectArchiveStage)}"]`,
                );
                if (list instanceof HTMLElement) {
                    bindCardsList(list);
                    updateColumnBadge(list);
                    syncColumnLazySentinel(list);
                    observeColumnLazyList(list);
                    list.querySelectorAll('.contacts-board__card').forEach(bindCardDrag);
                }
            }

            scheduleSyncPipelineColumnWidths();
        };
    }
    scheduleSyncPipelineColumnWidths();

    const escapeHtml = (text) => {
        const node = document.createElement('div');
        node.textContent = text;
        return node.innerHTML;
    };

    let customFieldDefs = [];
    try {
        const parsedDefs = JSON.parse(board.dataset.customFieldDefs || '[]');
        customFieldDefs = Array.isArray(parsedDefs) ? parsedDefs : [];
    } catch {
        customFieldDefs = [];
    }

    /** Valeurs chargées depuis le serveur (filet si les champs ne sont pas montés dans le DOM). */
    let loadedCustomFieldsSnapshot = {};

    /** Champs personnalisés modifiés pendant l’édition courante (envoi partiel à l’enregistrement). */
    const touchedCustomFieldIds = new Set();

    const markCustomFieldTouched = (fieldId) => {
        const id = String(fieldId || '').trim();
        if (id !== '') {
            touchedCustomFieldIds.add(id);
        }
    };

    const resetTouchedCustomFields = () => {
        touchedCustomFieldIds.clear();
    };

    const normalizeCustomFieldsRecord = (record) => {
        const values = {};
        if (!record || typeof record !== 'object') {
            return values;
        }
        Object.entries(record).forEach(([key, value]) => {
            if (!key) {
                return;
            }
            if (value && typeof value === 'object') {
                values[key] = JSON.stringify(value);
            } else {
                values[key] = String(value ?? '');
            }
        });

        return values;
    };

    const getCustomFieldValueRoot = () => {
        if (contactForm instanceof HTMLFormElement) {
            return contactForm;
        }
        if (contactDetailModal instanceof HTMLElement) {
            return contactDetailModal;
        }

        return null;
    };

    const getCustomFieldValueEl = (fieldId) => {
        const root = getCustomFieldValueRoot();
        if (!root) {
            return null;
        }

        return root.querySelector(`[data-custom-field-input][data-custom-field-id="${CSS.escape(fieldId)}"]`);
    };

    const customFieldDefById = () => Object.fromEntries(
        customFieldDefs.filter((def) => def?.id).map((def) => [def.id, def]),
    );

    const collectCustomFields = () => {
        const values = { ...loadedCustomFieldsSnapshot };
        const defsById = customFieldDefById();

        const fieldRoot = getCustomFieldValueRoot();
        if (!fieldRoot) {
            return values;
        }

        fieldRoot.querySelectorAll('[data-custom-field-input]').forEach((el) => {
            if (!(el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement || el instanceof HTMLSelectElement)) {
                return;
            }
            const fieldId = el.dataset.customFieldId;
            if (!fieldId) {
                return;
            }
            let fieldValue = el.value;
            if (
                fieldValue === ''
                && typeof loadedCustomFieldsSnapshot[fieldId] === 'string'
                && loadedCustomFieldsSnapshot[fieldId] !== ''
            ) {
                fieldValue = loadedCustomFieldsSnapshot[fieldId];
            }
            values[fieldId] = fieldValue;
        });

        customFieldDefs.forEach((def) => {
            const fieldId = def?.id;
            if (!fieldId || fieldId in values) {
                return;
            }
            const control = getCustomFieldValueEl(fieldId);
            if (
                control instanceof HTMLInputElement
                || control instanceof HTMLTextAreaElement
                || control instanceof HTMLSelectElement
            ) {
                values[fieldId] = control.value;
            }
        });

        return values;
    };

    const parseCustomFieldDocument = (rawValue) => {
        const raw = String(rawValue || '').trim();
        if (raw === '') {
            return null;
        }

        try {
            const data = JSON.parse(raw);
            if (data && typeof data === 'object' && (data.url || data.id)) {
                return data;
            }
        } catch {
            return null;
        }

        return null;
    };

    const syncDocumentFieldPreview = (wrap, rawValue) => {
        if (!(wrap instanceof HTMLElement)) {
            return;
        }

        const hidden = wrap.querySelector('[data-custom-field-input]');
        const preview = wrap.querySelector('[data-contact-custom-field-file-preview]');
        const link = wrap.querySelector('[data-contact-custom-field-file-link]');
        const nameEl = wrap.querySelector('[data-contact-custom-field-file-name]');
        const fileInput = wrap.querySelector('[data-custom-field-file-picker]');
        const uploadZone = wrap.querySelector('[data-contact-custom-field-file-upload]');

        const doc = parseCustomFieldDocument(rawValue);
        if (hidden instanceof HTMLInputElement) {
            if (typeof rawValue === 'string' && rawValue.trim() !== '' && doc) {
                hidden.value = rawValue.trim();
            } else if (doc) {
                hidden.value = JSON.stringify(doc);
            } else {
                hidden.value = '';
            }
        }

        if (!(preview instanceof HTMLElement)) {
            return;
        }

        if (doc?.url || doc?.id) {
            if (link instanceof HTMLAnchorElement) {
                if (doc.url) {
                    link.href = doc.url;
                } else {
                    link.removeAttribute('href');
                }
            }
            if (nameEl instanceof HTMLElement) {
                nameEl.textContent = doc.name || 'Document';
            }
            preview.hidden = false;
            if (uploadZone instanceof HTMLElement) {
                uploadZone.hidden = true;
            }
        } else {
            preview.hidden = true;
            if (uploadZone instanceof HTMLElement) {
                uploadZone.hidden = false;
            }
            if (fileInput instanceof HTMLInputElement) {
                fileInput.value = '';
            }
        }
    };

    const uploadCustomFieldDocument = async (fieldId, file) => {
        const contactId = contactHiddenId instanceof HTMLInputElement ? contactHiddenId.value.trim() : '';
        if (!contactId || !fieldId || !(file instanceof File)) {
            return;
        }

        const uploadPayload = {
            field_id: fieldId,
            file,
        };
        if (isProjectBoard) {
            uploadPayload.project_id = contactId;
        } else {
            uploadPayload.contact_id = contactId;
        }
        const data = await crmRequest(customFieldApi.uploadFile, uploadPayload);

        const wrap = contactForm?.querySelector(`[data-contact-custom-field-file="${CSS.escape(fieldId)}"]`);
        const storedValue = typeof data.value === 'string' && data.value !== ''
            ? data.value
            : (data.file ? JSON.stringify(data.file) : '');
        if (storedValue !== '') {
            syncDocumentFieldPreview(wrap, storedValue);
        }
        markCustomFieldTouched(fieldId);
        const domSnapshot = collectCustomFields();
        const uploadedCustomFields = isProjectBoard
            ? data.project_custom_fields
            : data.contact_custom_fields;
        if (uploadedCustomFields && typeof uploadedCustomFields === 'object') {
            loadedCustomFieldsSnapshot = {
                ...domSnapshot,
                ...normalizeCustomFieldsRecord(uploadedCustomFields),
            };
        } else if (storedValue !== '') {
            loadedCustomFieldsSnapshot = {
                ...domSnapshot,
                [fieldId]: storedValue,
            };
        } else {
            loadedCustomFieldsSnapshot = domSnapshot;
        }

        refreshOverviewCustomFields();
    };

    const formatCustomFieldDisplayValue = (def, rawValue) => {
        const value = String(rawValue || '').trim();
        if (value === '') {
            return '—';
        }
        if (def.type === 'document') {
            const doc = parseCustomFieldDocument(value);
            return doc?.name || '—';
        }
        if (def.type === 'select' && Array.isArray(def.options)) {
            const match = def.options.find((opt) => opt.value === value);
            return match?.label || value;
        }
        if (def.type === 'date') {
            const formatted = (0,_utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_0__.formatDateFr)(value, { style: 'short' });
            if (formatted) {
                return formatted;
            }
        }

        return value;
    };

    const formatCustomFieldOptionsForApi = (def) => {
        if (def.type !== 'select' || !Array.isArray(def.options)) {
            return '';
        }

        return def.options.map((opt) => `${opt.value}|${opt.label}`).join('\n');
    };

    const createCustomFieldControl = (def) => {
        const fieldId = def.id;
        const labelText = def.label || fieldId;
        const wrap = document.createElement('p');
        wrap.className = `crm-field${def.full_width ? ' crm-field--full' : ''}`;
        wrap.dataset.contactCustomField = fieldId;

        const label = document.createElement('span');
        label.className = 'crm-field__label';
        label.textContent = labelText;

        if (def.type === 'document') {
            const box = document.createElement('div');
            box.className = 'contact-custom-field-file';
            box.dataset.contactCustomFieldFile = fieldId;

            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.dataset.customFieldInput = 'true';
            hidden.dataset.customFieldId = fieldId;

            const uploadZone = document.createElement('div');
            uploadZone.className = 'contact-custom-field-file__upload';
            uploadZone.dataset.contactCustomFieldFileUpload = 'true';

            const pickerId = `contact-cf-picker-${fieldId.replace(/[^a-z0-9_-]/gi, '-')}`;

            const fileInput = document.createElement('input');
            fileInput.type = 'file';
            fileInput.id = pickerId;
            fileInput.className = 'contact-custom-field-file__picker';
            fileInput.dataset.customFieldFilePicker = fieldId;
            fileInput.accept = 'application/pdf,image/*,.doc,.docx,.xls,.xlsx,.txt';

            const trigger = document.createElement('label');
            trigger.className = 'contact-custom-field-file__trigger';
            trigger.htmlFor = pickerId;
            trigger.innerHTML = '<span class="contact-custom-field-file__trigger-icon" aria-hidden="true"></span><span class="contact-custom-field-file__trigger-text">Choisir un fichier</span>';

            const hint = document.createElement('span');
            hint.className = 'contact-custom-field-file__hint';
            hint.textContent = 'PDF, images, Word, Excel ou texte.';

            uploadZone.append(fileInput, trigger, hint);

            const preview = document.createElement('div');
            preview.className = 'contact-custom-field-file__preview';
            preview.dataset.contactCustomFieldFilePreview = 'true';
            preview.hidden = true;

            const link = document.createElement('a');
            link.className = 'contact-custom-field-file__link';
            link.dataset.contactCustomFieldFileLink = 'true';
            link.target = '_blank';
            link.rel = 'noopener noreferrer';

            const nameSpan = document.createElement('span');
            nameSpan.className = 'contact-custom-field-file__name';
            nameSpan.dataset.contactCustomFieldFileName = 'true';
            link.append(nameSpan);

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'contact-custom-field-file__remove';
            removeBtn.dataset.contactCustomFieldFileRemove = fieldId;
            removeBtn.textContent = 'Retirer';

            preview.append(link, removeBtn);
            box.append(hidden, uploadZone, preview);
            wrap.append(label, box);

            return wrap;
        }

        let control;
        const commonAttrs = {
            'data-custom-field-input': 'true',
            'data-custom-field-id': fieldId,
            'data-contact-live': 'true',
        };

        switch (def.type) {
            case 'textarea':
                control = document.createElement('textarea');
                control.className = 'crm-field__textarea';
                control.rows = 4;
                control.maxLength = 5000;
                break;
            case 'number':
                control = document.createElement('input');
                control.type = 'text';
                control.className = 'crm-field__input';
                control.inputMode = 'decimal';
                control.maxLength = 40;
                break;
            case 'date':
                control = document.createElement('input');
                control.type = 'date';
                control.className = 'crm-field__input';
                break;
            case 'url':
                control = document.createElement('input');
                control.type = 'url';
                control.className = 'crm-field__input';
                control.maxLength = 200;
                control.placeholder = 'https://';
                break;
            case 'select':
                control = document.createElement('select');
                control.className = 'crm-field__input crm-field__select';
                {
                    const empty = document.createElement('option');
                    empty.value = '';
                    empty.textContent = 'Non renseigné';
                    control.append(empty);
                    (def.options || []).forEach((opt) => {
                        const option = document.createElement('option');
                        option.value = opt.value;
                        option.textContent = opt.label;
                        control.append(option);
                    });
                }
                break;
            default:
                control = document.createElement('input');
                control.type = 'text';
                control.className = 'crm-field__input';
                control.maxLength = 200;
        }

        Object.entries(commonAttrs).forEach(([key, val]) => {
            control.setAttribute(key, val);
        });

        wrap.append(label, control);

        return wrap;
    };

    const refreshOverviewCustomFields = () => {
        const grid = contactDetailModal?.querySelector('[data-contact-overview-custom-grid]');
        if (!(grid instanceof HTMLElement)) {
            return;
        }

        const overviewDefs = customFieldDefs.filter((def) => def.tab === 'overview');
        grid.replaceChildren();

        if (overviewDefs.length === 0) {
            grid.hidden = true;
            return;
        }

        overviewDefs.forEach((def) => {
            const el = getCustomFieldValueEl(def.id);
            let raw = '';
            if (el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement || el instanceof HTMLSelectElement) {
                raw = el.value;
            }
            const card = document.createElement('div');
            card.className = 'contact-overview__card';
            const title = document.createElement('h3');
            title.className = 'contact-overview__label';
            title.textContent = def.label || '';
            const value = document.createElement('p');
            value.className = 'contact-overview__value';

            if (def.type === 'document') {
                const doc = parseCustomFieldDocument(raw);
                if (doc?.url) {
                    const link = document.createElement('a');
                    link.href = doc.url;
                    link.target = '_blank';
                    link.rel = 'noopener noreferrer';
                    link.textContent = doc.name || 'Document';
                    value.append(link);
                } else {
                    value.textContent = '—';
                }
            } else {
                value.textContent = formatCustomFieldDisplayValue(def, raw);
            }

            card.append(title, value);
            grid.append(card);
        });

        grid.hidden = false;
    };

    const syncProjectCustomFieldsTab = () => {
        if (!isProjectBoard || !(contactDetailModal instanceof HTMLElement)) {
            return;
        }

        const tabBtn = contactDetailModal.querySelector('[data-contact-tab-project-custom-fields]');
        const hasProjectDetailFields = customFieldDefs.some((def) => def?.tab === 'project_detail');
        if (tabBtn instanceof HTMLButtonElement) {
            tabBtn.hidden = !hasProjectDetailFields;
        }

        if (!hasProjectDetailFields && getActiveContactTab() === 'project_detail') {
            activateContactTab('overview');
        }
    };

    const updateCustomFieldGroupsVisibility = () => {
        if (!(contactDetailModal instanceof HTMLElement)) {
            return;
        }

        contactDetailModal.querySelectorAll('[data-contact-custom-fields-group]').forEach((group) => {
            if (!(group instanceof HTMLElement)) {
                return;
            }
            const tab = group.dataset.contactCustomFieldsGroup || '';
            const count = customFieldDefs.filter((def) => def.tab === tab).length;
            group.hidden = count === 0;
        });

        syncProjectCustomFieldsTab();
    };

    const renderCustomFieldMounts = (values = {}) => {
        if (!(contactDetailModal instanceof HTMLElement)) {
            return;
        }

        contactDetailModal.querySelectorAll('[data-contact-custom-field-mount]').forEach((mount) => {
            if (!(mount instanceof HTMLElement)) {
                return;
            }
            const tab = mount.dataset.contactCustomFieldMount || '';
            mount.replaceChildren();

            const defs = customFieldDefs.filter((def) => def.tab === tab);
            defs.forEach((def) => {
                const field = createCustomFieldControl(def);
                mount.append(field);
                let stored = values[def.id] ?? '';
                if (stored && typeof stored === 'object') {
                    stored = JSON.stringify(stored);
                }
                if (def.type === 'document') {
                    const fileWrap = field.querySelector('[data-contact-custom-field-file]');
                    syncDocumentFieldPreview(fileWrap, stored);
                } else {
                    const control = field.querySelector('[data-custom-field-input]');
                    if (control instanceof HTMLInputElement || control instanceof HTMLTextAreaElement || control instanceof HTMLSelectElement) {
                        control.value = stored;
                    }
                }
            });
        });

        updateCustomFieldGroupsVisibility();
        refreshOverviewCustomFields();
        syncSelectPlaceholderState();
    };

    const adoptCustomFieldDefs = (nextDefs) => {
        if (!Array.isArray(nextDefs)) {
            return;
        }
        customFieldDefs = nextDefs;
        board.dataset.customFieldDefs = JSON.stringify(nextDefs);
        const snapshot = collectCustomFields();
        renderCustomFieldMounts(snapshot);
        renderCustomFieldsManageList(selectedCustomFieldManageId);
    };

    const setCustomFieldsManageFeedback = (message = '', variant = 'error') => {
        if (customFieldsManageFeedbackTimer !== null) {
            window.clearTimeout(customFieldsManageFeedbackTimer);
            customFieldsManageFeedbackTimer = null;
        }

        const feedback = customFieldsManageModal?.querySelector('[data-contact-custom-fields-manage-feedback]');
        if (!(feedback instanceof HTMLElement)) {
            return;
        }
        if (!message) {
            hideFeedbackElement(feedback, { animateSuccess: true });
            return;
        }

        showFeedbackElement(feedback, message, variant);

        if (variant === 'success') {
            customFieldsManageFeedbackTimer = window.setTimeout(() => {
                customFieldsManageFeedbackTimer = null;
                hideFeedbackElement(feedback, { animateSuccess: true });
            }, 3000);
        }
    };

    const getCustomFieldsManageFormElements = () => {
        const form = customFieldsManageModal?.querySelector('[data-contact-custom-fields-manage-form]');
        if (!(form instanceof HTMLFormElement)) {
            return null;
        }

        return {
            form,
            idInput: form.querySelector('[data-contact-custom-fields-manage-id]'),
            labelInput: form.querySelector('[data-contact-custom-fields-manage-label]'),
            tabSelect: form.querySelector('[data-contact-custom-fields-manage-tab]'),
            typeSelect: form.querySelector('[data-contact-custom-fields-manage-type]'),
            optionsWrap: form.querySelector('[data-contact-custom-fields-manage-options-wrap]'),
            optionsInput: form.querySelector('[data-contact-custom-fields-manage-options]'),
            fullWidthInput: form.querySelector('[data-contact-custom-fields-manage-full-width]'),
            deleteBtn: form.querySelector('[data-contact-custom-fields-manage-delete]'),
            editorTitle: customFieldsManageModal?.querySelector('[data-contact-custom-fields-manage-editor-title]'),
            saveBtn: form.querySelector('[data-contact-custom-fields-manage-save]'),
        };
    };

    const syncCustomFieldsManageOptionsVisibility = () => {
        const els = getCustomFieldsManageFormElements();
        if (!els || !(els.optionsWrap instanceof HTMLElement) || !(els.typeSelect instanceof HTMLSelectElement)) {
            return;
        }
        els.optionsWrap.hidden = els.typeSelect.value !== 'select';
    };

    const fillCustomFieldsManageForm = (def = null) => {
        const els = getCustomFieldsManageFormElements();
        if (!els) {
            return;
        }

        const isEdit = Boolean(def?.id);
        selectedCustomFieldManageId = isEdit ? def.id : null;

        if (els.editorTitle instanceof HTMLElement) {
            els.editorTitle.textContent = isEdit ? 'Modifier le champ' : 'Nouveau champ';
        }
        if (els.idInput instanceof HTMLInputElement) {
            els.idInput.value = isEdit ? def.id : '';
        }
        if (els.labelInput instanceof HTMLInputElement) {
            els.labelInput.value = isEdit ? (def.label || '') : '';
        }
        if (els.tabSelect instanceof HTMLSelectElement) {
            els.tabSelect.value = isEdit ? (def.tab || 'identity') : (els.tabSelect.value || 'identity');
        }
        if (els.typeSelect instanceof HTMLSelectElement) {
            els.typeSelect.value = isEdit ? (def.type || 'text') : 'text';
        }
        if (els.optionsInput instanceof HTMLTextAreaElement) {
            const lines = isEdit && Array.isArray(def.options)
                ? def.options.map((opt) => `${opt.value}|${opt.label}`)
                : [];
            els.optionsInput.value = lines.join('\n');
        }
        if (els.fullWidthInput instanceof HTMLInputElement) {
            els.fullWidthInput.checked = isEdit ? Boolean(def.full_width) : false;
        }
        if (els.deleteBtn instanceof HTMLButtonElement) {
            els.deleteBtn.hidden = !isEdit;
        }

        syncCustomFieldsManageOptionsVisibility();
        renderCustomFieldsManageList(selectedCustomFieldManageId);
    };

    const renderCustomFieldsManageList = (selectedId = null) => {
        const list = customFieldsManageModal?.querySelector('[data-contact-custom-fields-manage-list]');
        const empty = customFieldsManageModal?.querySelector('[data-contact-custom-fields-manage-empty]');
        if (!(list instanceof HTMLElement)) {
            return;
        }

        list.replaceChildren();

        if (customFieldDefs.length === 0) {
            if (empty instanceof HTMLElement) {
                empty.hidden = false;
            }
            return;
        }

        if (empty instanceof HTMLElement) {
            empty.hidden = true;
        }

        customFieldDefs.forEach((def) => {
            const item = document.createElement('li');
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'custom-fields-manage__item';
            if (def.id === selectedId) {
                btn.classList.add('custom-fields-manage__item--active');
            }
            btn.dataset.contactCustomFieldsManagePick = def.id;
            const tabLabel = customFieldTabLabels[def.tab] || def.tab;
            const typeLabel = customFieldTypeLabels[def.type] || def.type;
            btn.innerHTML = `
                <span class="custom-fields-manage__item-label">${escapeHtml(def.label || def.id)}</span>
                <span class="custom-fields-manage__item-meta">${escapeHtml(tabLabel)} · ${escapeHtml(typeLabel)}</span>
            `;
            item.append(btn);
            list.append(item);
        });
    };

    const openCustomFieldsManageModal = () => {
        if (!(customFieldsManageModal instanceof HTMLElement) || !canManageCustomFields) {
            return;
        }

        setCustomFieldsManageFeedback();
        fillCustomFieldsManageForm(null);
        openCrmModal(customFieldsManageModal, {
            onOpened: () => getCustomFieldsManageFormElements()?.labelInput?.focus(),
        });
    };

    const closeCustomFieldsManageModal = () => {
        if (!(customFieldsManageModal instanceof HTMLElement)) {
            return;
        }
        closeCrmModal(customFieldsManageModal, {
            onClosed: () => setCustomFieldsManageFeedback(),
        });
    };

    const saveCustomFieldsManageForm = async () => {
        const els = getCustomFieldsManageFormElements();
        if (!els || !canManageCustomFields) {
            return;
        }

        const label = els.labelInput instanceof HTMLInputElement ? els.labelInput.value.trim() : '';
        if (label === '') {
            setCustomFieldsManageFeedback('Le libellé est obligatoire.');
            els.labelInput?.focus();
            return;
        }

        const fieldId = els.idInput instanceof HTMLInputElement ? els.idInput.value.trim() : '';
        const tab = els.tabSelect instanceof HTMLSelectElement ? els.tabSelect.value : 'identity';
        const type = els.typeSelect instanceof HTMLSelectElement ? els.typeSelect.value : 'text';
        const options = els.optionsInput instanceof HTMLTextAreaElement ? els.optionsInput.value : '';
        const fullWidth = els.fullWidthInput instanceof HTMLInputElement && els.fullWidthInput.checked ? '1' : '0';

        setCustomFieldsManageFeedback();
        if (els.saveBtn instanceof HTMLButtonElement) {
            els.saveBtn.disabled = true;
        }

        try {
            const data = await crmRequest(customFieldApi.saveDef, {
                field_id: fieldId,
                label,
                tab,
                type,
                options,
                full_width: fullWidth,
            });

            const savedId = data.field?.id || fieldId;
            if (Array.isArray(data.custom_field_defs)) {
                customFieldDefs = data.custom_field_defs;
                board.dataset.customFieldDefs = JSON.stringify(data.custom_field_defs);
                const snapshot = collectCustomFields();
                renderCustomFieldMounts(snapshot);
            }

            const savedDef = customFieldDefs.find((item) => item.id === savedId) || null;
            fillCustomFieldsManageForm(savedDef);
            setCustomFieldsManageFeedback('Champ enregistré.', 'success');
        } catch (error) {
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Enregistrement impossible.';
            setCustomFieldsManageFeedback(message);
        } finally {
            if (els.saveBtn instanceof HTMLButtonElement) {
                els.saveBtn.disabled = false;
            }
        }
    };

    const closeCustomFieldDeleteModal = () => {
        if (!(customFieldDeleteModal instanceof HTMLElement)) {
            return;
        }
        closeCrmModal(customFieldDeleteModal, {
            onClosed: () => {
                pendingCustomFieldDeleteId = null;
            },
        });
    };

    const openCustomFieldDeleteModal = (fieldId) => {
        if (!(customFieldDeleteModal instanceof HTMLElement) || !canManageCustomFields) {
            return;
        }

        const def = customFieldDefs.find((item) => item.id === fieldId);
        if (!def) {
            return;
        }

        const textEl = customFieldDeleteModal.querySelector('[data-contact-custom-field-delete-text]');
        const label = def.label || 'ce champ';
        if (textEl instanceof HTMLElement) {
            textEl.textContent = `Voulez-vous supprimer le champ « ${label} » ? Il disparaîtra de toutes les fiches ${customFieldsEntityLabel}.`;
        }

        pendingCustomFieldDeleteId = fieldId;
        openCrmModal(customFieldDeleteModal, {
            onOpened: () => customFieldDeleteModal.querySelector('[data-contact-custom-field-delete-confirm]')?.focus(),
        });
    };

    const confirmCustomFieldDelete = async () => {
        const fieldId = pendingCustomFieldDeleteId;
        if (!fieldId || !canManageCustomFields) {
            return;
        }

        const confirmBtn = customFieldDeleteModal?.querySelector('[data-contact-custom-field-delete-confirm]');
        if (confirmBtn instanceof HTMLButtonElement) {
            confirmBtn.disabled = true;
        }

        try {
            const data = await crmRequest(customFieldApi.deleteDef, { field_id: fieldId });
            if (Array.isArray(data.custom_field_defs)) {
                adoptCustomFieldDefs(data.custom_field_defs);
            }
            fillCustomFieldsManageForm(null);
            closeCustomFieldDeleteModal();
        } catch (error) {
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Suppression impossible.';
            setCustomFieldsManageFeedback(message);
        } finally {
            if (confirmBtn instanceof HTMLButtonElement) {
                confirmBtn.disabled = false;
            }
        }
    };

    const formatContactCount = (total) => {
        const safeTotal = Math.max(0, Number(total) || 0);
        const template = safeTotal === 1
            ? (board.dataset.countSingular || '%d contact')
            : (board.dataset.countPlural || '%d contacts');

        return template.replace('%d', String(safeTotal));
    };

    const updateTotalCount = (total) => {
        if (countEl) {
            countEl.textContent = formatContactCount(total);
        }
    };

    const incrementTotalCount = () => {
        const match = countEl?.textContent?.match(/\d+/);
        const current = match ? parseInt(match[0], 10) : 0;
        updateTotalCount(Number.isFinite(current) ? current + 1 : 1);
    };

    const isRemoteSyncPaused = () => {
        if (draggedCard || pointerOnCard || syncInFlight) {
            return true;
        }

        const active = document.activeElement;
        if (active instanceof HTMLInputElement && active.classList.contains('contacts-board__column-title-input')) {
            return true;
        }

        const addBtn = board.closest('.contacts-page')?.querySelector('.contacts-board__add-column-toggle')
            || document.querySelector('.contacts-board__add-column-toggle');
        if (addBtn instanceof HTMLButtonElement && addBtn.disabled) {
            return true;
        }

        if (deleteModal instanceof HTMLElement && !deleteModal.hidden) {
            return true;
        }

        if (contactDetailModal instanceof HTMLElement && !contactDetailModal.hidden) {
            return true;
        }

        return false;
    };

    const reorderColumns = (stageSlugs) => {
        stageSlugs.forEach((slug) => {
            const header = board.querySelector(
                `.contacts-board__column-header[data-stage="${CSS.escape(slug)}"]`,
            );
            const section = board.querySelector(
                `.contacts-board__column[data-stage="${CSS.escape(slug)}"]`,
            );
            if (header && headTrack) {
                headTrack.append(header);
            }
            if (section && bodyTrack) {
                bodyTrack.append(section);
            }
        });
        scheduleSyncPipelineColumnWidths();
    };

    const formatContactDate = (contact) => {
        const template = board.dataset.dateUpdatedLabel || 'Mis à jour le %s';
        const label = contact.date_display
            || (0,_utils_harmonyDates_js__WEBPACK_IMPORTED_MODULE_0__.formatDateFr)(contact.updated_at, { style: 'short' })
            || String(contact.updated_at || '');
        return template.replace('%s', label);
    };

    const contactCardPriorityLabel = (contact) => {
        if (contact.priority_label) {
            return contact.priority_label;
        }
        const map = { high: 'Haute', medium: 'Normale', low: 'Basse' };
        const key = contact.priority || 'medium';
        return map[key] || key;
    };

    const updateContactCardContent = (card, contact) => {
        const nameEl = card.querySelector('.contact-card__name');
        if (nameEl) {
            nameEl.textContent = contact.name || '';
        }

        const avatarEl = card.querySelector('.contact-card__avatar');
        if (avatarEl) {
            avatarEl.textContent = contact.initials || '?';
        }

        const priorityValue = contact.priority || 'medium';
        const priorityLabel = contactCardPriorityLabel(contact);
        let priorityEl = card.querySelector('.contact-card__priority');
        if (!priorityEl) {
            let nameRow = card.querySelector('.contact-card__name-row');
            const nameHeading = card.querySelector('.contact-card__name');
            if (!nameRow && nameHeading) {
                nameRow = document.createElement('div');
                nameRow.className = 'contact-card__name-row';
                nameHeading.replaceWith(nameRow);
                nameRow.append(nameHeading);
            }
            if (nameRow) {
                priorityEl = document.createElement('span');
                priorityEl.className = 'contact-card__priority';
                nameRow.append(priorityEl);
            }
        }
        if (priorityEl instanceof HTMLElement) {
            priorityEl.dataset.priority = priorityValue;
            priorityEl.textContent = priorityLabel;
            priorityEl.title = `Priorité : ${priorityLabel}`;
        }

        let companyEl = card.querySelector('.contact-card__company');
        if (contact.company) {
            if (!companyEl) {
                companyEl = document.createElement('p');
                companyEl.className = 'contact-card__company';
                card.querySelector('.contact-card__meta')?.append(companyEl);
            }
            companyEl.textContent = contact.company;
        } else if (companyEl) {
            companyEl.remove();
        }

        let emailEl = card.querySelector('.contact-card__email');
        if (contact.email) {
            if (!emailEl) {
                emailEl = document.createElement('p');
                emailEl.className = 'contact-card__email';
                card.querySelector('article')?.append(emailEl);
            }
            emailEl.textContent = contact.email;
        } else if (emailEl) {
            emailEl.remove();
        }

        const dateEl = card.querySelector('.contact-card__date');
        if (dateEl) {
            dateEl.textContent = formatContactDate(contact);
        }
    };

    const createContactCard = (contact) => {
        const card = document.createElement('li');
        card.className = 'contacts-board__card';
        card.dataset.contactId = contact.id;
        card.dataset.stage = contact.stage;
        card.tabIndex = 0;
        card.setAttribute('role', 'button');
        card.setAttribute('aria-label', `Ouvrir la fiche de ${contact.name || 'contact'}`);

        const companyBlock = contact.company
            ? `<p class="contact-card__company">${escapeHtml(contact.company)}</p>`
            : '';
        const emailBlock = contact.email
            ? `<p class="contact-card__email">${escapeHtml(contact.email)}</p>`
            : '';

        const priorityValue = contact.priority || 'medium';
        const priorityLabel = contactCardPriorityLabel(contact);

        card.innerHTML = `
            <article class="contact-card">
                <div class="contact-card__top">
                    <div class="contact-card__avatar" aria-hidden="true">${escapeHtml(contact.initials || '?')}</div>
                    <div class="contact-card__meta">
                        <div class="contact-card__name-row">
                            <h3 class="contact-card__name">${escapeHtml(contact.name || '')}</h3>
                            <span class="contact-card__priority" data-priority="${escapeHtml(priorityValue)}" title="Priorité : ${escapeHtml(priorityLabel)}">${escapeHtml(priorityLabel)}</span>
                        </div>
                        ${companyBlock}
                    </div>
                </div>
                ${emailBlock}
                <p class="contact-card__date">${escapeHtml(formatContactDate(contact))}</p>
            </article>
        `;

        bindCardDrag(card);
        return card;
    };

    const findContactCard = (contactId) => {
        const id = String(contactId);
        const cards = board.querySelectorAll('.contacts-board__card');
        for (const card of cards) {
            if (card instanceof HTMLElement && card.dataset.contactId === id) {
                return card;
            }
        }
        return null;
    };

    const applyRemoteBoardState = (state) => {
        if (!state?.stages) {
            return;
        }

        const stageEntries = Object.entries(state.stages);
        const stageSlugs = stageEntries.map(([slug]) => slug);
        const knownSlugs = new Set(stageSlugs);

        stageEntries.forEach(([slug, label]) => {
            if (isProjectBoard && isProjectArchiveStage(slug) && !showArchivedProjects) {
                return;
            }

            let header = board.querySelector(
                `.contacts-board__column-header[data-stage="${CSS.escape(slug)}"]`,
            );
            let column = board.querySelector(
                `.contacts-board__column[data-stage="${CSS.escape(slug)}"]`,
            );

            if (!header || !column) {
                if (isProjectBoard && isProjectArchiveStage(slug)) {
                    mountProjectArchiveColumnRef();
                    header = board.querySelector(
                        `.contacts-board__column-header[data-stage="${CSS.escape(slug)}"]`,
                    );
                    column = board.querySelector(
                        `.contacts-board__column[data-stage="${CSS.escape(slug)}"]`,
                    );
                    if (!header || !column) {
                        return;
                    }
                } else {
                    const created = createColumnElements(slug, label);
                    if (!header) {
                        headTrack?.append(created.header);
                        header = created.header;
                    }
                    if (!column) {
                        bodyTrack?.append(created.section);
                        column = created.section;
                    }
                }
            }

            const titleInput = header.querySelector('.contacts-board__column-title-input');
            if (
                titleInput instanceof HTMLInputElement
                && document.activeElement !== titleInput
            ) {
                titleInput.value = label;
                titleInput.dataset.initialLabel = label;
            }
        });

        board.querySelectorAll('.contacts-board__column-header[data-stage], .contacts-board__column[data-stage]').forEach((el) => {
            const slug = el.dataset.stage;
            if (slug && !knownSlugs.has(slug)) {
                removeColumnFromDom(slug);
            }
        });

        const reorderSlugs = isProjectBoard && !showArchivedProjects
            ? stageSlugs.filter((slug) => !isProjectArchiveStage(slug))
            : stageSlugs;
        reorderColumns(reorderSlugs);

        if (state.lazy_sync) {
            const stageCounts = state.stage_counts && typeof state.stage_counts === 'object'
                ? state.stage_counts
                : {};

            Object.entries(stageCounts).forEach(([slug, totalValue]) => {
                const list = board.querySelector(
                    `.contacts-board__cards[data-stage="${CSS.escape(slug)}"]`,
                );
                if (!(list instanceof HTMLElement)) {
                    return;
                }

                const total = parseInt(String(totalValue), 10);
                if (Number.isNaN(total)) {
                    return;
                }

                const previousTotal = getColumnLazyTotal(list);
                list.dataset.lazyTotal = String(total);
                updateColumnBadge(list);

                if (previousTotal !== total) {
                    reloadColumnFirstPage(slug);
                }
            });

            if (typeof state.total === 'number') {
                updateTotalCount(state.total);
            }

            if (isProjectBoard) {
                setArchiveColumnsVisible(showArchivedProjects);
                if (typeof state.total_archived === 'number') {
                    updateArchivedProjectsCountBadge(state.total_archived);
                }
            }

            ensureAllCardsDraggable();
            scheduleSyncPipelineColumnWidths();
            return;
        }

        const contacts = Array.isArray(state.contacts)
            ? state.contacts
            : (Array.isArray(state.projects) ? state.projects : []);
        const byStage = new Map();
        contacts.forEach((contact) => {
            if (!byStage.has(contact.stage)) {
                byStage.set(contact.stage, []);
            }
            byStage.get(contact.stage).push(contact);
        });

        const remoteIds = new Set(contacts.map((contact) => String(contact.id)));

        const topsBeforeByList = new Map();
        board.querySelectorAll('.contacts-board__cards').forEach((list) => {
            topsBeforeByList.set(list, snapshotCardTops(list));
        });

        const affectedLists = new Set();
        const landedCards = [];

        contacts.forEach((contact) => {
            const targetList = board.querySelector(
                `.contacts-board__cards[data-stage="${CSS.escape(contact.stage)}"]`,
            );
            if (!targetList) {
                return;
            }

            let card = findContactCard(contact.id);
            const fromList = card instanceof HTMLElement
                ? card.closest('.contacts-board__cards')
                : null;
            const stageChanged = card instanceof HTMLElement && card.dataset.stage !== contact.stage;

            if (!card) {
                card = createContactCard(contact);
                landedCards.push(card);
                affectedLists.add(targetList);
            } else {
                updateContactCardContent(card, contact);
                if (stageChanged) {
                    landedCards.push(card);
                }
                card.dataset.stage = contact.stage;
            }

            if (fromList instanceof HTMLElement && fromList !== targetList) {
                affectedLists.add(fromList);
                affectedLists.add(targetList);
            }

            targetList.append(card);
        });

        stageSlugs.forEach((slug) => {
            const list = board.querySelector(`.contacts-board__cards[data-stage="${CSS.escape(slug)}"]`);
            if (!list) {
                return;
            }

            const stageContacts = byStage.get(slug) || [];
            stageContacts.forEach((contact) => {
                const card = findContactCard(contact.id);
                if (card) {
                    list.append(card);
                }
            });
            affectedLists.add(list);
        });

        affectedLists.forEach((list) => {
            const topsBefore = topsBeforeByList.get(list);
            if (topsBefore) {
                playReflowAnimation(list, topsBefore);
            }
            updateColumnBadge(list);
        });

        landedCards.forEach((card) => markCardLanded(card));

        board.querySelectorAll('.contacts-board__card').forEach((card) => {
            if (!remoteIds.has(card.dataset.contactId || '')) {
                const parent = card.closest('.contacts-board__cards');
                card.remove();
                if (parent instanceof HTMLElement) {
                    updateColumnBadge(parent);
                }
            }
        });

        if (typeof state.total === 'number') {
            updateTotalCount(state.total);
        }

        if (isProjectBoard) {
            setArchiveColumnsVisible(showArchivedProjects);
            if (typeof state.total_archived === 'number') {
                updateArchivedProjectsCountBadge(state.total_archived);
            }
        }

        ensureAllCardsDraggable();
        scheduleSyncPipelineColumnWidths();
    };

    const pollBoardState = async () => {
        if (isRemoteSyncPaused()) {
            return;
        }

        syncInFlight = true;
        try {
            const data = await crmRequest(pipelineApi.getBoard, {
                revision: String(boardRevision),
            });

            if (data.unchanged) {
                return;
            }

            applyRemoteBoardState(data);
            if (data.revision !== undefined) {
                adoptRevision(data.revision);
            }
        } catch (error) {
            // prochain cycle
        } finally {
            syncInFlight = false;
        }
    };

    const SYNC_INTERVAL_MS = 2000;
    let syncTimer = null;

    const startBoardSync = () => {
        if (syncTimer !== null) {
            return;
        }

        const schedule = () => {
            syncTimer = window.setTimeout(async () => {
                syncTimer = null;
                if (document.visibilityState === 'visible') {
                    await pollBoardState();
                }
                schedule();
            }, SYNC_INTERVAL_MS);
        };

        schedule();
        pollBoardState();
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                pollBoardState();
            }
        });
    };

    board.querySelectorAll('.contacts-board__cards').forEach(bindCardsList);
    board.querySelectorAll('.contacts-board__column-title-input').forEach(bindRenameInput);
    board.querySelectorAll('.contacts-board__column-delete').forEach(bindDeleteButton);

    deleteModal?.querySelectorAll('[data-modal-close]').forEach((el) => {
        el.addEventListener('click', closeDeleteModal);
    });

    modalConfirm?.addEventListener('click', async () => {
        if (!(modalConfirm instanceof HTMLButtonElement) || !pendingDeleteStage) {
            return;
        }

        modalConfirm.disabled = true;
        try {
            await crmRequest(pipelineApi.deleteStage, { stage: pendingDeleteStage });
            removeColumnFromDom(pendingDeleteStage);
            closeDeleteModal();
        } catch (error) {
            if (modalText instanceof HTMLElement && error instanceof Error && error.message) {
                modalText.textContent = error.message;
            }
            modalConfirm.disabled = getColumnContactCount(pendingDeleteStage) > 0;
        }
    });

    crmPageRoot.querySelector('[data-contact-create]')?.addEventListener('click', (event) => {
        if (!(event.target instanceof HTMLButtonElement)) {
            return;
        }
        event.preventDefault();
        openNewContactModal({}, event.target);
    });

    board.addEventListener('click', (event) => {
        if (blockCardClick || !(event.target instanceof Element)) {
            return;
        }
        const card = event.target.closest('.contacts-board__card');
        if (!(card instanceof HTMLElement)) {
            return;
        }
        event.preventDefault();
        openContactDetailModal(card.dataset.contactId, card);
    });

    board.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ' ') {
            return;
        }
        const card = event.target.closest('.contacts-board__card');
        if (!(card instanceof HTMLElement)) {
            return;
        }
        event.preventDefault();
        openContactDetailModal(card.dataset.contactId, card);
    });

    contactDetailModal?.querySelectorAll('[data-modal-close]').forEach((el) => {
        el.addEventListener('click', closeContactDetailModal);
    });

    contactTabsRoot?.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }
        const tabBtn = event.target.closest('[data-contact-tab]');
        if (!(tabBtn instanceof HTMLButtonElement)) {
            return;
        }
        activateContactTab(tabBtn.dataset.contactTab || 'overview');
    });

    contactForm?.addEventListener('input', (event) => {
        if (!(event.target instanceof HTMLElement)) {
            return;
        }
        if (event.target.matches('[data-custom-field-input]') && event.target.dataset.customFieldId) {
            markCustomFieldTouched(event.target.dataset.customFieldId);
        }
        if (!event.target.matches('[data-contact-live], [data-contact-detail-stage], [name="source"], [name="priority"], [data-custom-field-input]')) {
            return;
        }
        refreshContactPresentation();
    });

    contactForm?.addEventListener('change', (event) => {
        if (!(event.target instanceof HTMLElement)) {
            return;
        }
        if (event.target.matches('[data-custom-field-input]') && event.target.dataset.customFieldId) {
            markCustomFieldTouched(event.target.dataset.customFieldId);
            refreshContactPresentation();
        }

        if (event.target.matches('[data-contact-detail-stage], [name="source"], [name="priority"], [data-task-done]')) {
            const taskRow = event.target.closest('[data-contact-task]');
            if (taskRow instanceof HTMLElement) {
                updateContactTaskRowState(taskRow);
            }
            refreshContactPresentation();
        }

        if (event.target instanceof HTMLInputElement && event.target.dataset.customFieldFilePicker) {
            const file = event.target.files?.[0];
            const fieldId = event.target.dataset.customFieldFilePicker;
            if (!file || !fieldId) {
                return;
            }

            event.target.disabled = true;
            uploadCustomFieldDocument(fieldId, file)
                .catch((error) => {
                    const message = error instanceof Error && error.message !== 'request_failed'
                        ? error.message
                        : 'Téléversement impossible.';
                    setContactFeedback(message);
                    event.target.value = '';
                })
                .finally(() => {
                    event.target.disabled = contactSaveBtn instanceof HTMLButtonElement && contactSaveBtn.disabled;
                });
        }
    });

    contactForm?.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }
        const removeBtn = event.target.closest('[data-contact-custom-field-file-remove]');
        if (!(removeBtn instanceof HTMLButtonElement) || !removeBtn.dataset.contactCustomFieldFileRemove) {
            return;
        }
        const fieldId = removeBtn.dataset.contactCustomFieldFileRemove;
        const wrap = contactForm?.querySelector(`[data-contact-custom-field-file="${CSS.escape(fieldId)}"]`);
        syncDocumentFieldPreview(wrap, '');
        delete loadedCustomFieldsSnapshot[fieldId];
        markCustomFieldTouched(fieldId);
        refreshOverviewCustomFields();
        refreshContactPresentation();
    });

    customFieldsManageOpen?.addEventListener('click', openCustomFieldsManageModal);

    mboxImportOpen?.addEventListener('click', openMboxImportModal);

    mboxImportModal?.querySelectorAll('[data-contact-mbox-import-close]').forEach((el) => {
        el.addEventListener('click', closeMboxImportModal);
    });

    mboxImportForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!(mboxImportForm instanceof HTMLFormElement)) {
            return;
        }

        const fileInput = mboxImportForm.querySelector('[data-contact-mbox-import-file]');
        const stageSelect = mboxImportForm.querySelector('[data-contact-mbox-import-stage]');
        const file = fileInput instanceof HTMLInputElement ? fileInput.files?.[0] : null;
        const stage = stageSelect instanceof HTMLSelectElement ? stageSelect.value : '';
        const useAiInput = mboxImportForm.querySelector('[data-contact-mbox-import-use-ai]');
        const useAiClassification = useAiInput instanceof HTMLInputElement && useAiInput.checked ? '1' : '0';

        if (!(file instanceof File)) {
            setMboxImportFeedback('Choisissez un fichier .mbox.');
            return;
        }

        const mboxMaxUploadBytes = parseInt(board.dataset.mboxMaxUploadBytes || '0', 10);
        if (mboxMaxUploadBytes > 0 && file.size > mboxMaxUploadBytes) {
            const formatMboxByteSize = (bytes) => {
                const units = ['o', 'Ko', 'Mo', 'Go'];
                let size = bytes;
                let unitIndex = 0;
                while (size >= 1024 && unitIndex < units.length - 1) {
                    size /= 1024;
                    unitIndex += 1;
                }
                const rounded = unitIndex === 0 ? Math.round(size) : Math.round(size * 10) / 10;
                return `${rounded} ${units[unitIndex]}`;
            };
            setMboxImportFeedback(
                `Fichier trop lourd (${formatMboxByteSize(file.size)}). Limite actuelle du serveur : ${formatMboxByteSize(mboxMaxUploadBytes)}. Après mise à jour Docker (nginx + PHP), rechargez la page.`,
            );
            return;
        }

        setMboxImportFeedback();
        if (mboxImportSubmit instanceof HTMLButtonElement) {
            mboxImportSubmit.disabled = true;
        }

        try {
            let data = await crmRequest('harmony_import_contacts_mbox', {
                mbox: file,
                stage,
                use_ai_classification: useAiClassification,
            });

            while (data && data.done === false && typeof data.import_id === 'string' && data.import_id !== '') {
                const progress = typeof data.progress === 'string' && data.progress !== ''
                    ? data.progress
                    : 'Import en cours…';
                setMboxImportFeedback(progress, 'info');

                // eslint-disable-next-line no-await-in-loop
                data = await crmRequest('harmony_import_contacts_mbox', {
                    import_id: data.import_id,
                });
            }

            const stats = data.stats && typeof data.stats === 'object' ? data.stats : {};
            const msg = typeof data.message === 'string' && data.message !== ''
                ? data.message
                : `${stats.created ?? 0} contact(s) créé(s).`;
            const detail = typeof stats.messages === 'number' && stats.messages > 0
                ? ` ${stats.messages} message(s) analysé(s), ${stats.addresses ?? 0} adresse(s) distincte(s).`
                : '';

            setMboxImportFeedback(`${msg}${detail}`, 'success');

            if (data.revision !== undefined) {
                adoptRevision(data.revision);
            }

            if ((stats.created ?? 0) > 0) {
                window.setTimeout(() => {
                    window.location.reload();
                }, 1200);
            }
        } catch (error) {
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Import impossible.';
            setMboxImportFeedback(message);
        } finally {
            if (mboxImportSubmit instanceof HTMLButtonElement) {
                mboxImportSubmit.disabled = false;
            }
        }
    });

    customFieldsManageModal?.querySelectorAll('[data-contact-custom-fields-manage-close]').forEach((el) => {
        el.addEventListener('click', closeCustomFieldsManageModal);
    });

    customFieldsManageModal?.querySelector('[data-contact-custom-fields-manage-new]')?.addEventListener('click', () => {
        fillCustomFieldsManageForm(null);
        getCustomFieldsManageFormElements()?.labelInput?.focus();
    });

    customFieldsManageModal?.querySelector('[data-contact-custom-fields-manage-type]')?.addEventListener('change', () => {
        syncCustomFieldsManageOptionsVisibility();
    });

    customFieldsManageModal?.querySelector('[data-contact-custom-fields-manage-list]')?.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }
        const pickBtn = event.target.closest('[data-contact-custom-fields-manage-pick]');
        if (!(pickBtn instanceof HTMLButtonElement) || !pickBtn.dataset.contactCustomFieldsManagePick) {
            return;
        }
        const def = customFieldDefs.find((item) => item.id === pickBtn.dataset.contactCustomFieldsManagePick);
        if (def) {
            fillCustomFieldsManageForm(def);
        }
    });

    customFieldsManageModal?.querySelector('[data-contact-custom-fields-manage-form]')?.addEventListener('submit', (event) => {
        event.preventDefault();
        saveCustomFieldsManageForm();
    });

    customFieldsManageModal?.querySelector('[data-contact-custom-fields-manage-delete]')?.addEventListener('click', () => {
        const els = getCustomFieldsManageFormElements();
        const fieldId = els?.idInput instanceof HTMLInputElement ? els.idInput.value.trim() : '';
        if (fieldId !== '') {
            openCustomFieldDeleteModal(fieldId);
        }
    });

    customFieldDeleteModal?.querySelectorAll('[data-contact-custom-field-delete-close]').forEach((el) => {
        el.addEventListener('click', closeCustomFieldDeleteModal);
    });

    const setProjectArchivedState = async (archive) => {
        if (!isProjectBoard || !(pipelineApi.archive)) {
            return;
        }
        const contactId = contactHiddenId instanceof HTMLInputElement ? contactHiddenId.value.trim() : '';
        if (contactId === '') {
            return;
        }

        const activeBtn = archive ? projectArchiveBtn : projectUnarchiveBtn;
        if (activeBtn instanceof HTMLButtonElement) {
            activeBtn.disabled = true;
        }
        setContactFeedback();

        try {
            const data = await crmRequest(pipelineApi.archive, {
                project_id: contactId,
                archive: archive ? '1' : '0',
            });
            const entity = pickBoardEntity(data);
            if (!entity) {
                throw new Error('request_failed');
            }
            fillContactForm(entity, { preserveTab: true });
            reconcileProjectCardAfterArchiveChange(entity);
            if (typeof data.total_archived === 'number') {
                updateArchivedProjectsCountBadge(data.total_archived);
            }
            if (typeof data.total === 'number') {
                updateTotalCount(data.total);
            }
            const successMessage = typeof data.message === 'string' && data.message !== ''
                ? data.message
                : (archive ? 'Projet archivé.' : 'Projet restauré.');
            setContactFeedback(successMessage, 'success');
        } catch (error) {
            const message = error instanceof Error && error.message
                ? error.message
                : 'Action impossible.';
            setContactFeedback(message);
        } finally {
            if (activeBtn instanceof HTMLButtonElement) {
                activeBtn.disabled = false;
            }
        }
    };

    projectArchiveBtn?.addEventListener('click', (event) => {
        event.preventDefault();
        setProjectArchivedState(true);
    });

    projectUnarchiveBtn?.addEventListener('click', (event) => {
        event.preventDefault();
        setProjectArchivedState(false);
    });

    contactDeleteBtn?.addEventListener('click', () => {
        openContactDeleteModal();
    });

    contactDeleteModal?.querySelectorAll('[data-contact-delete-modal-close]').forEach((el) => {
        el.addEventListener('click', closeContactDeleteModal);
    });
    contactDeleteModal?.querySelector('[data-contact-delete-modal-confirm]')?.addEventListener('click', () => {
        confirmContactDelete();
    });

    customFieldDeleteModal?.querySelector('[data-contact-custom-field-delete-confirm]')?.addEventListener('click', () => {
        confirmCustomFieldDelete();
    });

    contactTaskAdd?.addEventListener('click', () => {
        if (!(contactTasksList instanceof HTMLElement) || contactTaskAdd.disabled) {
            return;
        }

        const row = createContactTaskRow({
            id: generateContactTaskId(),
            title: '',
            due_date: '',
            assignee_id: 0,
            done: false,
            comment: '',
        }, cachedAssignableUsers);

        if (row) {
            contactTasksList.append(row);
            updateContactTasksEmptyState();
            row.querySelector('[data-task-title]')?.focus();
            refreshContactPresentation();
        }
    });

    contactTasksList?.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }
        const removeBtn = event.target.closest('[data-task-remove]');
        if (!(removeBtn instanceof HTMLButtonElement)) {
            return;
        }
        removeBtn.closest('[data-contact-task]')?.remove();
        updateContactTasksEmptyState();
        refreshContactPresentation();
    });

    contactForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!(contactForm instanceof HTMLFormElement) || !(contactSaveBtn instanceof HTMLButtonElement)) {
            return;
        }
        if (contactSaveBtn.disabled) {
            return;
        }

        const contactId = contactHiddenId instanceof HTMLInputElement ? contactHiddenId.value.trim() : '';
        const nameInput = contactForm.querySelector('#contact-detail-name');
        const companyInput = contactForm.querySelector('#contact-detail-company');
        const emailInput = contactForm.querySelector('#contact-detail-email');
        const phoneInput = contactForm.querySelector('#contact-detail-phone');
        const notesInput = contactForm.querySelector('#contact-detail-notes');
        const name = nameInput instanceof HTMLInputElement ? nameInput.value.trim() : '';

        if (name === '') {
            setContactFeedback(isProjectBoard ? 'Le nom du projet est obligatoire.' : 'Le nom est obligatoire.');
            nameInput?.focus();
            activateContactTab('identity');
            return;
        }

        setContactFeedback();
        contactSaveBtn.disabled = true;

        const payload = {
            [entityIdParam]: contactId,
            name,
            company: isProjectBoard
                ? projectClientDisplayFromForm()
                : (companyInput instanceof HTMLInputElement ? companyInput.value.trim() : ''),
            email: emailInput instanceof HTMLInputElement ? emailInput.value.trim() : '',
            phone: phoneInput instanceof HTMLInputElement ? phoneInput.value.trim() : '',
            notes: notesInput instanceof HTMLTextAreaElement ? notesInput.value : '',
            stage: contactStageSelect instanceof HTMLSelectElement ? contactStageSelect.value : '',
        };

        if (!isProjectBoard) {
            contactProfileFieldNames.forEach((fieldName) => {
                const field = contactForm.querySelector(`[name="${fieldName}"]`);
                payload[fieldName] = field instanceof HTMLInputElement
                    || field instanceof HTMLTextAreaElement
                    || field instanceof HTMLSelectElement
                    ? field.value
                    : '';
            });

            payload.tasks = JSON.stringify(collectContactTasks());
        } else {
            const priorityField = contactForm.querySelector('[name="priority"]');
            payload.priority = priorityField instanceof HTMLSelectElement ? priorityField.value : 'medium';
            const dealField = contactForm.querySelector('[name="deal_value"]');
            payload.deal_value = dealField instanceof HTMLInputElement ? dealField.value.trim() : '';
            const projectContactId = contactForm.querySelector('[data-project-field-contact-id]');
            const projectOrgId = contactForm.querySelector('[data-project-field-organization-id]');
            payload.contact_id = projectContactId instanceof HTMLInputElement ? projectContactId.value.trim() : '';
            payload.organization_id = projectOrgId instanceof HTMLInputElement ? projectOrgId.value.trim() : '';
        }

        if (customFieldDefs.length > 0) {
            const allCustomFields = collectCustomFields();
            const customFieldsPayload = {};
            customFieldDefs.forEach((def) => {
                const fieldId = def?.id;
                if (!fieldId) {
                    return;
                }
                customFieldsPayload[fieldId] = allCustomFields[fieldId] ?? '';
            });
            payload.custom_fields = customFieldsPayload;
            if (touchedCustomFieldIds.size > 0) {
                payload.custom_fields_touched = JSON.stringify([...touchedCustomFieldIds]);
            }
        }

        const activeTab = getActiveContactTab();

        const isCreate = contactId === '';
        const ajaxAction = isCreate ? pipelineApi.create : pipelineApi.update;

        try {
            const data = await crmRequest(ajaxAction, payload);

            const savedEntity = pickBoardEntity(data);
            if (savedEntity) {
                fillContactForm(savedEntity, { preserveTab: true });
                activateContactTab(activeTab);
                applyContactToBoard(savedEntity);
                const successMessage = typeof data.message === 'string' && data.message !== ''
                    ? data.message
                    : (isCreate
                        ? (isProjectBoard ? 'Projet créé.' : 'Contact créé.')
                        : (isProjectBoard ? 'Projet enregistré.' : 'Contact enregistré.'));
                setContactFeedback(successMessage, 'success');
            }
        } catch (error) {
            const message = error instanceof Error && error.message
                ? error.message
                : 'Enregistrement impossible.';
            setContactFeedback(message);
        } finally {
            if (contactSaveBtn instanceof HTMLButtonElement) {
                contactSaveBtn.disabled = false;
            }
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }
        if (contactDeleteModal instanceof HTMLElement && !contactDeleteModal.hidden) {
            closeContactDeleteModal();
            return;
        }
        if (customFieldDeleteModal instanceof HTMLElement && !customFieldDeleteModal.hidden) {
            closeCustomFieldDeleteModal();
            return;
        }
        if (mboxImportModal instanceof HTMLElement && !mboxImportModal.hidden) {
            closeMboxImportModal();
            return;
        }
        if (customFieldsManageModal instanceof HTMLElement && !customFieldsManageModal.hidden) {
            closeCustomFieldsManageModal();
            return;
        }
        if (contactDetailModal instanceof HTMLElement && !contactDetailModal.hidden) {
            closeContactDetailModal();
            return;
        }
        if (deleteModal instanceof HTMLElement && !deleteModal.hidden) {
            closeDeleteModal();
        }
    });

    const addColumnToggle = crmPageRoot.querySelector('.contacts-board__add-column-toggle')
        || document.querySelector('.contacts-board__add-column-toggle');

    const focusColumnTitle = (stage) => {
        const input = board.querySelector(
            `.contacts-board__column-title-input[data-stage="${CSS.escape(stage)}"]`,
        );
        if (!(input instanceof HTMLInputElement)) {
            return;
        }

        requestAnimationFrame(() => {
            input.focus();
            input.select();
        });
    };

    addColumnToggle?.addEventListener('click', async () => {
        if (!(addColumnToggle instanceof HTMLButtonElement)) {
            return;
        }

        const defaultLabel = board.dataset.defaultColumnLabel || 'Nouvelle colonne';
        addColumnToggle.disabled = true;

        try {
            const data = await crmRequest(pipelineApi.addStage, { label: defaultLabel });
            const slug = data.stage;
            const label = data.label || defaultLabel;
            const { header, section } = createColumnElements(slug, label);

            headTrack?.append(header);
            bodyTrack?.append(section);

            if (bodyScroller) {
                bodyScroller.scrollTo({
                    left: bodyScroller.scrollWidth,
                    behavior: prefersReducedMotion ? 'auto' : 'smooth',
                });
            }

            focusColumnTitle(slug);
            scheduleSyncPipelineColumnWidths();
        } catch (error) {
            // silencieux : l’utilisateur peut réessayer
        } finally {
            addColumnToggle.disabled = false;
        }
    });

    if (!isProjectBoard) {
        renderCustomFieldMounts();
    }

    contactFinancesLists?.addEventListener('click', async (event) => {
        if (!isProjectBoard || !(event.target instanceof Element)) {
            return;
        }
        const unlinkBtn = event.target.closest('[data-project-finance-unlink]');
        if (!(unlinkBtn instanceof HTMLButtonElement)) {
            return;
        }
        const row = unlinkBtn.closest('[data-finance-doc-id]');
        const documentId = row instanceof HTMLElement ? row.dataset.financeDocId : '';
        const projectId = contactHiddenId instanceof HTMLInputElement ? contactHiddenId.value.trim() : '';
        if (documentId === '' || projectId === '') {
            return;
        }
        unlinkBtn.disabled = true;
        try {
            await crmRequest('harmony_finances_unlink_document_from_project', {
                project_id: projectId,
                document_id: documentId,
            });
            contactFinancesLoadedForId = '';
            await loadContactFinances(projectId);
        } catch {
            unlinkBtn.disabled = false;
        }
    });

    if (isProjectBoard) {
        bindProjectFinanceLinkPicker(projectFinanceLinkSearch);
        bindProjectClientCombobox();
        unmountProjectArchiveColumnRef();
        setArchiveColumnsVisible(false);
        showArchivedCheckbox?.addEventListener('change', () => {
            if (!(showArchivedCheckbox instanceof HTMLInputElement)) {
                return;
            }
            setArchiveColumnsVisible(showArchivedCheckbox.checked);
            if (contactStageSelect instanceof HTMLSelectElement) {
                populateStageSelect(lastProjectStagesForSelect, contactStageSelect.value);
            }
        });
    }

    initColumnLazyLoad();

    const deepLinkParam = isProjectBoard ? 'harmony_project' : 'harmony_contact';
    const deepLinkEntityId = new URLSearchParams(window.location.search).get(deepLinkParam);
    if (deepLinkEntityId) {
        openContactDetailModal(deepLinkEntityId);
    }

    startBoardSync();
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
//# sourceMappingURL=2f590088aa620c97d700.js.map