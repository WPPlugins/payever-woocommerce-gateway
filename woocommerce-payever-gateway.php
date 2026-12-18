<?php
/**
 * Plugin Name: payever Checkout - Composable Payment Gateway
 * Plugin URI: https://getpayever.com/
 * Description: Extends WooCommerce by Adding the payever Gateway.
 * Version: 4.10.0
 * Author: payever
 * Author URI: https://getpayever.com/
 * License: GPLv3
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 *
 * Text Domain: payever-woocommerce-gateway
 * Domain Path: /languages/
 *
 * WC requires at least: 5.9.0
 * WC tested up to: 11.3.1
 */

defined( 'ABSPATH' ) || exit;

/**
 * Required minimums and constants
 */
define( 'PAYEVER_PLUGIN_VERSION', '4.10.0' );
define( 'PAYEVER_PLUGIN_MIN_PHP_VER', '7.4.0' );
define( 'PAYEVER_PLUGIN_MIN_WC_VER', '5.9.0' );
define( 'PAYEVER_PLUGIN_FILE', __FILE__ );
define( 'PAYEVER_PLUGIN_PATH', untrailingslashit( plugin_dir_path( __FILE__ ) ) );
define( 'PAYEVER_PLUGIN_URL', untrailingslashit( plugin_dir_url( __FILE__ ) ) );

