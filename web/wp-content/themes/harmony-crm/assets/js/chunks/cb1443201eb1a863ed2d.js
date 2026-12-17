"use strict";
(Array.isArray(self["webpackChunkwordpress_starter_kit"]) ? self["webpackChunkwordpress_starter_kit"] : (self["webpackChunkwordpress_starter_kit"] = [])).push([["assets_js_modules_accessBoard_js"],{

/***/ "./assets/js/modules/accessBoard.js":
/*!******************************************!*\
  !*** ./assets/js/modules/accessBoard.js ***!
  \******************************************/
/***/ (function(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": function() { return /* binding */ accessBoard; }
/* harmony export */ });
function accessBoard(root) {
    if (!root || !window.ParamsData?.harmony_contact_nonce) {
        return;
    }

    const board = root.querySelector('.access-users') || root;
    const rolesRoot = root.querySelector('[data-access-roles-panel]');

    const canEditUsers = board.dataset.canEditUsers === '1';
    let assignableRoles = [];
    try {
        assignableRoles = JSON.parse(board.dataset.assignableRoles || '[]');
    } catch {
        assignableRoles = [];
    }

    const countMeta = board.querySelector('[data-access-users-count-meta]');
    const emptyEl = board.querySelector('[data-access-users-empty]');
    const panelEl = board.querySelector('[data-access-users-panel]');
    const tbody = board.querySelector('[data-access-users-tbody]');
    const createBtn = board.querySelector('[data-access-user-create]');
    const modal = board.querySelector('[data-access-user-modal]');
    const form = board.querySelector('[data-access-user-form]');
    const feedback = board.querySelector('[data-access-user-feedback]');
    const errorEl = board.querySelector('[data-access-user-error]');
    const submitBtn = board.querySelector('[data-access-user-submit]');

    const countTemplates = {
        zero: board.dataset.countZero || 'Aucun utilisateur',
        one: board.dataset.countOne || '1 utilisateur',
        many: board.dataset.countMany || '%d utilisateurs',
    };

    let userCount = parseInt(board.dataset.userCount || '0', 10);
    const rowSaveTimers = new WeakMap();
    const rowSnapshot = new WeakMap();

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
        modalEl.classList.add('crm-modal--closing');
        modalEl.classList.remove('crm-modal--open');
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

    const formatCountMeta = (n) => {
        if (n === 0) {
            return countTemplates.zero;
        }
        if (n === 1) {
            return countTemplates.one;
        }
        return countTemplates.many.replace('%d', String(n));
    };

    const setCount = (n) => {
        userCount = n;
        board.dataset.userCount = String(n);
        if (countMeta instanceof HTMLElement) {
            countMeta.textContent = formatCountMeta(n);
        }
    };

    const escapeHtml = (text) => {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    };

    const adminBadgeHtml = (isAdmin) => (
        isAdmin
            ? '<span class="access-users__badge access-users__badge--admin">Admin</span>'
            : '<span class="access-users__badge access-users__badge--muted">Membre</span>'
    );

    const userInitials = (user) => {
        if (user.initials) {
            return String(user.initials);
        }
        const first = (user.first_name || '').trim();
        const last = (user.last_name || '').trim();
        let source = `${first} ${last}`.trim();
        if (!source) {
            source = user.display_name || user.login || '';
        }
        const parts = source.split(/\s+/).filter(Boolean).slice(0, 2);
        if (parts.length > 0) {
            return parts.map((part) => part.charAt(0).toUpperCase()).join('');
        }
        return source.slice(0, 2).toUpperCase();
    };

    const roleOptionsHtml = (selected) => assignableRoles.map((role) => (
        `<option value="${escapeHtml(role.slug)}"${role.slug === selected ? ' selected' : ''}>${escapeHtml(role.name)}</option>`
    )).join('');

    const getRowFieldValues = (row) => {
        const values = {};
        row.querySelectorAll('[data-access-user-field]').forEach((field) => {
            const key = field.getAttribute('data-access-user-field');
            if (!key) {
                return;
            }
            values[key] = field.value;
        });
        return values;
    };

    const rowValuesKey = (values) => JSON.stringify(values);

    const setRowStatus = (row, message, { error = false } = {}) => {
        const status = row.querySelector('[data-access-user-row-status]');
        if (!(status instanceof HTMLElement)) {
            return;
        }
        if (!message) {
            status.hidden = true;
            status.textContent = '';
            status.classList.remove('access-users__row-status--error');
            row.classList.remove('access-users__row--saving', 'access-users__row--error');
            return;
        }
        status.hidden = false;
        status.textContent = message;
        status.classList.toggle('access-users__row-status--error', error);
        row.classList.toggle('access-users__row--error', error);
    };

    const updateRowFromUser = (row, user) => {
        const setField = (name, value) => {
            const el = row.querySelector(`[data-access-user-field="${name}"]`);
            if (el instanceof HTMLInputElement || el instanceof HTMLSelectElement) {
                el.value = value;
            }
        };
        setField('first_name', user.first_name || '');
        setField('last_name', user.last_name || '');
        setField('display_name', user.display_name || '');
        setField('email', user.email || '');
        setField('role', user.role || '');

        const adminCell = row.querySelector('[data-access-user-admin-cell]');
        if (adminCell instanceof HTMLElement) {
            adminCell.innerHTML = adminBadgeHtml(user.is_admin);
        }

        const avatar = row.querySelector('[data-access-user-avatar]');
        if (avatar instanceof HTMLElement) {
            avatar.textContent = userInitials(user);
        }

        rowSnapshot.set(row, rowValuesKey(getRowFieldValues(row)));
    };

    const buildEditableRow = (user) => {
        const tr = document.createElement('tr');
        tr.className = 'access-users__row';
        tr.setAttribute('data-access-user-row', '');
        tr.dataset.userId = String(user.id);

        const deleteBtn = user.can_delete
            ? '<button type="button" class="access-users__delete-btn crm-modal__btn crm-modal__btn--ghost crm-modal__btn--danger" data-access-user-delete>Supprimer</button>'
            : '';

        tr.innerHTML = `
            <td class="access-users__cell access-users__cell--member">
                <div class="access-users__member">
                    <span class="access-users__avatar" data-access-user-avatar aria-hidden="true">${escapeHtml(userInitials(user))}</span>
                    <div class="access-users__member-body">
                        <div class="access-users__inline-fields access-users__inline-fields--name">
                            <input class="access-users__inline-input" type="text" name="first_name" value="${escapeHtml(user.first_name || '')}" placeholder="Prénom" data-access-user-field="first_name" autocomplete="off">
                            <input class="access-users__inline-input" type="text" name="last_name" value="${escapeHtml(user.last_name || '')}" placeholder="Nom" data-access-user-field="last_name" autocomplete="off">
                        </div>
                        <span class="access-users__login">@${escapeHtml(user.login || '')}</span>
                    </div>
                </div>
            </td>
            <td class="access-users__cell">
                <input class="access-users__inline-input access-users__inline-input--wide" type="text" name="display_name" value="${escapeHtml(user.display_name || '')}" placeholder="Nom affiché" data-access-user-field="display_name" autocomplete="off">
            </td>
            <td class="access-users__cell access-users__cell--email">
                <input class="access-users__inline-input access-users__inline-input--wide" type="email" name="email" value="${escapeHtml(user.email || '')}" data-access-user-field="email" autocomplete="off" required>
            </td>
            <td class="access-users__cell access-users__cell--role">
                <select class="access-users__inline-select" name="role" data-access-user-field="role">${roleOptionsHtml(user.role || '')}</select>
            </td>
            <td class="access-users__cell access-users__cell--admin" data-access-user-admin-cell>${adminBadgeHtml(user.is_admin)}</td>
            <td class="access-users__cell access-users__cell--actions">
                <div class="access-users__actions">
                    <span class="access-users__row-status" data-access-user-row-status hidden aria-live="polite"></span>
                    ${deleteBtn}
                </div>
            </td>
        `;
        return tr;
    };

    const buildReadOnlyRow = (user) => {
        const tr = document.createElement('tr');
        tr.className = 'access-users__row';
        tr.setAttribute('data-access-user-row', '');
        tr.dataset.userId = String(user.id);
        const identity = [user.first_name, user.last_name].filter(Boolean).join(' ').trim() || user.display_name;
        tr.innerHTML = `
            <td class="access-users__cell access-users__cell--member">
                <div class="access-users__member">
                    <span class="access-users__avatar" data-access-user-avatar aria-hidden="true">${escapeHtml(userInitials(user))}</span>
                    <div class="access-users__member-body">
                        <span class="access-users__name">${escapeHtml(identity)}</span>
                        <span class="access-users__login">@${escapeHtml(user.login)}</span>
                    </div>
                </div>
            </td>
            <td class="access-users__cell"><span class="access-users__name">${escapeHtml(user.display_name)}</span></td>
            <td class="access-users__cell access-users__cell--email"><a class="access-users__email" href="mailto:${escapeHtml(user.email)}">${escapeHtml(user.email)}</a></td>
            <td class="access-users__cell access-users__cell--role"><span class="access-users__role-label">${escapeHtml(user.roles_label)}</span></td>
            <td class="access-users__cell access-users__cell--admin" data-access-user-admin-cell>${adminBadgeHtml(user.is_admin)}</td>
        `;
        return tr;
    };

    const renderRow = (user) => {
        const row = canEditUsers ? buildEditableRow(user) : buildReadOnlyRow(user);
        if (canEditUsers) {
            bindRow(row);
        }
        return row;
    };

    const hideTableIfEmpty = () => {
        if (userCount > 0) {
            return;
        }
        if (panelEl instanceof HTMLElement) {
            panelEl.hidden = true;
        }
        if (emptyEl instanceof HTMLElement) {
            emptyEl.hidden = false;
        }
    };

    const revealTableIfNeeded = () => {
        if (emptyEl instanceof HTMLElement) {
            emptyEl.hidden = true;
        }
        if (panelEl instanceof HTMLElement) {
            panelEl.hidden = false;
        }
    };

    const removeRow = (row) => {
        row.remove();
        setCount(Math.max(0, userCount - 1));
        hideTableIfEmpty();
    };

    const saveRow = async (row) => {
        const userId = row.dataset.userId;
        if (!userId) {
            return;
        }

        const values = getRowFieldValues(row);
        const snapshot = rowSnapshot.get(row);
        const nextKey = rowValuesKey(values);
        if (snapshot === nextKey) {
            return;
        }

        row.classList.add('access-users__row--saving');
        setRowStatus(row, '…');

        try {
            const data = await crmRequest('harmony_update_crm_user', {
                user_id: userId,
                ...values,
            });

            if (data.removed) {
                removeRow(row);
                setFeedback(data.message || 'Utilisateur retiré du CRM.');
                return;
            }

            if (data.user) {
                updateRowFromUser(row, data.user);
            } else {
                rowSnapshot.set(row, nextKey);
            }

            setRowStatus(row, 'OK');
            window.setTimeout(() => setRowStatus(row, ''), 2000);
        } catch (err) {
            setRowStatus(row, err instanceof Error ? err.message : 'Erreur', { error: true });
        } finally {
            row.classList.remove('access-users__row--saving');
        }
    };

    const scheduleRowSave = (row) => {
        const existing = rowSaveTimers.get(row);
        if (existing) {
            window.clearTimeout(existing);
        }
        rowSaveTimers.set(row, window.setTimeout(() => {
            saveRow(row);
        }, 600));
    };

    const deleteRow = async (row) => {
        const userId = row.dataset.userId;
        if (!userId) {
            return;
        }

        const login = row.querySelector('.access-users__login')?.textContent?.trim() || 'cet utilisateur';
        if (!window.confirm(`Supprimer ${login} ? Cette action est irréversible.`)) {
            return;
        }

        const deleteBtn = row.querySelector('[data-access-user-delete]');
        if (deleteBtn instanceof HTMLButtonElement) {
            deleteBtn.disabled = true;
        }

        try {
            const data = await crmRequest('harmony_delete_crm_user', { user_id: userId });
            removeRow(row);
            setFeedback(data.message || 'Utilisateur supprimé.');
        } catch (err) {
            setRowStatus(row, err instanceof Error ? err.message : 'Erreur', { error: true });
            if (deleteBtn instanceof HTMLButtonElement) {
                deleteBtn.disabled = false;
            }
        }
    };

    const bindRow = (row) => {
        if (!(row instanceof HTMLTableRowElement)) {
            return;
        }

        rowSnapshot.set(row, rowValuesKey(getRowFieldValues(row)));

        row.querySelectorAll('[data-access-user-field]').forEach((field) => {
            const eventName = field instanceof HTMLSelectElement ? 'change' : 'input';
            field.addEventListener(eventName, () => scheduleRowSave(row));
            if (!(field instanceof HTMLSelectElement)) {
                field.addEventListener('blur', () => saveRow(row));
            }
        });

        row.querySelector('[data-access-user-delete]')?.addEventListener('click', () => {
            deleteRow(row);
        });
    };

    const setFormError = (message) => {
        if (!(errorEl instanceof HTMLElement)) {
            return;
        }
        if (!message) {
            errorEl.hidden = true;
            errorEl.textContent = '';
            return;
        }
        errorEl.hidden = false;
        errorEl.textContent = message;
    };

    const setFeedback = (message) => {
        if (!(feedback instanceof HTMLElement)) {
            return;
        }
        if (!message) {
            feedback.hidden = true;
            feedback.textContent = '';
            return;
        }
        feedback.hidden = false;
        feedback.textContent = message;
    };

    const resetForm = () => {
        if (form instanceof HTMLFormElement) {
            form.reset();
            const notify = form.querySelector('[name="send_notification"]');
            if (notify instanceof HTMLInputElement) {
                notify.checked = true;
            }
        }
        setFormError('');
    };

    const openCreateModal = () => {
        if (!(modal instanceof HTMLElement)) {
            return;
        }
        resetForm();
        openCrmModal(modal, () => {
            const first = form?.querySelector('input, select, textarea');
            first?.focus();
        });
    };

    tbody?.querySelectorAll('[data-access-user-row]').forEach((row) => bindRow(row));

    createBtn?.addEventListener('click', openCreateModal);

    board.querySelectorAll('[data-access-user-close]').forEach((el) => {
        el.addEventListener('click', () => closeCrmModal(modal));
    });

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!(form instanceof HTMLFormElement) || !(submitBtn instanceof HTMLButtonElement)) {
            return;
        }

        setFormError('');
        submitBtn.disabled = true;

        const formData = new FormData(form);
        const params = {
            first_name: formData.get('first_name'),
            last_name: formData.get('last_name'),
            display_name: formData.get('display_name'),
            email: formData.get('email'),
            role: formData.get('role'),
            send_notification: formData.get('send_notification') === '1' ? '1' : '0',
        };

        try {
            const data = await crmRequest('harmony_create_crm_user', params);
            if (data.user && tbody instanceof HTMLElement) {
                revealTableIfNeeded();
                tbody.appendChild(renderRow(data.user));
                setCount(userCount + 1);
            }
            setFeedback(data.message || 'Compte créé.');
            closeCrmModal(modal);
        } catch (err) {
            setFormError(err instanceof Error ? err.message : 'Erreur lors de la création.');
        } finally {
            submitBtn.disabled = false;
        }
    });

    if (!(rolesRoot instanceof HTMLElement)) {
        return;
    }

    let permissionLabels = {};
    let dataScopeLabels = {};
    let accessModeLabels = {};
    try {
        permissionLabels = JSON.parse(rolesRoot.dataset.permissions || '{}');
    } catch {
        permissionLabels = {};
    }
    try {
        dataScopeLabels = JSON.parse(rolesRoot.dataset.dataScopes || '{}');
    } catch {
        dataScopeLabels = {};
    }
    try {
        accessModeLabels = JSON.parse(rolesRoot.dataset.accessModes || '{}');
    } catch {
        accessModeLabels = {};
    }

    const rolesList = rolesRoot.querySelector('[data-access-roles-list]');
    const rolesEmpty = rolesRoot.querySelector('[data-access-roles-empty]');
    const rolesFeedback = rolesRoot.querySelector('[data-access-roles-feedback]');
    const roleModal = rolesRoot.querySelector('[data-access-role-modal]');
    const roleForm = rolesRoot.querySelector('[data-access-role-form]');
    const roleModalTitle = rolesRoot.querySelector('[data-access-role-modal-title]');
    const roleSlugInput = rolesRoot.querySelector('[data-access-role-slug-input]');
    const roleError = rolesRoot.querySelector('[data-access-role-error]');
    const roleSubmit = rolesRoot.querySelector('[data-access-role-submit]');
    const roleCreateBtn = rolesRoot.querySelector('[data-access-role-create]');
    const roleCardTemplate = rolesRoot.querySelector('template[data-access-role-card-template]');

    const setRolesFeedback = (message) => {
        if (!(rolesFeedback instanceof HTMLElement)) {
            return;
        }
        if (!message) {
            rolesFeedback.hidden = true;
            rolesFeedback.textContent = '';
            return;
        }
        rolesFeedback.hidden = false;
        rolesFeedback.textContent = message;
    };

    const setRoleFormError = (message) => {
        if (!(roleError instanceof HTMLElement)) {
            return;
        }
        if (!message) {
            roleError.hidden = true;
            roleError.textContent = '';
            return;
        }
        roleError.hidden = false;
        roleError.textContent = message;
    };

    const permLabelsForRole = (role) => {
        const labels = [];
        Object.entries(permissionLabels).forEach(([key, label]) => {
            if (role.permissions?.[key]) {
                labels.push(label);
            }
        });
        if (role.permissions?.manage_access) {
            labels.push('Administration');
        }
        return labels;
    };

    const renderRolePerms = (card, role) => {
        const list = card.querySelector('[data-access-role-perms-list]');
        if (!(list instanceof HTMLElement)) {
            return;
        }
        const labels = permLabelsForRole(role);
        if (labels.length === 0) {
            list.innerHTML = '<li class="access-roles__card-perm access-roles__card-perm--muted">Aucune page</li>';
            return;
        }
        list.innerHTML = labels.map((label) => (
            `<li class="access-roles__card-perm">${escapeHtml(label)}</li>`
        )).join('');
    };

    const fillRoleCard = (card, role) => {
        card.dataset.roleSlug = role.slug;
        const title = card.querySelector('[data-access-role-name]');
        if (title instanceof HTMLElement) {
            title.textContent = role.name;
        }
        const count = card.querySelector('[data-access-role-users-count]');
        if (count instanceof HTMLElement) {
            count.textContent = String(role.users_count ?? 0);
        }
        renderRolePerms(card, role);
        const scopeEl = card.querySelector('[data-access-role-scope-label]');
        if (scopeEl instanceof HTMLElement) {
            const scopePart = dataScopeLabels[role.data_scope] || dataScopeLabels.self || '';
            const modePart = accessModeLabels[role.access_mode] || accessModeLabels.read_write || '';
            const parts = [scopePart, modePart].filter(Boolean);
            scopeEl.textContent = parts.join(' · ');
        }
    };

    const createRoleCard = (role) => {
        const tpl = roleCardTemplate?.content?.querySelector('[data-access-role-card]')
            || roleCardTemplate?.querySelector?.('[data-access-role-card]');
        if (!(tpl instanceof HTMLElement)) {
            const card = document.createElement('article');
            card.className = 'access-roles__card';
            card.setAttribute('data-access-role-card', '');
            card.innerHTML = '<h3 data-access-role-name></h3>';
            fillRoleCard(card, role);
            return card;
        }
        const card = tpl.cloneNode(true);
        fillRoleCard(card, role);
        return card;
    };

    const hideRolesEmpty = () => {
        rolesEmpty?.remove();
    };

    const bindRoleCard = (card) => {
        const slug = card.dataset.roleSlug || '';

        card.querySelector('[data-access-role-edit]')?.addEventListener('click', async () => {
            try {
                const data = await crmRequest('harmony_list_crm_roles');
                const match = data.roles?.find((r) => r.slug === slug);
                if (match) {
                    openRoleModal(match, false);
                }
            } catch (err) {
                setRolesFeedback(err instanceof Error ? err.message : 'Erreur');
            }
        });

        card.querySelector('[data-access-role-delete]')?.addEventListener('click', async () => {
            const name = card.querySelector('[data-access-role-name]')?.textContent?.trim() || 'ce rôle';
            if (!window.confirm(`Supprimer ${name} ?`)) {
                return;
            }
            try {
                const data = await crmRequest('harmony_delete_crm_role', { role_slug: slug });
                card.remove();
                setRolesFeedback(data.message || 'Rôle supprimé.');
                window.setTimeout(() => window.location.reload(), 700);
            } catch (err) {
                setRolesFeedback(err instanceof Error ? err.message : 'Erreur');
            }
        });
    };

    const openRoleModal = (role, isCreate) => {
        if (!(roleModal instanceof HTMLElement) || !(roleForm instanceof HTMLFormElement)) {
            return;
        }
        setRoleFormError('');
        roleForm.reset();
        if (roleSlugInput instanceof HTMLInputElement) {
            roleSlugInput.value = isCreate ? '' : (role.slug || '');
        }
        const nameInput = roleForm.querySelector('[name="name"]');
        if (nameInput instanceof HTMLInputElement) {
            nameInput.value = role.name || '';
        }
        roleForm.querySelectorAll('[data-access-role-perm]').forEach((input) => {
            if (!(input instanceof HTMLInputElement)) {
                return;
            }
            const key = input.getAttribute('data-access-role-perm');
            if (!key) {
                return;
            }
            input.checked = Boolean(role.permissions?.[key]);
        });
        if (roleModalTitle instanceof HTMLElement) {
            roleModalTitle.textContent = isCreate ? 'Nouveau rôle' : 'Modifier le rôle';
        }
        const scopeSelect = roleForm.querySelector('[data-access-role-data-scope]');
        if (scopeSelect instanceof HTMLSelectElement) {
            scopeSelect.value = role.data_scope || 'self';
        }
        const accessModeSelect = roleForm.querySelector('[data-access-role-access-mode]');
        if (accessModeSelect instanceof HTMLSelectElement) {
            accessModeSelect.value = role.access_mode || 'read_write';
            accessModeSelect.disabled = Boolean(role.permissions?.manage_access);
        }
        const manageAccessInput = roleForm.querySelector('[data-access-role-perm="manage_access"]');
        if (manageAccessInput instanceof HTMLInputElement && accessModeSelect instanceof HTMLSelectElement) {
            const syncAccessModeLock = () => {
                if (manageAccessInput.checked) {
                    accessModeSelect.value = 'read_write';
                    accessModeSelect.disabled = true;
                } else {
                    accessModeSelect.disabled = false;
                }
            };
            manageAccessInput.removeEventListener('change', manageAccessInput._harmonyAccessModeSync);
            manageAccessInput._harmonyAccessModeSync = syncAccessModeLock;
            manageAccessInput.addEventListener('change', syncAccessModeLock);
            syncAccessModeLock();
        }
        openCrmModal(roleModal, () => nameInput?.focus());
    };

    rolesRoot.querySelectorAll('[data-access-role-card]').forEach((card) => bindRoleCard(card));

    roleCreateBtn?.addEventListener('click', () => {
        openRoleModal({ permissions: {}, data_scope: 'self', access_mode: 'read_write' }, true);
    });

    rolesRoot.querySelectorAll('[data-access-role-close]').forEach((el) => {
        el.addEventListener('click', () => closeCrmModal(roleModal));
    });

    roleForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!(roleSubmit instanceof HTMLButtonElement)) {
            return;
        }
        setRoleFormError('');
        roleSubmit.disabled = true;

        const formData = new FormData(roleForm);
        const params = {
            name: formData.get('name'),
            role_slug: formData.get('role_slug'),
            data_scope: formData.get('data_scope'),
            access_mode: formData.get('access_mode'),
        };
        formData.forEach((value, key) => {
            if (key.startsWith('perm_')) {
                params[key] = value === '1' ? '1' : '0';
            }
        });
        if (!params.perm_manage_access) {
            params.perm_manage_access = '0';
        }
        Object.keys(permissionLabels).forEach((key) => {
            if (params[`perm_${key}`] === undefined) {
                params[`perm_${key}`] = '0';
            }
        });

        try {
            const data = await crmRequest('harmony_save_crm_role', params);
            closeCrmModal(roleModal);
            setRolesFeedback(data.message || 'Rôle enregistré.');

            if (data.role && rolesList instanceof HTMLElement) {
                hideRolesEmpty();
                let card = rolesList.querySelector(`[data-access-role-card][data-role-slug="${data.role.slug}"]`);
                if (!(card instanceof HTMLElement)) {
                    card = createRoleCard(data.role);
                    rolesList.appendChild(card);
                    bindRoleCard(card);
                } else {
                    fillRoleCard(card, data.role);
                }
            }

            window.setTimeout(() => window.location.reload(), 800);
        } catch (err) {
            setRoleFormError(err instanceof Error ? err.message : 'Erreur');
        } finally {
            roleSubmit.disabled = false;
        }
    });
}

/***/ })

}]);
//# sourceMappingURL=cb1443201eb1a863ed2d.js.map