"use strict";
(Array.isArray(self["webpackChunkwordpress_starter_kit"]) ? self["webpackChunkwordpress_starter_kit"] : (self["webpackChunkwordpress_starter_kit"] = [])).push([["assets_js_modules_crmAssistant_js"],{

/***/ "./assets/js/modules/crmAssistant.js":
/*!*******************************************!*\
  !*** ./assets/js/modules/crmAssistant.js ***!
  \*******************************************/
/***/ (function(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": function() { return /* binding */ crmAssistant; }
/* harmony export */ });
const HISTORY_MAX_TURNS = 12;
const STORAGE_VERSION = 1;

/**
 * @returns {string}
 */
function assistantStorageKey() {
    const userId = Number(ParamsData?.current_user_id) || 0;
    return `harmony_crm_assistant_v${STORAGE_VERSION}_u${userId}`;
}

/**
 * @returns {string}
 */
function assistantPanelStorageKey() {
    return `${assistantStorageKey()}_panel`;
}

/**
 * @returns {{role: 'user'|'assistant', content: string}[]}
 */
function assistantLoadHistory() {
    try {
        const raw = localStorage.getItem(assistantStorageKey());
        if (!raw) {
            return [];
        }
        const parsed = JSON.parse(raw);
        if (!parsed || !Array.isArray(parsed.history)) {
            return [];
        }

        /** @type {{role: 'user'|'assistant', content: string}[]} */
        const out = [];
        for (const item of parsed.history) {
            if (!item || typeof item !== 'object') {
                continue;
            }
            const role = item.role === 'assistant' ? 'assistant' : item.role === 'user' ? 'user' : null;
            if (!role) {
                continue;
            }
            let content = typeof item.content === 'string' ? item.content.trim() : '';
            if (content === '') {
                continue;
            }
            if (content.length > 4000) {
                content = content.slice(0, 4000);
            }
            out.push({ role, content });
        }

        return out.slice(-HISTORY_MAX_TURNS);
    } catch {
        return [];
    }
}

/**
 * @param {{role: 'user'|'assistant', content: string}[]} history
 */
function assistantSaveHistory(history) {
    try {
        const trimmed = history.slice(-HISTORY_MAX_TURNS);
        localStorage.setItem(
            assistantStorageKey(),
            JSON.stringify({
                history: trimmed,
                savedAt: Date.now(),
            }),
        );
    } catch {
        // quota / mode privé
    }
}

function assistantClearStoredHistory() {
    try {
        localStorage.removeItem(assistantStorageKey());
        sessionStorage.removeItem(assistantPanelStorageKey());
    } catch {
        // ignore
    }
}

function crmAssistant(root) {
    if (!root || root.dataset.assistantReady !== '1' || !window.ParamsData?.harmony_contact_nonce) {
        return;
    }
    if (ParamsData.harmony_assistant_enabled === false) {
        return;
    }

    const panel = root.querySelector('[data-crm-assistant-panel]');
    const toggle = root.querySelector('[data-crm-assistant-toggle]');
    const closeBtn = root.querySelector('[data-crm-assistant-close]');
    const form = root.querySelector('[data-crm-assistant-form]');
    const input = root.querySelector('[data-crm-assistant-input]');
    const messages = root.querySelector('[data-crm-assistant-messages]');
    const statusEl = root.querySelector('[data-crm-assistant-status]');
    const submitBtn = root.querySelector('[data-crm-assistant-submit]');
    const clearBtn = root.querySelector('[data-crm-assistant-clear]');
    const suggestionBtns = root.querySelectorAll('[data-crm-assistant-suggestion]');

    /** @type {{role: 'user'|'assistant', content: string}[]} */
    let history = assistantLoadHistory();
    let isOpen = false;
    let isLoading = false;
    /** @type {HTMLElement | null} */
    let typingEl = null;

    const escapeHtml = (text) => {
        const node = document.createElement('div');
        node.textContent = text;
        return node.innerHTML;
    };

    const formatAssistantText = (raw) => {
        const lines = String(raw || '').split('\n');
        const parts = [];
        let listItems = [];

        const flushList = () => {
            if (listItems.length === 0) {
                return;
            }
            parts.push(`<ul class="crm-assistant__list">${listItems.join('')}</ul>`);
            listItems = [];
        };

        for (const line of lines) {
            const trimmed = line.trim();
            if (/^[-•*]\s+/.test(trimmed)) {
                const item = trimmed.replace(/^[-•*]\s+/, '');
                listItems.push(`<li>${escapeHtml(item).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')}</li>`);
                continue;
            }
            flushList();
            if (trimmed === '') {
                parts.push('<br>');
                continue;
            }
            const escaped = escapeHtml(line).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
            parts.push(`${escaped}<br>`);
        }
        flushList();

        return parts.join('').replace(/(<br>)+$/u, '');
    };

    const setWelcomeVisible = (visible) => {
        const welcome = root.querySelector('[data-crm-assistant-welcome]');
        if (welcome instanceof HTMLElement) {
            welcome.hidden = !visible;
        }
    };

    const scrollMessagesToEnd = () => {
        if (messages instanceof HTMLElement) {
            messages.scrollTop = messages.scrollHeight;
        }
    };

    const autosizeInput = () => {
        if (!(input instanceof HTMLTextAreaElement)) {
            return;
        }
        input.style.height = 'auto';
        input.style.height = `${Math.min(input.scrollHeight, 160)}px`;
    };

    const renderMessage = (role, content) => {
        if (!(messages instanceof HTMLElement)) {
            return;
        }

        const row = document.createElement('div');
        row.className = `crm-assistant__message crm-assistant__message--${role}`;

        const bodyHtml = formatAssistantText(content);

        if (role === 'assistant') {
            row.innerHTML = `
                <span class="crm-assistant__avatar" aria-hidden="true">H</span>
                <div class="crm-assistant__bubble">
                    <p class="crm-assistant__message-body">${bodyHtml}</p>
                </div>
            `;
        } else {
            row.innerHTML = `
                <div class="crm-assistant__bubble">
                    <p class="crm-assistant__message-body">${bodyHtml}</p>
                </div>
            `;
        }

        messages.append(row);
        scrollMessagesToEnd();
    };

    const showTyping = () => {
        if (!(messages instanceof HTMLElement) || typingEl) {
            return;
        }
        typingEl = document.createElement('div');
        typingEl.className = 'crm-assistant__message crm-assistant__message--assistant crm-assistant__message--typing';
        typingEl.setAttribute('aria-busy', 'true');
        typingEl.innerHTML = `
            <span class="crm-assistant__avatar" aria-hidden="true">H</span>
            <div class="crm-assistant__bubble">
                <span class="crm-assistant__typing-dots" aria-label="Réponse en cours">
                    <span></span><span></span><span></span>
                </span>
            </div>
        `;
        messages.append(typingEl);
        scrollMessagesToEnd();
    };

    const hideTyping = () => {
        typingEl?.remove();
        typingEl = null;
    };

    const setStatus = (text, { error = false } = {}) => {
        if (!(statusEl instanceof HTMLElement)) {
            return;
        }
        if (!text) {
            statusEl.hidden = true;
            statusEl.textContent = '';
            statusEl.classList.remove('crm-assistant__status--error');
            return;
        }
        statusEl.hidden = false;
        statusEl.textContent = text;
        statusEl.classList.toggle('crm-assistant__status--error', Boolean(error));
    };

    const setOpen = (open, { persist = true } = {}) => {
        isOpen = Boolean(open);
        root.classList.toggle('crm-assistant--open', isOpen);
        if (panel instanceof HTMLElement) {
            panel.hidden = !isOpen;
        }
        if (toggle instanceof HTMLButtonElement) {
            toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        }
        if (persist) {
            try {
                if (isOpen) {
                    sessionStorage.setItem(assistantPanelStorageKey(), '1');
                } else {
                    sessionStorage.removeItem(assistantPanelStorageKey());
                }
            } catch {
                // ignore
            }
        }
        if (isOpen && input instanceof HTMLTextAreaElement) {
            window.setTimeout(() => {
                input.focus();
                autosizeInput();
            }, 80);
        }
    };

    const restoreUiFromHistory = () => {
        if (!(messages instanceof HTMLElement)) {
            return;
        }
        messages.querySelectorAll('.crm-assistant__message').forEach((el) => el.remove());
        if (history.length === 0) {
            setWelcomeVisible(true);
            return;
        }
        setWelcomeVisible(false);
        history.forEach((item) => {
            renderMessage(item.role, item.content);
        });
    };

    const crmRequest = async (action, payload = {}) => {
        const body = new FormData();
        body.append('action', action);
        body.append('nonce', ParamsData.harmony_contact_nonce);
        Object.entries(payload).forEach(([key, value]) => {
            if (value === undefined || value === null) {
                return;
            }
            body.append(key, value);
        });

        const response = await fetch(ParamsData.wp_ajax_url, {
            method: 'POST',
            credentials: 'same-origin',
            body,
        });

        const json = await response.json();
        if (!json?.success) {
            const message = json?.data?.message || 'request_failed';
            throw new Error(message);
        }

        return json.data;
    };

    const sendMessage = async (rawMessage) => {
        if (!(input instanceof HTMLTextAreaElement) || isLoading) {
            return;
        }

        const message = (typeof rawMessage === 'string' ? rawMessage : input.value).trim();
        if (message === '') {
            return;
        }

        isLoading = true;
        setStatus('');
        if (submitBtn instanceof HTMLButtonElement) {
            submitBtn.disabled = true;
        }

        if (history.length === 0) {
            setWelcomeVisible(false);
        }
        renderMessage('user', message);
        history.push({ role: 'user', content: message });
        assistantSaveHistory(history);
        input.value = '';
        autosizeInput();

        showTyping();

        try {
            const data = await crmRequest('harmony_crm_assistant_chat', {
                message,
                history: JSON.stringify(history.slice(0, -1)),
            });
            hideTyping();
            const reply = String(data.reply || '').trim();
            if (reply === '') {
                throw new Error('Réponse vide.');
            }
            history.push({ role: 'assistant', content: reply });
            if (history.length > HISTORY_MAX_TURNS) {
                history = history.slice(-HISTORY_MAX_TURNS);
            }
            assistantSaveHistory(history);
            renderMessage('assistant', reply);
        } catch (error) {
            hideTyping();
            const label = error instanceof Error && error.message !== 'request_failed'
                ? error.message
                : 'Impossible d’obtenir une réponse.';
            setStatus(label, { error: true });
            history.pop();
            assistantSaveHistory(history);
        } finally {
            isLoading = false;
            if (submitBtn instanceof HTMLButtonElement) {
                submitBtn.disabled = false;
            }
        }
    };

    restoreUiFromHistory();

    try {
        if (sessionStorage.getItem(assistantPanelStorageKey()) === '1') {
            setOpen(true, { persist: false });
        }
    } catch {
        // ignore
    }

    toggle?.addEventListener('click', () => setOpen(!isOpen));
    closeBtn?.addEventListener('click', () => setOpen(false));

    form?.addEventListener('submit', (event) => {
        event.preventDefault();
        sendMessage();
    });

    input?.addEventListener('input', autosizeInput);

    input?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            sendMessage();
        }
    });

    suggestionBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const text = btn.textContent?.trim() ?? '';
            if (text === '' || isLoading) {
                return;
            }
            sendMessage(text);
        });
    });

    clearBtn?.addEventListener('click', () => {
        history = [];
        assistantClearStoredHistory();
        hideTyping();
        if (messages instanceof HTMLElement) {
            messages.querySelectorAll('.crm-assistant__message').forEach((el) => el.remove());
        }
        setWelcomeVisible(true);
        setStatus('');
        if (input instanceof HTMLTextAreaElement) {
            input.value = '';
            autosizeInput();
            input.focus();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && isOpen) {
            setOpen(false);
        }
    });

    autosizeInput();
}

/***/ })

}]);
//# sourceMappingURL=cb47bedbb03f88d5ac21.js.map