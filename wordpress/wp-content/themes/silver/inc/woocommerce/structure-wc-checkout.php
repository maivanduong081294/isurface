<?php

// Fix Cart Totals Title style
if(!function_exists('silver_woocommerce_before_cart_totals')) {
  function silver_woocommerce_before_cart_totals(){  ?>
          <table cellspacing="0">
          <thead>
              <tr>
                  <th class="product-name" colspan="2"><?php _e( 'Cart totals', 'woocommerce' ); ?></th>
              </tr>
          </thead>
          </table>
  <?php }
}
add_action( 'woocommerce_before_cart_totals', 'silver_woocommerce_before_cart_totals' );


// Custom Thank You Html
function silver_thank_you_html(){
	echo do_shortcode( get_theme_mod( 'html_thank_you' ) );
}
add_action( 'woocommerce_thankyou', 'silver_thank_you_html', 100);

// Add HTML Checkout sidebar
if(!function_exists('silver_html_checkout_sidebar')) {
  function silver_html_checkout_sidebar(){
     $content = get_theme_mod( 'html_checkout_sidebar', '' );
     if($content) {
      echo '<div class="html-checkout-sidebar pt-half">'.do_shortcode($content).'</div>';
     }
  }
}
add_action('woocommerce_checkout_after_order_review', 'silver_html_checkout_sidebar');


function silver_override_existing_checkout_fields( $fields ) {

	// Make sure address 1 and address 2 is on same line.
	if ( isset( $fields['address_2'] ) ) {
		$fields['address_1']['class'][] = 'form-row-first';
		$fields['address_2']['class'][] = 'form-row-last';
		$fields['address_2']['label']   = esc_attr__( 'Apartment, suite, unit, etc.', 'woocommerce' );
		// WooCommerce's placeholder ends with "(optional)": optional fields show no such note (silver-modern.css).
		if ( isset( $fields['address_2']['placeholder'] ) ) {
			$fields['address_2']['placeholder'] = $fields['address_2']['label'];
		}

		// Remove "form-row-wide" class from address 1 and address 2.
		$fields['address_1']['class'] = array_diff( $fields['address_1']['class'], array( 'form-row-wide' ) );
		$fields['address_1']['class'] = array_values( $fields['address_1']['class'] ); // Reindex.

		$fields['address_2']['class'] = array_diff( $fields['address_2']['class'], array( 'form-row-wide' ) );
		$fields['address_2']['class'] = array_values( $fields['address_2']['class'] ); // Reindex.

		// Reveal label.
		if ( isset( $fields['address_2']['label_class'] ) && is_array( $fields['address_2']['label_class'] ) ) {
			$fields['address_2']['label_class'] = array_diff( $fields['address_2']['label_class'], array( 'screen-reader-text' ) );
			$fields['address_2']['label_class'] = array_values( $fields['address_2']['label_class'] ); // Reindex.
		}
	}

	// Fix labels for floating labels option.
	if ( get_theme_mod( 'checkout_floating_labels', 0 ) ) {
		$fields['address_1']['placeholder'] = __( 'Street address', 'woocommerce' );

		// Set Placeholders.
		foreach ( $fields as $key => $value ) {
			if ( isset( $fields[ $key ]['label'] ) && ! isset( $fields[ $key ]['placeholder'] ) ) {
				$fields[ $key ]['placeholder'] = $fields[ $key ]['label'];
			}
		}
	}

	return $fields;
}

add_filter( 'woocommerce_default_address_fields', 'silver_override_existing_checkout_fields' );


function silver_move_checkout_fields( $fields ) {

	// The field order (email first included) is set in Customizer > Checkout,
	// structure-wc-checkout-fields.php.

	// Fix auto scrolling
	// isset on the field: a hidden first name (structure-wc-checkout-fields.php) must not come back as an empty field.
	if ( isset( $fields['billing']['billing_first_name'] ) ) $fields['billing']['billing_first_name']['autofocus'] = false;
	if ( isset( $fields['shipping']['shipping_first_name'] ) ) $fields['shipping']['shipping_first_name']['autofocus'] = false;

	return $fields;
}

add_filter( 'woocommerce_checkout_fields', 'silver_move_checkout_fields' );


/* Floating labels option */

function silver_checkout_scripts() {
  if(is_checkout() && get_theme_mod('checkout_floating_labels', 0)) {
    wp_enqueue_script( 'silver-woocommerce-floating-labels', get_template_directory_uri() .'/assets/libs/float-labels.min.js', array( 'silver-theme-woocommerce-js' ), '3.5', true );
    wp_dequeue_style( 'selectWoo' );
    wp_deregister_style( 'selectWoo' );
    wp_dequeue_script( 'selectWoo' );
    wp_deregister_script( 'selectWoo' );
  }
}

