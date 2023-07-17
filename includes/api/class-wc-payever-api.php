<?php
if ( ! defined( 'ABSPATH' ) || class_exists( 'WC_Payever_Api' ) ) {
	return;
}

use Payever\Sdk\Core\ClientConfiguration;
use Payever\Sdk\Core\Logger\FileLogger;
use Payever\Sdk\Core\Enum\ChannelSet;
use Payever\Sdk\Core\Lock\FileLock;
use Payever\Sdk\Core\Lock\LockInterface;
use Payever\Sdk\Inventory\InventoryApiClient;
use Payever\Sdk\Payments\PaymentsApiClient;
use Payever\Sdk\Payments\ThirdPartyPluginsApiClient;
use Payever\Sdk\Plugins\Command\PluginCommandExecutorInterface;
use Payever\Sdk\Plugins\Command\PluginCommandManager;
use Payever\Sdk\Plugins\PluginsApiClient;
use Payever\Sdk\Products\ProductsApiClient;
use Payever\Sdk\ThirdParty\Action;
use Payever\Sdk\ThirdParty\ThirdPartyApiClient;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyFields)
 */
class WC_Payever_Api {

	use WC_Payever_WP_Wrapper_Trait;

	/** @var ClientConfiguration */
	private $clientConfiguration;

	/** @var WC_Payever_Api_TokenList */
	private $tokenList;

	/** @var FileLock */
	private $locker;

	/** @var LoggerInterface */
	private $logger;

	/** @var WC_Payever_Plugin_Registry_Info_Provider */
	private $registryInfoProvider;

	/** @var PluginsApiClient */
	private $pluginsApiClient;

	/** @var PluginCommandManager */
	private $pluginCommandManager;

	/** @var PluginCommandExecutorInterface */
	private $pluginCommandExecutor;

	/** @var self */
	private static $instance;

	/** @var ClientConfiguration */
	private $thirdPartyClientConfiguration;

	/** @var InventoryApiClient */
	private $inventoryApiClient;

	/** @var InventoryApiClient */
	private $productsApiClient;

	/** @var ThirdPartyPluginsApiClient */
	private $paymentsApiClient;

	/** @var ThirdPartyPluginsApiClient */
	private $thirdPartyPluginsApiClient;

	/** @var ThirdPartyApiClient */
	private $thirdPartyApiClient;

	/** @var WC_Payever_Api_Apm_Secret_Service */
	private $apmSecretService;

	private function __construct() {
		$this->__init();
	}

	private function __init() {
		$this->apmSecretService              = new WC_Payever_Api_Apm_Secret_Service();
		$this->clientConfiguration           = $this->prepareClientConfiguration();
		$this->thirdPartyClientConfiguration = $this->prepareTPClientConfiguration();
		$this->tokenList                     = new WC_Payever_Api_TokenList();
		$this->locker                        = $this->prepareLocker();
		$this->registryInfoProvider          = new WC_Payever_Plugin_Registry_Info_Provider();
		$this->pluginCommandExecutor         = new WC_Payever_Plugin_Command_Executor();
		$this->prepareLogger();
	}

	/**
	 * @return self
	 */
	public static function getInstance() {
		if ( null === self::$instance ) {
			self::reload();
		}

		return self::$instance;
	}

	public static function reload() {
		self::$instance = new self();
	}

	public static function reinit() {
		self::$instance->__init();
	}

	/**
	 * @return PaymentsApiClient
	 * @throws Exception
	 */
	public function getPaymentsApiClient() {
		if ( null === $this->paymentsApiClient ) {
			$this->paymentsApiClient = new ThirdPartyPluginsApiClient(
				$this->clientConfiguration,
				$this->tokenList
			);
		}

		return $this->paymentsApiClient;
	}

	/**
	 * @return ThirdPartyPluginsApiClient
	 * @throws Exception
	 */
	public function getThirdPartyPluginsApiClient() {
		if ( null === $this->thirdPartyPluginsApiClient ) {
			$this->thirdPartyPluginsApiClient = new ThirdPartyPluginsApiClient(
				$this->clientConfiguration,
				$this->tokenList
			);
		}

		return $this->thirdPartyPluginsApiClient;
	}

