"use strict";
(Array.isArray(self["webpackChunkwordpress_starter_kit"]) ? self["webpackChunkwordpress_starter_kit"] : (self["webpackChunkwordpress_starter_kit"] = [])).push([["assets_js_modules_tasksBoard_js"],{

/***/ "./assets/js/modules/tasksBoard.js":
/*!*****************************************!*\
  !*** ./assets/js/modules/tasksBoard.js ***!
  \*****************************************/
/***/ (function(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": function() { return /* binding */ tasksBoard; }
/* harmony export */ });
function tasksBoard(board) {
    if (!board || !window.ParamsData?.harmony_contact_nonce) {
        return;
    }

    const tbody = board.querySelector('[data-tasks-tbody]');
    const countEl = board.querySelector('[data-tasks-count]');
    const summaryEl = board.querySelector('[data-tasks-summary]');
    const statusEl = board.querySelector('[data-tasks-status]');
    const userFilterSelect = board.querySelector('[data-tasks-user-filter]');
    const mineOnlyCheckbox = board.querySelector('[data-tasks-mine-only]');
    const hideDoneCheckbox = board.querySelector('[data-tasks-hide-done]');
    const commentModal = board.querySelector('[data-tasks-comment-modal]');
    const createModal = board.querySelector('[data-tasks-create-modal]');
    const createTaskTemplate = board.querySelector('[data-tasks-create-task-template]');
    const createTaskHost = board.querySelector('[data-tasks-create-task-host]');
    const createContactCombobox = board.querySelector('[data-tasks-create-contact-combobox]');
    const createContactHidden = board.querySelector('[data-tasks-create-contact]');
    const createContactInput = board.querySelector('[data-tasks-create-contact-input]');
    const createContactListbox = board.querySelector('[data-tasks-create-contact-listbox]');
    const createErrorEl = board.querySelector('[data-tasks-create-error]');
    const createSubmitBtn = board.querySelector('[data-tasks-create-submit]');
    const createDeleteBtn = board.querySelector('[data-tasks-create-delete]');
    const createModalTitle = board.querySelector('[data-tasks-modal-title]');
    const createOpenBtn = board.querySelector('[data-tasks-create-open]');
    if (commentModal instanceof HTMLElement && commentModal.parentElement !== document.body) {
        document.body.appendChild(commentModal);
    }
    if (createModal instanceof HTMLElement && createModal.parentElement !== document.body) {
        document.body.appendChild(createModal);
    }
    const commentTaskLabel = commentModal?.querySelector('[data-tasks-comment-task-label]');
    const commentTextarea = commentModal?.querySelector('[data-tasks-comment-text]');
    const contactsUrl = (board.dataset.contactsUrl || '').replace(/\/$/, '');
    const todayYmd = board.dataset.today || '';
    let allTasks = [];
    let assignableUsers = [];
    let createTaskEl = null;
    let taskModalMode = 'create';
    let editingOriginalContactId = '';
    const taskModalCopy = {
        createTitle: 'Nouvelle tâche',
        editTitle: 'Modifier la tâche',
        createSubmit: 'Créer la tâche',
        editSubmit: 'Enregistrer',
    };
    if (createModalTitle instanceof HTMLElement) {
        const t = createModalTitle.textContent?.trim();
        if (t) {
            taskModalCopy.createTitle = t;
        }
    }
    if (createSubmitBtn instanceof HTMLButtonElement) {
        const t = createSubmitBtn.textContent?.trim();
        if (t) {
            taskModalCopy.createSubmit = t;
        }
    }
    let createContactPlaceholder = 'Rechercher un contact…';
    let selectedContactLabel = '';
    let comboboxHighlightIndex = -1;
    let comboboxMatches = [];
    let comboboxSearchToken = 0;
    const COMBOBOX_MAX_RESULTS = 12;
    const COMBOBOX_SEARCH_DELAY_MS = 200;
    let comboboxSearchTimer = 0;
    let userFilterId = '';
    let userFilterAllLabel = 'Tous les utilisateurs';
    if (userFilterSelect instanceof HTMLSelectElement) {
        const defaultOption = userFilterSelect.querySelector('option[value=""]');
        const label = defaultOption?.textContent?.trim();
        if (label) {
            userFilterAllLabel = label;
        }
    }
    let loadToken = 0;
    let commentModalRow = null;
    const saveTimers = new WeakMap();
    const savingKeys = new Set();
    const pendingDoneByKey = new Map();
    const PENDING_DONE_MS = 2000;

    const COMMENT_ICON = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M7 9h10M7 13h6M5 4h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H9l-4 3V6a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';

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

    const escapeHtml = (value) => {
        const div = document.createElement('div');
        div.textContent = value;
        return div.innerHTML;
    };

    const taskKey = (task) => `${task.contact_id}::${task.id}`;

    const notifyTasksUpdated = () => {
        document.dispatchEvent(new CustomEvent('harmony-tasks-updated'));
    };

    const hideDone = () => hideDoneCheckbox instanceof HTMLInputElement && hideDoneCheckbox.checked;

    const contactUrl = (contactId) => {
        const id = String(contactId || '').trim();
        if (id === '' || contactsUrl === '') {
            return '';
        }
        const url = new URL(contactsUrl, window.location.origin);
        url.searchParams.set('harmony_contact', id);
        return url.toString();
    };

    const renderContactNameHtml = (task) => {
        const name = task.contact_name || '—';
        const href = contactUrl(task.contact_id);
        if (href === '') {
            return `<span class="tasks-board__contact-name">${escapeHtml(name)}</span>`;
        }
        return `<a class="tasks-board__contact-link" href="${escapeHtml(href)}">${escapeHtml(name)}</a>`;
    };

    const matchesUserFilter = (task) => {
        if (userFilterId === '') {
            return true;
        }
        return String(task.assignee_id ?? 0) === userFilterId;
    };

    const visibleTasks = () => allTasks.filter((task) => {
        if (hideDone() && task.done) {
            return false;
        }
        return matchesUserFilter(task);
    });

    const setStatus = (message = '') => {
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
    };

    const syncModalBodyLock = () => {
        const commentOpen = commentModal instanceof HTMLElement && !commentModal.hidden;
        const createOpen = createModal instanceof HTMLElement && !createModal.hidden;
        document.body.classList.toggle('crm-modal-open', commentOpen || createOpen);
    };

    const generateTaskId = () => {
        if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
            return `task_${crypto.randomUUID()}`;
        }
        return `task_${Date.now()}`;
    };

    const populateAssigneeSelect = (select, selectedId = '0') => {
        if (!(select instanceof HTMLSelectElement)) {
            return;
        }
        select.replaceChildren();
        assignableUsers.forEach((user) => {
            const option = document.createElement('option');
            option.value = String(user.id ?? '0');
            option.textContent = user.name || '';
            select.append(option);
        });
        select.value = String(selectedId ?? '0');
        select.classList.toggle('crm-field__select--empty', select.value === '' || select.value === '0');
    };

    const isTaskModalOverdue = (done, dueYmd) => (
        !done && dueYmd !== '' && todayYmd !== '' && dueYmd < todayYmd
    );

    const setTaskModalDone = (done) => {
        if (!(createTaskEl instanceof HTMLElement)) {
            return;
        }
        const doneInput = createTaskEl.querySelector('[data-task-done]');
        if (doneInput instanceof HTMLInputElement) {
            doneInput.checked = done;
        }
        updateCreateTaskDoneState();
    };

    const updateCreateTaskDoneState = () => {
        if (!(createTaskEl instanceof HTMLElement)) {
            return;
        }
        const doneInput = createTaskEl.querySelector('[data-task-done]');
        const dueInput = createTaskEl.querySelector('[data-task-due]');
        const statusHint = createTaskEl.querySelector('[data-task-status-hint]');
        const openBtn = createTaskEl.querySelector('[data-task-status-set="0"]');
        const doneBtn = createTaskEl.querySelector('[data-task-status-set="1"]');

        const isDone = doneInput instanceof HTMLInputElement && doneInput.checked;
        const dueYmd = dueInput instanceof HTMLInputElement ? dueInput.value.trim() : '';
        const overdue = isTaskModalOverdue(isDone, dueYmd);

        createTaskEl.classList.toggle('contact-task--done', isDone);

        if (openBtn instanceof HTMLButtonElement) {
            openBtn.classList.toggle('is-active', !isDone);
            openBtn.classList.toggle('tasks-board__modal-status-btn--overdue', overdue);
            openBtn.setAttribute('aria-pressed', (!isDone).toString());
            if (!isDone && overdue) {
                openBtn.textContent = 'En retard';
            } else {
                openBtn.textContent = 'À faire';
            }
        }

        if (doneBtn instanceof HTMLButtonElement) {
            doneBtn.classList.toggle('is-active', isDone);
            doneBtn.setAttribute('aria-pressed', isDone.toString());
        }

        if (statusHint instanceof HTMLElement) {
            if (overdue) {
                statusHint.hidden = false;
                statusHint.textContent = 'Échéance dépassée — la tâche reste ouverte tant que vous ne la marquez pas terminée.';
            } else {
                statusHint.hidden = true;
                statusHint.textContent = '';
            }
        }
    };

    const formatPickerContactLabel = (contact) => {
        const name = (contact.name || '').trim() || '—';
        const company = (contact.company || '').trim();
        if (company === '') {
            return name;
        }
        return `${name} — ${company}`;
    };

    const getCreateContactId = () => (
        createContactHidden instanceof HTMLInputElement ? createContactHidden.value.trim() : ''
    );

    const setComboboxExpanded = (open) => {
        if (!(createContactInput instanceof HTMLInputElement)) {
            return;
        }
        createContactInput.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    const closeContactListbox = () => {
        if (!(createContactListbox instanceof HTMLElement)) {
            return;
        }
        createContactListbox.hidden = true;
        setComboboxExpanded(false);
        comboboxHighlightIndex = -1;
        if (createContactInput instanceof HTMLInputElement) {
            createContactInput.removeAttribute('aria-activedescendant');
        }
    };

    const openContactListbox = () => {
        if (!(createContactListbox instanceof HTMLElement)) {
            return;
        }
        createContactListbox.hidden = false;
        setComboboxExpanded(true);
    };

    const syncComboboxHighlight = () => {
        if (!(createContactListbox instanceof HTMLElement) || !(createContactInput instanceof HTMLInputElement)) {
            return;
        }

        createContactListbox.querySelectorAll('[data-tasks-create-contact-option]').forEach((el) => {
            if (!(el instanceof HTMLElement)) {
                return;
            }
            const index = Number.parseInt(el.dataset.optionIndex ?? '', 10);
            const active = index === comboboxHighlightIndex;
            el.classList.toggle('tasks-board__contact-combobox-option--active', active);
            el.setAttribute('aria-selected', active ? 'true' : 'false');
            if (active) {
                createContactInput.setAttribute('aria-activedescendant', el.id);
                el.scrollIntoView({ block: 'nearest' });
            }
        });

        if (comboboxHighlightIndex < 0) {
            createContactInput.removeAttribute('aria-activedescendant');
        }
    };

    const renderContactComboboxList = () => {
        if (!(createContactListbox instanceof HTMLElement)) {
            return;
        }

        if (comboboxMatches.length === 0) {
            createContactListbox.innerHTML = `
                <li
                    class="tasks-board__contact-combobox-option tasks-board__contact-combobox-option--empty"
                    role="presentation"
                >
                    Aucun contact trouvé
                </li>
            `;
            return;
        }

        createContactListbox.innerHTML = comboboxMatches.map((contact, index) => {
            const id = String(contact.id ?? '').trim();
            const label = formatPickerContactLabel(contact);
            return `
                <li
                    id="tasks-create-contact-opt-${index}"
                    class="tasks-board__contact-combobox-option"
                    role="option"
                    data-tasks-create-contact-option
                    data-option-index="${index}"
                    data-contact-id="${escapeHtml(id)}"
                    aria-selected="false"
                >
                    ${escapeHtml(label)}
                </li>
            `;
        }).join('');

        syncComboboxHighlight();
    };

    const selectContactComboboxMatch = (contact) => {
        const id = String(contact.id ?? '').trim();
        if (
            id === ''
            || !(createContactHidden instanceof HTMLInputElement)
            || !(createContactInput instanceof HTMLInputElement)
        ) {
            return;
        }

        createContactHidden.value = id;
        selectedContactLabel = formatPickerContactLabel(contact);
        createContactInput.value = selectedContactLabel;
        closeContactListbox();
    };

    const resetContactCombobox = () => {
        if (createContactHidden instanceof HTMLInputElement) {
            createContactHidden.value = '';
        }
        if (createContactInput instanceof HTMLInputElement) {
            createContactInput.value = '';
        }
        selectedContactLabel = '';
        comboboxMatches = [];
        comboboxHighlightIndex = -1;
        comboboxSearchToken += 1;
        if (comboboxSearchTimer) {
            window.clearTimeout(comboboxSearchTimer);
            comboboxSearchTimer = 0;
        }
        if (createContactListbox instanceof HTMLElement) {
            createContactListbox.replaceChildren();
        }
        closeContactListbox();
    };

    const runContactComboboxSearch = async ({ immediate = false } = {}) => {
        if (!(createContactInput instanceof HTMLInputElement)) {
            return;
        }

        const query = createContactInput.value.trim();
        if (query !== selectedContactLabel) {
            if (createContactHidden instanceof HTMLInputElement) {
                createContactHidden.value = '';
            }
            selectedContactLabel = '';
        }

        const exec = async () => {
            const token = ++comboboxSearchToken;

            try {
                const data = await crmRequest('harmony_search_task_picker_contacts', {
                    q: query,
                    limit: String(COMBOBOX_MAX_RESULTS),
                });

                if (token !== comboboxSearchToken) {
                    return;
                }

                comboboxMatches = Array.isArray(data.contacts) ? data.contacts : [];
                comboboxHighlightIndex = comboboxMatches.length > 0 ? 0 : -1;
                renderContactComboboxList();
                openContactListbox();
            } catch {
                if (token !== comboboxSearchToken) {
                    return;
                }
                comboboxMatches = [];
                comboboxHighlightIndex = -1;
                renderContactComboboxList();
                openContactListbox();
            }
        };

        if (immediate) {
            if (comboboxSearchTimer) {
                window.clearTimeout(comboboxSearchTimer);
                comboboxSearchTimer = 0;
            }
            await exec();
            return;
        }

        if (comboboxSearchTimer) {
            window.clearTimeout(comboboxSearchTimer);
        }
        comboboxSearchTimer = window.setTimeout(() => {
            comboboxSearchTimer = 0;
            exec();
        }, COMBOBOX_SEARCH_DELAY_MS);
    };

    const mountCreateTaskForm = () => {
        if (!(createTaskHost instanceof HTMLElement) || !(createTaskTemplate instanceof HTMLTemplateElement)) {
            return;
        }
        createTaskHost.replaceChildren();
        const fragment = createTaskTemplate.content.cloneNode(true);
        const article = fragment.querySelector('[data-tasks-create-task]');
        if (!(article instanceof HTMLElement)) {
            return;
        }

        const idInput = article.querySelector('[data-task-id]');
        if (idInput instanceof HTMLInputElement) {
            idInput.value = generateTaskId();
        }

        const assigneeSelect = article.querySelector('[data-task-assignee]');
        const currentUserId = String(window.ParamsData?.current_user_id ?? '0');
        const defaultAssignee = assignableUsers.some((u) => String(u.id) === currentUserId)
            ? currentUserId
            : '0';
        populateAssigneeSelect(assigneeSelect, defaultAssignee);

        createTaskHost.append(fragment);
        createTaskEl = createTaskHost.querySelector('[data-tasks-create-task]');

        createTaskEl?.querySelectorAll('[data-task-status-set]').forEach((btn) => {
            btn.addEventListener('click', (event) => {
                event.preventDefault();
                if (!(btn instanceof HTMLButtonElement)) {
                    return;
                }
                setTaskModalDone(btn.dataset.taskStatusSet === '1');
            });
        });

        const dueInput = createTaskEl?.querySelector('[data-task-due]');
        dueInput?.addEventListener('change', updateCreateTaskDoneState);
        dueInput?.addEventListener('input', updateCreateTaskDoneState);

        const doneInput = createTaskEl?.querySelector('[data-task-done]');
        if (doneInput instanceof HTMLInputElement) {
            doneInput.checked = false;
        }
        updateCreateTaskDoneState();
    };

    const setTaskModalMode = (mode) => {
        taskModalMode = mode === 'edit' ? 'edit' : 'create';
        if (createModalTitle instanceof HTMLElement) {
            createModalTitle.textContent = taskModalMode === 'edit'
                ? taskModalCopy.editTitle
                : taskModalCopy.createTitle;
        }
        if (createSubmitBtn instanceof HTMLButtonElement) {
            createSubmitBtn.textContent = taskModalMode === 'edit'
                ? taskModalCopy.editSubmit
                : taskModalCopy.createSubmit;
        }
        if (createDeleteBtn instanceof HTMLButtonElement) {
            createDeleteBtn.hidden = taskModalMode !== 'edit';
        }
    };

    const fillTaskFormFromRecord = (task) => {
        mountCreateTaskForm();
        if (!(createTaskEl instanceof HTMLElement)) {
            return;
        }

        const idInput = createTaskEl.querySelector('[data-task-id]');
        const titleInput = createTaskEl.querySelector('[data-task-title]');
        const dueInput = createTaskEl.querySelector('[data-task-due]');
        const assigneeSelect = createTaskEl.querySelector('[data-task-assignee]');
        const doneInput = createTaskEl.querySelector('[data-task-done]');
        const commentInput = createTaskEl.querySelector('[data-task-comment]');

        if (idInput instanceof HTMLInputElement) {
            idInput.value = String(task.id ?? '');
        }
        if (titleInput instanceof HTMLInputElement) {
            titleInput.value = task.title || '';
        }
        if (dueInput instanceof HTMLInputElement) {
            dueInput.value = task.due_date || '';
        }
        if (doneInput instanceof HTMLInputElement) {
            doneInput.checked = Boolean(task.done);
        }
        if (commentInput instanceof HTMLTextAreaElement) {
            commentInput.value = task.comment || '';
        }
        populateAssigneeSelect(assigneeSelect, String(task.assignee_id ?? '0'));

        const contactId = String(task.contact_id ?? '');
        editingOriginalContactId = contactId;
        if (createContactHidden instanceof HTMLInputElement) {
            createContactHidden.value = contactId;
        }
        if (createContactInput instanceof HTMLInputElement) {
            if (contactId !== '') {
                selectedContactLabel = formatPickerContactLabel({
                    name: task.contact_name,
                    company: task.contact_company,
                });
                createContactInput.value = selectedContactLabel;
            } else {
                selectedContactLabel = '';
                createContactInput.value = '';
            }
        }

        updateCreateTaskDoneState();
    };

    const openEditModal = (task) => {
        if (!(createModal instanceof HTMLElement) || !task) {
            return;
        }
        setCreateError();
        setTaskModalMode('edit');
        fillTaskFormFromRecord(task);
        createModal.hidden = false;
        createModal.classList.remove('crm-modal--closing');
        createModal.classList.remove('crm-modal--open');
        syncModalBodyLock();
        requestAnimationFrame(() => {
            requestAnimationFrame(() => {
                createModal.classList.add('crm-modal--open');
                createTaskEl?.querySelector('[data-task-title]')?.focus();
            });
        });
    };

    const setCreateError = (message = '') => {
        if (!(createErrorEl instanceof HTMLElement)) {
            return;
        }
        if (!message) {
            createErrorEl.hidden = true;
            createErrorEl.textContent = '';
            return;
        }
        createErrorEl.hidden = false;
        createErrorEl.textContent = message;
    };

    const openCreateModal = () => {
        if (!(createModal instanceof HTMLElement)) {
            return;
        }
        setCreateError();
        setTaskModalMode('create');
        editingOriginalContactId = '';
        mountCreateTaskForm();
        resetContactCombobox();
        createModal.hidden = false;
        createModal.classList.remove('crm-modal--closing');
        createModal.classList.remove('crm-modal--open');
        syncModalBodyLock();
        requestAnimationFrame(() => {
            requestAnimationFrame(() => {
                createModal.classList.add('crm-modal--open');
            });
        });
    };

    const closeCreateModal = () => {
        if (!(createModal instanceof HTMLElement)) {
            return;
        }
        createModal.classList.remove('crm-modal--open', 'crm-modal--closing');
        createModal.hidden = true;
        resetContactCombobox();
        editingOriginalContactId = '';
        setTaskModalMode('create');
        setCreateError();
        syncModalBodyLock();
    };

    const readCreateFormValues = () => {
        const contactId = getCreateContactId();
        if (!(createTaskEl instanceof HTMLElement)) {
            return { contactId, title: '', due_date: '', assignee_id: 0, done: false, comment: '', task_id: '' };
        }

        const idInput = createTaskEl.querySelector('[data-task-id]');
        const titleInput = createTaskEl.querySelector('[data-task-title]');
        const dueInput = createTaskEl.querySelector('[data-task-due]');
        const assigneeSelect = createTaskEl.querySelector('[data-task-assignee]');
        const doneInput = createTaskEl.querySelector('[data-task-done]');
        const commentInput = createTaskEl.querySelector('[data-task-comment]');

        return {
            contactId,
            task_id: idInput instanceof HTMLInputElement ? idInput.value : generateTaskId(),
            title: titleInput instanceof HTMLInputElement ? titleInput.value.trim() : '',
            due_date: dueInput instanceof HTMLInputElement ? dueInput.value : '',
            assignee_id: assigneeSelect instanceof HTMLSelectElement
                ? Number.parseInt(assigneeSelect.value, 10) || 0
                : 0,
            done: doneInput instanceof HTMLInputElement ? doneInput.checked : false,
            comment: commentInput instanceof HTMLTextAreaElement ? commentInput.value : '',
        };
    };

    const submitTaskModal = async () => {
        const values = readCreateFormValues();
        if (values.title === '') {
            setCreateError('L’intitulé de la tâche est obligatoire.');
            createTaskEl?.querySelector('[data-task-title]')?.focus();
            return;
        }

        if (!(createSubmitBtn instanceof HTMLButtonElement)) {
            return;
        }

        setCreateError();
        createSubmitBtn.disabled = true;

        try {
            if (taskModalMode === 'edit') {
                const payload = {
                    contact_id: values.contactId,
                    task_id: values.task_id,
                    title: values.title,
                    due_date: values.due_date,
                    assignee_id: values.assignee_id,
                    done: values.done ? '1' : '0',
                    comment: values.comment,
                };

                if (editingOriginalContactId !== values.contactId) {
                    await crmRequest('harmony_delete_contact_task', {
                        contact_id: editingOriginalContactId,
                        task_id: values.task_id,
                    });
                    await crmRequest('harmony_create_contact_task', payload);
                } else {
                    await crmRequest('harmony_save_contact_task', payload);
                }
            } else {
                await crmRequest('harmony_create_contact_task', {
                    contact_id: values.contactId,
                    task_id: values.task_id,
                    title: values.title,
                    due_date: values.due_date,
                    assignee_id: values.assignee_id,
                    done: values.done ? '1' : '0',
                    comment: values.comment,
                });
            }

            closeCreateModal();
            await loadTasks();
            notifyTasksUpdated();
            setStatus('');
        } catch (error) {
            const fallback = taskModalMode === 'edit'
                ? 'Impossible d’enregistrer la tâche.'
                : 'Impossible de créer la tâche.';
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : fallback;
            setCreateError(message);
        } finally {
            createSubmitBtn.disabled = false;
        }
    };

    const deleteTaskFromModal = async () => {
        if (taskModalMode !== 'edit' || !(createDeleteBtn instanceof HTMLButtonElement)) {
            return;
        }

        const values = readCreateFormValues();
        if (values.task_id === '') {
            return;
        }

        if (!window.confirm('Supprimer cette tâche ? Cette action est irréversible.')) {
            return;
        }

        setCreateError();
        createDeleteBtn.disabled = true;
        if (createSubmitBtn instanceof HTMLButtonElement) {
            createSubmitBtn.disabled = true;
        }

        try {
            await crmRequest('harmony_delete_contact_task', {
                contact_id: editingOriginalContactId,
                task_id: values.task_id,
            });
            closeCreateModal();
            await loadTasks();
            notifyTasksUpdated();
            setStatus('');
        } catch (error) {
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Impossible de supprimer la tâche.';
            setCreateError(message);
        } finally {
            createDeleteBtn.disabled = false;
            if (createSubmitBtn instanceof HTMLButtonElement) {
                createSubmitBtn.disabled = false;
            }
        }
    };

    const openCommentModal = (row) => {
        if (!(commentModal instanceof HTMLElement) || !(row instanceof HTMLElement)) {
            return;
        }
        commentModalRow = row;

        const titleInput = row.querySelector('[data-task-title]');
        const hiddenComment = row.querySelector('[data-task-comment-value]');
        const title = titleInput instanceof HTMLInputElement ? titleInput.value.trim() : '';

        if (commentTaskLabel instanceof HTMLElement) {
            commentTaskLabel.textContent = title || 'Tâche';
        }
        if (commentTextarea instanceof HTMLTextAreaElement) {
            commentTextarea.value = hiddenComment instanceof HTMLInputElement ? hiddenComment.value : '';
        }

        commentModal.hidden = false;
        commentModal.classList.remove('crm-modal--closing');
        commentModal.classList.remove('crm-modal--open');
        syncModalBodyLock();
        requestAnimationFrame(() => {
            requestAnimationFrame(() => {
                commentModal.classList.add('crm-modal--open');
                commentTextarea?.focus();
            });
        });
    };

    const closeCommentModal = () => {
        if (commentModal instanceof HTMLElement) {
            commentModal.classList.remove('crm-modal--open', 'crm-modal--closing');
            commentModal.hidden = true;
        }
        commentModalRow = null;
        syncModalBodyLock();
    };

    const updateCommentButtonState = (row) => {
        const btn = row.querySelector('[data-task-comment-open]');
        const hiddenComment = row.querySelector('[data-task-comment-value]');
        if (!(btn instanceof HTMLButtonElement) || !(hiddenComment instanceof HTMLInputElement)) {
            return;
        }
        const hasComment = hiddenComment.value.trim() !== '';
        btn.classList.toggle('tasks-board__comment-btn--active', hasComment);
        btn.title = hasComment ? 'Modifier le commentaire' : 'Ajouter un commentaire';
    };

    const updateSummary = (tasks) => {
        const open = tasks.filter((t) => !t.done);
        const overdue = open.filter((t) => t.due_date && todayYmd && t.due_date < todayYmd);
        const withoutDate = open.filter((t) => !t.due_date);

        if (countEl instanceof HTMLElement) {
            const n = tasks.length;
            countEl.textContent = n === 1 ? '1 tâche affichée' : `${n} tâches affichées`;
        }

        if (!(summaryEl instanceof HTMLElement)) {
            return;
        }

        const chips = [];
        if (open.length > 0) {
            chips.push(`<span class="tasks-board__chip"><strong>${open.length}</strong> ouvertes</span>`);
        }
        if (overdue.length > 0) {
            chips.push(`<span class="tasks-board__chip tasks-board__chip--warn"><strong>${overdue.length}</strong> en retard</span>`);
        }
        if (withoutDate.length > 0) {
            chips.push(`<span class="tasks-board__chip tasks-board__chip--muted"><strong>${withoutDate.length}</strong> sans échéance</span>`);
        }
        summaryEl.innerHTML = chips.join('');
    };

    const assigneeOptionsHtml = (selectedId) => {
        const selected = String(selectedId ?? '0');
        return assignableUsers.map((user) => {
            const id = String(user.id ?? '0');
            const name = user.name || '';
            return `<option value="${escapeHtml(id)}"${id === selected ? ' selected' : ''}>${escapeHtml(name)}</option>`;
        }).join('');
    };

    const syncUserFilterVisual = () => {
        if (!(userFilterSelect instanceof HTMLSelectElement)) {
            return;
        }
        userFilterSelect.classList.toggle(
            'tasks-board__user-filter--placeholder',
            userFilterSelect.value === '',
        );
    };

    const syncUserFilterOptions = () => {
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
    };

    const statusSelectMeta = (task) => {
        const done = Boolean(task.done);
        const overdue = !done && task.due_date && todayYmd && task.due_date < todayYmd;
        let tone = 'open';
        if (done) {
            tone = 'done';
        } else if (overdue) {
            tone = 'overdue';
        }
        const openLabel = overdue ? 'En retard' : 'À faire';
        return { done, tone, openLabel };
    };

    const renderStatusBadgeHtml = (task) => {
        const { done, tone, openLabel } = statusSelectMeta(task);
        const label = done ? 'Terminée' : openLabel;
        if (done) {
            return `
            <button
                type="button"
                class="tasks-board__badge tasks-board__badge--${tone} tasks-board__status-toggle"
                data-task-status-toggle
                title="Repasser à faire"
                aria-label="Repasser à faire"
            >${escapeHtml(label)}</button>
        `;
        }
        return `
            <button
                type="button"
                class="tasks-board__badge tasks-board__badge--${tone} tasks-board__status-toggle"
                data-task-status-toggle
                title="Marquer comme terminée"
                aria-label="Marquer comme terminée"
            >${escapeHtml(label)}</button>
        `;
    };

    const renderPendingUndoBadgeHtml = () => `
        <button
            type="button"
            class="tasks-board__badge tasks-board__badge--done tasks-board__status-toggle tasks-board__status-undo"
            data-task-status-undo
            title="Repasser à faire"
            aria-label="Repasser à faire"
        >Terminée</button>
    `;

    const setRowStatusHtml = (row, html) => {
        const cell = row.querySelector('.tasks-board__cell-status');
        if (cell instanceof HTMLElement) {
            cell.innerHTML = html;
        }
    };

    const clearAllPendingDone = () => {
        pendingDoneByKey.forEach(({ timerId }) => {
            window.clearTimeout(timerId);
        });
        pendingDoneByKey.clear();
    };

    const findTaskForRow = (row) => {
        const contactId = row.dataset.contactId || '';
        const taskId = row.dataset.taskId || '';
        return allTasks.find((t) => String(t.contact_id ?? '') === contactId && String(t.id) === taskId);
    };

    const cancelPendingDone = (key, row, task) => {
        const entry = pendingDoneByKey.get(key);
        if (entry) {
            window.clearTimeout(entry.timerId);
            pendingDoneByKey.delete(key);
        }
        row.classList.remove('tasks-board__row--done-pending');
        setRowStatusHtml(row, renderStatusBadgeHtml(task));
    };

    const commitTaskDone = async (task, row) => {
        const key = taskKey(task);
        if (savingKeys.has(key)) {
            return;
        }

        savingKeys.add(key);
        if (row instanceof HTMLElement) {
            row.classList.add('tasks-board__row--saving');
        }

        try {
            const data = await crmRequest('harmony_save_contact_task', {
                contact_id: String(task.contact_id ?? ''),
                task_id: String(task.id ?? ''),
                title: task.title || '',
                due_date: task.due_date || '',
                assignee_id: task.assignee_id ?? 0,
                done: '1',
                comment: task.comment || '',
            });

            const updated = data.task;
            if (updated && typeof updated === 'object') {
                mergeTaskInStore(updated);
            }
            renderRows();
            setStatus('');
        } catch (error) {
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Impossible de marquer la tâche comme terminée.';
            setStatus(message);
            if (row instanceof HTMLElement && row.isConnected) {
                row.classList.remove('tasks-board__row--done-pending', 'tasks-board__row--saving');
                setRowStatusHtml(row, renderStatusBadgeHtml(task));
            }
        } finally {
            savingKeys.delete(key);
        }
    };

    const commitTaskUndone = async (task, row) => {
        const key = taskKey(task);
        if (savingKeys.has(key)) {
            return;
        }

        savingKeys.add(key);
        if (row instanceof HTMLElement) {
            row.classList.add('tasks-board__row--saving');
        }

        try {
            const data = await crmRequest('harmony_save_contact_task', {
                contact_id: String(task.contact_id ?? ''),
                task_id: String(task.id ?? ''),
                title: task.title || '',
                due_date: task.due_date || '',
                assignee_id: task.assignee_id ?? 0,
                done: '0',
                comment: task.comment || '',
            });

            const updated = data.task;
            if (updated && typeof updated === 'object') {
                mergeTaskInStore(updated);
            }
            renderRows();
            setStatus('');
        } catch (error) {
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Impossible de repasser la tâche à faire.';
            setStatus(message);
            if (row instanceof HTMLElement && row.isConnected) {
                row.classList.remove('tasks-board__row--saving');
                setRowStatusHtml(row, renderStatusBadgeHtml(task));
            }
        } finally {
            savingKeys.delete(key);
        }
    };

    const startPendingDone = (row, task) => {
        const key = taskKey(task);
        row.classList.add('tasks-board__row--done-pending');
        setRowStatusHtml(row, renderPendingUndoBadgeHtml());

        const timerId = window.setTimeout(() => {
            pendingDoneByKey.delete(key);
            if (!(row instanceof HTMLElement) || !row.isConnected) {
                return;
            }
            row.classList.remove('tasks-board__row--done-pending');
            commitTaskDone(task, row);
        }, PENDING_DONE_MS);

        pendingDoneByKey.set(key, { timerId, row });
    };

    const handleStatusToggle = (row) => {
        if (!(row instanceof HTMLElement)) {
            return;
        }

        const task = findTaskForRow(row);
        if (!task) {
            return;
        }

        const key = taskKey(task);

        if (pendingDoneByKey.has(key)) {
            cancelPendingDone(key, row, task);
            return;
        }

        if (task.done) {
            commitTaskUndone(task, row);
            return;
        }

        startPendingDone(row, task);
    };

    const syncStatusSelectState = (row, taskLike) => {
        const select = row.querySelector('[data-task-done-select]');
        if (!(select instanceof HTMLSelectElement)) {
            return;
        }
        const meta = statusSelectMeta(taskLike);
        select.classList.remove('tasks-board__status-select--open', 'tasks-board__status-select--overdue', 'tasks-board__status-select--done');
        select.classList.add(`tasks-board__status-select--${meta.tone}`);
        const openOption = select.querySelector('option[value="0"]');
        if (openOption instanceof HTMLOptionElement) {
            openOption.textContent = meta.openLabel;
        }
        select.value = meta.done ? '1' : '0';
    };

    const mergeTaskInStore = (updated) => {
        const key = taskKey(updated);
        const index = allTasks.findIndex((t) => taskKey(t) === key);
        if (index >= 0) {
            allTasks[index] = { ...allTasks[index], ...updated };
        }
    };

    const readRowValues = (row) => {
        const titleInput = row.querySelector('[data-task-title]');
        const dueInput = row.querySelector('[data-task-due]');
        const assigneeSelect = row.querySelector('[data-task-assignee]');
        const statusSelect = row.querySelector('[data-task-done-select]');
        const hiddenComment = row.querySelector('[data-task-comment-value]');

        return {
            title: titleInput instanceof HTMLInputElement ? titleInput.value.trim() : '',
            due_date: dueInput instanceof HTMLInputElement ? dueInput.value : '',
            assignee_id: assigneeSelect instanceof HTMLSelectElement
                ? Number.parseInt(assigneeSelect.value, 10) || 0
                : 0,
            done: statusSelect instanceof HTMLSelectElement ? statusSelect.value === '1' : false,
            comment: hiddenComment instanceof HTMLInputElement ? hiddenComment.value : '',
        };
    };

    const applyRowVisualState = (row, task) => {
        const done = Boolean(task.done);
        const overdue = !done && task.due_date && todayYmd && task.due_date < todayYmd;
        row.classList.toggle('tasks-board__row--done', done);
        row.classList.toggle('tasks-board__row--overdue', Boolean(overdue));
        syncStatusSelectState(row, task);
    };

    const saveRow = async (row, { immediate = false } = {}) => {
        if (!(row instanceof HTMLElement)) {
            return;
        }

        const contactId = row.dataset.contactId || '';
        const taskId = row.dataset.taskId || '';
        if (taskId === '') {
            return;
        }

        const key = `${contactId}::${taskId}`;
        const values = readRowValues(row);

        if (values.title === '') {
            setStatus('Le titre de la tâche ne peut pas être vide.');
            return;
        }

        const existing = allTasks.find((t) => taskKey(t) === key);
        if (existing) {
            const unchanged = values.title === (existing.title || '')
                && values.due_date === (existing.due_date || '')
                && values.assignee_id === Number(existing.assignee_id || 0)
                && values.done === Boolean(existing.done)
                && values.comment === (existing.comment || '');
            if (unchanged) {
                return;
            }
        }

        const run = async () => {
            if (savingKeys.has(key)) {
                return;
            }
            savingKeys.add(key);
            row.classList.add('tasks-board__row--saving');

            try {
                const data = await crmRequest('harmony_save_contact_task', {
                    contact_id: contactId,
                    task_id: taskId,
                    title: values.title,
                    due_date: values.due_date,
                    assignee_id: values.assignee_id,
                    done: values.done ? '1' : '0',
                    comment: values.comment,
                });

                const updated = data.task;
                if (updated && typeof updated === 'object') {
                    mergeTaskInStore(updated);
                    applyRowVisualState(row, updated);
                    updateCommentButtonState(row);
                    if (hideDone() && updated.done) {
                        renderRows();
                    } else {
                        updateSummary(visibleTasks());
                    }
                }
                setStatus('');
            } catch (error) {
                const message = error instanceof Error && error.message !== 'request_failed'
                    ? error.message
                    : 'Enregistrement impossible.';
                setStatus(message);
            } finally {
                savingKeys.delete(key);
                row.classList.remove('tasks-board__row--saving');
            }
        };

        if (immediate) {
            const existingTimer = saveTimers.get(row);
            if (existingTimer) {
                window.clearTimeout(existingTimer);
                saveTimers.delete(row);
            }
            await run();
            return;
        }

        const timer = window.setTimeout(() => {
            saveTimers.delete(row);
            run();
        }, 500);
        saveTimers.set(row, timer);
    };

    const scheduleRowSave = (row) => {
        saveRow(row, { immediate: false });
    };

    const syncAssigneeSelectState = (select) => {
        if (!(select instanceof HTMLSelectElement)) {
            return;
        }
        select.classList.toggle('crm-field__select--empty', select.value === '' || select.value === '0');
    };

    const renderRows = () => {
        if (!(tbody instanceof HTMLElement)) {
            return;
        }

        clearAllPendingDone();

        const tasks = visibleTasks();
        updateSummary(tasks);

        if (tasks.length === 0) {
            tbody.innerHTML = `
                <tr data-tasks-empty-row>
                    <td colspan="6" class="tasks-board__empty">
                        ${allTasks.length === 0
        ? 'Aucune tâche. Utilisez « Nouvelle tâche » pour commencer.'
        : 'Aucune tâche ne correspond à vos filtres.'}
                    </td>
                </tr>
            `;
            return;
        }

        tbody.innerHTML = tasks.map((task) => {
            const done = Boolean(task.done);
            const overdue = !done && task.due_date && todayYmd && task.due_date < todayYmd;
            const stage = task.contact_stage_label || task.contact_stage || '—';
            const company = task.contact_company
                ? `<span class="tasks-board__company">${escapeHtml(task.contact_company)}</span>`
                : '';
            const hasComment = String(task.comment || '').trim() !== '';

            const rowClass = [
                'tasks-board__row--clickable',
                overdue ? 'tasks-board__row--overdue' : '',
                done ? 'tasks-board__row--done' : '',
            ].filter(Boolean).join(' ');
            const dueLabel = task.due_date_display || task.due_date || '—';
            const assigneeLabel = (task.assignee_name || '').trim() || '—';
            const commentMark = hasComment
                ? `<span class="tasks-board__row-comment" title="Commentaire">${COMMENT_ICON}</span>`
                : '';

            return `
                <tr
                    class="tasks-board__row ${rowClass}"
                    data-tasks-row
                    data-contact-id="${escapeHtml(String(task.contact_id ?? ''))}"
                    data-task-id="${escapeHtml(String(task.id))}"
                    tabindex="0"
                    role="button"
                    aria-label="Modifier la tâche ${escapeHtml(task.title || '')}"
                >
                    <td class="tasks-board__cell-task">
                        <span class="tasks-board__row-title">${escapeHtml(task.title || '—')}</span>
                        ${commentMark}
                    </td>
                    <td class="tasks-board__cell-due">${escapeHtml(dueLabel)}</td>
                    <td class="tasks-board__cell-contact">
                        ${renderContactNameHtml(task)}
                        ${company}
                    </td>
                    <td class="tasks-board__cell-assignee">${escapeHtml(assigneeLabel)}</td>
                    <td class="tasks-board__cell-stage">${escapeHtml(stage)}</td>
                    <td class="tasks-board__cell-status">
                        ${renderStatusBadgeHtml(task)}
                    </td>
                </tr>
            `;
        }).join('');
    };

    const openEditModalFromRow = (row) => {
        if (!(row instanceof HTMLElement)) {
            return;
        }
        const contactId = row.dataset.contactId || '';
        const taskId = row.dataset.taskId || '';
        const task = allTasks.find((t) => String(t.contact_id ?? '') === contactId && String(t.id) === taskId);
        if (task) {
            openEditModal(task);
        }
    };

    commentModal?.querySelectorAll('[data-tasks-comment-close]').forEach((el) => {
        el.addEventListener('click', closeCommentModal);
    });

    commentModal?.querySelector('[data-tasks-comment-save]')?.addEventListener('click', async () => {
        if (!(commentModalRow instanceof HTMLElement)) {
            closeCommentModal();
            return;
        }
        const hiddenComment = commentModalRow.querySelector('[data-task-comment-value]');
        if (hiddenComment instanceof HTMLInputElement && commentTextarea instanceof HTMLTextAreaElement) {
            hiddenComment.value = commentTextarea.value;
        }
        updateCommentButtonState(commentModalRow);
        closeCommentModal();
        await saveRow(commentModalRow, { immediate: true });
    });

    window.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }
        if (createModal instanceof HTMLElement && !createModal.hidden) {
            closeCreateModal();
            return;
        }
        if (commentModal instanceof HTMLElement && !commentModal.hidden) {
            closeCommentModal();
        }
    });

    createOpenBtn?.addEventListener('click', openCreateModal);
    createModal?.querySelectorAll('[data-tasks-create-close]').forEach((el) => {
        el.addEventListener('click', closeCreateModal);
    });
    createSubmitBtn?.addEventListener('click', () => {
        submitTaskModal();
    });

    createDeleteBtn?.addEventListener('click', () => {
        deleteTaskFromModal();
    });

    board.addEventListener('harmony-open-task-modal', (event) => {
        const task = event instanceof CustomEvent ? event.detail?.task : null;
        if (!task || typeof task !== 'object') {
            return;
        }
        openEditModal(task);
    });

    if (createContactInput instanceof HTMLInputElement) {
        const placeholder = createContactInput.dataset.placeholder?.trim()
            || createContactInput.getAttribute('placeholder')?.trim();
        if (placeholder) {
            createContactPlaceholder = placeholder;
        }
    }

    createContactInput?.addEventListener('input', () => {
        if (!(createContactInput instanceof HTMLInputElement)) {
            return;
        }
        if (createContactInput.value.trim() === '') {
            comboboxMatches = [];
            comboboxHighlightIndex = -1;
            if (createContactListbox instanceof HTMLElement) {
                createContactListbox.replaceChildren();
            }
            closeContactListbox();
            return;
        }
        runContactComboboxSearch();
    });

    createContactInput?.addEventListener('keydown', (event) => {
        if (!(event instanceof KeyboardEvent)) {
            return;
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            if (comboboxMatches.length === 0) {
                runContactComboboxSearch({ immediate: true });
                return;
            }
            if (createContactListbox?.hidden) {
                openContactListbox();
            }
            comboboxHighlightIndex = Math.min(
                comboboxHighlightIndex + 1,
                comboboxMatches.length - 1,
            );
            syncComboboxHighlight();
            return;
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();
            if (comboboxMatches.length === 0) {
                return;
            }
            comboboxHighlightIndex = Math.max(comboboxHighlightIndex - 1, 0);
            syncComboboxHighlight();
            return;
        }

        if (event.key === 'Enter') {
            if (createContactListbox instanceof HTMLElement && !createContactListbox.hidden) {
                event.preventDefault();
                const pick = comboboxMatches[comboboxHighlightIndex];
                if (pick) {
                    selectContactComboboxMatch(pick);
                }
            }
            return;
        }

        if (event.key === 'Escape') {
            if (createContactListbox instanceof HTMLElement && !createContactListbox.hidden) {
                event.preventDefault();
                closeContactListbox();
            }
        }
    });

    createContactInput?.addEventListener('blur', () => {
        window.setTimeout(() => {
            if (!(createContactCombobox instanceof HTMLElement)) {
                return;
            }
            const focused = document.activeElement;
            if (focused instanceof Node && createContactCombobox.contains(focused)) {
                return;
            }
            closeContactListbox();
        }, 120);
    });

    createContactListbox?.addEventListener('mousedown', (event) => {
        const option = event.target instanceof Element
            ? event.target.closest('[data-tasks-create-contact-option]')
            : null;
        if (!(option instanceof HTMLElement)) {
            return;
        }
        event.preventDefault();
        const index = Number.parseInt(option.dataset.optionIndex ?? '', 10);
        const pick = comboboxMatches[index];
        if (pick) {
            selectContactComboboxMatch(pick);
            createContactInput?.focus();
        }
    });

    if (!(tbody instanceof HTMLElement)) {
        loadTasks();
        return;
    }

    tbody.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }
        if (target.closest('a')) {
            return;
        }
        const statusToggle = target.closest('[data-task-status-toggle], [data-task-status-undo]');
        if (statusToggle instanceof HTMLButtonElement) {
            event.preventDefault();
            event.stopPropagation();
            const row = statusToggle.closest('[data-tasks-row]');
            if (row instanceof HTMLElement) {
                handleStatusToggle(row);
            }
            return;
        }
        const row = target.closest('[data-tasks-row]');
        if (row instanceof HTMLElement) {
            openEditModalFromRow(row);
        }
    });

    tbody.addEventListener('keydown', (event) => {
        if (!(event instanceof KeyboardEvent)) {
            return;
        }
        if (event.key !== 'Enter' && event.key !== ' ') {
            return;
        }
        const row = event.target instanceof Element ? event.target.closest('[data-tasks-row]') : null;
        if (row instanceof HTMLElement) {
            event.preventDefault();
            openEditModalFromRow(row);
        }
    });

    async function loadTasks() {
        const token = ++loadToken;
        setStatus('Chargement des tâches…');

        const mineOnly = mineOnlyCheckbox instanceof HTMLInputElement && mineOnlyCheckbox.checked;

        try {
            const data = await crmRequest('harmony_get_tasks_list', {
                mine_only: mineOnly ? '1' : '0',
            });

            if (token !== loadToken) {
                return;
            }

            allTasks = Array.isArray(data.tasks) ? data.tasks : [];
            assignableUsers = Array.isArray(data.assignable_users) ? data.assignable_users : [];
            if (data.data_scope_locked && mineOnlyCheckbox instanceof HTMLInputElement) {
                mineOnlyCheckbox.checked = false;
                mineOnlyCheckbox.disabled = true;
                const mineWrap = mineOnlyCheckbox.closest('label');
                if (mineWrap instanceof HTMLElement) {
                    mineWrap.hidden = true;
                }
            }
            syncUserFilterOptions();
            setStatus('');
            renderRows();
        } catch (error) {
            if (token !== loadToken) {
                return;
            }
            allTasks = [];
            renderRows();
            const message = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Impossible de charger les tâches.';
            setStatus(message);
        }
    }

    userFilterSelect?.addEventListener('change', () => {
        userFilterId = userFilterSelect instanceof HTMLSelectElement ? userFilterSelect.value : '';
        syncUserFilterVisual();
        renderRows();
    });

    mineOnlyCheckbox?.addEventListener('change', () => loadTasks());
    hideDoneCheckbox?.addEventListener('change', () => renderRows());

    syncUserFilterVisual();
    loadTasks();
}

/***/ })

}]);
//# sourceMappingURL=90d28174a16e9fbd980a.js.map