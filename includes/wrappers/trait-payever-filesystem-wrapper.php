<?php

defined( 'ABSPATH' ) || exit;

if ( trait_exists( 'Payever_Filesystem_Trait' ) ) {
	return;
}

trait Payever_Filesystem_Trait {

	/** @var Payever_Filesystem_Wrapper */
	private $fs_wrapper;

	/**
	 * @param Payever_Filesystem_Wrapper $fs_wrapper
	 *
	 * @return $this
	 * @internal
	 */
	public function set_fs_wrapper( Payever_Filesystem_Wrapper $fs_wrapper ) {
		$this->fs_wrapper = $fs_wrapper;

		return $this;
	}

	/**
	 * @return Payever_Filesystem_Wrapper
	 * @codeCoverageIgnore
	 */
	protected function get_fs_wrapper() {
		return null === $this->fs_wrapper
			? $this->fs_wrapper = new Payever_Filesystem_Wrapper()
			: $this->fs_wrapper;
	}
}
