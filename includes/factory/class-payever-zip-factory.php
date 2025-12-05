<?php

defined( 'ABSPATH' ) || exit;

class Payever_ZIP_Factory {
	public function create(): ZipArchive {
		return new ZipArchive();
	}
}
