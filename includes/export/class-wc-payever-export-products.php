<?php

if ( ! defined( 'ABSPATH' ) || class_exists( 'WC_Payever_Export_Products' ) ) {
	return;
}

use Payever\ExternalIntegration\Products\Base\ProductsIteratorInterface;
use Payever\ExternalIntegration\Products\Http\RequestEntity\ProductRequestEntity;

class WC_Payever_Export_Products implements ProductsIteratorInterface {

	use WC_Payever_Export_Products_Transformer_Trait;

	/** @var ArrayIterator */
	protected $products_iterator;

	/** @var int  */
	protected $position = 0;

	/**
	 * @param array $wc_products
	 */
	public function __construct( $wc_products ) {
		$this->products_iterator = $wc_products;
	}

	/**
	 * @return ProductRequestEntity
	 */
	public function current() {
		return $this->get_products_transformer()->transform_woocommerce_into_payever(
			$this->products_iterator[ $this->position ]
		);
	}

	/**
	 * @inheritDoc
	 */
	public function next() {
		$this->position ++;
	}

	/**
	 * @inheritDoc
	 */
	public function key() {
		return $this->position;
	}

	/**
	 * @inheritDoc
	 */
	public function valid() {
		return isset( $this->products_iterator[ $this->key() ] );
	}

	/**
	 * @inheritDoc
	 */
	public function rewind() {
		$this->position = 0;
	}
}
