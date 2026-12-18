<?php

defined( 'ABSPATH' ) || exit;

use Payever\Sdk\Core\Lock\LockInterface;

if ( class_exists( 'Payever_MySQL_Locker' ) ) {
	return;
}

/**
 * Cluster-safe alternative to Payever\Sdk\Core\Lock\FileLock, backed by MySQL's named locks
 * (GET_LOCK()/RELEASE_LOCK()) instead of the local filesystem. Use when the shop runs behind
 * a load balancer / multiple web server instances so a lock taken on one instance is honoured
 * by the others.
 *
 * Unlike Payever\Sdk\Core\Lock\MySQLLock (bundled with the SDK), acquireLock() never throws when
 * the lock isn't acquired within the timeout - it simply returns, matching FileLock's best-effort
 * contract expected by existing callers (they don't catch exceptions around acquireLock()).
 */
class Payever_MySQL_Locker implements LockInterface {

	use Payever_Wpdb_Trait;

	const LOCK_PREFIX = 'payever_lock_';

	/**
	 * MySQL named lock identifiers are limited to 64 characters.
	 */
	const MAX_LOCK_NAME_LENGTH = 64;

	/**
	 * Locking operation with $lock_name until timeout reached or releaseLock called.
	 *
	 * @param string $lock_name
	 * @param int $timeout maximum seconds to wait
	 *
	 * @return void
	 */
	public function acquireLock( $lock_name, $timeout ) {
		$timeout = max( 0, (int) $timeout );

		// GET_LOCK() blocks server-side for up to $timeout seconds; its result (1 acquired,
		// 0 timed out, NULL on error) is intentionally ignored so callers proceed either way,
		// same as they already do with FileLock.
		$this->get_wpdb()->get_var(
			$this->get_wpdb()->prepare(
				'SELECT GET_LOCK(%s, %d)',
				$this->prepare_lock_name( $lock_name ),
				$timeout
			)
		);
	}

	/**
	 * Releases lock with given $lock_name.
	 *
	 * @param string $lock_name
	 *
	 * @return void
	 */
	public function releaseLock( $lock_name ) {
		$this->get_wpdb()->get_var(
			$this->get_wpdb()->prepare(
				'SELECT RELEASE_LOCK(%s)',
				$this->prepare_lock_name( $lock_name )
			)
		);
	}

	/**
	 * Scopes the lock name to the current database, since MySQL named locks are server-wide
	 * (not database-scoped), then keeps it within the 64-character limit.
	 *
	 * @param string $lock_name
	 *
	 * @return string
	 */
	private function prepare_lock_name( $lock_name ) {
		$key = self::LOCK_PREFIX . $this->get_wpdb()->dbname . '_' . $lock_name;

		if ( strlen( $key ) > self::MAX_LOCK_NAME_LENGTH ) {
			$key = self::LOCK_PREFIX . md5( $key );
		}

		return $key;
	}
}
