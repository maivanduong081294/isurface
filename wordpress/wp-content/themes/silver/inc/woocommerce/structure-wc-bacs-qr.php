<?php
/**
 * QR code image per bank account of "Direct bank transfer" (BACS).
 *
 * WooCommerce's account list (WooCommerce > Settings > Payments > Direct bank
 * transfer) is a React screen saving a fixed set of fields, so an image cannot
 * live there: each account gets an image setting in Customizer > WooCommerce >
 * Checkout > "Trang cảm ơn" (inc/admin/options/shop/options-shop-cart-checkout.php),
 * keyed by its account number so reordering or editing the list keeps it.
 *
 * The image is added as a "QR code" row of the account through
 * woocommerce_bacs_account_fields, so it shows wherever WooCommerce prints the
 * bank details: the order received page and the customer emails.
 *
 * @package Silver\WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Setting that holds the QR image of an account number.
 *
 * @param string $account_number Account number.
 * @return string
 */
function silver_bacs_qr_setting( $account_number ) {
	return 'bacs_qr_' . substr( md5( preg_replace( '/\s+/', '', (string) $account_number ) ), 0, 12 );
}

/**
 * Bank accounts of the BACS gateway that have a number.
 *
 * @return array List of account arrays.
 */
function silver_bacs_qr_accounts() {
	$accounts = get_option( 'woocommerce_bacs_accounts', array() );

	return array_values( array_filter( (array) $accounts, function ( $account ) {
		return is_array( $account ) && ! empty( $account['account_number'] );
	} ) );
}

/**
 * QR image markup of an account number, '' when none is set.
 *
 * @param string $account_number Account number.
 * @return string
 */
function silver_bacs_qr_image( $account_number ) {
	$value = get_theme_mod( silver_bacs_qr_setting( $account_number ), '' );

	if ( ! $value ) {
		return '';
	}

	/* translators: %s: bank account number */
	$alt = sprintf( __( 'QR code to transfer to account %s', 'silver' ), $account_number );

	if ( is_numeric( $value ) ) {
		return wp_get_attachment_image(
			(int) $value,
			'medium',
			false,
			array(
				'class'   => 'wc-bacs-qr-image',
				'alt'     => $alt,
				'loading' => 'lazy',
				'width'   => 180,
				'height'  => 180,
			)
		);
	}

	return '<img class="wc-bacs-qr-image" src="' . esc_url( $value ) . '" alt="' . esc_attr( $alt ) . '" width="180" height="180" loading="lazy" />';
}

/**
 * Adds the QR code row to an account's bank details (order received page,
 * emails). The filter has no account argument: the account is found by the
 * number of its "account_number" row.
 *
 * @param array $fields Account rows: key => array( label, value ).
 * @return array
 */
function silver_bacs_qr_account_field( $fields ) {
	$number = isset( $fields['account_number']['value'] ) ? (string) $fields['account_number']['value'] : '';
	$image  = '' !== $number ? silver_bacs_qr_image( $number ) : '';

	if ( $image ) {
		$fields['qr_code'] = array(
			'label' => __( 'QR code', 'silver' ),
			'value' => $image,
		);
	}

	return $fields;
}
add_filter( 'woocommerce_bacs_account_fields', 'silver_bacs_qr_account_field', 20 );

/**
 * Transfer content (memo) of an order: Customizer > Checkout > "Nội dung
 * chuyển khoản" with {site} and {order}, default "{site}{order}"
 * (ISURFACE517). No accents, as banking apps expect.
 *
 * @param WC_Order $order Order.
 * @return string
 */
function silver_bacs_transfer_content( $order ) {
	$template = trim( (string) get_theme_mod( 'bacs_transfer_content', '' ) );
	$template = '' !== $template ? $template : '{site}{order}';
	$site     = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', remove_accents( get_bloginfo( 'name' ) ) ) );
	$number   = ltrim( (string) $order->get_order_number(), '#' );
	$content  = remove_accents( str_replace( array( '{site}', '{order}' ), array( $site, $number ), $template ) );

	/**
	 * Filters the bank transfer content of an order.
	 *
	 * @param string   $content Transfer content.
	 * @param WC_Order $order   Order.
	 */
	return (string) apply_filters( 'silver_bacs_transfer_content', $content, $order );
}

