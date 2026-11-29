<?php
/**
 * Order received (thank you) page: woocommerce/checkout/thankyou.php.
 *
 * - silver_thankyou_next_step_text(): one line under the "order received"
 *   message saying what happens next for the order status / payment method.
 * - Product thumbnails in the order details table of this page only (the
 *   same table in My account > Orders stays as it is), its total rows without
 *   the payment method and the "via" shipping note, the order total marked.
 * - Customer / recipient information (woocommerce/order/order-details-customer.php):
 *   silver_thankyou_formatted_address(), silver_thankyou_ships_elsewhere().
 *
 * Styles: "Order received" in assets/css/src/silver-modern.css.
 *
 * @package Silver\WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * What happens next, for the order status and payment method.
 *
 * @param WC_Order $order Order.
 * @return string
 */
function silver_thankyou_next_step_text( $order ) {
	$method = $order->get_payment_method();

	if ( $order->has_status( array( 'on-hold', 'pending' ) ) && in_array( $method, array( 'bacs', 'cheque' ), true ) ) {
		$text = __( 'Your order is awaiting payment. We will process it as soon as the payment is received.', 'silver' );
	} elseif ( 'cod' === $method && ! $order->has_status( 'completed' ) ) {
		$text = __( 'We will contact you shortly to confirm your order. You pay when you receive it.', 'silver' );
	} elseif ( $order->has_status( 'processing' ) ) {
		$text = __( 'We are preparing your order.', 'silver' );
	} elseif ( $order->has_status( 'completed' ) ) {
		$text = __( 'Your order is complete.', 'silver' );
	} else {
		$text = __( 'We will contact you shortly to confirm your order.', 'silver' );
	}

	/**
	 * Filters the next step line of the order received page.
	 *
	 * @param string   $text  Text ('' hides the line).
	 * @param WC_Order $order Order.
	 */
	return (string) apply_filters( 'silver_thankyou_next_step_text', $text, $order );
}

/**
 * Font Awesome icon (theme's bundled set, solid style throughout) of the
 * order received page, decorative (aria-hidden).
 *
 * @param string $name user|phone|pin|mail|building|headset.
 * @return string Icon markup, '' for an unknown name.
 */
function silver_thankyou_icon( $name ) {
	$icons = array(
		'user'     => 'fa-solid fa-user',
		'phone'    => 'fa-solid fa-phone',
		'pin'      => 'fa-solid fa-location-dot',
		'mail'     => 'fa-solid fa-envelope',
		'building' => 'fa-solid fa-building',
		'headset'  => 'fa-solid fa-headset',
	);

	if ( ! isset( $icons[ $name ] ) || ! function_exists( 'get_silver_icon' ) ) {
		return '';
	}

	return get_silver_icon( $icons[ $name ], null, array( 'class' => 'silver-thankyou__fa' ) );
}

/**
 * Link of the support line under the actions: Customizer > Checkout >
 * "Liên kết hỗ trợ" (a URL, or a phone number made a tel: link), else the
 * theme's contact phone; '' prints the line without a link.
 *
 * @return string URL.
 */
function silver_thankyou_support_url() {
	$value = trim( (string) get_theme_mod( 'thankyou_support_link', '' ) );

	if ( '' === $value ) {
		$value = trim( (string) get_theme_mod( 'contact_phone', '' ) );
	}

	if ( '' !== $value && preg_match( '/^\+?[\d\s().-]{6,}$/', $value ) ) {
		$value = 'tel:' . preg_replace( '/[^\d+]/', '', $value );
	}

	/**
	 * Filters the support link of the order received page.
	 *
	 * @param string $url URL ('' for no link).
	 */
	return (string) apply_filters( 'silver_thankyou_support_url', $value );
}

/**
 * Sanitizes the support link setting: a phone number, or a URL.
 *
 * @param string $value Value.
 * @return string
 */
function silver_sanitize_thankyou_support_link( $value ) {
	$value = trim( wp_strip_all_tags( (string) $value ) );

	if ( '' === $value || preg_match( '/^\+?[\d\s().-]{6,}$/', $value ) ) {
		return $value;
	}

	return esc_url_raw( $value, array( 'http', 'https', 'mailto', 'tel' ) );
}

/**
 * Whether the order received page is printing its order (set around the
 * thank you hooks), so the thumbnails only show there.
 *
 * @param bool|null $set New state, or null to read it.
 * @return bool
 */
function silver_thankyou_printing( $set = null ) {
	static $printing = false;

	if ( null !== $set ) {
		$printing = (bool) $set;
	}

	return $printing;
}

/**
 * Starts the thank you context.
 */
function silver_thankyou_printing_start() {
	silver_thankyou_printing( true );
}
add_action( 'woocommerce_before_thankyou', 'silver_thankyou_printing_start' );

/**
 * Ends the thank you context (after every woocommerce_thankyou callback).
 */
function silver_thankyou_printing_end() {
	silver_thankyou_printing( false );
}
add_action( 'woocommerce_thankyou', 'silver_thankyou_printing_end', PHP_INT_MAX );

