export default function contactsBoard(board) {
    if (!board || !window.ParamsData?.harmony_contact_nonce) {
        return;
    }

    let draggedCard = null;
    let sourceList = null;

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

    const persistStage = async (contactId, stage) => {
        if (!/^\d+$/.test(String(contactId))) {
            return;
        }

        const body = new URLSearchParams({
            action: 'harmony_update_contact_stage',
            nonce: ParamsData.harmony_contact_nonce,
            contact_id: String(contactId),
            stage,
        });

        const response = await fetch(ParamsData.wp_ajax_url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body,
        });

        const payload = await response.json();
        if (!payload.success) {
            throw new Error(payload.data?.message || 'update_failed');
        }
    };

    board.querySelectorAll('.contacts-board__cards').forEach((list) => {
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
            const topsBefore = snapshotCardTops(list);

            insertCardAtTop(list, draggedCard);
            draggedCard.dataset.stage = stage;
            playReflowAnimation(list, topsBefore);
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
    });

    board.querySelectorAll('.contacts-board__card').forEach((card) => {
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
    });
}