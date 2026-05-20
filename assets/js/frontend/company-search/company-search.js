const PayeverCompanySearch = {
    getLastSearch: null,
    options: {
        selectorDefaultAddressFields: {
            street: '[name*=billing_address_1]',
            zipcode: '[name*=billing_postcode]',
            city: '[name*=billing_city]',
            housenumber: '[name*=billing_address_2]',
            countryId: '[name*=billing_country]',
            countryStateId: '[name*=billing_state]'
        },
        /**
         * Specifies the element where the user types his company
         * @type string
         */
        selectorBillingCompanyInput: '[name*=billing-company], #billing-company, [name*=billing_company], #billing_company',

        /**
         * Specifies the element where the user types his company
         * @type string
         */
        selectorShippingCompanyInput: '[name*=shipping-company], #shipping-company, [name*=shipping_company], #shipping_company',

        /**
         * Specifies the country iso2 code element
         * @type string
         */
        selectorCountryCode: '[name*=country_selector_code]',

        /**
         * Specifies the company id element
         * @type string
         */
        selectorCompanyId: '.payever-buyer-id',

        /**
         * Specifies the element where the user types his vat ID
         * @type string
         */
        selectorVatIdsInput: '[name*=vatIds]',
        countryMapping: {}
    },
    companyAutocomplete: null,
    countryPicker: null,

    init(element, options) {
        this.el = element;

        // Init
        this.registerDomEvents();

        if (options && options.countryMapping && Object.keys(options.countryMapping).length) {
            this.options.countryMapping = options.countryMapping;
            const countryField = this.getCountryElement();

            if (countryField.value) {
                for (var key in options.countryMapping) {
                    if (options.countryMapping[key] == countryField.value) {
                        options['defaultCountry'] = key
                    }
                }
            }
        }

        this.companyAutocomplete = Object.assign({}, PayeverCompanyAutocomplete);
        this.companyAutocomplete.setAddressCallback(this.fillAddress.bind(this));
        this.companyAutocomplete.init(this.el, options);
        this.countryPicker = Object.assign({}, PayeverCountryPicker);
        this.countryPicker.init(this, this.el, options);
    },

    saveAddress(company) {
        const companyData = this.companyAutocomplete.getSelectedCompany();
        if (!companyData || !this.getParentForm()) {
            return;
        }

        const formData = new FormData(this.getParentForm());

        const data = {
            email: formData.get('billing_email') || jQuery('#billing-email')?.val() || jQuery('#email')?.val(),
            company: company.name,
            town: company.address.city,
            zip: company.address.post_code,
            companyData: companyData,
        };

        PayeverCompanySearchAPI.saveCompany(data).then((response) => {
            document.body.dispatchEvent(new CustomEvent('update_checkout'));
        });
    },

    /**
     * Add event to get changes from the suggest input field
     * @return void
     */
    registerDomEvents() {
        let self = this;
        const companyInput = this.getCompanyInputElement();
        if (companyInput) {
            companyInput.addEventListener('keyup', function () {
                self.doSearch(1150);
            });
        }
    },

    doSearch(timeout = 0) {
        const companyInput = this.getCompanyInputElement();
        const searchValue = companyInput.value.trim();
        if (searchValue.length < 3) {
            this.currentTimer && window.clearTimeout(this.currentTimer);
            PayeverCompanySearchAPI.abortLastApiRequest();
        }

        const currentCompany = this.getAutocomplete().getSelectedCompany();
        if (currentCompany && currentCompany?.name === searchValue) {
            this.currentTimer && window.clearTimeout(this.currentTimer);
            PayeverCompanySearchAPI.abortLastApiRequest();

            console.log('init autocomplete');

            this.fillAddress(currentCompany);

            return;
        }

        if (searchValue.length >= 3) {
            if (this.currentTimer && this.getLastSearch !== searchValue) {
                window.clearTimeout(this.currentTimer);
                PayeverCompanySearchAPI.abortLastApiRequest();
            }

            let self = this;
            this.currentTimer = window.setTimeout(function () {
                self.getAutocomplete().clearSearchItems();
                self.getAutocomplete().showLoadingIndicator();
                self.getAutocomplete().show();

                // Get Country
                let country = 0;
                if (self.getCountryPickerElement() && self.getCountryPickerElement().value) {
                    country = self.getCountryPickerElement().value;
                }

                self.getAutocomplete().search(
                    searchValue,
                    country
                );

                self.getLastSearch = searchValue;
                self.currentTimer = null;
            }, timeout);
        }
    },

    /**
     * Returns the parent form html element
     *
     * @return {HTMLElement}
     */
    getParentForm() {
        return this.el.closest('form');
    },

    /**
     * Returns the autocomplete js plugin
     *
     * @return {companyAutocomplete}
     */
    getAutocomplete() {
        return this.companyAutocomplete;
    },

    /**
     * Returns the CompanyId element
     * @return {HTMLElement}
     */
    getCompanyIdElement() {
        const form = this.getParentForm();
        if (!form) {
            return null;
        }

        return form.querySelector(this.options.selectorCompanyId);
    },

    /**
     * Returns the form element
     * @return {HTMLElement}
     */
    getFormElement(form, selector) {
        if (Payever_Company_Search.isBlocksEnabled) {
            selector = selector.replace('billing_', Payever_Company_Search.position + '-')
                .replace('name', 'id')
        } else {
            selector = selector.replace('billing_', Payever_Company_Search.position + '_');
        }

        return form.querySelector(selector);
    },

    /**
     * Returns the country element
     * @return {HTMLElement}
     */
    getCountryElement() {
        const form = this.getParentForm();
        if (!form) {
            return null;
        }

        return this.getFormElement(form, this.options.selectorDefaultAddressFields.countryId);
    },

    /**
     * Returns the country element
     * @return {HTMLElement}
     */
    getHouseNumberElement() {
        const form = this.getParentForm();
        if (!form) {
            return null;
        }

        return this.getFormElement(form, this.options.selectorDefaultAddressFields.housenumber);
    },

    /**
     * Returns the country picker element
     * @return {HTMLElement}
     */
    getCountryPickerElement() {
        const form = this.getParentForm();
        if (!form) {
            return null;
        }

        return form.querySelector(this.options.selectorCountryCode);
    },

    /**
     * Returns the street element
     * @return {HTMLElement}
     */
    getStreetElement() {
        const form = this.getParentForm();
        if (!form) {
            return null;
        }

        return this.getFormElement(form, this.options.selectorDefaultAddressFields.street);
    },

    /**
     * Returns the postcode element
     * @return {HTMLElement}
     */
    getZipElement() {
        const form = this.getParentForm();
        if (!form) {
            return null;
        }

        return this.getFormElement(form, this.options.selectorDefaultAddressFields.zipcode);
    },

    /**
     * Returns the city element
     * @return {HTMLElement}
     */
    getCityElement() {
        const form = this.getParentForm();
        if (!form) {
            return null;
        }

        return this.getFormElement(form, this.options.selectorDefaultAddressFields.city);
    },

    /**
     * Returns the company element
     * @return {HTMLElement}
     */
    getCompanyInputElement() {
        const form = this.getParentForm();
        if (!form) {
            return null;
        }

        if ('billing' === Payever_Company_Search.position) {
            return form.querySelector(this.options.selectorBillingCompanyInput)
        }

        return form.querySelector(this.options.selectorShippingCompanyInput);
    },

    /**
     * Returns the vatIds element
     * @return {HTMLElement}
     */
    getVatIdsElement() {
        const form = this.getParentForm();
        if (!form) {
            return null;
        }

        return form.querySelector(this.options.selectorVatIdsInput);
    },

    /**
     * Returns the state element
     * @return {HTMLElement}
     */
    getCountryStateIdElement() {
        const form = this.getParentForm();
        if (!form) {
            return null;
        }

        return form.querySelector(this.options.selectorDefaultAddressFields.countryStateId);
    },

    /**
     * Fill address in default shopware fields
     * @param company{companyDetails}
     * @return void
     */
    fillAddress(company) {
        this.setElementValue(this.getStreetElement(), company.address.street_name);
        this.setElementValue(this.getHouseNumberElement(), company.address.street_number);
        this.setElementValue(this.getZipElement(), company.address.post_code);
        this.setElementValue(this.getCityElement(), company.address.city);
        this.setElementValue(this.getCompanyInputElement(), company.name);

        this.fillCountry();

        this.saveAddress(company);
    },

    fillCountry() {
        if (
            Object.keys(this.options.countryMapping).length
            && this.options.countryMapping[this.countryPicker.selectedCountryCode.toUpperCase()]
        ) {

            this.setElementValue(
                this.getCountryElement(),
                this.options.countryMapping[this.countryPicker.selectedCountryCode.toUpperCase()]
            );
        }
    },

    setElementValue(element, value) {
        if (!element || typeof value === 'undefined') {
            return;
        }

        if (!Payever_Company_Search.isBlocksEnabled) {
            element.value = value;
            const event = new Event('change', { bubbles: true });
            element.dispatchEvent(event);
            return;
        }

        if (element.tagName === 'DIV') {
            element = element.querySelector('input, select');
        }

        if (element.tagName === 'SELECT') {
            const nativeInputValueSetter = Object.getOwnPropertyDescriptor(window.HTMLSelectElement.prototype, 'value').set;
            nativeInputValueSetter.call(element, value);

            const event = new Event('change', { bubbles: true });
            element.dispatchEvent(event);
        } else {
            setTimeout(() => {
                const nativeInputValueSetter = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value').set;
                nativeInputValueSetter.call(element, value);

                const event = new Event('input', { bubbles: true });
                element.dispatchEvent(event);

                // Fix for checkout blocks country list, close select list after set
                const escEvent = new KeyboardEvent('keydown', {
                    key: 'Escape',
                    keyCode: 27,
                    which: 27,
                    bubbles: true
                });

                element.dispatchEvent(escEvent);
            }, 0);
        }
    }
};
