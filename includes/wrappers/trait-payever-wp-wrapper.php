<?php

defined( 'ABSPATH' ) || exit;

if ( trait_exists( 'Payever_WP_Wrapper_Trait' ) ) {
	return;
}

trait Payever_WP_Wrapper_Trait {

	/** @var Payever_WP_Wrapper */
	private $wp_wrapper;

	/**
	 * @param Payever_WP_Wrapper $wp_wrapper
	 *
	 * @return $this
	 * @internal
	 */
	public function set_wp_wrapper( Payever_WP_Wrapper $wp_wrapper ) {
		$this->wp_wrapper = $wp_wrapper;

		return $this;
	}

	/**
	 * @return Payever_WP_Wrapper
	 * @codeCoverageIgnore
	 */
	protected function get_wp_wrapper() {
		return null === $this->wp_wrapper
			? $this->wp_wrapper = new Payever_WP_Wrapper()
			: $this->wp_wrapper;
	}
}
