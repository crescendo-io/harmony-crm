export default function contactsBoard(board) {
    if (!board || !window.ParamsData?.harmony_contact_nonce) {
        return;
    }

    let draggedCard = null;
    let sourceList = null;
    let pointerOnCard = false;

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

    initFloatingTooltips(board.closest('.contacts-page') || document.body);

    const updateColumnBadge = (list) => {
        const stage = list.dataset.stage;
        const badge = stage
            ? board.querySelector(`.contacts-board__column-badge[data-stage="${CSS.escape(stage)}"]`)
            : null;
        const cards = list.querySelectorAll('.contacts-board__card');
        if (badge) {
            badge.textContent = String(cards.length);
        }

        let emptyState = list.querySelector('.contacts-board__empty');
        if (cards.length === 0 && !emptyState) {
            emptyState = document.createElement('li');
            emptyState.className = 'contacts-board__empty';
            emptyState.textContent = board.dataset.emptyLabel || 'Aucun contact';
            list.appendChild(emptyState);
        } else if (cards.length > 0 && emptyState) {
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

    const crmRequest = async (action, params = {}) => {
        const body = new URLSearchParams({
            action,
            nonce: ParamsData.harmony_contact_nonce,
            ...params,
        });

        const response = await fetch(ParamsData.wp_ajax_url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body,
        });

        const payload = await response.json();
        if (!payload.success) {
            throw new Error(payload.data?.message || 'request_failed');
        }

        if (payload.data?.revision !== undefined) {
            adoptRevision(payload.data.revision);
        }

        return payload.data;
    };

    const persistStage = async (contactId, stage) => {
        const id = String(contactId || '').trim();
        if (id === '') {
            return;
        }

        await crmRequest('harmony_update_contact_stage', {
            contact_id: id,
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
            draggedCard = card;
            sourceList = card.closest('.contacts-board__cards');
            card.classList.add('contacts-board__card--dragging');
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', card.dataset.contactId || '');
        });

        card.addEventListener('dragend', () => {
            clearDragoverStates();
            draggedCard = null;
            sourceList = null;
            releasePageAfterDrag();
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

            updateColumnBadge(sourceList);
            updateColumnBadge(list);

            try {
                await persistStage(contactId, stage);
            } catch (error) {
                previousParent.appendChild(draggedCard);
                draggedCard.dataset.stage = previousParent.dataset.stage || '';
                updateColumnBadge(list);
                updateColumnBadge(previousParent);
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
                const data = await crmRequest('harmony_rename_pipeline_stage', {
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
        if (!list) {
            return 0;
        }
        return list.querySelectorAll('.contacts-board__card').length;
    };

    const deleteModal = board.nextElementSibling?.matches('[data-pipeline-delete-modal]')
        ? board.nextElementSibling
        : document.querySelector('[data-pipeline-delete-modal]');
    const modalText = deleteModal?.querySelector('[data-modal-text]');
    const modalConfirm = deleteModal?.querySelector('[data-modal-confirm]');
    let pendingDeleteStage = null;
    let lastModalFocus = null;

    const closeDeleteModal = () => {
        if (!(deleteModal instanceof HTMLElement)) {
            return;
        }
        deleteModal.hidden = true;
        document.body.classList.remove('crm-modal-open');
        pendingDeleteStage = null;
        if (modalConfirm instanceof HTMLButtonElement) {
            modalConfirm.disabled = true;
        }
        if (lastModalFocus instanceof HTMLElement) {
            lastModalFocus.focus();
        }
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

        deleteModal.hidden = false;
        document.body.classList.add('crm-modal-open');
        deleteModal.querySelector('.crm-modal__btn--ghost')?.focus();
    };

    const removeColumnFromDom = (stage) => {
        board.querySelector(`.contacts-board__column-header[data-stage="${CSS.escape(stage)}"]`)?.remove();
        board.querySelector(`.contacts-board__column[data-stage="${CSS.escape(stage)}"]`)?.remove();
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

        actions.append(badge, createDeleteButton(slug));
        header.append(titleWrap, actions);
        bindRenameInput(input);

        const section = document.createElement('section');
        section.className = 'contacts-board__column';
        section.dataset.stage = slug;
        section.setAttribute('aria-labelledby', input.id);

        const list = document.createElement('ul');
        list.className = 'contacts-board__cards';
        list.dataset.stage = slug;

        const empty = document.createElement('li');
        empty.className = 'contacts-board__empty';
        empty.textContent = board.dataset.emptyLabel || 'Aucun contact';
        list.append(empty);

        section.append(list);
        bindCardsList(list);

        return { header, section };
    };

    const headTrack = board.querySelector('.contacts-board__track--headers');
    const bodyTrack = board.querySelector('.contacts-board__track--body');
    const countEl = board.closest('.contacts-page')?.querySelector('.contacts-board__count');

    const escapeHtml = (text) => {
        const node = document.createElement('div');
        node.textContent = text;
        return node.innerHTML;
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
    };

    const formatContactDate = (contact) => {
        const template = board.dataset.dateUpdatedLabel || 'Mis à jour le %s';
        return template.replace('%s', contact.date_display || contact.updated_at || '');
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

        const companyBlock = contact.company
            ? `<p class="contact-card__company">${escapeHtml(contact.company)}</p>`
            : '';
        const emailBlock = contact.email
            ? `<p class="contact-card__email">${escapeHtml(contact.email)}</p>`
            : '';

        card.innerHTML = `
            <article class="contact-card">
                <div class="contact-card__top">
                    <div class="contact-card__avatar" aria-hidden="true">${escapeHtml(contact.initials || '?')}</div>
                    <div class="contact-card__meta">
                        <h3 class="contact-card__name">${escapeHtml(contact.name || '')}</h3>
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
            let header = board.querySelector(
                `.contacts-board__column-header[data-stage="${CSS.escape(slug)}"]`,
            );
            let column = board.querySelector(
                `.contacts-board__column[data-stage="${CSS.escape(slug)}"]`,
            );

            if (!header || !column) {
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

        reorderColumns(stageSlugs);

        const contacts = Array.isArray(state.contacts) ? state.contacts : [];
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

        ensureAllCardsDraggable();
    };

    const pollBoardState = async () => {
        if (isRemoteSyncPaused()) {
            return;
        }

        syncInFlight = true;
        try {
            const data = await crmRequest('harmony_get_contacts_board', {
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
            await crmRequest('harmony_delete_pipeline_stage', { stage: pendingDeleteStage });
            removeColumnFromDom(pendingDeleteStage);
            closeDeleteModal();
        } catch (error) {
            if (modalText instanceof HTMLElement && error instanceof Error && error.message) {
                modalText.textContent = error.message;
            }
            modalConfirm.disabled = getColumnContactCount(pendingDeleteStage) > 0;
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && deleteModal instanceof HTMLElement && !deleteModal.hidden) {
            closeDeleteModal();
        }
    });

    const addColumnToggle = board.closest('.contacts-page')?.querySelector('.contacts-board__add-column-toggle')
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
            const data = await crmRequest('harmony_add_pipeline_stage', { label: defaultLabel });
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
        } catch (error) {
            // silencieux : l’utilisateur peut réessayer
        } finally {
            addColumnToggle.disabled = false;
        }
    });

    startBoardSync();
}