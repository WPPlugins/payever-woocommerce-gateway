<?php

defined( 'ABSPATH' ) || exit;

trait Payever_Url_Helper_Trait {
	/**
	 * @var Payever_Url_Helper
	 */
	protected $url_helper;

	/**
	 * @param Payever_Url_Helper $url_helper
	 *
	 * @return $this
	 * @internal
	 */
	public function set_url_helper( Payever_Url_Helper $url_helper ) {
		$this->url_helper = $url_helper;

		return $this;
	}

	/**
	 * @return Payever_Url_Helper
	 * @codeCoverageIgnore
	 */
	protected function get_url_helper() {
		if ( null === $this->url_helper ) {
			$this->url_helper = new Payever_Url_Helper();
		}

		return $this->url_helper;
	}
}
