jQuery(
	function($) {
		'use strict';

		const payever_wc_invoice = {
			init: function () {
				this.cacheElements();
				this.bindEvents();
			},

			cacheElements: function () {
				this.$payeverInvoice = $( 'div.wc-payever-invoice' );
			},

			bindEvents: function () {
				$( '#woocommerce-order-items' )
					.on( 'click', 'button.wc-payever-invoice-button', this.invoiceShow.bind( this ) )
					.on( 'click', '#payever-invoice-action', this.doInvoice.bind( this ) );

				this.$payeverInvoice.appendTo( '#woocommerce-order-items .inside' );
			},

			invoiceShow: function () {
				this.$payeverInvoice.slideDown();
				$( 'div.wc-order-data-row-toggle' ).not( 'div.wc-payever-invoice' ).slideUp();
				$( 'div.wc-order-totals-items' ).slideUp();
			},

			doInvoice: function () {
				const data = {
					action: 'payever_invoice',
					nonce: Payever_Admin.nonce_invoice,
					order_id: Payever_Admin.order_id,
					amount: $('#invoice_amount').val() || 0,
				};

				$.ajax(
					{
						url: Payever_Admin.ajax_url,
						data: data,
						type: 'POST',
						dataType: 'json',
						beforeSend: function () {
							$( '#payever-invoice-action' ).prop( 'disabled', true );
							$( '#invoice-spinner' ).addClass( 'is-active' );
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
						$( '#payever-invoice-action' ).prop( 'disabled', false );
						$( '#invoice-spinner' ).removeClass( 'is-active' );
						$( '#woocommerce-order-items' ).unblock();
					}
				);
			},
		};

		payever_wc_invoice.init();
	}
);
