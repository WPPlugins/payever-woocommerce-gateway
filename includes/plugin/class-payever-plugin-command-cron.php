<?php

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Payever_Plugin_Command_Cron' ) ) {
	return;
}

class Payever_Plugin_Command_Cron {

	/**
	 * Executes plugin commands
	 */
	public static function execute_plugin_commands() {
		try {
			Payever_Api::get_instance()->get_plugins_api_client()->registerPlugin();
			Payever_Api::get_instance()
						->get_plugin_command_manager()
						->executePluginCommands( get_option( Payever_Helper::KEY_PLUGIN_COMMAND_TIMESTAMP ) );

			update_option( Payever_Helper::KEY_PLUGIN_COMMAND_TIMESTAMP, time() );
		} catch ( \Exception $exception ) {
			Payever_Api::get_instance()->get_logger()->warning(
				sprintf( 'Plugin command execution failed: %s', $exception->getMessage() )
			);
		}
	}
}
