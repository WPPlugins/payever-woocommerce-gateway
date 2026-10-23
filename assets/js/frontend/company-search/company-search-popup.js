/* global wc_checkout_params */
jQuery( function( $ ) {
    'use strict';

    window.PayeverCompanySearchPopup = {
        xhr: false,
        companySearchContent: '',

        /**
         * Specifies the element where the user types his company
         * @type string
         */
        selectorCompanyInput: '[name*=billing_company], #billing-company',

        /**
         * Specifies the element where the user chooses his company from radio button
         * @type string
         */
        selectorCompanySearchRadio: 'input[name="search_company_id"]',

        /**
         * Specifies the checked company element
         * @type string
         */
        selectorCompanySearchCheckedRadio: 'input[name="search_company_id"]:checked',

        /**
         * Specifies the element for applying company
         * @type string
         */
        selectorApplyCompany: '[name*=apply_company]',

        /**
         * @type string
         */
        selectorBackDialog: '[name*=back_dialog]',

        /**
         * Specifies the element for discard button
         * @type string
         */
        selectorDiscardCompany: '[name*=discard_company]',

        /**
         * Specifies the element for closing modal window
         * @type string
         */
        selectorCloseModal: '.close-modal',

        /**
         * @type array
         */
        addressFormFieldsSelector: [
            '[name="billing_company"]',
            '[name="billing_address_1"]',
            '[name="billing_postcode"]',
            '[name="billing_city"]',
            '[name="billing_country"]'
        ],

        /**
         * Invalid company id
         */
        invalidCompanyId: '0000000000',

        /**
         * Initialize e handlers and UI state.
         */
        init: function (form) {
            this.form = form;
            this.form_submit = false;

            const companyField = this.getFormElement(this.getCheckoutForm(), '[name=billing_company]');
            const countryField = this.getFormElement(this.getCheckoutForm(), '[name=billing_country]');

            let self = this;
            if (!Payever_Company_Search.isBlocksEnabled) {
                $( this.form )
                    // We need to bind directly to the click (and not checkout_place_order_payever) to avoid popup blockers
                    // especially on mobile devices (like on Chrome for iOS) from blocking payever(payment_id, {}, 'open'); from opening a tab
                    .on('click', '#place_order', {}, this.onSubmit.bind(this) );

                Payever_Company_Search_Popup.methods.forEach( function( method ) {
                    // WooCommerce lets us return a false on checkout_place_order_{gateway} to keep the form from submitting
                    $( self.form ).on( 'submit checkout_place_order_' + method );
                } );
            } else {
                this.makeFakeSubmitButton();

                // Expand the fieldset
                const inputs = companyField.closest('fieldset').querySelectorAll('.wc-block-components-address-card__edit');
                inputs.forEach((input) => {
                    input.click();
                });

                // Clean the company field to prevent problems with unselected country
                const companyFields = document.querySelectorAll('#shipping-company, #billing-company');
                companyFields.forEach((field) => {
                    self.setElementValue(field, '');
                });
            }

            // Bind events via delegation on the (stable) form element: Blocks checkout re-renders the
            // address fields (e.g. when the "Expand the fieldset" click above swaps the address card for
            // an editable form), which replaces the company/country input nodes and would silently detach
            // listeners bound directly to the references captured above.
            const companyFieldId = companyField.id;
            const countryFieldId = countryField.id;
            this.getCheckoutForm().addEventListener('keyup', function (event) {
                if (companyFieldId && event.target.id === companyFieldId) {
                    self.keyup(event);
                }
            });
            this.getCheckoutForm().addEventListener('change', function (event) {
                if (countryFieldId && event.target.id === countryFieldId) {
                    self.countryChange(event);
                }
            });

            // Workaround for change event
            $(document).on('click', '.components-form-token-field__suggestions-list li', function (event) {
                const element = document.querySelector('[aria-activedescendant=' + $(event.target).prop('id') + ']');
                const event1 = new Event('change', { bubbles: true });
                element.dispatchEvent(event1);
            });
        },

        makeFakeSubmitButton: function () {
            let self = this;
            let submitBtnXhr = setInterval(function () {
                // Skip if the fake submit button is already exists
                if (document.querySelector('.fake-submit')) {
                    clearInterval(submitBtnXhr);
                    return;
                }

                let submitBtn = document.querySelector('[name="woocommerce_checkout_place_order"]:not(.fake-submit), .wc-block-components-checkout-place-order-button:not(.fake-submit)');
                if (!submitBtn) {
                    return;
                }

                clearInterval(submitBtnXhr);

                // Duplicate the submit button
                let fakeBtn = submitBtn.cloneNode(true);
                fakeBtn.className += ' fake-submit';
                submitBtn.after(fakeBtn);

                // Hide the original submit button
                submitBtn.style.display = 'none';
                submitBtn.setAttribute('data-original-submit', true);

                // Bind handler
                fakeBtn.addEventListener('click', self.fakeSubmitHandler.bind(self));
            }, 500);
        },

        getSubmitButton: function () {
            return document.querySelector('[name="woocommerce_checkout_place_order"]:not(.fake-submit), .wc-block-components-checkout-place-order-button:not(.fake-submit)');
        },

        getFakeSubmitButton: function () {
            return document.querySelector('button.fake-submit');
        },

        fakeSubmitHandler: function () {
            if (this.onSubmit()) {
                this.getSubmitButton().click();
            }
        },

        search: function (term, country) {
            if (this.xhr) {
                clearTimeout(this.xhr);
                PayeverCompanySearchAPI.abortLastApiRequest();
            }

            const self = this;
            this.xhr = setTimeout( function() {
                self.form_submit = false;
                self.setCompanySearchContentForPopup('');

                const fakeBtn = self.getFakeSubmitButton();
                if (fakeBtn) {
                    fakeBtn.disabled = true;
                    fakeBtn.innerHTML += '<span class="payever-loader"></span>'
                }

                const submitBtn = self.getSubmitButton();
                submitBtn.disabled = true;

                PayeverCompanySearchAPI.companyFind(term, country).then((response) => {
                    submitBtn.disabled = false;
                    if (fakeBtn) {
                        fakeBtn.disabled = false;
                        fakeBtn.querySelector('.payever-loader').remove();
                    }

                    const firstFiveCompanies = response.slice(0, 5);
                    if (!firstFiveCompanies.length) {
                        self.form_submit = true;
                        return;
                    }

                    self.setCompanySearchContentForPopup('');
                    firstFiveCompanies.forEach( function( company, index ) {
                        if (company.id === self.invalidCompanyId) {
                            company.id += '_' + index;
                        }

                        self.addSearchItemForPopup(company);
                    });
                });
            }, 1500);
        },

        keyup: function (event) {
            let input = event.target,
                term = input.value,
                form = input.closest('form'),
                country = null;

            const countrySelector = document.querySelector('#country_selector_code');
            if (countrySelector) {
                country = countrySelector.value;
            } else {
                country = this.getFormElementValue(form, '[name="billing_country"]');
            }

            this.search(term, country);
        },

        countryChange: function (event) {
            let input = event.target;
            let country = input.value;
            if (Payever_Company_Search.isBlocksEnabled) {
                for (const [key, value] of Object.entries(wcSettings.countries)) {
                    if (value === country) {
                        country = key;
                        break;
                    }
                }
            }

            const companyField = this.getFormElement(this.getCheckoutForm(), '[name=billing_company]');
            this.search(companyField.value, country);
        },

        onSubmit: function() {
            if ( this.form_submit ) {
                console.log('The form is ready for submit');
                return true;
            }

            // Show the modal if b2b is selected
            if ( this.isPaymentB2BMethodChosen() ) {
                this.showModal();
                return false;
            }

            console.log('Another payment method is selected');
            return true;
        },

        isPaymentB2BMethodChosen: function() {
            let result = false;
            Payever_Company_Search_Popup.methods.forEach( function( method ) {
                if ( $( '#payment_method_' + method ).is( ':checked' )
                    || $( '#radio-control-wc-payment-method-options-' + method ).is( ':checked' ) // Blocks checkout
                ) {
                    result = true;
                }
            } );

            return result;
        },

        showModal: function () {
            const companies = this.getCompanySearchContentForPopup();
            if (!companies) {
                console.log('No any selected company');
                return;
            }

            console.log('Show modal');
            let content = Payever_Company_Search_Popup.modal_template;
            let companyAddress = this.getCompanyAddressString(),
                companyName = this.getCompanyInputElement().value;

            content = content.replaceAll('$formatted_company_address', companyAddress)
                .replaceAll('$company', companyName)
                .replaceAll('$companies', companies);

            $.featherlight( content, {
                variant: 'featherlight-company-search-popup',
                persist: true,
                closeOnClick: false,
                closeOnEsc: false,
                beforeClose: this.onCloseModal.bind(this),
                afterOpen: this.registerDomEvents.bind(this),
                afterClose: function () {
                    //
                }
            } );
        },

        registerDomEvents: function () {
            let self = this;

            this.getCloseModalElement().addEventListener('click', function () {
                $.featherlight.current().close();
            });

            const radioLabels = self.getModal().querySelectorAll('.download-links-wrapper');
            radioLabels.forEach((radioLabel) => {
                radioLabel.addEventListener('click', function (event) {
                    let element = event.target,
                        inputs = element.querySelectorAll('input.radio-btn');
                    inputs.forEach((input) => {
                        input.click();
                    });
                });
            });

            const selectedRadioElements = self.getModal().querySelectorAll(self.selectorCompanySearchRadio);
            selectedRadioElements.forEach((selectedRadioElement) => {
                selectedRadioElement.addEventListener('click', function () {
                    const applyBtn = selectedRadioElement.closest('.active-dialog').querySelector(self.selectorApplyCompany);
                    applyBtn.removeAttribute('disabled');
                })
            });

            const applyCompanyElements = this.getApplyCompanyElements();
            applyCompanyElements.forEach((applyCompanyElement) => {
                applyCompanyElement.addEventListener('click', function () {
                    const selectedRadio = self.getModal().querySelector(self.selectorCompanySearchCheckedRadio);
                    if (!selectedRadio) {
                        // selected radio is require
                        return;
                    }

                    let companyItem = false;
                    if (selectedRadio.value) {
                        const selectedCompanyElement = self.getModal().querySelector('[name*=company_search_item_' + selectedRadio.value + ']');
                        companyItem = JSON.parse(decodeURIComponent(selectedCompanyElement.value));

                        if (selectedRadio.value.startsWith('0000000000') && companyItem.hasOwnProperty('company_identifier')) {
                            if (applyCompanyElement.hasAttribute('data-next-dialog')) {
                                applyCompanyElement.setAttribute('data-next-dialog', '0');
                            }

                            const buttonText = applyCompanyElement.querySelector('.apply');
                            buttonText.style.display = 'none';
                            const animation = document.createRange().createContextualFragment(`
                            <div class="payever-loading-animation"><div class="payever-loader-white"></div></div>
                        `);
                            applyCompanyElement.append(animation);
                            applyCompanyElement.disabled = true;

                            PayeverCompanySearchAPI.companyRetrieve(
                                companyItem.company_identifier.id_value,
                                companyItem.company_identifier.id_type_code,
                                companyItem.address.country_code
                            ).then((newItem) => {
                                newItem.address.country_code = companyItem.address.country_code;
                                applyCompanyElement.setAttribute('data-next-dialog', '1');

                                selectedRadio.value = newItem.id;
                                selectedRadio.id = 'search_company_for_popup_' + newItem.id;

                                selectedCompanyElement.value = encodeURIComponent(JSON.stringify(newItem));
                                selectedCompanyElement.id = 'company_search_item_' + newItem.id;
                                selectedCompanyElement.name = 'company_search_item_' + newItem.id;

                                const animationBlock = applyCompanyElement.querySelector('.payever-loading-animation', false);
                                if (animationBlock) {
                                    animationBlock.remove();
                                    applyCompanyElement.disabled = false;
                                    buttonText.style.display = 'block';
                                }

                                if (!self.handleNextDialog(applyCompanyElement, newItem, selectedRadio)) {
                                    return;
                                }
                            });
                        }
                    }

                    if (!self.handleNextDialog(applyCompanyElement, companyItem, selectedRadio)) {
                        return;
                    }

                    if (companyItem) {
                        self.fillAddress(companyItem);
                        self.setCompanySearchContentForPopup('');
                    }

                    console.log('Submitting checkout form...');
                    self.form_submit = true;
                    $.featherlight.current().close();
                    self.getSubmitButton().click();
                });
            });

            let backDialogElement = this.getBackDialogElement();
            backDialogElement.addEventListener('click', function () {
                if (backDialogElement.hasAttribute('data-next-dialog')) {
                    self.showDialog(backDialogElement.getAttribute('data-next-dialog'));
                }
            });

            const discardCompanyElement = this.getDiscardCompanyElement();
            discardCompanyElement.addEventListener('click', function () {
                console.log('Submitting checkout form...');
                self.form_submit = true;
                $.featherlight.current().close();
                self.getSubmitButton().click();
            });
        },

        fillAddress(company) {
            let checkoutForm = this.getCheckoutForm();

            this.setElementValue(
                this.getFormElement(checkoutForm, '[name=billing_address_1]'),
                (company.address.street_name + ' ' + company.address.street_number).trim()
            );
            this.setElementValue(
                this.getFormElement(checkoutForm, '[name=billing_city]'),
                company.address.city
            );
            this.setElementValue(
                this.getFormElement(checkoutForm, '[name=billing_company]'),
                company.name
            );
            this.setElementValue(
                this.getFormElement(checkoutForm, '[name=billing_country]'),
                company.address.country_code
            );

            this.setElementValue(
                this.getFormElement(checkoutForm, '[name=billing_postcode]'),
                company.address.post_code
            );

            // @todo Trigger fillCountry
            this.saveAddress(company);
        },

        saveAddress(company) {
            const formData = new FormData(this.getCheckoutForm());

            const data = {
                email: formData.get('billing_email') || jQuery('#billing-email')?.val() || jQuery('#email')?.val(),
                company: company.name,
                town: company.address.city,
                zip: company.address.post_code,
                companyData: company,
            };

            PayeverCompanySearchAPI.saveCompany(data).then((response) => {
                document.body.dispatchEvent(new CustomEvent('update_checkout'));
            });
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

            const element = form.querySelector(selector);
            if (element.tagName === 'DIV') {
                return element.querySelector('input, select');
            }

            return element;
        },

        getFormElementValue(form, selector) {
            const element = this.getFormElement(form, selector);
            if (Payever_Company_Search.isBlocksEnabled && selector.indexOf('country') > -1) {
                for (const [key, value] of Object.entries(wcSettings.countries)) {
                    if (value === element.value) {
                        return key;
                    }
                }

                return element.value;
            }

            return element.value;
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
            }
        },

        showDialog(number) {
            const dialogs = this.getModal().querySelectorAll('.payever-company-selection-modal');

            dialogs.forEach((dialog) => {
                dialog.classList.remove('active-dialog');
            });

            if (typeof dialogs[number] !== 'undefined') {
                dialogs[number].classList.add('active-dialog');
            }
        },

        handleNextDialog(applyCompanyElement, item, selectedRadio) {
            if (applyCompanyElement.hasAttribute('data-next-dialog')) {
                const nextDialog = applyCompanyElement.getAttribute('data-next-dialog');
                if (nextDialog === '1' && !this.isSameCompanySelected(item)) {
                    // Copy selected radio to new dialog box
                    const newAddressRadioContainer = this.getModal().querySelector('.new-address-confirmation .download-buttons');
                    newAddressRadioContainer.innerHTML = selectedRadio.closest('.download-buttons').innerHTML;

                    const newAddressRadio = newAddressRadioContainer.querySelector(this.selectorCompanySearchRadio );
                    if (newAddressRadio) {
                        newAddressRadio.setAttribute('name', 'confirmed-input-name');
                        newAddressRadio.setAttribute('id', 'confirmed_input_id');
                        newAddressRadio.checked = 1;
                    }

                    // Set original address data
                    const originalAddressTitleContainer = this.getModal().querySelector('.original-address-confirmation .payever-company-title');
                    originalAddressTitleContainer.innerHTML = this.getCompanyInputElement().value;

                    const originalAddressContainer = this.getModal().querySelector(
                        '.original-address-confirmation .payever-company-address'
                    );
                    originalAddressContainer.innerHTML = this.getCompanyAddressString();
                }

                if (nextDialog !== '1' || !this.isSameCompanySelected(item)) {
                    this.showDialog(nextDialog);

                    return false;
                }
            }

            return true;
        },

        isSameCompanySelected(company) {
            const form = this.getCheckoutForm();
            if (!form) {
                return false;
            }

            const streetElement = this.getFormElementValue(form, '[name="billing_address_1"]') || '',
                zipElement = this.getFormElementValue(form, '[name="billing_postcode"]') || '',
                cityElement = this.getFormElementValue(form, '[name="billing_city"]') || '',
                companyElement = this.getFormElementValue(form, '[name="billing_company"]') || '',
                countryElement = this.getFormElementValue(form, '[name="billing_country"]') || '';

            return (streetElement + zipElement + cityElement + companyElement + countryElement).toLowerCase() ===
                (company.address.street_name + ' ' + company.address.street_number + company.address.post_code +
                    company.address.city + company.name + company.address.country_code).toLowerCase();
        },

        onCloseModal: function () {
            console.log( 'onCloseModal' );
        },

        getCheckoutForm: function () {
            return Payever_Company_Search.isBlocksEnabled ? document.querySelector('[data-block-name*="woocommerce/checkout"] form.wc-block-checkout__form') :
                document.querySelector('form[name=checkout], form#order_review, form#add_payment_method');
        },

        /**
         * Get Current Modal
         * @returns {HTMLElement}
         */
        getModal: function () {
            const currentView = $.featherlight.current();
            if ( ! currentView ) {
                throw 'Error getting current modal';
            }

            return $.featherlight.current().$instance[0].querySelector('.payever-modal-dialog');
        },

        /**
         * Returns the company element
         * @return {HTMLElement}
         */
        getCompanyInputElement() {
            const form = this.getCheckoutForm();
            if (!form) {
                return null;
            }

            if (Payever_Company_Search.isBlocksEnabled) {
                return form.querySelector(
                    this.selectorCompanyInput.replaceAll('billing', Payever_Company_Search.position)
                );
            }

            return form.querySelector(this.selectorCompanyInput);
        },

        /**
         * Returns the company search apply button element
         * @return {HTMLElement}[]
         */
        getApplyCompanyElements() {
            return this.getModal().querySelectorAll(this.selectorApplyCompany);
        },

        getBackDialogElement() {
            return this.getModal().querySelector(this.selectorBackDialog);
        },

        /**
         * Returns the company search discard button element
         * @return {HTMLElement}
         */
        getDiscardCompanyElement() {
            return this.getModal().querySelector(this.selectorDiscardCompany);
        },

        /**
         * Returns the company search close modal element
         * @return {HTMLElement}
         */
        getCloseModalElement() {
            return this.getModal().querySelector(this.selectorCloseModal);
        },

        getCompanyAddressString: function () {
            const addressString = [];
            let self = this;
            this.addressFormFieldsSelector.forEach((selector) => {
                let field = self.getFormElement(self.getCheckoutForm(), selector);
                if (!field || !$(field).is(":visible") || '' === field.value.trim()) {
                    return;
                }

                if (field.nodeName === 'SELECT') {
                    addressString.push(field.querySelector('option:checked').innerText.trim());
                    return;
                }

                addressString.push(field.value);
            });

            return addressString.join(', ');
        },

        /**
         * Sets the company search result html content for popup
         */
        setCompanySearchContentForPopup(html) {
            this.companySearchContent = html;
        },

        /**
         * Returns the company search result html content for popup
         */
        getCompanySearchContentForPopup() {
            return this.companySearchContent;
        },

        addSearchItemForPopup(item) {
            const itemId = 'search_company_for_popup_' + item.id;
            const companySearchItem = 'company_search_item_' + item.id;
            const itemJson = encodeURIComponent(JSON.stringify(item));

            // Add item to DOM
            const template = `
            <label class="download-links-wrapper" for="${itemId}">
                <div class="download-links">
                    <div class="download-buttons">
                        <input type="radio"
                               id="${itemId}"
                               name="search_company_id"
                               value="${item.id}"
                               class="radio-btn">
                        <div class="payever-mark"></div>

                        <div class="payever-company-address-block">
                            <input type="hidden" id="${companySearchItem}" name="${companySearchItem}" value="${itemJson}" />
                            <div class="payever-company-title">${item.name}</div>
                            <div class="payever-company-address">
                                ${item.address.street_name} ${item.address.street_number}, ${item.address.post_code}, ${item.address.city}
                            </div>
                        </div>
                    </div>
                </div>
            </label>
        `;
            this.companySearchContent += template;
        }
    };
});

