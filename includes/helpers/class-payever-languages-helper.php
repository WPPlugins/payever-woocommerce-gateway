<?php

defined( 'ABSPATH' ) || exit;

class Payever_Languages_Helper {
	const HSBC_TITLE = 'hsbc.name';
	const HSBC_DESCRIPTION = 'hsbc.description_offer';

	/**
	 * Get translated payment title.
	 *
	 * @param object $payment_option Payment option object.
	 * @param array  $current_option Current option settings.
	 * @param array  $overwrite_payment_labels Overwrite payment labels for sync.
	 *
	 * @return string Translated payment title.
	 */
	public static function get_payment_title( $payment_option, $current_option, $overwrite_payment_labels ) {
		$payment_title = $overwrite_payment_labels || empty( $current_option['title'] )
			? $payment_option->getName()
			: $current_option['title'];

		$payment_title = self::translate_title( $payment_title );

		if ( ! empty( $payment_option->getVariantName() ) && ( $overwrite_payment_labels || empty( $current_option['title'] ) ) ) {
			$payment_title = sprintf( '%1$s - %2$s', $payment_title, $payment_option->getVariantName() );
		}

		return esc_html( $payment_title );
	}

	/**
	 * Get translated payment description.
	 *
	 * @param object $payment_option Payment option object.
	 * @param array  $current_option Current option settings.
	 * @param array  $overwrite_payment_labels Overwrite payment labels for sync.
	 *
	 * @return string Translated payment description.
	 */
	public static function get_payment_description( $payment_option, $current_option, $overwrite_payment_labels ) {
		$payment_description = $overwrite_payment_labels || empty( $current_option['description'] )
			? $payment_option->getDescriptionOffer()
			: $current_option['description'];

		$payment_description = self::translate_description( $payment_description );

		return esc_html( trim( wp_strip_all_tags( $payment_description ) ) );
	}

	/**
	 * Translate payment title.
	 *
	 * @param string $payment_title Payment title to translate.
	 *
	 * @return string Translated title.
	 */
	private static function translate_title( $payment_title ) {
		if ( self::HSBC_TITLE === $payment_title ) {
			$payment_title = __( 'hsbc.name', 'payever-woocommerce-gateway' );
		}

		return $payment_title;
	}

	/**
	 * Translate payment description.
	 *
	 * @param string $payment_description Payment description to translate.
	 *
	 * @return string Translated description.
	 */
	private static function translate_description( $payment_description ) {
		if ( self::HSBC_DESCRIPTION === $payment_description ) {
			$payment_description = __( 'hsbc.description_offer', 'payever-woocommerce-gateway' );
		}

		return $payment_description;
	}
}
