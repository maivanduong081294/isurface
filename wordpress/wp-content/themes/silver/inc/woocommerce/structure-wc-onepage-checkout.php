<?php
/**
 * One page cart & checkout.
 *
 * Option: Customizer > WooCommerce > Cart & Checkout > "Cart & checkout flow".
 * - '' (Two steps): default WooCommerce flow, cart page then checkout page.
 * - 'onepage': the cart page redirects to checkout (while the cart has items)
 *   and cart items can be edited (quantity / remove) on the checkout page.
 *
 * @package Silver\WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the one page cart & checkout flow is enabled.
 *
 * @return bool
 */
function silver_is_onepage_checkout() {
	return 'onepage' === get_theme_mod( 'cart_checkout_flow', '' );
}

/**
 * Whether the current request is the checkout form page (not order received / order pay).
 *
 * @return bool
 */
function silver_onepage_is_checkout_form_page() {
	return function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url( 'order-received' ) && ! is_wc_endpoint_url( 'order-pay' );
}

/**
 * Redirect the cart page to checkout while the cart has items.
 * An empty cart still shows the cart page ("Your cart is empty"), which also
 * avoids a loop with WooCommerce redirecting an empty checkout back to cart.
 */
function silver_onepage_redirect_cart() {
	if ( ! silver_is_onepage_checkout() || ! is_cart() || wp_doing_ajax() || is_customize_preview() ) {
		return;
	}
	if ( ! WC()->cart || WC()->cart->is_empty() ) {
		return;
	}
	wp_safe_redirect( wc_get_checkout_url() );
	exit;
}
add_action( 'template_redirect', 'silver_onepage_redirect_cart', 5 );

/**
 * Remove the "View cart" button from the mini cart: it would only redirect to checkout.
 */
function silver_onepage_mini_cart_buttons() {
	if ( silver_is_onepage_checkout() ) {
		remove_action( 'woocommerce_widget_shopping_cart_buttons', 'woocommerce_widget_shopping_cart_button_view_cart', 10 );
	}
}
add_action( 'wp_loaded', 'silver_onepage_mini_cart_buttons', 20 );

/**
 * Body class for the checkout page in one page mode.
 *
 * @param array $classes Body classes.
 * @return array
 */
function silver_onepage_body_class( $classes ) {
	if ( silver_is_onepage_checkout() && silver_onepage_is_checkout_form_page() ) {
		$classes[] = 'silver-onepage-checkout';
	}
	return $classes;
}
add_filter( 'body_class', 'silver_onepage_body_class' );

/**
 * Enqueue assets on the checkout page.
 */
function silver_onepage_enqueue() {
	if ( ! silver_is_onepage_checkout() || ! silver_onepage_is_checkout_form_page() ) {
		return;
	}

	$uri     = get_template_directory_uri() . '/inc/extensions/silver-onepage-checkout';
	$version = wp_get_theme( get_template() )->get( 'Version' );

	wp_enqueue_style( 'silver-onepage-checkout', $uri . '/silver-onepage-checkout.css', array( 'silver-main' ), $version );
	wp_enqueue_script( 'silver-onepage-checkout', $uri . '/silver-onepage-checkout.js', array( 'jquery', 'wc-checkout' ), $version, true );
	wp_localize_script(
		'silver-onepage-checkout',
		'silverOnepageCheckout',
		array(
			'ajax_url' => WC_AJAX::get_endpoint( 'silver_onepage_update_qty' ),
			'nonce'    => wp_create_nonce( 'silver-onepage-cart' ),
		)
	);
}
add_action( 'wp_enqueue_scripts', 'silver_onepage_enqueue', 20 );

/**
 * Print the editable cart items on top of the checkout form (left column).
 */
function silver_onepage_checkout_cart() {
	if ( silver_is_onepage_checkout() && silver_onepage_is_checkout_form_page() ) {
		silver_onepage_cart_items();
	}
}
add_action( 'woocommerce_checkout_before_customer_details', 'silver_onepage_checkout_cart', 5 );

/**
 * Editable cart items markup. Also returned by the AJAX endpoint.
 */
