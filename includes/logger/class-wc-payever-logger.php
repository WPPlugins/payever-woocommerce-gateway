<?php

use Payever\ExternalIntegration\Core\Base\OauthTokenInterface;
use Psr\Log\LoggerInterface;

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( version_compare( WOOCOMMERCE_VERSION, '2.7.0', '<' ) ) {
	return;
}

if ( ! interface_exists( '\Psr\Log\LoggerInterface', true ) ) {
	return;
}

/**
 * PSR-3 compatible Logger class to allow logging using WooCommerce logging system.
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class WC_Payever_Logger implements LoggerInterface {
	private $source = 'payever';

	/**
	 * @var WC_Logger
	 */
	private $logger;

	/**
	 * Constructor.
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 */
	public function __construct() {
		// @codingStandardsIgnoreStart
		// Add log handlers
		add_filter( 'woocommerce_register_log_handlers', function ( $handlers ) {
			$wrapper = new WC_Payever_WP_Wrapper();

			$handlers[] = new WC_Log_Handler_DB();
			$handlers[] = new WC_Log_Handler_Filelogger(
				$this->getLogFile(),
				$wrapper->get_option( WC_Payever_Helper::PAYEVER_LOG_LEVEL ) ?: 'debug'
			);

			return $handlers;
		} );

		// Add context serialized data for log entry
		add_filter( 'woocommerce_format_log_entry', function ( $entry, $data ) {
			$context = $data['context'];
			unset( $context['source'] );

			if ( count( $context ) > 0 ) {
				$entry .= ' ' . json_encode( $context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			}

			return $entry;
		}, 10, 2 );

		// Add rest api init
		// @see /wp-json/payever/v1/logs
		add_action( 'rest_api_init', function () {
			register_rest_route( 'payever/v1', '/logs', array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'api_get_logs' ),
				'permission_callback' => function () {
					$business_uuid = get_option( WC_Payever_Helper::PAYEVER_BUSINESS_ID );
					$headers       = WC_Payever_Helper::instance()->get_request_headers();

					return WC_Payever_Api::getInstance()
										 ->getPaymentsApiClient()
										 ->validateToken(
											 $business_uuid,
											 isset( $headers['Authorization'] ) ? $headers['Authorization'] : ''
										 );
				}
			) );
		} );
		// @codingStandardsIgnoreEnd

		// Get WC Logger
		$this->logger = function_exists( 'wc_get_logger' ) ? wc_get_logger() : new WC_Logger();
	}

	/**
	 * System is unusable.
	 *
	 * @param string $message
	 * @param mixed[] $context
	 *
	 * @return void
	 */
	public function emergency( $message, array $context = array() ) {
		$context['source'] = $this->getSource( $context );

		$this->logger->log(
			WC_Log_Levels::EMERGENCY,
			$message,
			$context
		);
	}

	/**
	 * Action must be taken immediately.
	 *
	 * Example: Entire website down, database unavailable, etc. This should
	 * trigger the SMS alerts and wake you up.
	 *
	 * @param string $message
	 * @param mixed[] $context
	 *
	 * @return void
	 */
	public function alert( $message, array $context = array() ) {
		$context['source'] = $this->getSource( $context );

		$this->logger->log(
			WC_Log_Levels::ALERT,
			$message,
			$context
		);
	}

	/**
	 * Critical conditions.
	 *
	 * Example: Application component unavailable, unexpected exception.
	 *
	 * @param string $message
	 * @param mixed[] $context
	 *
	 * @return void
	 */
	public function critical( $message, array $context = array() ) {
		$context['source'] = $this->getSource( $context );

		$this->logger->log(
			WC_Log_Levels::CRITICAL,
			$message,
			$context
		);
	}

	/**
	 * Runtime errors that do not require immediate action but should typically
	 * be logged and monitored.
	 *
	 * @param string $message
	 * @param mixed[] $context
	 *
	 * @return void
	 */
	public function error( $message, array $context = array() ) {
		$context['source'] = $this->getSource( $context );

		$this->logger->log(
			WC_Log_Levels::ERROR,
			$message,
			$context
		);
	}

	/**
	 * Exceptional occurrences that are not errors.
	 *
	 * Example: Use of deprecated APIs, poor use of an API, undesirable things
	 * that are not necessarily wrong.
	 *
	 * @param string $message
	 * @param mixed[] $context
	 *
	 * @return void
	 */
	public function warning( $message, array $context = array() ) {
		$context['source'] = $this->getSource( $context );

		$this->logger->log(
			WC_Log_Levels::WARNING,
			$message,
			$context
		);
	}

	/**
	 * Normal but significant events.
	 *
	 * @param string $message
	 * @param mixed[] $context
	 *
	 * @return void
	 */
	public function notice( $message, array $context = array() ) {
		$context['source'] = $this->getSource( $context );

		$this->logger->log(
			WC_Log_Levels::NOTICE,
			$message,
			$context
		);
	}

	/**
	 * Interesting events.
	 *
	 * Example: User logs in, SQL logs.
	 *
	 * @param string $message
	 * @param mixed[] $context
	 *
	 * @return void
	 */
	public function info( $message, array $context = array() ) {
		$context['source'] = $this->getSource( $context );

		$this->logger->log(
			WC_Log_Levels::INFO,
			$message,
			$context
		);
	}

	/**
	 * Detailed debug information.
	 *
	 * @param string $message
	 * @param mixed[] $context
	 *
	 * @return void
	 */
	public function debug( $message, array $context = array() ) {
		$context['source'] = $this->getSource( $context );

		$this->logger->log(
			WC_Log_Levels::DEBUG,
			$message,
			$context
		);
	}

	/**
	 * Logs with an arbitrary level.
	 *
	 * @param mixed $level
	 * @param string $message
	 * @param mixed[] $context
	 *
	 * @return void
	 *
	 * @throws \Psr\Log\InvalidArgumentException
	 */
	public function log( $level, $message, array $context = array() ) {
		$context['source'] = $this->getSource( $context );

		$this->logger->log(
			$level,
			$message,
			$context
		);
	}

	/**
	 * Get Logs in API response.
	 *
	 * @param $request
	 *
	 * @return WP_REST_Response
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 */
	public function api_get_logs( $request ) {
		global $wpdb;

		$from_date = isset( $_GET['from'] ) ? wc_clean( $_GET['from'] ) : gmdate( 'Y-m-d' );
		$to_date   = isset( $_GET['to'] ) ? wc_clean( $_GET['to'] ) : gmdate( 'Y-m-d' );

		// phpcs:disable
		$query = $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}woocommerce_log WHERE (timestamp BETWEEN %s AND %s);",
			gmdate( 'Y-m-d 00:00:00', strtotime( $to_date ) ),
			gmdate( 'Y-m-d 23:59:59', strtotime( $from_date ) )
		);

		$lines = $wpdb->get_results( $query, ARRAY_A );
		// phpcs:enable

		$results = array();
		foreach ( $lines as $line ) {
			$context = maybe_unserialize( $line['context'] );
			if ( is_array( $context ) ) {
				unset( $context['source'] );
			}

			$results[] = array(
				'level'      => WC_Log_Levels::get_severity_level( $line['level'] ),
				'message'    => $line['message'],
				'data'       => $context,
				'created_at' => $line['timestamp'],
			);
		}

		return new WP_REST_Response( $results, 200 );
	}

	/**
	 * Get source.
	 *
	 * @param array $context
	 *
	 * @return string
	 */
	private function getSource( array $context = array() ) {
		$source = $this->source;
		if ( ! empty( $context['source'] ) ) {
			$source = $context['source'];
		}

		return $source;
	}

	/**
	 * Get log file location.
	 *
	 * @return string
	 */
	private function getLogFile() {
		return wp_upload_dir()['basedir'] . '/wc-logs/payever.log';
	}
}
