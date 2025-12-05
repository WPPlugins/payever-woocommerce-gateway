jQuery(
    function($) {
        'use strict';

        const payever_wc_settle = {
            init: function () {
                this.cacheElements();
                this.bindEvents();
            },

            cacheElements: function () {
                this.$payeverSettle = $( 'div.wc-payever-settle' );
            },

            bindEvents: function () {
                $( '#woocommerce-order-items' )
                    .on( 'click', 'button.wc-payever-settle-button', this.settleShow.bind( this ) )
                    .on( 'click', '#payever-settle-action', this.doSettle.bind( this ) );

                this.$payeverSettle.appendTo( '#woocommerce-order-items .inside' );
            },

            settleShow: function () {
                this.$payeverSettle.slideDown();
                $( 'div.wc-order-data-row-toggle' ).not( 'div.wc-payever-settle' ).slideUp();
                $( 'div.wc-order-totals-items' ).slideUp();
            },

            doSettle: function () {
                const data = {
                    action: 'payever_settle',
                    nonce: Payever_Settle_Admin.nonce_settle,
                    order_id: Payever_Settle_Admin.order_id,
                };

                $.ajax(
                    {
                        url: Payever_Settle_Admin.ajax_url,
                        data: data,
                        type: 'POST',
                        dataType: 'json',
                        beforeSend: function () {
                            $( '#payever-settle-action' ).prop( 'disabled', true );
                            $( '#settle-spinner' ).addClass( 'is-active' );
                        }
                    }
                ).done(
                    function (response) {
                        if (response.success) {
                            window.location.reload();
                        } else {
                            window.alert( response.data.error );
                        }
                    }
                ).always(
                    function () {
                        $( '#payever-settle-action' ).prop( 'disabled', false );
                        $( '#settle-spinner' ).removeClass( 'is-active' );
                        $( '#woocommerce-order-items' ).unblock();
                    }
                );
            },
        };

        payever_wc_settle.init();
    }
);
