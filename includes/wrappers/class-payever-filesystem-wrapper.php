<?php

defined( 'ABSPATH' ) || exit;

/**
 * @method get_contents( $file_name )
 * @method get_contents_array( $file )
 * @method put_contents( $file, $contents, $mode = false )
 * @method exists( $path )
 * @method delete( $file, $recursive = false, $type = false )
 * @method is_file( $file )
 * @method is_dir( $path )
 * @method is_readable( $file )
 * @method is_writable( $path )
 * @method size( $file )
 */
class Payever_Filesystem_Wrapper {
	/**
	 * @var WP_Filesystem_Direct
	 */
	private $file_system;

	/**
	 * @param string $method
	 * @param array $args
	 * @return false|mixed|null
	 */
	public function __call( $method, $args ) {
		$file_system = $this->get_file_system();

		return method_exists( $file_system, $method ) ?
			call_user_func_array( array( $file_system, $method ), $args ) : null;
	}

	/**
	 * Get File system Adapter.
	 *
	 * @return WP_Filesystem_Direct
	 */
	private function get_file_system() {
		global $wp_filesystem;

		if ( ! $this->file_system ) {
			if ( $wp_filesystem ) {
				$this->file_system = $wp_filesystem;

				return $this->file_system;
			}

			if ( ! class_exists( 'WP_Filesystem_Direct' ) ) {
				require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
				require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			}

			$this->file_system = new WP_Filesystem_Direct( true );
		}

		return $this->file_system;
	}
}
