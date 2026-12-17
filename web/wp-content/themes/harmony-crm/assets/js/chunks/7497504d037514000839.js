(Array.isArray(self["webpackChunkwordpress_starter_kit"]) ? self["webpackChunkwordpress_starter_kit"] : (self["webpackChunkwordpress_starter_kit"] = [])).push([["assets_js_modules_markerIo_js"],{

/***/ "./assets/js/modules/markerIo.js":
/*!***************************************!*\
  !*** ./assets/js/modules/markerIo.js ***!
  \***************************************/
/***/ (function() {

/**
 * Marker io bug reporting
 * 
 */

if (ParamsData.bug_report_id) {
    window.markerConfig = {
        project: ParamsData.bug_report_id,
        source: 'snippet'
    };
    !function (e, r, a) { if (!e.__Marker) { e.__Marker = {}; var t = [], n = { __cs: t };["show", "hide", "isVisible", "capture", "cancelCapture", "unload", "reload", "isExtensionInstalled", "setReporter", "setCustomData", "on", "off"].forEach(function (e) { n[e] = function () { var r = Array.prototype.slice.call(arguments); r.unshift(e), t.push(r) } }), e.Marker = n; var s = r.createElement("script"); s.async = 1, s.src = "https://edge.marker.io/latest/shim.js"; var i = r.getElementsByTagName("script")[0]; i.parentNode.insertBefore(s, i) } }(window, document);
}

/***/ })

}]);
//# sourceMappingURL=7497504d037514000839.js.map