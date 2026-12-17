"use strict";
(Array.isArray(self["webpackChunkwordpress_starter_kit"]) ? self["webpackChunkwordpress_starter_kit"] : (self["webpackChunkwordpress_starter_kit"] = [])).push([["assets_js_utils_harmonyDates_js"],{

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
//# sourceMappingURL=4911b4aa0fd44f8e02e0.js.map