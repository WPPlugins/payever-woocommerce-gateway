<?php
if ( ! defined( 'ABSPATH' ) || class_exists( 'WC_Payever_Api_TokenList' ) ) {
	return;
}

use Payever\ExternalIntegration\Core\Authorization\OauthToken;
use Payever\ExternalIntegration\Core\Authorization\OauthTokenList;

class WC_Payever_Api_TokenList extends OauthTokenList {

	use WC_Payever_WP_Wrapper_Trait;

	/**
	 * {@inheritdoc}
	 */
	public function load() {
		$savedTokens = $this->getTokenStorage();

		if ( is_array( $savedTokens ) ) {
			foreach ( $savedTokens as $name => $token ) {
				$this->add(
					$name,
					$this->create()->load( $token )
				);
			}
		}

		return $this;
	}

	/**
	 * {@inheritdoc}
	 */
	public function save() {
		$savedTokens = array();

		/** @var OauthToken $token */
		foreach ( $this->getAll() as $name => $token ) {
			$savedTokens[ $name ] = $token->getParams();
		}

		return $this->get_wp_wrapper()->update_option( WC_Payever_Helper::PAYEVER_OAUTH_TOKEN, json_encode( $savedTokens ) );
	}

	/**
	 * @return array|mixed
	 */
	private function getTokenStorage() {
		return $this->get_wp_wrapper()->get_option( WC_Payever_Helper::PAYEVER_OAUTH_TOKEN ) ?
			(array) json_decode( $this->get_wp_wrapper()->get_option( WC_Payever_Helper::PAYEVER_OAUTH_TOKEN, true ) ) : array();
	}
}
