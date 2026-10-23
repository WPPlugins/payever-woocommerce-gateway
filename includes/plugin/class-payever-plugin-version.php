<?php

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Payever_Plugin_Version' ) ) {
	return;
}

use Payever\Sdk\Plugins\Http\ResponseEntity\PluginVersionResponseEntity;
use Psr\Log\LogLevel;

class Payever_Plugin_Version {

	use Payever_WP_Wrapper_Trait;

	/** @var Payever_API_Wrapper */
	private $api_wrapper;

	/**
	 * @param Payever_API_Wrapper $api_wrapper
	 *
	 * @return $this
	 * @codeCoverageIgnore
	 */
	public function set_api_wrapper( Payever_API_Wrapper $api_wrapper ) {
		$this->api_wrapper = $api_wrapper;

		return $this;
	}

	/**
	 * @return Payever_API_Wrapper
	 * @codeCoverageIgnore
	 */
	private function get_api_wrapper() {
		return null === $this->api_wrapper
			? $this->api_wrapper = new Payever_API_Wrapper()
			: $this->api_wrapper;
	}

	/**
	 * Construct
	 *
	 * @param Payever_WP_Wrapper|null $wp_wrapper
	 * @param Payever_API_Wrapper|null $api_wrapper
	 */
	public function __construct( Payever_WP_Wrapper $wp_wrapper = null, Payever_API_Wrapper $api_wrapper = null ) {
		if ( null !== $wp_wrapper ) {
			$this->set_wp_wrapper( $wp_wrapper );
		}
		if ( null !== $api_wrapper ) {
			$this->set_api_wrapper( $api_wrapper );
		}

		$page = isset( $_REQUEST['page'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['page'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the current admin page.
		$tab = isset( $_REQUEST['tab'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['tab'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the current admin page.

		if ( 'wc-settings' === $page && 'payever_settings' === $tab ) {
			$this->get_wp_wrapper()->add_action( 'init', array( $this, 'check_plugin_version' ), 5 );
		}

		$current_version = $this->get_wp_wrapper()->get_option( Payever_Helper::KEY_PLUGIN_VERSION );
		if ( version_compare( PAYEVER_PLUGIN_VERSION, (string) $current_version, '<' ) ) {
			$this->get_wp_wrapper()->add_action( 'admin_notices', array( $this, 'new_plugin_version_notice' ), 15 );
		}
	}

	public function check_plugin_version() {
		try {
			/** @var PluginVersionResponseEntity $latestVersion */
			$pluginsApiClient = $this->get_api_wrapper()->get_plugins_api_client();
			$pluginsApiClient->setHttpClientRequestFailureLogLevelOnce( LogLevel::NOTICE );
			$latestVersionEntity = $pluginsApiClient->getLatestPluginVersion()->getResponseEntity();
			$latestVersion = $latestVersionEntity->getVersion();
			if ( version_compare( $latestVersion, PAYEVER_PLUGIN_VERSION, '>' ) ) {
				$this->get_wp_wrapper()->update_option(
					Payever_Helper::KEY_PLUGIN_VERSION,
					$latestVersion
				);

				return $this->get_wp_wrapper()->add_action(
					'admin_notices',
					array(
						$this,
						'new_plugin_version_notice',
					),
					15
				);
			}
		} catch ( \Exception $exception ) {
			Payever_Api::get_instance()->get_logger()->notice(
				sprintf( 'Plugin version checking failed: %s', $exception->getMessage() )
			);
		}

		return false;
	}

	public function new_plugin_version_notice() {
		echo '<div id="notice" class="notice notice-warning"><p>';

		echo wp_kses(
			sprintf(
				/* translators: %s: update ling */
				__( 'There is a new version of <b>payever Checkout - Composable Payment Gateway</b> available. <a href="%s">Update now</a>, please!', 'payever-woocommerce-gateway' ),
				esc_url( admin_url( 'plugins.php' ) )
			),
			array(
				'a' => array(
					'href'   => true,
					'target' => true,
				),
				'b' => array(),
			)
		);

		echo '</p></div>';
	}
}
