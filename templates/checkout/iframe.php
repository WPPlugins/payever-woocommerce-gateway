<?php

defined( 'ABSPATH' ) || exit;

/** @var string $payment_url */
?>
<iframe allow="payment"
	sandbox="allow-same-origin allow-forms allow-top-navigation allow-scripts allow-modals allow-popups allow-popups-to-escape-sandbox"
	id="payever_iframe"
	width="100%"
	src="<?php echo esc_url( $payment_url ); ?>"
	style="border:none; min-height: 600px;">
</iframe>
