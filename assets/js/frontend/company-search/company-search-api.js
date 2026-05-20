const PayeverCompanySearchAPI = {
    controller: null,

    async companyFind(value, country) {
        const queryParams = new URLSearchParams(
            {
                action: 'payever_company_search',
                nonce: Payever_Company_Search.nonce,
                term: value,
                country: country.toLowerCase()
            }
        );
        const endpointUrl = Payever_Company_Search.ajaxUrl + `?${queryParams}`;

        this.controller = new AbortController();
        const response = await fetch(endpointUrl, {
            signal: this.controller.signal,
            method: 'GET',
            credentials: 'same-origin',
            redirect: 'follow'
        });

        return response.json();
    },

    abortLastApiRequest() {
        try {
            // stop running api requests
            this.controller && this.controller.abort('cancel request');
        } catch (e) {
            // Silence is golden
        }
    },

    async companyRetrieve(value, type, country) {
        const queryParams = new URLSearchParams(
            {
                action: 'payever_company_retrieve',
                nonce: Payever_Company_Search.nonce,
                value: value,
                type: type,
                country: country
            }
        );
        const endpointUrl = Payever_Company_Search.ajaxUrl + `?${queryParams}`;
        const response = await fetch(endpointUrl, {
            method: 'GET',
            credentials: 'same-origin',
            redirect: 'follow'
        });

        return response.json();
    },

    async saveCompany(data) {
        const queryParams = new URLSearchParams(
            {
                action: 'payever_save_external_data',
                nonce: Payever_Company_Search.nonce
            }
        );
        const endpointUrl = Payever_Company_Search.ajaxUrl + `?${queryParams}`;
        const response = await fetch(endpointUrl, {
            method: 'POST',
            credentials: 'same-origin',
            redirect: 'follow',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(data)
        });

        return response.json();
    },
};