if ( ! class_exists( 'Payever_Payments' ) ) {
	/**
	 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
	 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
	 */
	class Payever_Payments {
		/**
		 * The reference the *Singleton* instance of this class.
		 *
		 * @var $instance
		 */
		private static $instance;

		/**
		 * Returns the *Singleton* instance of this class.
		 *
		 * @return self::$instance The *Singleton* instance.
		 */
		public static function instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		/**
		 * Private clone method to prevent cloning of the instance of the
		 * *Singleton* instance.
		 *
		 * @return void
		 */
		private function __clone() {
		}

		/**
		 * Private unserialize method to prevent unserializing of the *Singleton*
		 * instance.
		 *
		 * @return void
		 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
		 */
		public function __wakeup() {
		}

		/**
		 * Notices (array)
		 *
		 * @var array
		 */
		public $notices = array();

		/**
		 * Protected constructor to prevent creating a new instance of the
		 * *Singleton* via the `new` operator from outside of this class.
		 */
		protected function __construct() {
			if ( ! function_exists( 'is_plugin_active' ) ) {
				include_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			if ( ! is_plugin_active( 'woocommerce/woocommerce.php' ) ) {
				add_action( 'admin_notices', __CLASS__ . '::missing_woocommerce_notice' );

				return;
			}

			$this->includes();
			register_activation_hook(
				PAYEVER_PLUGIN_FILE,
				array(
					Payever_Synchronization::class,
					'migration',
				)
			);

			register_uninstall_hook(
				PAYEVER_PLUGIN_FILE,
				array(
					Payever_Synchronization::class,
					'uninstall',
				)
			);

			if ( ! wp_next_scheduled( 'payever_daily_event' ) ) {
				wp_schedule_event( time() + 24 * 60 * 60, 'daily', 'payever_daily_event' );
			}

			add_action(
				'payever_daily_event',
				array(
					Payever_Plugin_Command_Cron::class,
					'execute_plugin_commands',
				)
			);

			if ( ! wp_next_scheduled( 'payever_hourly_event' ) ) {
				wp_schedule_event( time() + 60 * 60, 'hourly', 'payever_hourly_event' );
			}
			add_action(
				'payever_hourly_event',
				array(
					new Payever_Synchronization_Cron(),
					'process_synchronization_queue',
				)
			);

			add_action( 'plugins_loaded', array( $this, 'init' ) );
			add_action( 'woocommerce_loaded', array( $this, 'woocommerce_loaded' ), 20 );
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_javascript_script' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_javascript_script' ) );
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_stylesheets' ) );
			add_action( 'woocommerce_blocks_loaded', array( $this, 'woocommerce_blocks_loaded' ) );

			// Add log handlers
			add_filter(
				'woocommerce_register_log_handlers',
				function ( $handlers ) {
					$wrapper = new Payever_WP_Wrapper();

					$handlers[] = new WC_Log_Handler_DB();

					// Write into WooCommerce's log dir (WC_LOG_DIR), the same dir Payever_Log_Manager reads from.
					// A missing or unwritable dir/file must not break the site: the DB handler above still logs.
					$log_dir  = $wrapper->wc_get_log_file_path( 'payever' );
					$log_file = $log_dir . '/' . Payever_Helper::instance()->get_log_file_name();
					if (
						wp_mkdir_p( $log_dir ) && wp_is_writable( $log_dir )
						&& ( ! file_exists( $log_file ) || wp_is_writable( $log_file ) )
					) {
						try {
							$handlers[] = new Payever_Log_Handler_Filelogger(
								$log_file,
								$wrapper->get_option( Payever_Helper::PAYEVER_LOG_LEVEL ) ?: Payever_Logger::DEFAULT_LOG_LEVEL
							);
						} catch ( \Exception $exception ) {
							// File logging is unavailable, keep logging to the DB only
							unset( $exception );
						}
					}

					return $handlers;
				}
			);

			// Add context serialized data for log entry
			add_filter(
				'woocommerce_format_log_entry',
				function ( $entry, $data ) {
					$context = $data['context'];
					unset( $context['source'] );

					if ( count( $context ) > 0 ) {
						$entry .= ' ' . wp_json_encode( $context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
					}

					return $entry;
				},
				10,
				2
			);

			add_action(
				'before_woocommerce_init',
				function () {
					if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
						\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
							'custom_order_tables',
							__FILE__,
							true
						);
					}
				}
			);

			add_filter(
				'woocommerce_gateway_method_title',
				array( $this, 'extend_method_title' ),
				10,
				2
			);
		}

		/**
		 * Init the plugin after plugins_loaded so environment variables are set.
		 */
		public function init() {
			// Init the gateway itself.
			$this->init_gateways();
			$this->init_statuses();

			add_filter(
				'plugin_action_links_' . plugin_basename( __FILE__ ),
				array(
					$this,
					'payever_action_links',
				)
			);
		}

		/**
		 * WooCommerce Load handler.
		 *
		 * @return void
		 */
		public function woocommerce_loaded() {
			if ( class_exists( 'Payever_Logger' ) ) {
				new Payever_Logger();
			}
		}

		/**
		 * WooCommerce Load handler.
		 *
		 * @return void
		 */
		public function woocommerce_blocks_loaded() {
			if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
				return;
			}
			require_once 'includes/blocks/class-payever-payments-blocks.php';
			add_action(
				'woocommerce_blocks_payment_method_type_registration',
				function ( Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry ) {
					$payment_method_registry->register( new Payever_Payments_Blocks() );
				}
			);
		}

		public function enqueue_javascript_script() {
			if ( is_checkout() ) {
				wp_enqueue_script(
					'payever_frontend',
					PAYEVER_PLUGIN_URL . '/assets/js/checkout.js',
					array( 'jquery' ),
					PAYEVER_PLUGIN_VERSION,
					true
				);
			}

			if ( is_admin() ) {
				global $post_id;
				global $theorder;

				wp_enqueue_script(
					'payever_capture',
					PAYEVER_PLUGIN_URL . '/assets/js/admin/capture.js',
					array(
						'jquery',
						'wc-admin-order-meta-boxes',
						'wc-admin-meta-boxes',
						'wc-backbone-modal',
						'selectWoo',
						'wc-clipboard',
					),
					PAYEVER_PLUGIN_VERSION,
					true
				);

				wp_enqueue_script(
					'payever_cancel',
					PAYEVER_PLUGIN_URL . '/assets/js/admin/cancel.js',
					array(
						'jquery',
						'wc-admin-order-meta-boxes',
						'wc-admin-meta-boxes',
						'wc-backbone-modal',
						'selectWoo',
						'wc-clipboard',
					),
					PAYEVER_PLUGIN_VERSION,
					true
				);

				wp_enqueue_script(
					'payever_claim',
					PAYEVER_PLUGIN_URL . '/assets/js/admin/claim.js',
					array(
						'jquery',
						'wc-admin-order-meta-boxes',
						'wc-admin-meta-boxes',
						'wc-backbone-modal',
						'selectWoo',
						'wc-clipboard',
					),
					PAYEVER_PLUGIN_VERSION,
					true
				);

				// Add Payment action scripts
				wp_register_script(
					'payever_invoice',
					PAYEVER_PLUGIN_URL . '/assets/js/admin/invoice.js',
					array(
						'jquery',
						'wc-admin-order-meta-boxes',
						'wc-admin-meta-boxes',
						'wc-backbone-modal',
						'selectWoo',
						'wc-clipboard',
					),
					PAYEVER_PLUGIN_VERSION,
					true
				);
				$translation_array = array(
					'ajax_url'      => admin_url( 'admin-ajax.php' ),
					'nonce_invoice' => wp_create_nonce( 'wp_ajax_payever_invoice' ),
					'order_id'      => $theorder ? $theorder->get_id() : (int) $post_id,
				);
				wp_localize_script( 'payever_invoice', 'Payever_Admin', $translation_array );
				wp_enqueue_script( 'payever_invoice' );

				// Add Settle scripts
				wp_register_script(
					'payever_settle',
					PAYEVER_PLUGIN_URL . '/assets/js/admin/settle.js',
					array(
						'jquery',
						'wc-admin-order-meta-boxes',
						'wc-admin-meta-boxes',
						'wc-backbone-modal',
						'selectWoo',
						'wc-clipboard',
					),
					PAYEVER_PLUGIN_VERSION,
					true
				);
				$translation_array = array(
					'ajax_url'     => admin_url( 'admin-ajax.php' ),
					'nonce_settle' => wp_create_nonce( 'wp_ajax_payever_settle' ),
					'order_id'     => $theorder ? $theorder->get_id() : (int) $post_id,
				);
				wp_localize_script( 'payever_settle', 'Payever_Settle_Admin', $translation_array );
				wp_enqueue_script( 'payever_settle' );

				wp_register_style(
					'payever_admin',
					PAYEVER_PLUGIN_URL . '/assets/css/payever_admin.css',
					'',
					PAYEVER_PLUGIN_VERSION
				);
				wp_enqueue_style( 'payever_admin' );
			}
		}

		public function enqueue_stylesheets() {
			wp_register_style(
				'payever_frontend',
				PAYEVER_PLUGIN_URL . '/assets/css/payever_frontend.css',
				'',
				PAYEVER_PLUGIN_VERSION
			);
			wp_enqueue_style( 'payever_frontend' );
		}

		public function payever_action_links( $links ) {
			$plugin_links = array(
				'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=payever_settings' ) ) . '">' . __(
					'Configuration',
					'payever-woocommerce-gateway'
				) . '</a>',
			);

			// Merge our new link with the default ones
			return array_merge( $plugin_links, $links );
		}

		/**
		 * Check if WooCommerce is active, and if it isn't, disable payever payments.
		 */
		public function admin_notices() {
			echo '<div id="notice" class="error"><p>';
			echo esc_html__( 'Upgrade finished.', 'payever-woocommerce-gateway' );
			printf(
				/* translators: %s: url */
				esc_html__( 'WooCommerce plugin must be active for the plugin <b>payever Payment Gateway for WooCommerce</b>. Kindly <a href="%1$s" target="_new">install & activate it</a>', 'payever-woocommerce-gateway' ),
				esc_url( 'https://woocommerce.com/woocommerce' )
			);
			echo '</p></div>';
		}

		/**
		 * Include required core files used in admin and on the frontend.
		 */
		public function includes() {
			if ( file_exists( PAYEVER_PLUGIN_PATH . '/vendor/autoload.php' ) ) {
				require_once PAYEVER_PLUGIN_PATH . '/vendor/autoload.php';
			}
			new Payever_Hooks();
			new Payever_Order_Changes();
			new Payever_Log_Manager(
				new Payever_ZIP_Factory(),
				Payever_Api::get_instance()
			);
			new Payever_Company_Search();
			new Payever_Fees();
			new Payever_Plugin_Version();
			new Payever_Outward_Actions();
			new Payever_Finance_Express_Api();
			new Payever_Widget();
			new Payever_Pending_Status_Page();
			new Payever_Callback_Handler();
			new Payever_Invoice_Api();
			new Payever_Notification_Cancel_Amount_Handler();
			new Payever_Notification_Refund_Amount_Handler();
			new Payever_Notification_Refund_Items_Handler();
			new Payever_Notification_Shipping_Amount_Handler();
			new Payever_Notification_Shipping_Items_Handler();
			Payever_Synchronization::init();
			Payever_Migration::init();

			if ( is_admin() ) {
				new Payever_Admin_Settings();
				new Payever_Admin_Order_Edit();
				new Payever_Admin_Shipping();
				new Payever_Ajax();
				new Payever_Settlement_Report();
			}
		}

		/**
		 * Initialize the gateway. Called very early - in the context of the plugins_loaded action
		 *
		 * @since 1.0.0
		 */
		public function init_gateways() {
			// For WordPress 4.5 compatibility
			load_plugin_textdomain( 'payever-woocommerce-gateway', false, dirname( plugin_basename( __FILE__ ) ) . '/languages/' );

			if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
				add_action( 'admin_notices', array( $this, 'admin_notices' ), 15 );

				return;
			}

			add_filter( 'woocommerce_payment_gateways', array( $this, 'add_gateways' ) );
		}

		public function add_gateways( $methods ) {
			if ( ! get_option( Payever_Helper::PAYEVER_ACTIVE_PAYMENTS ) ) {
				Payever_Synchronization::migration();
			}
			$active_payment_options = get_option( Payever_Helper::PAYEVER_ACTIVE_PAYMENTS ) ?: array();

			foreach ( array_keys( $active_payment_options ) as $code ) {
				$current_method = new Payever_Gateway( $code );
				$methods[]      = apply_filters( 'payever_enhance_gateway', $current_method );
			}

			return $methods;
		}

		public function init_statuses() {
			register_post_status(
				Payever_Helper::PARTIAL_SHIPPED_STATUS,
				array(
					'label'                     => 'Shipped (partially)',
					'public'                    => true,
					'exclude_from_search'       => false,
					'show_in_admin_all_list'    => true,
					'show_in_admin_status_list' => true,
					/* translators: %s: number of orders */
					'label_count'               => _n_noop( 'Shipped (partially) (%s)', 'Shipped (partially) (%s)', 'payever-woocommerce-gateway' ),
					'post_type'                 => array( 'shop_order' ),
					'internal'                  => false,
				)
			);

			register_post_status(
				Payever_Helper::PARTIAL_REFUNDED_STATUS,
				array(
					'label'                     => 'Refunded (partially)',
					'public'                    => true,
					'exclude_from_search'       => false,
					'show_in_admin_all_list'    => true,
					'show_in_admin_status_list' => true,
					/* translators: %s: number of orders */
					'label_count'               => _n_noop( 'Refunded (partially) (%s)', 'Refunded (partially) (%s)', 'payever-woocommerce-gateway' ),
					'post_type'                 => array( 'shop_order' ),
					'internal'                  => false,
				)
			);

			register_post_status(
				Payever_Helper::PARTIAL_CANCELLED_STATUS,
				array(
					'label'                     => 'Cancelled (partially)',
					'public'                    => true,
					'exclude_from_search'       => false,
					'show_in_admin_all_list'    => true,
					'show_in_admin_status_list' => true,
					/* translators: %s: number of orders */
					'label_count'               => _n_noop( 'Cancelled (partially) (%s)', 'Cancelled (partially) (%s)', 'payever-woocommerce-gateway' ),
					'post_type'                 => array( 'shop_order' ),
					'internal'                  => false,
				)
			);

			add_filter(
				'wc_order_statuses',
				function ( $order_statuses ) {
					$order_statuses[ Payever_Helper::PARTIAL_SHIPPED_STATUS ]   = 'Shipped (partially)';
					$order_statuses[ Payever_Helper::PARTIAL_REFUNDED_STATUS ]  = 'Refunded (partially)';
					$order_statuses[ Payever_Helper::PARTIAL_CANCELLED_STATUS ] = 'Cancelled (partially)';

					return $order_statuses;
				}
			);
		}

		/**
		 * Show the notification if WooCommerce is inactive.
		 *
		 * @return void
		 */
		public static function missing_woocommerce_notice() {
			?>
			<div id="message" class="error">
				<p class="main">
					<strong><?php echo esc_html__( 'WooCommerce is inactive or missing.', 'payever-woocommerce-gateway' ); ?></strong>
				</p>
				<p>
					<?php
					echo esc_html__( 'WooCommerce plugin is inactive or missing. Please install and active it.', 'payever-woocommerce-gateway' );
					?>
				</p>
			</div>
			<?php
		}

		/**
		 * Extends the method title by adding the payment issuer field.
		 *
		 * @param string $method_title
		 * @param WC_Payment_Gateway $gateway
		 *
		 * @return string
		 */
		public function extend_method_title( $method_title, $gateway ) {
			if ( $gateway instanceof Payever_Gateway && ! empty( $gateway->settings['payment_issuer'] ) ) {
				$method_title .= sprintf( ' (%s)', $gateway->settings['payment_issuer'] );
			}

			return $method_title;
		}
	}

	Payever_Payments::instance();
}
