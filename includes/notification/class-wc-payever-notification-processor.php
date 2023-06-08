<?php
if ( ! defined( 'ABSPATH' ) || class_exists( 'WC_Payever_Notification_Processor' ) ) {
	return;
}

use Payever\ExternalIntegration\Payments\Http\RequestEntity\NotificationRequestEntity;
use Payever\ExternalIntegration\Payments\Notification\NotificationRequestProcessor;

class WC_Payever_Notification_Processor extends NotificationRequestProcessor {

	const NOTIFICATION_TYPE = 'raw_request';

	/**
	 * @var bool
	 */
	protected $is_valid_signature = false;

	/**
	 * @param string $payload
	 *
	 * @return NotificationRequestEntity
	 */
	protected function unserializePayload( $payload ) {
		$notificationEntity = new WC_Payever_Notification_Entity( json_decode( $payload, true ) );

		$notificationEntity->addAvailableNotificationType( self::NOTIFICATION_TYPE );
		if ( $this->is_valid_signature ) {
			$notificationEntity->setNotificationType( self::NOTIFICATION_TYPE );
		}

		return $notificationEntity;
	}

	/**
	 * @param $payment_id
	 * @param $signature
	 *
	 * @return $this
	 * @throws Exception
	 */
	public function validateSignature( $payment_id, $signature ) {
		$signature_hash = WC_Payever_Helper::instance()->getHash( $payment_id );

		$this->logger->debug( sprintf( 'Validating signature %s %s', $signature, $signature_hash ) );

		if ( $signature == $signature_hash ) {
			$this->is_valid_signature = true;
		}

		return $this;
	}

	/**
	 * @return $this
	 */
	public function skipSignatureValidation() {
		$this->is_valid_signature = true;

		return $this;
	}
}
