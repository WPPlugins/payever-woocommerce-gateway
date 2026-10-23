<?php

use Psr\Log\LoggerInterface;

defined( 'ABSPATH' ) || exit;

if ( ! interface_exists( '\Psr\Log\LoggerInterface', true ) ) {
	return;
}

/**
 * PSR-3 compatible Logger class to allow logging using WooCommerce logging system.
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class Payever_Logger implements LoggerInterface {
	use Payever_WP_Wrapper_Trait;

	const DEFAULT_LOG_LEVEL = 'info';

	const REDACTED = '[redacted]';

	const REDACTED_KEYS = array(
		'externalid',
		'token',
		'access_token',
		'refresh_token',
		'client_secret',
		'authorization',
	);

	private $source = 'payever';

	/**
	 * System is unusable.
	 *
	 * @param string $message
	 * @param mixed[] $context
	 *
	 * @return void
	 */
	public function emergency( $message, array $context = array() ) {
		$context['source'] = $this->get_source( $context );

		$this->get_wp_wrapper()->wc_get_logger()->log(
			WC_Log_Levels::EMERGENCY,
			$this->redact( $message ),
			$this->redact( $context )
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
		$context['source'] = $this->get_source( $context );

		$this->get_wp_wrapper()->wc_get_logger()->log(
			WC_Log_Levels::ALERT,
			$this->redact( $message ),
			$this->redact( $context )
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
		$context['source'] = $this->get_source( $context );

		$this->get_wp_wrapper()->wc_get_logger()->log(
			WC_Log_Levels::CRITICAL,
			$this->redact( $message ),
			$this->redact( $context )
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
		$context['source'] = $this->get_source( $context );

		$this->get_wp_wrapper()->wc_get_logger()->log(
			WC_Log_Levels::ERROR,
			$this->redact( $message ),
			$this->redact( $context )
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
		$context['source'] = $this->get_source( $context );

		$this->get_wp_wrapper()->wc_get_logger()->log(
			WC_Log_Levels::WARNING,
			$this->redact( $message ),
			$this->redact( $context )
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
		$context['source'] = $this->get_source( $context );

		$this->get_wp_wrapper()->wc_get_logger()->log(
			WC_Log_Levels::NOTICE,
			$this->redact( $message ),
			$this->redact( $context )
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
		$context['source'] = $this->get_source( $context );

		$this->get_wp_wrapper()->wc_get_logger()->log(
			WC_Log_Levels::INFO,
			$this->redact( $message ),
			$this->redact( $context )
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
		$context['source'] = $this->get_source( $context );

		$this->get_wp_wrapper()->wc_get_logger()->log(
			WC_Log_Levels::DEBUG,
			$this->redact( $message ),
			$this->redact( $context )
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
		$context['source'] = $this->get_source( $context );

		$this->get_wp_wrapper()->wc_get_logger()->log(
			$level,
			$this->redact( $message ),
			$this->redact( $context )
		);
	}

	/**
	 * Masks secrets (callback tokens, OAuth tokens, client secrets) so they never reach the log files
	 *
	 * @param mixed $value
	 * @param string|int|null $key
	 *
	 * @return mixed
	 */
	private function redact( $value, $key = null ) {
		if ( is_string( $key ) && in_array( strtolower( $key ), self::REDACTED_KEYS, true ) && is_scalar( $value ) ) {
			return self::REDACTED;
		}

		if ( is_array( $value ) ) {
			foreach ( $value as $item_key => $item ) {
				$value[ $item_key ] = $this->redact( $item, $item_key );
			}

			return $value;
		}

		if ( ! is_string( $value ) ) {
			return $value;
		}

		return preg_replace(
			array(
				'/([?&](?:token|access_token|client_secret)=)[^&\s"\']+/i',
				'/("(?:externalId|token|access_token|refresh_token|client_secret)"\s*:\s*")[^"]+/i',
				'/(Bearer\s+)[A-Za-z0-9._~+\/=-]+/i',
			),
			'$1' . self::REDACTED,
			$value
		);
	}

	/**
	 * Get source.
	 *
	 * @param array $context
	 *
	 * @return string
	 */
	private function get_source( array $context = array() ) {
		$source = $this->source;
		if ( ! empty( $context['source'] ) ) {
			$source = $context['source'];
		}

		return $source;
	}
}
