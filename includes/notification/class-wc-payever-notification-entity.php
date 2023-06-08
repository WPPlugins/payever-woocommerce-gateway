<?php
if ( ! defined( 'ABSPATH' ) || class_exists( 'WC_Payever_Notification_Entity' ) ) {
	return;
}

use Payever\ExternalIntegration\Payments\Http\RequestEntity\NotificationRequestEntity;

class WC_Payever_Notification_Entity extends NotificationRequestEntity {

	/**
	 * @param $availableNotificationType
	 * @return $this
	 */
	public function addAvailableNotificationType( $availableNotificationType ) {
		$this->notificationTypesAvailable[] = $availableNotificationType;

		return $this;
	}

	/**
	 * @inheritDoc
	 */
	public function setNotificationType( $notificationType ) {
		$this->notificationType = $notificationType;

		return $this;
	}

	/**
	 * @inheritDoc
	 */
	public function getNotificationTypesAvailable() {
		return $this->notificationTypesAvailable;
	}

	/**
	 * @inheritDoc
	 */
	public function getNotificationType() {
		return $this->notificationType;
	}
}
