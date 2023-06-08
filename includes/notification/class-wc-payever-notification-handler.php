<?php
if ( ! defined( 'ABSPATH' ) || class_exists( 'WC_Payever_Notification_Handler' ) ) {
	return;
}

use Payever\ExternalIntegration\Payments\Enum\Status;
use Payever\ExternalIntegration\Payments\Http\RequestEntity\NotificationRequestEntity;
use Payever\ExternalIntegration\Payments\Notification\NotificationHandlerInterface;
use Payever\ExternalIntegration\Payments\Notification\NotificationResult;

class WC_Payever_Notification_Handler implements NotificationHandlerInterface {

	use WC_Payever_WP_Wrapper_Trait;

	/** @var WC_Payever_Order_Wrapper */
	private $order_wrapper;

	/**
	 * @param NotificationRequestEntity $notification
	 * @param NotificationResult $notificationResult
	 * @return bool|int|void
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 */
	public function handleNotification(
		NotificationRequestEntity $notification,
		NotificationResult $notificationResult
	) {
		$payever_status = $notification->getPayment()->getStatus();
		WC_Payever_Api::getInstance()->getLogger()->debug(
			'Processing payever status',
			array(
				'payever_status' => $payever_status,
			)
		);
		$shipped_status = $this->get_wp_wrapper()->get_option( WC_Payever_Helper::PAYEVER_SHIPPED_STATUS );

		$order_id     = $notification->getPayment()->getReference();
		$order        = $this->get_order_wrapper()->get_wc_order( (int) $order_id );
		$order_status = $order->get_status();
		if ( Status::STATUS_NEW === $payever_status ) {
			$notificationResult
				->addMessage( __( 'Notification processing is skipped; reason: stalled new status' ) )
				->setOrderId( $order_id )
				->setCurrentOrderStatus( $order_status );

			return false;
		}

		$created_at = $notification->getCreatedAt()->getTimestamp();
		if ( $this->shouldRejectNotification( (int) $order_id, $created_at ) ) {
			$notificationResult
				->addMessage( __( 'Notification rejected: newer notification already processed', 'payever-woocommerce-gateway' ) )
				->setOrderId( $order_id )
				->setCurrentOrderStatus( $order_status );

			return false;
		}

		if ( $this->get_wp_wrapper()->version_compare( WOOCOMMERCE_VERSION, '2.2.0', '>=' ) ) {
			$order_status = 'wc-' . $order_status;
		}

		if ( $order_status == $shipped_status ) {
			$notificationResult
				->addMessage( __( 'Order has been shipped so status can not be updated', 'payever-woocommerce-gateway' ) )
				->setOrderId( $order_id )
				->setCurrentOrderStatus( $order_status );
		} else {
			$this->update_order( $notification->getPayment(), $order );
			$notificationResult
				->addMessage( __( 'Order status has been updated', 'payever-woocommerce-gateway' ) )
				->setOrderId( $order_id )
				->setPreviousOrderStatus( $order_status )
				->setCurrentOrderStatus( $order->get_status() );
		}

		return $this->get_wp_wrapper()->update_post_meta( (int) $order_id, 'notification_timestamp', $created_at );
	}

	public function shouldRejectNotification( $order_id, $notification_timestamp ) {
		$last_timestamp = $this->get_wp_wrapper()->get_post_meta( $order_id, 'notification_timestamp', true );

		return ( $last_timestamp > $notification_timestamp ) ? true : false;
	}

	/**
	 * Updating order data
	 *
	 * @param $payeverPayment
	 * @param null $order
	 *
	 * @return bool|int
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 */
	protected function update_order( $payeverPayment, $order = null ) {
		if ( ! $order ) {
			$order = $this->get_order_wrapper()->get_wc_order( (int) $payeverPayment->getReference() );
		}

		$status_mapping = WC_Payever_Helper::instance()->get_payever_status_mapping();
		if ( $this->get_wp_wrapper()->version_compare( WOOCOMMERCE_VERSION, '2.2.0', '>=' ) ) {
			$payever_wc_status = 'wc-' . $status_mapping[ $payeverPayment->getStatus() ];
		} else {
			$payever_wc_status = $status_mapping[ $payeverPayment->getStatus() ];
		}

		$order->update_status( $payever_wc_status );

		/**
		 * Woocommerce restocks products only on 'cancelled' status
		 */
		if ( 'wc-failed' == $payever_wc_status && version_compare( WOOCOMMERCE_VERSION, '3.5.0', '>=' ) ) {
			wc_maybe_increase_stock_levels( $order->get_id() );
		}

		if ( WC_Payever_Helper::instance()->is_santander( $payeverPayment->getPaymentType() ) ) {
			$this->get_wp_wrapper()->update_post_meta(
				(int) $payeverPayment->getReference(),
				'Santander application number',
				$payeverPayment->getPaymentDetails()->getApplicationNumber()
			);

			$pan_id = $payeverPayment->getPaymentDetails()->getUsageText();
			if ( ! empty( $pan_id ) ) {
				$this->get_wp_wrapper()->update_post_meta( (int) $payeverPayment->getReference(), 'pan_id', $pan_id );
			}
		}

		return $this->get_order_wrapper()->set_payment_id(
			(int) $payeverPayment->getReference(),
			$payeverPayment->getId()
		);
	}

	/**
	 * @param WC_Payever_Order_Wrapper $order_wrapper
	 *
	 * @return $this
	 * @codeCoverageIgnore
	 */
	public function set_order_wrapper( WC_Payever_Order_Wrapper $order_wrapper ) {
		$this->order_wrapper = $order_wrapper;

		return $this;
	}

	/**
	 * @return WC_Payever_Order_Wrapper
	 * @codeCoverageIgnore
	 */
	protected function get_order_wrapper() {
		return null === $this->order_wrapper
			? $this->order_wrapper = new WC_Payever_Order_Wrapper()
			: $this->order_wrapper;
	}
}
