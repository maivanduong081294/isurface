<?php
/**
 * Checkout header.
 *
 * @package          Silver/WooCommerce/Templates
 * @silver-version 3.20.0
 */

/**
 * Checkout breadcrumb class.
 *
 * @param string $endpoint Endpoint to check for.
 *
 * @return string
 */
function silver_checkout_breadcrumb_class( $endpoint ) {
	$classes = array();
	if ( ( $endpoint == 'cart' && is_cart() ) ||
		 ( $endpoint == 'checkout' && is_checkout() && ! is_wc_endpoint_url( 'order-received' ) ) ||
		 ( $endpoint == 'order-received' && is_wc_endpoint_url( 'order-received' ) ) ) {
		$classes[] = 'current';
	} else {
		$classes[] = 'hide-for-small';
	}

	return implode( ' ', $classes );
}

// Cart & Checkout > Show steps: off hides the whole bar (cart, checkout, order received).
if ( ! get_theme_mod( 'cart_steps', 1 ) ) {
	return;
}

$steps   = get_theme_mod( 'cart_steps_numbers', 0 );
$onepage = function_exists( 'silver_is_onepage_checkout' ) && silver_is_onepage_checkout();

// Get breadcrumb classes for each endpoint.
$cart_class           = silver_checkout_breadcrumb_class( 'cart' );
$checkout_class       = silver_checkout_breadcrumb_class( 'checkout' );
$order_received_class = silver_checkout_breadcrumb_class( 'order-received' );

// Navigation attributes.
$nav_atts = [
	'class'      => [
		'breadcrumbs flex-row flex-row-center heading-font checkout-breadcrumbs text-center strong',
		esc_attr( get_theme_mod( 'cart_steps_size', 'h2' ) ),
		esc_attr( get_theme_mod( 'cart_steps_case', 'uppercase' ) ),
	],
	'aria-label' => esc_attr__( 'Checkout steps', 'silver' ),
];

// Cart link attributes.
$cart_atts = [
	'href'          => esc_url( wc_get_cart_url() ),
	'class'         => $cart_class,
	'aria-current'  => str_contains( $cart_class, 'current' ) ? 'page' : null,
	'aria-disabled' => ! str_contains( $cart_class, 'current' ) ? 'true' : null,
];

// Checkout link attributes.
$checkout_atts = [
	'href'          => esc_url( wc_get_checkout_url() ),
	'class'         => $checkout_class,
	'aria-current'  => str_contains( $checkout_class, 'current' ) ? 'page' : null,
	'aria-disabled' => ! str_contains( $checkout_class, 'current' ) ? 'true' : null,
];

// Order received link attributes.
$order_received_atts = [
	'href'          => '#',
	'class'         => 'no-click ' . $order_received_class,
	'aria-current'  => str_contains( $order_received_class, 'current' ) ? 'page' : null,
	'aria-disabled' => ! str_contains( $order_received_class, 'current' ) ? 'true' : null,
];

// Divider attributes.
$divider_atts = [
	'class'       => 'divider hide-for-small',
	'aria-hidden' => 'true',
];
?>

<div class="checkout-page-title page-title">
	<div class="page-title-inner flex-row medium-flex-wrap container">
		<div class="flex-col flex-grow medium-text-center">
			<nav <?php echo silver_html_atts( $nav_atts ); ?>>
				<?php if ( ! $onepage ) : ?>
				<a <?php echo silver_html_atts( $cart_atts ); ?>>
					<?php if ( $steps ) { echo '<span class="breadcrumb-step hide-for-small">1</span>'; } ?>
					<?php esc_html_e( 'Shopping Cart', 'silver' ); ?>
				</a>
				<span <?php echo silver_html_atts( $divider_atts ); ?>><?php echo get_silver_icon( 'icon-angle-right' ); ?></span>
				<?php endif; ?>
				<a <?php echo silver_html_atts( $checkout_atts ); ?>>
					<?php if ( $steps ) { echo '<span class="breadcrumb-step hide-for-small">' . ( $onepage ? 1 : 2 ) . '</span>'; } ?>
					<?php esc_html_e( 'Checkout details', 'silver' ); ?>
				</a>
				<span <?php echo silver_html_atts( $divider_atts ); ?>><?php echo get_silver_icon( 'icon-angle-right' ); ?></span>
				<a <?php echo silver_html_atts( $order_received_atts ); ?>>
					<?php if ( $steps ) { echo '<span class="breadcrumb-step hide-for-small">' . ( $onepage ? 2 : 3 ) . '</span>'; } ?>
					<?php esc_html_e( 'Order Complete', 'silver' ); ?>
				</a>
			</nav>
		</div>
	</div>
</div>
