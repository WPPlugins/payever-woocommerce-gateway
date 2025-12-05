<?php

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Payever_Api_TokenList' ) ) {
	return;
}

use Payever\Sdk\Core\Authorization\OauthToken;
use Payever\Sdk\Core\Authorization\OauthTokenList;

class Payever_Api_TokenList extends OauthTokenList {

	use Payever_WP_Wrapper_Trait;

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
		$saved_tokens = array();

		/** @var OauthToken $token */
		foreach ( $this->getAll() as $name => $token ) {
			$saved_tokens[ $name ] = $token->getParams();
		}

		return $this->get_wp_wrapper()->update_option( Payever_Helper::PAYEVER_OAUTH_TOKEN, wp_json_encode( $saved_tokens ) );
	}

	/**
	 * @return array|mixed
	 */
	private function getTokenStorage() {
		return $this->get_wp_wrapper()->get_option( Payever_Helper::PAYEVER_OAUTH_TOKEN ) ?
			(array) json_decode( $this->get_wp_wrapper()->get_option( Payever_Helper::PAYEVER_OAUTH_TOKEN, true ) ) : array();
	}
}
