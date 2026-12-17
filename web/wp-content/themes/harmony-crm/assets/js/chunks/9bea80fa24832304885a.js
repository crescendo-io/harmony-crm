"use strict";
(Array.isArray(self["webpackChunkwordpress_starter_kit"]) ? self["webpackChunkwordpress_starter_kit"] : (self["webpackChunkwordpress_starter_kit"] = [])).push([["assets_js_modules_bugReport_js"],{

/***/ "./assets/js/modules/bugReport.js":
/*!****************************************!*\
  !*** ./assets/js/modules/bugReport.js ***!
  \****************************************/
/***/ (function(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   bugReport: function() { return /* binding */ bugReport; }
/* harmony export */ });
/* eslint-disable */

const bugReport = () => {
    if (!ParamsData.bug_report_id || ParamsData.bug_report_id === '') {
        return;
    }

    window.markerConfig = {
        project: ParamsData.bug_report_id,
        source: 'snippet',
    };

    (function (e, r) {
        if (e.__Marker) {
            return;
        }
        e.__Marker = {};
        const queue = [];
        const api = { __cs: queue };
        ['show', 'hide', 'isVisible', 'capture', 'cancelCapture', 'unload', 'reload', 'isExtensionInstalled', 'setReporter', 'setCustomData', 'on', 'off'].forEach((method) => {
            api[method] = function markerMethod() {
                const args = Array.prototype.slice.call(arguments);
                args.unshift(method);
                queue.push(args);
            };
        });
        e.Marker = api;
        const script = r.createElement('script');
        script.async = true;
        script.src = 'https://edge.marker.io/latest/shim.js';
        const first = r.getElementsByTagName('script')[0];
        first.parentNode.insertBefore(script, first);
    })(window, document);
};



/***/ })

}]);
//# sourceMappingURL=9bea80fa24832304885a.js.map