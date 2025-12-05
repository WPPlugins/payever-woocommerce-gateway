<?php

defined( 'ABSPATH' ) || exit;

class Payever_PDF_Factory {
	public function create(): FPDF {
		return new FPDF();
	}
}
