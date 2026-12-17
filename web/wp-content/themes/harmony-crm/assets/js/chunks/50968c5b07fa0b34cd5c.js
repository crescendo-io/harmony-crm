"use strict";
(Array.isArray(self["webpackChunkwordpress_starter_kit"]) ? self["webpackChunkwordpress_starter_kit"] : (self["webpackChunkwordpress_starter_kit"] = [])).push([["assets_js_modules_onetrust_js"],{

/***/ "./assets/js/modules/onetrust.js":
/*!***************************************!*\
  !*** ./assets/js/modules/onetrust.js ***!
  \***************************************/
/***/ (function(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   Onetrust: function() { return /* binding */ Onetrust; }
/* harmony export */ });

/**
 * OneTrust Cookies Consent
 * 
 */

function Onetrust() {
    const id = ParamsData.oneTrust_id;

    let script = document.createElement('script');
    script.src = `https://cdn.cookielaw.org/scripttemplates/otSDKStub.js`;
    script.setAttribute('data-domain-script', id);
    document.head.appendChild(script);

    window.OptanonWrapper = () => {
        const cookie_cats = window.OnetrustActiveGroups;

        //Necessary
        if (!!cookie_cats.includes('C0001')) {
            console.log("Necessary cookie enabled");
        }

        //Performance
        if (!!cookie_cats.includes('C0002')) {
            console.log("Performance cookie enabled");
        }

        //Functional
        if (!!cookie_cats.includes('C0003')) {
            console.log("Functional cookie enabled");
        }

        //Targeting
        if (!!cookie_cats.includes('C0004')) {
            console.log("Targeting cookie enabled");
        }

        //Social
        if (!!cookie_cats.includes('C0005')) {
            console.log("Social cookie enabled");
        }
    }
};




/***/ })

}]);
//# sourceMappingURL=50968c5b07fa0b34cd5c.js.map