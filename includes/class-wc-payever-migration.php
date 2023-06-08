<?php

if ( ! defined( 'ABSPATH' ) || class_exists( 'WC_Payever_Migration' ) ) {
	return;
}

/**
 * WC_Payever_Migration.
 */
class WC_Payever_Migration {

	const PAYEVER_DB_VERSION = 'wc_payever_db_version';
	const PAYEVER_PLUGIN_REGISTERED_VERSION = 'wc_payever_plugin_registered_version';

	/** @var string[] */
	private static $db_migrations = array(
		'1.0.0'  => 'update_1_0_0_synchronization_queue',
		'1.24.0' => 'update_1_24_0_product_uuid',
	);

	/** @var wpdb */
	private static $wpdb;

	/**
	 * Hook in tabs.
	 */
	public static function init() {
		add_action(
			'init',
			array(
				__CLASS__,
				'check_version',
			),
			5
		);

		add_action(
			'init',
			array(
				__CLASS__,
				'register_plugin',
			),
			10
		);
	}

	/**
	 * @throws Exception
	 */
	private static function migrate_db() {
		$current_version = get_option( self::PAYEVER_DB_VERSION, 0 );
		foreach ( self::$db_migrations as $version => $function_name ) {
			if ( version_compare( $current_version, $version, '<' ) ) {

				call_user_func(
					array(
						__CLASS__,
						$function_name,
					)
				);

				update_option( self::PAYEVER_DB_VERSION, $version );
				$current_version = $version;
			}
		}
	}

	/**
	 * Check payever DB version and run the migration if required.
	 *
	 * This check is done on all requests and runs if he versions do not match.
	 */
	public static function check_version() {
		try {
			$current_version = get_option( self::PAYEVER_DB_VERSION, 0 );
			$version_keys    = array_keys( self::$db_migrations );
			if ( version_compare( $current_version, end( $version_keys ), '<' ) ) {
				self::migrate_db();
			}
		} catch ( Exception $e ) {
			if ( is_admin() ) {
				add_action(
					'admin_notices',
					array(
						__CLASS__,
						'migration_failed_notice',
					)
				);
			}
		}
	}

	/**
	 * Registers plugin
	 */
	public static function register_plugin() {
		$plugin_registered_version = get_option( self::PAYEVER_PLUGIN_REGISTERED_VERSION, 0 );
		if ( version_compare( $plugin_registered_version, WC_PAYEVER_PLUGIN_VERSION, '<' ) ) {
			WC_Payever_Plugin_Command_Cron::executePluginCommands();
			update_option( self::PAYEVER_PLUGIN_REGISTERED_VERSION, WC_PAYEVER_PLUGIN_VERSION );
		}
	}

	/**
	 * @throws Exception
	 */
	public static function update_1_0_0_synchronization_queue() {
		// phpcs:disable WordPress.DB.PreparedSQL
		$prefix = self::get_wpdb()->prefix;
		$tableName = "{$prefix}woocommerce_payever_synchronization_queue";
		$collation = self::getCollation();
		$result = self::get_wpdb()->query(
			"CREATE TABLE IF NOT EXISTS $tableName (
					`id` INT(10) NOT NULL AUTO_INCREMENT,
					`direction` VARCHAR(255) NOT NULL,
					`action` VARCHAR(255) NOT NULL,
					`payload` LONGTEXT NULL,
					`attempts` INT(1) NULL,
					PRIMARY KEY (`id`)) $collation"
		);
		self::assertResultIsSuccessful( $result );
	}

	/**
	 * @throws Exception
	 */
	public static function update_1_24_0_product_uuid() {
		$prefix = self::get_wpdb()->prefix;
		$tableName = "{$prefix}woocommerce_payever_product_uuid";
		$collation = self::getCollation();
		$result = self::get_wpdb()->query(
			"CREATE TABLE IF NOT EXISTS $tableName (
					`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
					`product_id` BIGINT(20) UNSIGNED NOT NULL,
					`uuid` CHAR(36) NOT NULL,
					PRIMARY KEY (`id`),
					key (`uuid`),
					UNIQUE KEY (`product_id`, `uuid`)) $collation"
		);
		// phpcs:enable WordPress.DB.PreparedSQL
		self::assertResultIsSuccessful( $result );
	}

	/**
	 * @return void
	 */
	public function migration_failed_notice() {
		echo '<div id="notice" class="error"><p>';
		echo __( 'Migration failed', 'payever-woocommerce-gateway' );
		echo '</p></div>';
	}

	/**
	 * @return wpdb
	 */
	private static function get_wpdb() {
		if ( null === self::$wpdb ) {
			global $wpdb;
			self::$wpdb = $wpdb;
		}

		return self::$wpdb;
	}

	/**
	 * @return string
	 */
	private static function getCollation() {
		$collate = '';
		if ( self::get_wpdb()->has_cap( 'collation' ) ) {
			$collate = self::get_wpdb()->get_charset_collate();
		}

		return $collate;
	}

	/**
	 * @param mixed $result
	 * @throws Exception
	 */
	private static function assertResultIsSuccessful( $result ) {
		if ( false === $result ) {
			throw new Exception( self::get_wpdb()->last_error );
		}
	}
}
