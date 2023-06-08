<?php
if ( ! defined( 'ABSPATH' ) || class_exists( 'WC_Payever_Plugin_Command_Cron' ) ) {
	return;
}

class WC_Payever_Plugin_Command_Cron {

	/**
	 * Executes plugin commands
	 */
	public static function executePluginCommands() {
		try {
			WC_Payever_Api::getInstance()->getPluginsApiClient()->registerPlugin();
			WC_Payever_Api::getInstance()
						->getPluginCommandManager()
						->executePluginCommands( get_option( WC_Payever_Helper::KEY_PLUGIN_COMMAND_TIMESTAMP ) );

			update_option( WC_Payever_Helper::KEY_PLUGIN_COMMAND_TIMESTAMP, time() );
		} catch ( \Exception $exception ) {
			WC_Payever_Api::getInstance()->getLogger()->warning(
				sprintf( 'Plugin command execution failed: %s', $exception->getMessage() )
			);
		}
	}
}
