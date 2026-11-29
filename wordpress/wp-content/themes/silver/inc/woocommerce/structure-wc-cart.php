<?php


// Move Cross sell product to under cart
remove_action( 'woocommerce_cart_collaterals', 'woocommerce_cross_sell_display' );
add_action( 'woocommerce_after_cart_table', 'woocommerce_cross_sell_display' );

// Add Content after Cart
if(!function_exists('silver_html_cart_footer')) {
  function silver_html_cart_footer(){
  	$content = get_theme_mod('html_cart_footer');
      echo '<div class="cart-footer-content after-cart-content relative">'.do_shortcode($content).'</div>';
  }
  add_action( 'woocommerce_after_cart', 'silver_html_cart_footer', 99);
}


// Add Content in cart sidebar
if(!function_exists('silver_html_cart_sidebar')) {
  function silver_html_cart_sidebar(){
  	$icons = get_theme_mod('payment_icons_placement');
	if ( $content = get_theme_mod('html_cart_sidebar') ) {
		echo '<div class="cart-sidebar-content relative">' . do_shortcode( $content) . '</div>';
	}
	if(is_array($icons) && in_array('cart', $icons)) echo do_shortcode('[ux_payment_icons]');
  }
  add_action( 'silver_cart_sidebar', 'silver_html_cart_sidebar', 10);
}


// Continue Shopping button
if(!function_exists('silver_continue_shopping')) {
  function silver_continue_shopping(){
    wc_get_template_part('cart/continue-shopping');
  }
}
add_action('woocommerce_cart_actions', 'silver_continue_shopping', 10);


// Move Privacy policy to bottom
function silver_fix_policy_text(){
  if(function_exists('wc_checkout_privacy_policy_text')) {
    remove_action( 'woocommerce_checkout_terms_and_conditions', 'wc_checkout_privacy_policy_text', 20 );
    add_action( 'woocommerce_checkout_after_order_review', 'wc_checkout_privacy_policy_text', 1 );
  }
}
add_action( 'init', 'silver_fix_policy_text', 10);

/**
 * Remembers the product of every add to cart, a new line or more of a product
 * already in the cart: WooCommerce then only raises the quantity of the
 * existing line, which keeps its place, so the last cart line is not always
 * the product last added.
 *
 * @param string $cart_item_key Cart item key.
 * @param int    $product_id    Product ID (the parent of a variation).
 */
function silver_remember_last_added_product( $cart_item_key, $product_id ) {
	if ( WC()->session ) {
		WC()->session->set( 'silver_last_added_product', absint( $product_id ) );
	}
}
add_action( 'woocommerce_add_to_cart', 'silver_remember_last_added_product', 10, 2 );

/**
 * "Continue shopping" link (cart page), first match wins:
 * 1. Cart & Checkout > Continue shopping link (Customizer).
 * 2. The deepest category of the product last added to the cart (remembered
 *    in the session while it is still in the cart, else the last cart line).
 * 3. WooCommerce's default: the shop page.
 *
 * @param string $url Default URL (shop page).
 * @return string
 */
function silver_continue_shopping_url( $url ) {
	$custom = get_theme_mod( 'cart_continue_shopping_url', '' );
	if ( $custom ) {
		return esc_url_raw( $custom );
	}

	$items = ( function_exists( 'WC' ) && WC()->cart ) ? WC()->cart->get_cart() : array();
	if ( $items ) {
		$product_ids = wp_list_pluck( $items, 'product_id' );
		$remembered  = WC()->session ? absint( WC()->session->get( 'silver_last_added_product' ) ) : 0;
		$last        = end( $items );
		$product_id  = ( $remembered && in_array( $remembered, array_map( 'absint', $product_ids ), true ) ) ? $remembered : $last['product_id'];

		$terms = wc_get_product_terms(
			$product_id,
			'product_cat',
			array(
				'orderby' => 'parent',
				'order'   => 'DESC',
			)
		);
		if ( $terms && ! is_wp_error( $terms ) ) {
			$link = get_term_link( $terms[0] );
			if ( ! is_wp_error( $link ) ) {
				return $link;
			}
		}
	}

	return $url;
}
add_filter( 'woocommerce_continue_shopping_redirect', 'silver_continue_shopping_url' );

