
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

export { Onetrust };