add_action( 'wp_enqueue_scripts', 'silver_checkout_scripts', 100 );

function silver_checkout_body_classes( $classes ) {
  if( is_checkout() && get_theme_mod('checkout_floating_labels', 0))  {
    $classes[] = 'fl-labels';
  }
  return $classes;
}
add_filter( 'body_class', 'silver_checkout_body_classes' );

/**
 * Output terms and conditions checkbox text.
 * @see wc_terms_and_conditions_checkbox_text()
 *
 * @param string $link_style Link opening style: tab, lightbox
 */
function silver_terms_and_conditions_checkbox_text( $link_style ) {
	$text          = wc_get_terms_and_conditions_checkbox_text();
	$terms_page_id = wc_terms_and_conditions_page_id();

	if ( ! $text || ! $terms_page_id ) {
		return;
	}

	$terms_link = $terms_page_id ? '<a href="' . esc_url( get_permalink( $terms_page_id ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Terms and conditions', 'woocommerce' ) . '</a>' : esc_html__( 'Terms and conditions', 'woocommerce' );

	if ( $link_style === 'lightbox' ) {
		$terms_link = $terms_page_id
			? '<a ' . silver_html_atts( [
				'href'          => '#terms-and-conditions-lightbox',
				'role'          => 'button',
				'aria-haspopup' => 'dialog',
				'aria-expanded' => 'false',
			] ) . '>' . esc_html__( 'Terms and conditions', 'woocommerce' ) . '</a>'
			: esc_html__( 'Terms and conditions', 'woocommerce' );
	}

	$text = str_replace( '[terms]', $terms_link, $text );
	$page = get_post( $terms_page_id );

	if ( $page && 'publish' === $page->post_status && $page->post_content && ! has_shortcode( $page->post_content, 'woocommerce_checkout' ) ) {
		echo $text;
	}
}

/**
 * Output lightbox shortcode with term and conditions selected page as content.
 */
function silver_terms_and_conditions_lightbox() {
	if ( get_theme_mod( 'checkout_terms_and_conditions' ) !== 'lightbox' ) {
		return;
	}

	$terms_page_id = wc_terms_and_conditions_page_id();

	if ( ! $terms_page_id ) {
		return;
	}

	$page = get_post( $terms_page_id );

	$shortcode  = '[lightbox id="terms-and-conditions-lightbox" width="800px" padding="20px"]';
	$shortcode .= $page->post_content;
	if ( get_theme_mod( 'terms_and_conditions_lightbox_buttons', 1 ) ) {
		$text = __( 'I have read and agree', 'silver' );

		$shortcode .= '<div class="terms-and-conditions-lightbox__buttons text-center">';
		$shortcode .= sprintf( '<button id="terms-and-conditions-accept" class="button primary is-underline" aria-label="%s" onClick="document.getElementById(\'terms\').checked = true; Silver.themePopup.close();">%s</button>',
			esc_attr( $text ),
			esc_html( $text )
		);
		$shortcode .= '</div>';
	}
	$shortcode .= '[/lightbox]';

	echo do_shortcode( $shortcode );
}

add_action( 'woocommerce_checkout_terms_and_conditions', 'silver_terms_and_conditions_lightbox', 30 );

/**
 * Disable default wc_terms_and_conditions_page_content output.
 */
function silver_terms_and_conditions() {
	if ( get_theme_mod( 'checkout_terms_and_conditions' ) ) {
		remove_action( 'woocommerce_checkout_terms_and_conditions', 'wc_terms_and_conditions_page_content', 30 );
	}
}

add_action( 'woocommerce_checkout_terms_and_conditions', 'silver_terms_and_conditions' );

/**
 * Place order button in the theme's Default Button style (Style > Default
 * Button) instead of WooCommerce's "alt" (secondary colour).
 *
 * @param string $html Button markup.
 * @return string
 */
function silver_order_button_default_style( $html ) {
	return preg_replace( '/class="button alt(?=[\s"])/', 'class="button default', $html, 1 );
}
add_filter( 'woocommerce_order_button_html', 'silver_order_button_default_style' );

/**
 * Checkout errors next to their field: field errors only show under the field
 * (WooCommerce adds them there), the notice on top keeps the other errors.
 */
function silver_checkout_inline_errors_script() {
	if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url() ) {
		return;
	}
	wp_enqueue_script(
		'silver-checkout-errors',
		get_template_directory_uri() . '/inc/extensions/silver-checkout/silver-checkout-errors.js',
		array( 'jquery', 'wc-checkout' ),
		wp_get_theme( get_template() )->get( 'Version' ),
		true
	);
	wp_enqueue_script(
		'silver-checkout-updating',
		get_template_directory_uri() . '/inc/extensions/silver-checkout/silver-checkout-updating.js',
		array( 'jquery', 'wc-checkout' ),
		wp_get_theme( get_template() )->get( 'Version' ),
		true
	);
	if ( wc_coupons_enabled() ) {
		wp_enqueue_script(
			'silver-checkout-coupon',
			get_template_directory_uri() . '/inc/extensions/silver-checkout/silver-checkout-coupon.js',
			array( 'jquery', 'wc-checkout', 'jquery-blockui' ),
			wp_get_theme( get_template() )->get( 'Version' ),
			true
		);
	}
}
add_action( 'wp_enqueue_scripts', 'silver_checkout_inline_errors_script', 20 );

/**
 * Coupon in the "Your order" card (under the totals, form-checkout.php)
 * instead of the "Have a coupon?" toggle on top of the page.
 */
function silver_checkout_move_coupon() {
	if ( function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url() ) {
		remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10 );
	}
}
add_action( 'wp', 'silver_checkout_move_coupon' );

