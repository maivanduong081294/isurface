<?php
/**
 * Order Customer Details
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/order/order-details-customer.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * Silver: on the order received page only (silver_thankyou_printing()), the
 * addresses become "Customer information" (name, phone, email, address) and,
 * when the order ships to another address than the billing one, "Recipient
 * information", each listing only the fields the checkout form shows
 * (silver_thankyou_visible_fields()). Everywhere else (My account > Orders)
 * WooCommerce's own template is loaded unchanged.
 *
 * @see     https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 8.7.0
 * @silver-version 3.20.9
 *
 * @var WC_Order $order
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'silver_thankyou_printing' ) || ! silver_thankyou_printing() ) {
	include WC()->plugin_path() . '/templates/order/order-details-customer.php';
	return;
}

$silver_customers = array(
	'billing' => array(
		'title'   => __( 'Customer information', 'silver' ),
		'name'    => $order->get_formatted_billing_full_name(),
		'company' => $order->get_billing_company(),
		'phone'   => $order->get_billing_phone(),
		'email'   => $order->get_billing_email(),
		'address' => silver_thankyou_formatted_address( $order, 'billing' ),
	),
);

if ( silver_thankyou_ships_elsewhere( $order ) ) {
	$silver_customers['shipping'] = array(
		'title'   => __( 'Recipient information', 'silver' ),
		'name'    => $order->get_formatted_shipping_full_name(),
		'company' => $order->get_shipping_company(),
		'phone'   => $order->get_shipping_phone(),
		'email'   => '',
		'address' => silver_thankyou_formatted_address( $order, 'shipping' ),
	);
}

$silver_rows = array(
	'name'    => __( 'Full name', 'silver' ),
	'company' => __( 'Company name', 'woocommerce' ),
	'phone'   => __( 'Phone', 'woocommerce' ),
	'email'   => __( 'Email address', 'woocommerce' ),
	'address' => __( 'Address', 'woocommerce' ),
);

$silver_icons = array(
	'name'    => 'user',
	'company' => 'building',
	'phone'   => 'phone',
	'email'   => 'mail',
	'address' => 'pin',
);

// Only the fields the checkout form asks for (the address keeps only its shown parts).
$silver_field_of_row = array(
	'name'    => 'first_name',
	'company' => 'company',
	'phone'   => 'phone',
	'email'   => 'email',
);
foreach ( $silver_customers as $silver_type => $silver_customer ) {
	$silver_visible = silver_thankyou_visible_fields( $silver_type );
	if ( null === $silver_visible ) {
		continue;
	}
	foreach ( $silver_field_of_row as $silver_row => $silver_field ) {
		if ( ! in_array( $silver_field, $silver_visible, true ) ) {
			$silver_customers[ $silver_type ][ $silver_row ] = '';
		}
	}
}
?>
<section class="woocommerce-customer-details silver-thankyou__customers">

	<?php foreach ( $silver_customers as $silver_type => $silver_customer ) : ?>
		<div class="silver-thankyou__customer silver-thankyou__customer--<?php echo esc_attr( $silver_type ); ?>">
			<h2 class="woocommerce-column__title"><?php echo esc_html( $silver_customer['title'] ); ?></h2>

			<dl class="silver-thankyou__fields">
				<?php foreach ( $silver_rows as $silver_key => $silver_label ) : ?>
					<?php if ( '' !== trim( (string) $silver_customer[ $silver_key ] ) ) : ?>
						<div class="silver-thankyou__field silver-thankyou__field--<?php echo esc_attr( $silver_key ); ?>">
							<?php // The icon shows what the value is; the label stays for screen readers. ?>
							<dt class="screen-reader-text"><?php echo esc_html( $silver_label ); ?></dt>
							<dd>
								<span class="silver-thankyou__field-icon"><?php echo silver_thankyou_icon( $silver_icons[ $silver_key ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme icon markup (get_silver_icon). ?></span>
								<span class="silver-thankyou__field-value"><?php echo esc_html( $silver_customer[ $silver_key ] ); ?></span>
							</dd>
						</div>
					<?php endif; ?>
				<?php endforeach; ?>
			</dl>

			<?php
			/** This action is documented in woocommerce/templates/order/order-details-customer.php. */
			do_action( 'woocommerce_order_details_after_customer_address', $silver_type, $order );
			?>
		</div>
	<?php endforeach; ?>

	<?php do_action( 'woocommerce_order_details_after_customer_details', $order ); ?>

</section>