	/**
	 * @return ThirdPartyApiClient
	 * @throws Exception
	 */
	public function getThirdPartyApiClient() {
		if ( null === $this->thirdPartyApiClient ) {
			$this->thirdPartyApiClient = new ThirdPartyApiClient(
				$this->thirdPartyClientConfiguration,
				$this->tokenList
			);
		}

		return $this->thirdPartyApiClient;
	}

	/**
	 * @return ProductsApiClient
	 * @throws Exception
	 */
	public function getProductsApiClient() {
		if ( null === $this->productsApiClient ) {
			$this->productsApiClient = new ProductsApiClient(
				$this->thirdPartyClientConfiguration,
				$this->tokenList
			);
		}

		return $this->productsApiClient;
	}

	/**
	 * @return InventoryApiClient
	 * @throws Exception
	 */
	public function getInventoryApiClient() {
		if ( null === $this->inventoryApiClient ) {
			$this->inventoryApiClient = new InventoryApiClient(
				$this->thirdPartyClientConfiguration,
				$this->tokenList
			);
		}

		return $this->inventoryApiClient;
	}

	/**
	 * @return PluginsApiClient
	 * @throws Exception
	 */
	public function getPluginsApiClient() {
		if ( null === $this->pluginsApiClient ) {
			$this->pluginsApiClient = new PluginsApiClient(
				$this->registryInfoProvider,
				$this->prepareClientConfiguration(),
				$this->tokenList
			);
		}

		return $this->pluginsApiClient;
	}

	/**
	 * @return PluginCommandManager
	 * @throws Exception
	 */
	public function getPluginCommandManager() {
		if ( null === $this->pluginCommandManager ) {
			$this->pluginCommandManager = new PluginCommandManager(
				$this->getPluginsApiClient(),
				$this->pluginCommandExecutor,
				$this->getLogger()
			);
		}

		return $this->pluginCommandManager;
	}

	/**
	 * @return LoggerInterface
	 */
	public function getLogger() {
		return $this->logger;
	}

	/**
	 * @return void
	 * @SuppressWarnings(PHPMD.ElseExpression)
	 */
	private function prepareLogger() {
		if ( version_compare( WOOCOMMERCE_VERSION, '2.7.0', '<' ) ) {
			$wrapper = new WC_Payever_WP_Wrapper();

			$this->logger = new FileLogger(
				wp_upload_dir()['basedir'] . '/wc-logs/payever.log',
				$wrapper->get_option( WC_Payever_Helper::PAYEVER_LOG_LEVEL ) ?: 'debug'
			);
		} else {
			$this->logger = new WC_Payever_Logger();
		}

		$this->clientConfiguration->setLogger( $this->logger );
		$this->logger = $this->clientConfiguration->getLogger();
	}

	/**
	 * @return LockInterface
	 */
	public function getLocker() {
		return $this->locker;
	}

	private function prepareLocker() {
		$basedir     = wp_upload_dir()['basedir'];
		$payever_dir = $basedir . '/payever';

		if ( wp_mkdir_p( $payever_dir ) && $this->get_wp_wrapper()->is_writable( $payever_dir ) ) {
			return new FileLock( $payever_dir );
		}

		return new FileLock( $basedir );
	}

