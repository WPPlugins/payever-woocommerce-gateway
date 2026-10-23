// Submits payever admin actions (sync, API keys, logs) as POST requests with a nonce,
// using a standalone form because the buttons live inside the WooCommerce settings form.
jQuery(document).on('click', '[data-payever-action-url]', function (event) {
	event.preventDefault();

	var button = jQuery(this);
	var form = jQuery('<form>', {
		method: 'post',
		action: button.data('payever-action-url')
	});

	form.append(jQuery('<input>', {
		type: 'hidden',
		name: '_wpnonce',
		value: button.data('payever-nonce')
	}));

	form.appendTo(document.body).trigger('submit');
});