/**
 * The BACS gateway instance (the one WooCommerce hooks), or null.
 *
 * @return WC_Gateway_BACS|null
 */
function silver_bacs_gateway() {
	if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
		return null;
	}
	$gateways = WC()->payment_gateways()->payment_gateways();

	return isset( $gateways['bacs'] ) ? $gateways['bacs'] : null;
}

/**
 * Order received page: the theme's "Payment information" block replaces
 * WooCommerce's instructions + bank details there (emails keep them). Runs on
 * woocommerce_before_thankyou, before woocommerce_thankyou_bacs.
 *
 * @param int $order_id Order ID.
 */
function silver_bacs_thankyou_takeover( $order_id ) {
	$order   = wc_get_order( $order_id );
	$gateway = silver_bacs_gateway();

	if ( $order && $gateway && 'bacs' === $order->get_payment_method() ) {
		remove_action( 'woocommerce_thankyou_bacs', array( $gateway, 'thankyou_page' ) );
		add_action( 'woocommerce_thankyou_bacs', 'silver_bacs_thankyou_block' );
	}
}
add_action( 'woocommerce_before_thankyou', 'silver_bacs_thankyou_takeover', 5 );

/**
 * Copy button of a value (silver-thankyou-copy.js).
 *
 * @param string $value Value to copy.
 * @param string $label What it is (for the button's accessible name).
 * @return string
 */
function silver_bacs_copy_button( $value, $label ) {
	/* translators: %s: what is copied, e.g. "Account number" */
	$aria = sprintf( __( 'Copy %s', 'silver' ), $label );

	return '<button type="button" class="silver-pay__copy" data-copy="' . esc_attr( $value ) . '" aria-label="' . esc_attr( $aria ) . '">'
		. get_silver_icon( 'fa-regular fa-copy' )
		. '<span class="silver-pay__copy-text">' . esc_html__( 'Copy', 'silver' ) . '</span>'
		. '</button>';
}

/**
 * "Payment information" block of a bank transfer order: method, amount and
 * transfer content, the gateway's instructions, then each account (bank,
 * number, holder, other fields) with its QR code. Only while the order waits
 * for the payment.
 *
 * @param int $order_id Order ID.
 */