	/**
	 * @return ClientConfiguration
	 * @throws Exception
	 */
	private function prepareClientConfiguration() {
		$clientConfiguration = new ClientConfiguration();
		$apiMode             = $this->getEnvironment( get_option( WC_Payever_Helper::PAYEVER_ENVIRONMENT ) );

		$clientConfiguration->setChannelSet( ChannelSet::CHANNEL_WOOCOMMERCE )
							->setApiMode( $apiMode )
							->setClientId( get_option( WC_Payever_Helper::PAYEVER_CLIENT_ID ) )
							->setClientSecret( get_option( WC_Payever_Helper::PAYEVER_CLIENT_SECRET ) )
							->setBusinessUuid( get_option( WC_Payever_Helper::PAYEVER_BUSINESS_ID ) )
							->setLogDiagnostic( get_option( WC_Payever_Helper::PAYEVER_LOG_DIAGNOSTIC ) )
							->setApmSecretService( $this->apmSecretService )
							->setApiVersion( ClientConfiguration::API_VERSION_2 );

		if ( $this->get_wp_wrapper()->get_option( WC_Payever_Helper::SANDBOX_URL_CONFIG_KEY ) ) {
			$clientConfiguration->setCustomSandboxUrl( get_option( WC_Payever_Helper::SANDBOX_URL_CONFIG_KEY ) );
		}
		if ( $this->get_wp_wrapper()->get_option( WC_Payever_Helper::LIVE_URL_CONFIG_KEY ) ) {
			$clientConfiguration->setCustomLiveUrl( get_option( WC_Payever_Helper::LIVE_URL_CONFIG_KEY ) );
		}

		return $clientConfiguration;
	}

	/**
	 * @return ClientConfiguration
	 */
	private function prepareTPClientConfiguration() {
		$tpClientConfiguration = $this->clientConfiguration;
		$tpClientConfiguration->setCustomSandboxUrl( null );
		$sandboxUrl = $this->get_wp_wrapper()->get_option( WC_Payever_Helper::SANDBOX_THIRD_PARTY_PLODUCTS_URL_KEY );
		if ( $sandboxUrl ) {
			$tpClientConfiguration->setCustomSandboxUrl( $sandboxUrl );
		}
		$tpClientConfiguration->setCustomLiveUrl( null );
		$liveUrl = $this->get_wp_wrapper()->get_option( WC_Payever_Helper::LIVE_THIRD_PARTY_PLODUCTS_URL_KEY );
		if ( $liveUrl ) {
			$tpClientConfiguration->setCustomLiveUrl( $liveUrl );
		}

		return $tpClientConfiguration;
	}

	/**
	 * @param $mode
	 *
	 * @return int
	 */
	private function getEnvironment( $mode ) {
		switch ( $mode ) {
			case 1:
				$environment = ClientConfiguration::API_MODE_SANDBOX;
				break;
			default:
				$environment = ClientConfiguration::API_MODE_LIVE;
		} // End switch().

		return $environment;
	}

	/**
	 * @return Action\InwardActionProcessor
	 */
	public function getInwardSyncActionProcessor() {
		$handlers = array(
			new WC_Payever_Synchronization_Action_Handler_CreateProduct(),
			new WC_Payever_Synchronization_Action_Handler_UpdateProduct(),
			new WC_Payever_Synchronization_Action_Handler_RemoveProduct(),
			new WC_Payever_Synchronization_Action_Handler_AddInventory(),
			new WC_Payever_Synchronization_Action_Handler_SubtractInventory(),
			new WC_Payever_Synchronization_Action_Handler_SetInventory(),
		);
		foreach ( $handlers as $handler ) {
			if ( $handler instanceof LoggerAwareInterface ) {
				$handler->setLogger( $this->logger );
			}
		}

		return new Action\InwardActionProcessor(
			new Action\ActionHandlerPool( $handlers ),
			new Action\ActionResult(),
			$this->getLogger()
		);
	}

	/**
	 * @return Action\BidirectionalActionProcessor
	 *
	 * @throws Exception
	 */
	public function getBidirectionalSyncActionProcessor() {
		return new Action\BidirectionalActionProcessor(
			$this->getInwardSyncActionProcessor(),
			$this->getOutwardSyncActionProcessor()
		);
	}

	/**
	 * @return Action\OutwardActionProcessor
	 *
	 * @throws Exception
	 */
	public function getOutwardSyncActionProcessor() {
		return new Action\OutwardActionProcessor(
			$this->getProductsApiClient(),
			$this->getInventoryApiClient(),
			$this->getLogger()
		);
	}
}
