<?php
/**
 * Thankyou page
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/checkout/thankyou.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * Silver: one centered card (styles: "Order received" in silver-modern.css):
 * a success head (icon, the order received message, the next step for the
 * order status), the order overview as tiles, then the payment instructions,
 * order details and customer details printed by WooCommerce's hooks, and the
 * actions (continue shopping, view order).
 *
 * @see              https://woocommerce.com/document/template-structure/
 * @package          WooCommerce\Templates
 * @version          11.2.0
 * @silver-version 3.20.9
 *
 * @var WC_Order $order
 */

defined( 'ABSPATH' ) || exit;
?>

<div class="woocommerce-order silver-thankyou">

	<?php
	if ( $order ) :

		do_action( 'woocommerce_before_thankyou', $order->get_id() );
		?>

		<?php if ( $order->has_status( 'failed' ) ) : ?>

			<?php
			$default_order_failed_text = esc_html__( 'Unfortunately your order cannot be processed as the originating bank/merchant has declined your transaction. Please attempt your purchase again.', 'woocommerce' );

			/**
			 * Filters the message shown when an order has failed.
			 *
			 * @param string   $message The failed order message.
			 * @param WC_Order $order   The failed order.
			 *
			 * @since 11.2.0
			 */
			$order_failed_text = apply_filters( 'woocommerce_thankyou_order_failed_text', $default_order_failed_text, $order );
			$order_failed_text = is_string( $order_failed_text ) ? $order_failed_text : $default_order_failed_text;
			?>

			<div class="silver-thankyou__head silver-thankyou__head--failed">
				<span class="silver-thankyou__icon" aria-hidden="true">
					<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
				</span>
				<p class="woocommerce-notice woocommerce-notice--error woocommerce-thankyou-order-failed"><?php echo wp_kses_post( $order_failed_text ); ?></p>
			</div>

			<p class="woocommerce-notice woocommerce-notice--error woocommerce-thankyou-order-failed-actions silver-thankyou__actions">
				<a href="<?php echo esc_url( $order->get_checkout_payment_url() ); ?>" class="button primary pay"><?php esc_html_e( 'Pay', 'woocommerce' ); ?></a>
				<?php if ( is_user_logged_in() ) : ?>
					<a href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>" class="button is-outline pay"><?php esc_html_e( 'My account', 'woocommerce' ); ?></a>
				<?php endif; ?>
			</p>

		<?php else : ?>

			<div class="silver-thankyou__head">
				<span class="silver-thankyou__icon" aria-hidden="true">
					<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
				</span>
				<div class="silver-thankyou__intro">
					<?php wc_get_template( 'checkout/order-received.php', array( 'order' => $order ) ); ?>
					<?php
					$silver_next_step = function_exists( 'silver_thankyou_next_step_text' ) ? silver_thankyou_next_step_text( $order ) : '';
					if ( $silver_next_step ) :
						?>
						<p class="silver-thankyou__next"><?php echo wp_kses_post( $silver_next_step ); ?></p>
					<?php endif; ?>
				</div>
			</div>

			<ul class="woocommerce-order-overview woocommerce-thankyou-order-details order_details silver-thankyou__overview">

				<li class="woocommerce-order-overview__order order">
					<span class="silver-thankyou__label"><?php esc_html_e( 'Order code', 'silver' ); ?></span>
					<?php $silver_order_number = (string) $order->get_order_number(); ?>
					<strong><?php echo esc_html( 0 === strpos( $silver_order_number, '#' ) ? $silver_order_number : '#' . $silver_order_number ); ?></strong>
				</li>

				<li class="woocommerce-order-overview__date date">
					<span class="silver-thankyou__label"><?php esc_html_e( 'Date', 'woocommerce' ); ?></span>
					<strong><?php echo wc_format_datetime( $order->get_date_created() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></strong>
				</li>

				<li class="woocommerce-order-overview__total total">
					<span class="silver-thankyou__label"><?php esc_html_e( 'Total', 'woocommerce' ); ?></span>
					<strong><?php echo $order->get_formatted_order_total(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></strong>
				</li>

				<?php if ( $order->get_payment_method_title() ) : ?>
					<li class="woocommerce-order-overview__payment-method method">
						<span class="silver-thankyou__label"><?php esc_html_e( 'Payment method', 'woocommerce' ); ?></span>
						<strong><?php echo wp_kses_post( $order->get_payment_method_title() ); ?></strong>
					</li>
				<?php endif; ?>

			</ul>

		<?php endif; ?>

		<div class="silver-thankyou__body">
			<?php do_action( 'woocommerce_thankyou_' . $order->get_payment_method(), $order->get_id() ); ?>
			<?php do_action( 'woocommerce_thankyou', $order->get_id() ); ?>
		</div>

		<?php if ( ! $order->has_status( 'failed' ) ) : ?>
			<?php
			// One primary action: "View order" for the signed-in owner, else "Continue shopping".
			$silver_can_view = is_user_logged_in() && $order->get_user_id() === get_current_user_id();
			$silver_shop_url = apply_filters( 'woocommerce_return_to_shop_redirect', wc_get_page_permalink( 'shop' ) );
			?>
			<div class="silver-thankyou__actions">
				<?php if ( $silver_can_view ) : ?>
					<a class="button primary" href="<?php echo esc_url( $order->get_view_order_url() ); ?>"><?php esc_html_e( 'View order', 'woocommerce' ); ?></a>
					<a class="button primary is-outline" href="<?php echo esc_url( $silver_shop_url ); ?>"><?php esc_html_e( 'Continue shopping', 'silver' ); ?></a>
				<?php else : ?>
					<a class="button primary" href="<?php echo esc_url( $silver_shop_url ); ?>"><?php esc_html_e( 'Continue shopping', 'silver' ); ?></a>
				<?php endif; ?>
			</div>

			<?php
			$silver_support_url  = function_exists( 'silver_thankyou_support_url' ) ? silver_thankyou_support_url() : '';
			/* translators: %s: site name */
			$silver_support_text = sprintf( __( 'Contact %s', 'silver' ), get_bloginfo( 'name' ) );
			?>
			<p class="silver-thankyou__support">
				<?php echo silver_thankyou_icon( 'headset' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme icon markup (get_silver_icon). ?>
				<span>
					<?php esc_html_e( 'Need help with your order?', 'silver' ); ?>
					<?php if ( $silver_support_url ) : ?>
						<a href="<?php echo esc_url( $silver_support_url, array( 'http', 'https', 'mailto', 'tel' ) ); ?>"><?php echo esc_html( $silver_support_text ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $silver_support_text ); ?>
					<?php endif; ?>
				</span>
			</p>
		<?php endif; ?>

	<?php else : ?>

		<?php wc_get_template( 'checkout/order-received.php', array( 'order' => false ) ); ?>

	<?php endif; ?>

</div>
