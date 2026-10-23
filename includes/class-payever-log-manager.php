<?php

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Payever_Log_Manager' ) ) {
	return;
}

class Payever_Log_Manager {
	use Payever_WP_Wrapper_Trait;
	use Payever_Api_Wrapper_Trait;
	use Payever_Filesystem_Trait;
	use Payever_Helper_Trait;

	const ZIP_FILE_NAME_PATTERN = 'woocommerce-logs-%s-%s.zip';

	/**
	 * @var Payever_ZIP_Factory
	 */
	private $zip_factory;

	/**
	 * @var Payever_Api
	 */
	private $api;

	/**
	 * @param Payever_ZIP_Factory $zip_factory
	 * @param Payever_Api $api
	 */
	public function __construct( $zip_factory = null, $api = null ) {
		$this->zip_factory = $zip_factory;
		$this->api         = $api;

		$permission_closure = function () {
			$access_token = null;
			$headers = $this->get_helper()->get_request_headers();
			if ( isset( $headers['Authorization'] ) ) {
				$access_token = trim( str_replace( 'Bearer', '', $headers['Authorization'] ) );
			}

			// Lookup Token parameter as failback
			if ( empty( $access_token ) && ! empty( $_GET['token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- REST permission callback; the token is validated against the payever API.
				$access_token = sanitize_text_field( wp_unslash( $_GET['token'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- REST permission callback; the token is validated against the payever API.
			}

			$business_uuid = get_option( Payever_Helper::PAYEVER_BUSINESS_ID );
			if ( empty( $access_token ) || $this->get_helper()->is_shared_sandbox_business( $business_uuid ) ) {
				return false;
			}

			return $this->api
				->get_third_party_plugins_api_client()
				->validateToken(
					$business_uuid,
					$access_token
				);
		};
		// @codingStandardsIgnoreStart
		// Add rest api init
		// @see /wp-json/payever/v1/logs
		$this->get_wp_wrapper()->add_action( 'rest_api_init', function () use ( $permission_closure ) {
			register_rest_route( 'payever/v1', '/logs', array(
				'methods' => WP_REST_Server::READABLE,
				'callback' => array( $this, 'api_get_logs' ),
				'permission_callback' => $permission_closure
			) );
		} );

		// @see /wp-json/payever/v1/logs/shop
		$this->get_wp_wrapper()->add_action( 'rest_api_init', function () use ( $permission_closure ) {
			register_rest_route( 'payever/v1/logs', '/shop', array(
				'methods' => WP_REST_Server::READABLE,
				'callback' => array( $this, 'process_request' ),
				'permission_callback' => $permission_closure,
				'args' => array()
			) );
		} );
		// @codingStandardsIgnoreEnd

		$this->get_wp_wrapper()->add_action(
			'woocommerce_api_payever_download_logs',
			array( $this, 'api_download_logs' )
		);
	}

	/**
	 * Retrieves the content of the daily payever log files located in the WooCommerce logs directory.
	 *
	 * @return array An array containing the logs from the payever log files, oldest first.
	 */
	public function api_get_logs() {
		$logs = array();

		$logs_dir  = $this->get_wp_wrapper()->wc_get_log_file_path( 'payever' );
		$log_files = glob( $logs_dir . DIRECTORY_SEPARATOR . $this->get_helper()->get_log_file_pattern() ) ?: array();
		sort( $log_files );
		foreach ( $log_files as $log_file ) {
			$logs = array_merge( $logs, explode( "\n", $this->get_fs_wrapper()->get_contents( $log_file ) ) );
		}

		return $logs;
	}

	/**
	 * Get Logs in API response.
	 *
	 * @see /wc-api/payever_download_logs/
	 * @return void
	 */
	public function api_download_logs() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		$nonce  = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if (
			'POST' !== $method
			|| ! $this->get_wp_wrapper()->current_user_can( 'manage_woocommerce' )
			|| ! wp_verify_nonce( $nonce, 'payever_download_logs' )
		) {
			exit( 'Access denied.' );
		}

		if ( ! extension_loaded( 'zip' ) ) {
			throw new \Exception(
				esc_html__( 'zip extension is required to perform this operation.', 'payever-woocommerce-gateway' )
			);
		}

		$this->render_log_file( true );
	}

	/**
	 * @param WP_REST_Request $request
	 * @return void
	 */
	public function process_request( $request ) {
		$attributes = $request->get_attributes();
		$this->render_log_file( ...$attributes['args'] );
	}

	/**
	 * @param bool $system_log_flag
	 * @return void
	 * @throws Exception
	 */
	private function render_log_file( bool $system_log_flag ) {
		$logs_dir      = $this->get_wp_wrapper()->wc_get_log_file_path( 'payever' );
		$business_uuid = $this->get_wp_wrapper()->get_option( Payever_Helper::PAYEVER_BUSINESS_ID );

		$log_files = glob( $logs_dir . DIRECTORY_SEPARATOR . '*.log' ) ?: array();
		if ( ! $system_log_flag ) {
			// Include only payever log files
			foreach ( $log_files as $key => $file ) {
				if ( strpos( basename( $file ), 'payever' ) === false ) {
					unset( $log_files[ $key ] );
				}
			}
		}

		// Generate the zip
		$zip = $this->zip_factory->create();
		$zip_file_name = sprintf( self::ZIP_FILE_NAME_PATTERN, $business_uuid, date_i18n( 'Y-m-d-H-i-s' ) );
		$zip_file_path = $logs_dir . DIRECTORY_SEPARATOR . $zip_file_name;

		if ( $this->get_fs_wrapper()->exists( $zip_file_path ) ) {
			$this->get_fs_wrapper()->delete( $zip_file_path, false, 'f' );
		}

		if ( ! $zip->open( $zip_file_path, ZipArchive::CREATE ) ) {
			throw new Exception( 'Could not open archive for creating zip.' );
		}

		foreach ( $log_files as $file ) {
			$zip->addFile( $file, basename( $file ) );
		}
		$zip->close();

		// Force browser to download the zip
		$this->get_helper()->header( 'Content-type: application/zip' );
		$this->get_helper()->header( 'Content-Disposition: attachment; filename=' . $zip_file_name );
		$this->get_helper()->header( 'Content-length: ' . $this->get_fs_wrapper()->size( $zip_file_path ) );
		$this->get_helper()->header( 'Pragma: no-cache' );
		$this->get_helper()->header( 'Expires: 0' );
		$this->get_helper()->readfile_chunked( $zip_file_path );

		// Remove the generated zip
		$this->get_fs_wrapper()->delete( $zip_file_path, false, 'f' );
		$this->get_wp_wrapper()->die();
	}
}