/**
 * Cart page coupon ("Coupon > Position: In Sidebar") between the totals and
 * "Proceed to checkout", as the checkout "Order summary" (totals, coupon,
 * then the order button). Printed on the hook of the button, inside the
 * totals block: it is outside the cart form (no nested form) and comes back
 * with the totals when WooCommerce refreshes them by AJAX. A plain POST form,
 * handled by WooCommerce's apply_coupon form handler, as before.
 */
function silver_cart_sidebar_coupon() {
	if ( ! wc_coupons_enabled() || 'sidebar' !== get_theme_mod( 'cart_coupon_position', 'sidebar' ) ) {
		return;
	}
	$button_class = wc_wp_theme_get_element_class_name( 'button' );
	?>
	<form class="ux-cart-coupon mb-0" method="post" action="<?php echo esc_url( wc_get_cart_url() ); ?>">
		<div class="coupon">
			<h3 class="widget-title"><?php esc_html_e( 'Have a coupon?', 'woocommerce' ); ?></h3>
			<label for="coupon_code" class="screen-reader-text"><?php esc_html_e( 'Coupon:', 'woocommerce' ); ?></label>
			<input type="text" name="coupon_code" class="input-text" id="coupon_code" value="" placeholder="<?php esc_attr_e( 'Coupon code', 'woocommerce' ); ?>" />
			<button type="submit" class="button default is-outline<?php echo esc_attr( $button_class ? ' ' . $button_class : '' ); ?>" name="apply_coupon" value="<?php esc_attr_e( 'Apply coupon', 'woocommerce' ); ?>"><?php esc_html_e( 'Apply', 'woocommerce' ); ?></button>
			<?php // Nonce without an id: the cart form already has the id woocommerce-cart-nonce. ?>
			<input type="hidden" name="woocommerce-cart-nonce" value="<?php echo esc_attr( wp_create_nonce( 'woocommerce-cart' ) ); ?>" />
			<?php do_action( 'woocommerce_cart_coupon' ); ?>
		</div>
	</form>
	<?php
}
add_action( 'woocommerce_proceed_to_checkout', 'silver_cart_sidebar_coupon', 5 );

/**
 * Coupon rows of the cart totals and the checkout order summary: "Coupon"
 * and the code as a chip with its remove button (×) on the left, only the
 * discount on the right (instead of "Coupon: code" and "-amount [Remove]").
 * The remove link keeps WooCommerce's class, data-coupon and URL, so its
 * AJAX removal (cart.js, checkout.js: bound to the document) still works.
 *
 * @param string    $label  Label HTML.
 * @param WC_Coupon $coupon Coupon.
 * @return string
 */
function silver_cart_totals_coupon_label( $label, $coupon ) {
	$code       = $coupon->get_code();
	$remove_url = add_query_arg( 'remove_coupon', rawurlencode( $code ), ( defined( 'WOOCOMMERCE_CHECKOUT' ) || is_checkout() ) ? wc_get_checkout_url() : wc_get_cart_url() );

	return sprintf(
		'<span class="coupon-row"><span class="coupon-row__label screen-reader-text">%1$s</span> <span class="coupon-chip"><span class="coupon-chip__code">%2$s</span><a role="button" href="%3$s" class="woocommerce-remove-coupon coupon-chip__remove" data-coupon="%4$s" aria-label="%5$s">&times;</a></span></span>',
		esc_html__( 'Coupon', 'woocommerce' ),
		esc_html( $code ),
		esc_url( $remove_url ),
		esc_attr( $code ),
		/* translators: %s: coupon code. */
		esc_attr( sprintf( __( 'Remove %s coupon', 'woocommerce' ), $code ) )
	);
}
add_filter( 'woocommerce_cart_totals_coupon_label', 'silver_cart_totals_coupon_label', 10, 2 );

/**
 * Discount amount only: the remove button is on the coupon chip.
 *
 * @param string    $coupon_html          Amount and remove link.
 * @param WC_Coupon $coupon               Coupon.
 * @param string    $discount_amount_html Amount.
 * @return string
 */
function silver_cart_totals_coupon_html( $coupon_html, $coupon, $discount_amount_html = '' ) {
	return '' !== $discount_amount_html ? $discount_amount_html : $coupon_html;
}
add_filter( 'woocommerce_cart_totals_coupon_html', 'silver_cart_totals_coupon_html', 10, 3 );
