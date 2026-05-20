const PayeverCompanyAutocomplete = {
    options: {
        /**
         * Selector to find the loading indicator
         * @type string
         */
        selectorLoadingIndicator: '.payever-company-autocomplete-loading',

        payeverCompanyInputSelector: '[name*=payever_company_selected]',

        invalidCompanyId: '0000000000',
    },
    selectedCompany: null,

    init(parentElement, options) {
        this.companyElement = parentElement;
        this.initAutocompleteDOM();
    },

    getAutocompleteItemsContainer() {
        return this.el.querySelector('.payever-company-autocomplete-items');
    },

    getSelectedCompany() {
        if (this.selectedCompany) {
            return this.selectedCompany;
        }

        const companyHiddenInput = this.getAutocompleteItemsContainer().parentNode.querySelector(
            this.options.payeverCompanyInputSelector
        );

        if (companyHiddenInput && companyHiddenInput?.value) {
            this.selectedCompany = JSON.parse(companyHiddenInput.value);

            return this.selectedCompany;
        }

        return null;
    },

    /**
     * Set the address callback. Will be fired if the user select a specific address
     *
     * @param addressCallback{function(addressDetails)}
     */
    setAddressCallback(addressCallback) {
        this.addressCallback = addressCallback;
    },

    /**
     * Start the search for an address
     *
     * @param needle{string}
     * @param country{string}
     */
    search(needle, country) {
        const self = this;
        PayeverCompanySearchAPI.abortLastApiRequest();

        this.searchTimeoutId = window.setTimeout(() => {
            // prepare autocomplete dropdown for new search
            this.clearSearchItems();
            this.showLoadingIndicator();
            this.show();

            PayeverCompanySearchAPI.companyFind(needle, country).then((response) => {
                self.hideLoadingIndicator();
                const firstFiveCompanies = response.slice(0, 5);
                if (!firstFiveCompanies.length) {
                    return;
                }

                firstFiveCompanies.forEach(function (value, key) {
                    if (value.id === self.options.invalidCompanyId) {
                        value.id += '_' + key;
                    }

                    self.addSearchItem(value);
                });
            });
        }, 50);
    },

    /**
     * Add a search item to the autocomplete dropdown. The item contains one of the following keys:
     *
     * @param item{searchResultItem}
     * @return void
     */
    addSearchItem(item) {
        const typeAsClass = item.Type === 'Address' ? 'is-single' : 'is-group';
        const items_count = this.getAutocompleteItemsContainer().querySelectorAll(
            '.payever-company-autocomplete-item',
            false
        ).length;
        const itemId = 'search_company_' + items_count;

        let street, street_number, post_code, city = '';

        if (typeof item.address !== "undefined") {
            street = item.address.street_name;
            street_number = (typeof item.address.street_number !== "undefined") ? item.address.street_number : '';
            post_code = item.address.post_code;
            city = item.address.city;
        }

        // Add item to DOM
        const template = document.createRange().createContextualFragment(`
            <li class="payever-company-autocomplete-item ${typeAsClass}" id="${itemId}"> 
                <a class="payever-company-autocomplete-item-link ${typeAsClass}" href="javascript:void(0)">
                    ${item.name},
                    <span class="payever-company-autocomplete-item-link-secondary-text"> -
                        ${street} ${street_number}, ${post_code}, ${city} 
                    </span>
                </a>
            </li>
        `);
        this.getAutocompleteItemsContainer().append(template);

        const itemElement = this.getAutocompleteItemsContainer().querySelector('#' + itemId, false);

        // Add click event in the added item
        let self = this;
        itemElement.addEventListener('click', function (event) {
            event.preventDefault();
            self.selectedCompany = item
            self._handleSearchItemClick(item);

            const companyHiddenInput = self.getAutocompleteItemsContainer().parentNode.querySelector(
                self.options.payeverCompanyInputSelector
            );

            if (companyHiddenInput) {
                companyHiddenInput.value = JSON.stringify(item);
            }
        })
    },

    /**
     * Handle a click on a search item in the autocomplete dropdown
     * @param address{searchResultItem}
     * @private
     */
    _handleSearchItemClick(address) {
        let self = this;
        if (address.id.startsWith(this.options.invalidCompanyId) && address.hasOwnProperty('company_identifier')) {
            PayeverCompanySearchAPI.companyRetrieve(
                address.company_identifier.id_value,
                address.company_identifier.id_type_code,
                address.address.country_code
            ).then((response) => {
                self.addressCallback(response);
                self.hide();
            });

            return;
        }

        this.addressCallback(address);
        this.hide();
    },

    /**
     * Remove all search result items
     */
    clearSearchItems() {
        let elements = this.getAutocompleteItemsContainer().querySelectorAll('li');
        if (elements) {
            elements.forEach(element => element.remove());
        }
    },

    /**
     * Show autocomplete dropdown
     * @return void
     */
    show() {
        this.el.style.display = 'block';
    },

    /**
     * Hide autocomplete dropdown
     * @return void
     */
    hide() {
        this.el.style.display = 'none';
    },

    /**
     * Show/Hide the loading indicator
     */
    showLoadingIndicator() {
        const indicator = this.companyElement.closest('form').querySelector(
            this.options.selectorLoadingIndicator
        );
        if (indicator) {
            indicator.style.display = 'block';
        }
    },

    initAutocompleteDOM() {
        const autocomplete = document.createElement("div");
        autocomplete.setAttribute('class', 'payever-company-autocomplete');
        autocomplete.innerHTML = '<div class="payever-company-autocomplete-loading">\n' +
            '\t\t\t<div class="payever-loading-animation">\n' +
            '\t\t\t\t<div class="payever-loader"></div>\n' +
            '\t\t\t</div>\n' +
            '\t\t</div>\n' +
            '\t<ul class="payever-company-autocomplete-items"></ul>' +
            '<input type="hidden" id="payever_company_selected" name="payever_company_selected" value="" />';
        autocomplete.setAttribute('data-payever-company-autocomplete', 'true')
        autocomplete.style.width = this.companyElement.parentNode.offsetWidth + "px";

        const companyData = Payever_Company_Search?.companyData ? JSON.stringify(Payever_Company_Search?.companyData) : '';
        autocomplete.querySelector('#payever_company_selected').value = companyData;

        this.companyElement.parentNode.insertBefore(autocomplete, this.companyElement.nextSibling);
        this.el = this.companyElement.parentNode.querySelector('.payever-company-autocomplete');
    },

    hideLoadingIndicator() {
        const indicator = this.companyElement.closest('form').querySelector(
            this.options.selectorLoadingIndicator
        );

        if (indicator) {
            indicator.style.display = 'none';
        }
    }
};