function silver_bacs_thankyou_block( $order_id ) {
	$order   = wc_get_order( $order_id );
	$gateway = silver_bacs_gateway();

	if ( ! $order || ! $gateway || ! $order->has_status( array( 'on-hold', 'pending' ) ) ) {
		return;
	}

	$content  = silver_bacs_transfer_content( $order );
	$accounts = apply_filters( 'woocommerce_bacs_accounts', $gateway->account_details, $order_id );
	?>
	<section class="silver-pay woocommerce-bacs-bank-details">
		<h2 class="silver-pay__title"><?php echo get_silver_icon( 'fa-solid fa-building-columns' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Payment information', 'silver' ); ?></h2>

		<div class="silver-pay__summary">
			<span class="silver-pay__tile"><?php echo get_silver_icon( 'fa-solid fa-qrcode' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<div class="silver-pay__summary-text">
				<span class="silver-pay__method"><?php echo esc_html( $order->get_payment_method_title() ); ?></span>
				<strong class="silver-pay__amount"><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></strong>
				<span class="silver-pay__content">
					<?php esc_html_e( 'Transfer content', 'silver' ); ?>: <strong><?php echo esc_html( $content ); ?></strong>
					<?php echo silver_bacs_copy_button( $content, __( 'Transfer content', 'silver' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</span>
			</div>
		</div>

		<?php if ( $gateway->instructions ) : ?>
			<div class="silver-pay__note"><?php echo wp_kses_post( wpautop( wptexturize( wp_kses_post( $gateway->instructions ) ) ) ); ?></div>
		<?php endif; ?>

		<?php if ( $accounts ) : ?>
			<div class="silver-pay__accounts">
				<?php
				foreach ( $accounts as $account ) :
					$account = (object) $account;

					/** This filter is documented in woocommerce/includes/gateways/bacs/class-wc-gateway-bacs.php (bank_details). */
					$fields = apply_filters(
						'woocommerce_bacs_account_fields',
						array(
							'bank_name'      => array(
								'label' => __( 'Bank', 'woocommerce' ),
								'value' => isset( $account->bank_name ) ? $account->bank_name : '',
							),
							'account_number' => array(
								'label' => __( 'Account number', 'woocommerce' ),
								'value' => isset( $account->account_number ) ? $account->account_number : '',
							),
							'sort_code'      => array(
								'label' => __( 'Sort code', 'woocommerce' ),
								'value' => isset( $account->sort_code ) ? $account->sort_code : '',
							),
							'iban'           => array(
								'label' => __( 'IBAN', 'woocommerce' ),
								'value' => isset( $account->iban ) ? $account->iban : '',
							),
							'bic'            => array(
								'label' => __( 'BIC', 'woocommerce' ),
								'value' => isset( $account->bic ) ? $account->bic : '',
							),
						),
						$order_id
					);

					$qr = isset( $fields['qr_code']['value'] ) ? $fields['qr_code']['value'] : '';
					unset( $fields['qr_code'] );

					// The holder right after the number, as on a bank card.
					if ( ! empty( $account->account_name ) ) {
						$holder = array(
							'account_name' => array(
								'label' => __( 'Account holder', 'silver' ),
								'value' => wp_unslash( $account->account_name ),
							),
						);
						$at     = array_search( 'account_number', array_keys( $fields ), true );
						$fields = false === $at ? $fields + $holder : array_slice( $fields, 0, $at + 1, true ) + $holder + array_slice( $fields, $at + 1, null, true );
					}
					?>
					<div class="silver-pay__account<?php echo $qr ? ' has-qr' : ''; ?>">
						<dl class="silver-pay__fields">
							<?php foreach ( $fields as $key => $field ) : ?>
								<?php if ( ! empty( $field['value'] ) ) : ?>
									<div class="silver-pay__field silver-pay__field--<?php echo esc_attr( $key ); ?>">
										<dt><?php echo wp_kses_post( $field['label'] ); ?></dt>
										<dd>
											<strong><?php echo wp_kses_post( wptexturize( $field['value'] ) ); ?></strong>
											<?php
											if ( 'account_number' === $key ) {
												echo silver_bacs_copy_button( wp_strip_all_tags( $field['value'] ), wp_strip_all_tags( $field['label'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
											}
											?>
										</dd>
									</div>
								<?php endif; ?>
							<?php endforeach; ?>
						</dl>
						<?php if ( $qr ) : ?>
							<div class="silver-pay__qr"><?php echo wp_kses_post( $qr ); ?></div>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<p class="silver-pay__status screen-reader-text" role="status" aria-live="polite"></p>
	</section>
	<?php
}

/**
 * Copy buttons of the "Payment information" block (order received page).
 */
function silver_bacs_copy_script() {
	if ( ! function_exists( 'is_order_received_page' ) || ! is_order_received_page() ) {
		return;
	}

	wp_enqueue_script(
		'silver-thankyou-copy',
		get_template_directory_uri() . '/inc/extensions/silver-checkout/silver-thankyou-copy.js',
		array(),
		wp_get_theme( get_template() )->get( 'Version' ),
		true
	);
	wp_localize_script(
		'silver-thankyou-copy',
		'silverThankyouCopy',
		array(
			'copied' => __( 'Copied', 'silver' ),
		)
	);
}
add_action( 'wp_enqueue_scripts', 'silver_bacs_copy_script', 20 );