function silver_onepage_cart_items() {
	if ( ! WC()->cart || WC()->cart->is_empty() ) {
		return;
	}
	?>
	<div id="silver-onepage-cart" class="silver-onepage-cart">
		<h3 class="silver-onepage-cart__title"><?php esc_html_e( 'Shopping Cart', 'silver' ); ?></h3>
		<table class="shop_table shop_table_responsive cart silver-onepage-cart__table" cellspacing="0">
			<thead>
				<tr>
					<th scope="col" class="product-remove"><span class="screen-reader-text"><?php esc_html_e( 'Remove item', 'woocommerce' ); ?></span></th>
					<th scope="col" class="product-thumbnail"><span class="screen-reader-text"><?php esc_html_e( 'Thumbnail image', 'woocommerce' ); ?></span></th>
					<th scope="col" class="product-name"><?php esc_html_e( 'Product', 'woocommerce' ); ?></th>
					<th scope="col" class="product-price"><?php esc_html_e( 'Price', 'woocommerce' ); ?></th>
					<th scope="col" class="product-quantity"><?php esc_html_e( 'Quantity', 'woocommerce' ); ?></th>
					<th scope="col" class="product-subtotal"><?php esc_html_e( 'Subtotal', 'woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
					$_product = apply_filters( 'woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key );
					$visible  = apply_filters( 'woocommerce_cart_item_visible', true, $cart_item, $cart_item_key );

					if ( ! ( $_product instanceof WC_Product ) || ! $_product->exists() || $cart_item['quantity'] <= 0 || ! $visible ) {
						continue;
					}

					$product_id        = apply_filters( 'woocommerce_cart_item_product_id', $cart_item['product_id'], $cart_item, $cart_item_key );
					$product_name      = apply_filters( 'woocommerce_cart_item_name', $_product->get_name(), $cart_item, $cart_item_key );
					$product_permalink = apply_filters( 'woocommerce_cart_item_permalink', $_product->is_visible() ? $_product->get_permalink( $cart_item ) : '', $cart_item, $cart_item_key );
					$thumbnail         = apply_filters( 'woocommerce_cart_item_thumbnail', $_product->get_image(), $cart_item, $cart_item_key );
					?>
					<tr class="<?php echo esc_attr( apply_filters( 'woocommerce_cart_item_class', 'cart_item', $cart_item, $cart_item_key ) ); ?>" data-cart-item-key="<?php echo esc_attr( $cart_item_key ); ?>">
						<td class="product-remove">
							<?php
							printf(
								'<a role="button" href="%s" class="remove" aria-label="%s" data-product_id="%s">&times;</a>',
								esc_url( wc_get_cart_remove_url( $cart_item_key ) ),
								/* translators: %s is the product name */
								esc_attr( sprintf( __( 'Remove %s from cart', 'woocommerce' ), wp_strip_all_tags( $product_name ) ) ),
								esc_attr( $product_id )
							);
							?>
						</td>

						<td class="product-thumbnail">
							<?php
							if ( $product_permalink ) {
								printf( '<a href="%s">%s</a>', esc_url( $product_permalink ), $thumbnail ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							} else {
								echo $thumbnail; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							}
							?>
						</td>

						<td role="rowheader" class="product-name" data-title="<?php esc_attr_e( 'Product', 'woocommerce' ); ?>">
							<?php
							if ( $product_permalink ) {
								echo wp_kses_post( apply_filters( 'woocommerce_cart_item_name', sprintf( '<a href="%s">%s</a>', esc_url( $product_permalink ), $_product->get_name() ), $cart_item, $cart_item_key ) );
							} else {
								echo wp_kses_post( $product_name );
							}

							echo wc_get_formatted_cart_item_data( $cart_item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

							if ( $_product->backorders_require_notification() && $_product->is_on_backorder( $cart_item['quantity'] ) ) {
								echo wp_kses_post( apply_filters( 'woocommerce_cart_item_backorder_notification', '<p class="backorder_notification">' . esc_html__( 'Available on backorder', 'woocommerce' ) . '</p>', $product_id ) );
							}
							?>
						</td>

						<td class="product-price" data-title="<?php esc_attr_e( 'Price', 'woocommerce' ); ?>">
							<?php echo apply_filters( 'woocommerce_cart_item_price', WC()->cart->get_product_price( $_product ), $cart_item, $cart_item_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</td>

						<td class="product-quantity" data-title="<?php esc_attr_e( 'Quantity', 'woocommerce' ); ?>">
							<?php
							if ( $_product->is_sold_individually() ) {
								$min_quantity = 1;
								$max_quantity = 1;
							} else {
								$min_quantity = 0;
								$max_quantity = $_product->get_max_purchase_quantity();
							}

							$product_quantity = woocommerce_quantity_input(
								array(
									'input_name'   => "silver_onepage_qty[{$cart_item_key}]",
									'input_value'  => $cart_item['quantity'],
									'max_value'    => $max_quantity,
									'min_value'    => $min_quantity,
									'product_name' => $product_name,
								),
								$_product,
								false
							);

							echo apply_filters( 'woocommerce_cart_item_quantity', $product_quantity, $cart_item_key, $cart_item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							?>
						</td>

						<td class="product-subtotal" data-title="<?php esc_attr_e( 'Subtotal', 'woocommerce' ); ?>">
							<?php echo apply_filters( 'woocommerce_cart_item_subtotal', WC()->cart->get_product_subtotal( $_product, $cart_item['quantity'] ), $cart_item, $cart_item_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</td>
					</tr>
					<?php
				}
				?>
			</tbody>
		</table>
	</div>
	<?php
}

/**
 * AJAX: change the quantity of (or remove) a cart item from the checkout page.
 * Returns the refreshed cart items markup; the order review is refreshed by
 * the script triggering WooCommerce's `update_checkout`.
 */
function silver_onepage_update_qty() {
	check_ajax_referer( 'silver-onepage-cart', 'security' );

	$cart = WC()->cart;
	$key  = isset( $_POST['cart_item_key'] ) ? wc_clean( wp_unslash( $_POST['cart_item_key'] ) ) : '';
	$qty  = isset( $_POST['quantity'] ) ? wc_stock_amount( wp_unslash( $_POST['quantity'] ) ) : 0;
	$item = $key ? $cart->get_cart_item( $key ) : array();

	if ( $item ) {
		if ( $qty <= 0 ) {
			$cart->remove_cart_item( $key );
		} else {
			$product = $item['data'];
			if ( $product->is_sold_individually() ) {
				$qty = 1;
			}
			$max = $product->get_max_purchase_quantity();
			if ( $max > 0 && $qty > $max ) {
				$qty = $max;
			}
			if ( apply_filters( 'woocommerce_update_cart_validation', true, $key, $item, $qty ) ) {
				$cart->set_quantity( $key, $qty, false );
			}
		}
		$cart->calculate_totals();
	}

	ob_start();
	silver_onepage_cart_items();
	$html = ob_get_clean();

	wp_send_json_success(
		array(
			'html'    => $html,
			'notices' => wc_print_notices( true ),
			'empty'   => $cart->is_empty(),
		)
	);
}
add_action( 'wc_ajax_silver_onepage_update_qty', 'silver_onepage_update_qty' );
