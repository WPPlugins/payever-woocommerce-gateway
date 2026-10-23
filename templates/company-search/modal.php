<?php

defined( 'ABSPATH' ) || exit;

/** @var string $url */
?>

<div class="js-pseudo-modal-template">
	<div class="modal fade"
		tabindex="-1"
		role="dialog">
		<div class="modal-dialog payever-modal-dialog" role="document">
			<div class="modal-content payever-company-selection-modal active-dialog" data-index="0">
				<div class="selection-modal-header">
					<div class="xmark">
						<span><?php esc_html_e( 'Please Confirm Your Company And Address.', 'payever-woocommerce-gateway' ); ?></span>
						<svg class="close-modal" xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 15 15" fill="none">
							<path d="M1.1045 12.4728C0.735361 12.8419 0.717783 13.5011 1.11329 13.8878C1.50001 14.2745 2.15919 14.2658 2.52833 13.8966L7.90724 8.50892L13.2949 13.8966C13.6729 14.2745 14.3233 14.2745 14.71 13.8878C15.0879 13.4923 15.0967 12.8507 14.71 12.4728L9.33106 7.08509L14.71 1.70619C15.0967 1.32826 15.0967 0.677866 14.71 0.291147C14.3145 -0.0867825 13.6729 -0.0955716 13.2949 0.282358L7.90724 5.67005L2.52833 0.282358C2.15919 -0.0867825 1.49122 -0.104361 1.11329 0.291147C0.726572 0.677866 0.735361 1.33705 1.1045 1.70619L6.4922 7.08509L1.1045 12.4728Z" fill="black"/>
						</svg>
					</div>
				</div>
				<div class="payever-company-input">$companies</div>
				<div class="apply-button-parent">
					<div class="apply-button">
						<button name="apply_company" class="apply-options" data-next-dialog="1" disabled>
							<div class="apply">
								<?php esc_html_e( 'Apply', 'payever-woocommerce-gateway' ); ?>
							</div>
						</button>
						<button name="discard_company" class="apply-options1">
							<div class="i-did-not-container">
								<span><?php esc_html_e( 'I did not find my company. Proceed with my entry.', 'payever-woocommerce-gateway' ); ?></span>
							</div>
						</button>
					</div>
					<div class="selection-modal-header current-company-info-block-header">
						<div class="xmark">
							<span><?php esc_html_e( 'Your Entry', 'payever-woocommerce-gateway' ); ?></span>
						</div>
					</div>
					<div class="payever-company-input">
						<ul class="current-entry">
							<li class="current-entry-item">
								<div class="current-entry-item-label"><?php esc_html_e( 'Company', 'payever-woocommerce-gateway' ); ?></div>
								<div class="current-entry-item-value">$company</div>
							</li>
							<li class="current-entry-item">
								<div class="current-entry-item-label"><?php esc_html_e( 'Address', 'payever-woocommerce-gateway' ); ?></div>
								<div class="current-entry-item-value">$formatted_company_address</div>
							</li>
						</ul>
					</div>
					<img class="payever-icon" loading="lazy" alt="" src="<?php echo esc_url( PAYEVER_PLUGIN_URL . '/assets/images/pevrpayeverintegration/payever.svg' ); ?>" />
				</div>
			</div>

			<div class="modal-content payever-company-selection-modal confirmation-dialog" data-index="1">
				<div class="selection-modal-header">
					<div class="xmark">
						<span><?php esc_html_e( 'Original Address', 'payever-woocommerce-gateway' ); ?></span>
						<svg class="close-modal" xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 15 15" fill="none">
							<path d="M1.1045 12.4728C0.735361 12.8419 0.717783 13.5011 1.11329 13.8878C1.50001 14.2745 2.15919 14.2658 2.52833 13.8966L7.90724 8.50892L13.2949 13.8966C13.6729 14.2745 14.3233 14.2745 14.71 13.8878C15.0879 13.4923 15.0967 12.8507 14.71 12.4728L9.33106 7.08509L14.71 1.70619C15.0967 1.32826 15.0967 0.677866 14.71 0.291147C14.3145 -0.0867825 13.6729 -0.0955716 13.2949 0.282358L7.90724 5.67005L2.52833 0.282358C2.15919 -0.0867825 1.49122 -0.104361 1.11329 0.291147C0.726572 0.677866 0.735361 1.33705 1.1045 1.70619L6.4922 7.08509L1.1045 12.4728Z" fill="black"/>
						</svg>
					</div>
				</div>
				<div class="payever-company-input original-address-confirmation">
					<label class="download-links-wrapper">
						<div class="download-links">
							<div class="download-buttons">
								<input disabled type="radio" id="search_company_for_popup_original" name="search_company_id" value="" class="radio-btn">
								<div class="payever-mark"></div>
								<div class="payever-company-address-block">
									<input type="hidden" id="company_search_item_original" name="company_search_item_original" value="">
									<div class="payever-company-title"></div>
									<div class="payever-company-address"></div>
								</div>
							</div>
						</div>
					</label>
				</div>
				<div class="selection-modal-header">
					<div class="xmark">
						<span>
							<?php esc_html_e( 'New selected address', 'payever-woocommerce-gateway' ); ?>
						</span>
					</div>
				</div>
				<div class="payever-company-input new-address-confirmation">
					<label class="download-links-wrapper">
						<div class="download-links">
							<div class="download-buttons">

							</div>
						</div>
					</label>
					<p class="comment">
						<span>
							<?php esc_html_e( 'This will also apply to your shipping address*', 'payever-woocommerce-gateway' ); ?>
						</span>
					</p>
				</div>
				<div class="apply-button-parent">
					<div class="apply-button">
						<button name="apply_company" class="apply-options">
							<div class="apply">
								<?php esc_html_e( 'Confirm', 'payever-woocommerce-gateway' ); ?>
							</div>
						</button>
						<button name="back_dialog" class="back-button" data-next-dialog="0">
							<div class="i-did-not-container">
								<span>
									<?php esc_html_e( 'Back', 'payever-woocommerce-gateway' ); ?>
								</span>
							</div>
						</button>
						<img class="payever-icon" loading="lazy" alt="" src="<?php echo esc_url( PAYEVER_PLUGIN_URL . '/assets/images/pevrpayeverintegration/payever.svg' ); ?>" />
					</div>
				</div>
			</div>
		</div>
	</div>
</div>
