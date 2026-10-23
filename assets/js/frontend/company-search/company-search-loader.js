const payeverCompanySearchInit = function() {
    const form = Payever_Company_Search.isBlocksEnabled ? document.querySelector('[data-block-name*="woocommerce/checkout"]') :
        document.querySelector('form[name=checkout]');
    if (!form) {
        return;
    }

    const getCompanyInputs = function () {
        return 'billing' === Payever_Company_Search.position ?
            form.querySelectorAll('[name*=billing-company], #billing-company, [name*=billing_company], #billing_company') :
            form.querySelectorAll('[name*=shipping-company], #shipping-company, [name*=shipping_company], #shipping_company');
    };

    const initCompanyInputs = function (inputs, observer) {
        if (!inputs.length) {
            return false;
        }

        inputs.forEach(function(element) {
            if (element.hasAttribute('payever-company-field')) {
                return;
            }

            if (typeof PayeverCompanySearch !== 'undefined') {
                let PayeverCompanySearchInstance = Object.assign({}, PayeverCompanySearch);
                PayeverCompanySearchInstance.init(element, {
                    defaultCountry: Payever_Company_Search.defaultCountry,
                    onlyCountries: Payever_Company_Search.onlyCountries,
                    countryMapping: Payever_Company_Search.countryMapping
                });
            }

            if (typeof PayeverCompanySearchPopup !== 'undefined') {
                PayeverCompanySearchPopup.init( form );
            }

            element.setAttribute('payever-company-field', true);
        });

        if (observer) {
            observer.disconnect();
        }

        return true;
    };

    // The company field may already be present in the initial (server-rendered) markup, in which
    // case no further DOM mutation ever happens and a MutationObserver alone would never fire.
    if (initCompanyInputs(getCompanyInputs())) {
        return;
    }

    const observer = new MutationObserver(function (mutations) {
        initCompanyInputs(getCompanyInputs(), observer);
    });

    observer.observe(form, {attributes: false, childList: true, characterData: false, subtree:true});
};

const payeverRunCompanySearchInit = function () {
    try {
        payeverCompanySearchInit();
    } catch (e) {
        console.warn(e);
    }
};

// This script is a declared dependency of payever_company_search_popup/payever_company_search
// (see class-payever-company-search.php), so it always executes *before* those scripts - calling
// PayeverCompanySearchPopup/PayeverCompanySearch synchronously here would run before those globals
// exist. Defer with setTimeout(0) so the rest of the synchronous script-load batch (including our
// own dependents) finishes first, in addition to waiting for DOMContentLoaded if still loading.
const payeverDeferredCompanySearchInit = function () {
    setTimeout(payeverRunCompanySearchInit, 0);
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', payeverDeferredCompanySearchInit);
} else {
    payeverDeferredCompanySearchInit();
}