/**
 * Product thumbnail before the item name of the order details table.
 *
 * @param string        $name    Item name HTML.
 * @param WC_Order_Item $item    Order item.
 * @return string
 */
function silver_thankyou_item_thumbnail( $name, $item ) {
	if ( ! silver_thankyou_printing() || ! is_callable( array( $item, 'get_product' ) ) ) {
		return $name;
	}

	$product = $item->get_product();
	$image   = $product ? $product->get_image( 'woocommerce_gallery_thumbnail', array( 'alt' => '' ) ) : wc_placeholder_img( 'woocommerce_gallery_thumbnail', array( 'alt' => '' ) );

	return '<span class="silver-thankyou__thumb" aria-hidden="true">' . $image . '</span><span class="silver-thankyou__name">' . $name . '</span>';
}
add_filter( 'woocommerce_order_item_name', 'silver_thankyou_item_thumbnail', 20, 2 );

/**
 * Total rows of the details table on this page: no payment method row (the
 * overview above shows it), no "via Flat rate" under the shipping cost, and
 * the order total marked (its row has no class of its own; a note or actions
 * row may follow it) so it can stand out.
 *
 * @param array $rows Total rows: key => array( label, value ).
 * @return array
 */
function silver_thankyou_mark_order_total( $rows ) {
	if ( ! silver_thankyou_printing() ) {
		return $rows;
	}

	unset( $rows['payment_method'] );

	if ( isset( $rows['shipping']['value'] ) ) {
		$rows['shipping']['value'] = preg_replace( '#(&nbsp;|\s)*<small class="shipped_via">.*?</small>#s', '', $rows['shipping']['value'] );
	}

	if ( isset( $rows['order_total']['value'] ) ) {
		$rows['order_total']['value'] = '<span class="silver-thankyou__grand">' . $rows['order_total']['value'] . '</span>';
	}

	return $rows;
}

/**
 * Fields the checkout form shows for a group (billing|shipping), without
 * prefix: the ones hidden in Customizer > Checkout, by WooCommerce's own
 * settings, or the country hidden for a single-country store are left out,
 * so the order received page only lists what the customer was asked for.
 *
 * @param string $type billing|shipping.
 * @return array|null Keys, or null when the form cannot be read (show all).
 */
function silver_thankyou_visible_fields( $type ) {
	static $cache = array();

	if ( isset( $cache[ $type ] ) ) {
		return $cache[ $type ];
	}

	if ( ! function_exists( 'WC' ) || ! WC()->checkout() ) {
		return null;
	}

	$fields = WC()->checkout()->get_checkout_fields( $type );
	if ( ! $fields ) {
		return null;
	}

	$keys = array();
	foreach ( $fields as $key => $field ) {
		if ( in_array( 'silver-field-hidden', (array) ( isset( $field['class'] ) ? $field['class'] : array() ), true ) ) {
			continue;
		}
		$keys[] = preg_replace( '/^' . $type . '_/', '', $key );
	}

	$cache[ $type ] = $keys;

	return $keys;
}

/**
 * Address of an order on one line, without the name, company, phone and
 * email (shown on rows of their own), in the country's format, with only the
 * address fields the checkout form shows.
 *
 * @param WC_Order $order Order.
 * @param string   $type  billing|shipping.
 * @return string Plain text.
 */
function silver_thankyou_formatted_address( $order, $type ) {
	$address = $order->get_address( $type );
	unset( $address['first_name'], $address['last_name'], $address['company'], $address['email'], $address['phone'] );

	$visible = silver_thankyou_visible_fields( $type );
	if ( null !== $visible ) {
		foreach ( array_keys( $address ) as $key ) {
			if ( ! in_array( $key, $visible, true ) ) {
				$address[ $key ] = '';
			}
		}
	}

	$text = WC()->countries->get_formatted_address( $address, ', ' );

	return trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ), " ,\t\n" );
}

/**
 * Whether the order ships to another address than the billing one ("Ship to
 * a different address?" ticked). The order does not keep the checkbox: when
 * it is not ticked WooCommerce copies the billing values into the shipping
 * fields of the form, so a filled shipping value that differs means another
 * address. Empty shipping values are skipped: a field hidden in the shipping
 * form (Customizer > Checkout) stays empty even then.
 *
 * @param WC_Order $order Order.
 * @return bool
 */
function silver_thankyou_ships_elsewhere( $order ) {
	if ( wc_ship_to_billing_address_only() || ! $order->needs_shipping_address() ) {
		return false;
	}

	$billing  = $order->get_address( 'billing' );
	$shipping = $order->get_address( 'shipping' );

	foreach ( array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone' ) as $key ) {
		$value = isset( $shipping[ $key ] ) ? trim( (string) $shipping[ $key ] ) : '';
		if ( '' !== $value && ( ! isset( $billing[ $key ] ) || trim( (string) $billing[ $key ] ) !== $value ) ) {
			return true;
		}
	}

	return false;
}
add_filter( 'woocommerce_get_order_item_totals', 'silver_thankyou_mark_order_total', 20 );
