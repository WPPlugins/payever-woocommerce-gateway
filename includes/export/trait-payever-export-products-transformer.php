<?php

defined( 'ABSPATH' ) || exit;

if ( trait_exists( 'Payever_Export_Products_Transformer_Trait' ) ) {
	return;
}

trait Payever_Export_Products_Transformer_Trait {

	/** @var Payever_Export_Products_Transformer */
	private $products_transformer;

	/**
	 * @param Payever_Export_Products_Transformer $products_transformer
	 *
	 * @return $this
	 * @internal
	 */
	public function set_products_transformer( Payever_Export_Products_Transformer $products_transformer ) {
		$this->products_transformer = $products_transformer;

		return $this;
	}

	/**
	 * @return Payever_Export_Products_Transformer
	 * @codeCoverageIgnore
	 */
	private function get_products_transformer() {
		return null === $this->products_transformer
			? $this->products_transformer = new Payever_Export_Products_Transformer()
			: $this->products_transformer;
	}
}
