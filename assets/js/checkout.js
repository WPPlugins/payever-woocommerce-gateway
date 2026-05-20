(function ($) {
	"use strict";

	$( 'body' ).on(
		'change',
		'input[name="payment_method"]',
		function () {
			$( 'body' ).trigger( 'update_checkout' );
		}
	);

	function sendCheckoutNewScrollOffset() {
		const iframe = document.getElementById( 'payever_iframe' )
		if ( iframe ) {
			iframe.contentWindow.postMessage(
				{
					'event': 'sendPayeverCheckoutScrollOffset',
					'scrollTop': window.pageYOffset || document.documentElement.scrollTop,
					'offsetTop': iframe.offsetTop,
					'windowHeight': window.innerHeight,
				},
				window.origin
			);
		}
	}

	if (window.addEventListener) {
		window.addEventListener( "message", onMessagePayever, false );
		window.addEventListener( 'scroll', sendCheckoutNewScrollOffset, false );
		window.addEventListener( 'resize', sendCheckoutNewScrollOffset, false );
	} else if (window.attachEvent) {
		window.attachEvent( "onmessage", onMessagePayever, false );
		window.attachEvent( 'onscroll', sendCheckoutNewScrollOffset, false );
		window.attachEvent( 'onresize', sendCheckoutNewScrollOffset, false );
	}

	function onMessagePayever(event) {
		if ( ! event) {
			return;
		}

		const iframe = document.getElementById( 'payever_iframe' );
		if ( ! iframe ) {
			return;
		}

		const iframeUrl = new URL( iframe.src );
		if ( ! (event.origin === iframeUrl.origin || event.origin === window.origin)) {
			return;
		}

		if ( event.data ) {
			switch ( event.data.event ) {
				case 'payeverCheckoutHeightChanged':
					iframe.style.height = Math.max( 0, parseInt( event.data.value ) );
					break;
				case 'payeverCheckoutScrollOffsetRequested':
					sendCheckoutNewScrollOffset();
			}
		}
	}

	window.termsWidget = window.termsWidget || {
		termsWidgetActive: false,
		$doc: $(document),
		$body: $(document.body),
		currentWidget: null,
		currentConfig: null,
		$form: null,
		init: function () {
			termsWidget.$doc.ready(termsWidget.onWidgetReady);
		},

		onWidgetReady: function() {
			termsWidget.attachEventListeners();
		},

		getConfig: function () {
			termsWidget.currentConfig = window.termsWidgetConfig || null;

			return termsWidget.currentConfig;
		},

		render: async function () {
			var config = termsWidget.getConfig();

			if (!config) {
				return;
			}

			var cleanMethodCode = termsWidget.getCleanMethodCode(config.payment_method);

			termsWidget.currentWidget = await createTerms({
				locale: config.locale,
				environment: config.environment,
			}, {
				paymentMethod: cleanMethodCode,
				connectionId: config.variant_id,
				amount: config.amount,
				country: config.country,
				accessToken: config.access_token,
				styles: {
					backgroundColor: 'transparent',
					fontColor: '#751d1d',
					buttonColor: 'black',
					padding: '1px 10px',
				},
			});

			termsWidget.processMethodSelection();
		},

		attachEventListeners: function () {
			termsWidget.$form = $('form.checkout');

			var widget_timer, setup_widget_timer = function () {
				widget_timer = setTimeout( function () {
					termsWidget.render();
				}, 2000 );
			};

			termsWidget.$body.on( 'change', 'input[name="payment_method"]', setup_widget_timer );

			// To avoid widget jumping and loading twice we try to load it only when payment methods section updated
			termsWidget.$doc.on( 'updated_checkout', function () {
				clearTimeout(widget_timer);
				termsWidget.render();
			} );

			setup_widget_timer();
		},

		setLoading: function (state) {
			if (state) {
				termsWidget.$form.block({
					message: null,
					overlayCSS: {
						background: '#fff',
						opacity: 0.6
					}
				});
			} else {
				termsWidget.$form.unblock();
			}
		},

		loadWidget: function (paymentMethod, containerId) {
			if (termsWidget.payeverWidgetActive) {
				termsWidget.unloadWidget(containerId);
			}

			if (termsWidget.currentWidget) {
				termsWidget.currentWidget.mount('#' + containerId);
				termsWidget.payeverWidgetActive = true;
			}
		},

		unloadWidget: function (containerId) {
			if (termsWidget.currentWidget && termsWidget.currentWidget.element) {
				termsWidget.currentWidget.unmount('#' + containerId);
				termsWidget.payeverWidgetActive = false;
			}
		},

		processMethodSelection: function () {
			var methodCode = $('input[name=payment_method]:checked').val();

			var cleanMethodCode = termsWidget.getCleanMethodCode(methodCode);
			var widgetContainerId = termsWidget.getWidgetContainerId(methodCode);

			if ($('#' + widgetContainerId).length) {
				termsWidget.loadWidget(cleanMethodCode, widgetContainerId);
			} else {
				termsWidget.unloadWidget(widgetContainerId);
				termsWidget.payeverWidgetActive = false;
				console.debug('payever: not found payment widget source')
			}
		},

		getWidgetContainerId: function (methodCode) {
			return 'terms_widget_' + methodCode;
		},

		getCleanMethodCode: function (methodCode) {
			var payeverPrefix = 'payever_';

			if (methodCode && methodCode.indexOf(payeverPrefix) !== -1) {
				return methodCode.replace(payeverPrefix, '').split('-').shift();
			}

			return methodCode;
		},
	};

	window.termsWidget.init();
})( jQuery );
