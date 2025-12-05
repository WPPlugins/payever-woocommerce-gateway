const payeverCompanySearchInit = function() {
    const form = Payever_Company_Search.isBlocksEnabled ? document.querySelector('[data-block-name*="woocommerce/checkout"]') :
        document.querySelector('form[name=checkout]');
    if (!form) {
        return;
    }

    const observer = new MutationObserver(function (mutations) {
        const inputs = 'billing' === Payever_Company_Search.position ?
            form.querySelectorAll('[name*=billing-company], #billing-company, [name*=billing_company], #billing_company') :
            form.querySelectorAll('[name*=shipping-company], #shipping-company, [name*=shipping_company], #shipping_company');

        if (inputs.length) {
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

            observer.disconnect();
        }
    });

    observer.observe(form, {attributes: false, childList: true, characterData: false, subtree:true});
};

document.addEventListener('DOMContentLoaded', (event) => {
    try {
        payeverCompanySearchInit();
    } catch (e) {
        console.warn(e);
    }
});

