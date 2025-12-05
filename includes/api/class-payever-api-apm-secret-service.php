<?php

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Payever_Api_Apm_Secret_Service' ) ) {
	return;
}

use Payever\Sdk\Core\Authorization\ApmSecretService;

class Payever_Api_Apm_Secret_Service extends ApmSecretService {

	use Payever_WP_Wrapper_Trait;

	/**
	 * @return string|null
	 */
	public function get() {
		if ( $this->get_wp_wrapper()->get_option( Payever_Helper::PAYEVER_ENVIRONMENT ) ) {
			return $this->get_wp_wrapper()->get_option( Payever_Helper::PAYEVER_APM_SECRET_SANDBOX ) ?: null;
		}

		return $this->get_wp_wrapper()->get_option( Payever_Helper::PAYEVER_APM_SECRET_LIVE ) ?: null;
	}

	/**
	 * @param string $apmSecret
	 * @return self
	 */
	public function save( $apmSecret ) {
		$result = parent::save( $apmSecret );
		if ( empty( $apmSecret ) ) {
			return $result;
		}

		$pathKey = Payever_Helper::PAYEVER_APM_SECRET_LIVE;
		if ( $this->get_wp_wrapper()->get_option( Payever_Helper::PAYEVER_ENVIRONMENT ) ) {
			$pathKey = Payever_Helper::PAYEVER_APM_SECRET_SANDBOX;
		}

		$this->get_wp_wrapper()->update_option( $pathKey, $apmSecret );

		return $result;
	}
}