/**
 * Coupon field of the "Your order" card. Not a <form>: the card is inside
 * form.checkout and forms cannot be nested. silver-checkout-coupon.js sends
 * the code to WooCommerce's apply_coupon endpoint, as its own coupon form does,
 * and Enter applies the coupon instead of placing the order. The field has no
 * name, so it is not sent with the order.
 */
function silver_checkout_sidebar_coupon() {
	if ( ! wc_coupons_enabled() ) {
		return;
	}
	?>
	<div class="checkout-coupon">
		<label for="coupon_code" class="checkout-coupon__label"><?php esc_html_e( 'Have a coupon?', 'woocommerce' ); ?></label>
		<div class="checkout-coupon__row">
			<input type="text" id="coupon_code" class="input-text" value="" placeholder="<?php esc_attr_e( 'Coupon code', 'woocommerce' ); ?>" autocomplete="off" />
			<button type="button" class="button default is-outline checkout-coupon__apply"><?php esc_html_e( 'Apply', 'woocommerce' ); ?></button>
		</div>
	</div>
	<?php
}

/**
 * Two steps checkout: read-only "Your order" card on top of the left column
 * (the right column keeps the "Order summary": totals, coupon, payment).
 * Its head holds the back to cart button (the only way back to the cart when
 * the steps bar is off).
 * The items do not change on the checkout page (coupons and shipping only
 * change the totals), so the card is printed once, not refreshed by AJAX.
 * One page flow: the editable cart takes this place (structure-wc-onepage-checkout.php).
 */
function silver_checkout_order_items() {
	if ( function_exists( 'silver_is_onepage_checkout' ) && silver_is_onepage_checkout() ) {
		return;
	}
	if ( ! WC()->cart || WC()->cart->is_empty() || is_wc_endpoint_url() ) {
		return;
	}

	$count = WC()->cart->get_cart_contents_count();
	?>
	<div class="checkout-items">
		<div class="checkout-items__head">
			<h3 class="checkout-items__title">
				<?php esc_html_e( 'Your order', 'woocommerce' ); ?>
				<span class="checkout-items__count">(<?php echo esc_html( $count ); ?>)</span>
			</h3>
			<a class="checkout-items__back button default is-link small" href="<?php echo esc_url( wc_get_cart_url() ); ?>">
				<span class="checkout-items__back-icon" aria-hidden="true"></span>
				<?php esc_html_e( 'Edit', 'silver' ); ?>
			</a>
		</div>
		<ul id="checkout-items-list" class="checkout-items__list">
			<?php
			foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
				$_product = apply_filters( 'woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key );
				/** This filter is documented in woocommerce/templates/checkout/review-order.php. */
				$visible = apply_filters( 'woocommerce_checkout_cart_item_visible', true, $cart_item, $cart_item_key );

				if ( ! ( $_product instanceof WC_Product ) || ! $_product->exists() || $cart_item['quantity'] <= 0 || ! $visible ) {
					continue;
				}

				$item_name = WC()->cart->get_item_product_name( $cart_item, $_product );
				/** This filter is documented in woocommerce/templates/cart/cart.php. */
				$product_name = apply_filters( 'woocommerce_cart_item_name', $item_name, $cart_item, $cart_item_key );
				/** This filter is documented in woocommerce/templates/cart/cart.php. */
				$thumbnail = apply_filters( 'woocommerce_cart_item_thumbnail', $_product->get_image( 'woocommerce_gallery_thumbnail' ), $cart_item, $cart_item_key );
				?>
				<li class="<?php echo esc_attr( apply_filters( 'woocommerce_cart_item_class', 'cart_item', $cart_item, $cart_item_key ) ); ?>">
					<div class="review-item">
						<span class="review-item__thumb">
							<?php echo $thumbnail; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span class="review-item__qty" aria-hidden="true"><?php echo esc_html( $cart_item['quantity'] ); ?></span>
						</span>
						<span class="review-item__info">
							<span class="review-item__name"><?php echo wp_kses_post( $product_name ); ?></span>
							<span class="product-quantity"><?php echo esc_html( sprintf( '× %s', $cart_item['quantity'] ) ); ?></span>
							<?php echo wc_get_formatted_cart_item_data( $cart_item, false, $item_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php // Unit price on every item, as in the cart (the quantity is on the thumbnail badge). ?>
							<span class="review-item__unit">
								<?php
								/** This filter is documented in woocommerce/templates/cart/cart.php. */
								echo apply_filters( 'woocommerce_cart_item_price', WC()->cart->get_product_price( $_product ), $cart_item, $cart_item_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								?>
							</span>
						</span>
						<span class="review-item__total">
							<?php
							/** This filter is documented in woocommerce/templates/cart/cart.php. */
							echo apply_filters( 'woocommerce_cart_item_subtotal', WC()->cart->get_product_subtotal( $_product, $cart_item['quantity'] ), $cart_item, $cart_item_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							?>
						</span>
					</div>
				</li>
				<?php
			}
			?>
		</ul>
	</div>
	<?php
}
add_action( 'woocommerce_checkout_before_customer_details', 'silver_checkout_order_items', 5 );

/**
 * Place order block in the checkout sidebar, under the "Order summary" totals
 * and coupon: terms, "Place order", privacy note (form-checkout.php). Same
 * markup and hooks as WooCommerce's checkout/payment.php, which no longer
 * prints it (silver_checkout_place_order_separate). It is not refreshed with
 * the payment methods (AJAX update_order_review), so the terms checkbox keeps
 * its state; the button is found by id (#place_order) in form.checkout by
 * WooCommerce and the custom place order buttons of payment gateways.
 *
 * @param bool $privacy_note Print the privacy policy note under the button.
 */
function silver_checkout_place_order( $privacy_note = true ) {
	if ( ! apply_filters( 'silver_checkout_place_order_separate', true ) ) {
		return;
	}
	/** This filter is documented in woocommerce/includes/wc-template-functions.php (woocommerce_checkout_payment). */
	$order_button_text = apply_filters( 'woocommerce_order_button_text', __( 'Place order', 'woocommerce' ) );
	$button_class      = wc_wp_theme_get_element_class_name( 'button' );
	?>
	<div class="form-row place-order">
		<noscript>
			<?php
			/* translators: $1 and $2 opening and closing emphasis tags respectively */
			printf( esc_html__( 'Since your browser does not support JavaScript, or it is disabled, please ensure you click the %1$sUpdate Totals%2$s button before placing your order. You may be charged more than the amount stated above if you fail to do so.', 'woocommerce' ), '<em>', '</em>' );
			?>
			<br/><button type="submit" class="button default is-outline<?php echo esc_attr( $button_class ? ' ' . $button_class : '' ); ?>" name="woocommerce_checkout_update_totals" value="<?php esc_attr_e( 'Update totals', 'woocommerce' ); ?>"><?php esc_html_e( 'Update totals', 'woocommerce' ); ?></button>
		</noscript>

		<?php wc_get_template( 'checkout/terms.php' ); ?>

		<?php do_action( 'woocommerce_review_order_before_submit' ); ?>

		<?php echo apply_filters( 'woocommerce_order_button_html', '<button type="submit" class="button alt' . esc_attr( $button_class ? ' ' . $button_class : '' ) . '" name="woocommerce_checkout_place_order" id="place_order" value="' . esc_attr( $order_button_text ) . '" data-value="' . esc_attr( $order_button_text ) . '">' . esc_html( $order_button_text ) . '</button>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

		<?php do_action( 'woocommerce_review_order_after_submit' ); ?>

		<?php wp_nonce_field( 'woocommerce-process_checkout', 'woocommerce-process-checkout-nonce' ); ?>
	</div>
	<?php
	if ( $privacy_note && function_exists( 'wc_checkout_privacy_policy_text' ) ) {
		wc_checkout_privacy_policy_text();
	}
}
