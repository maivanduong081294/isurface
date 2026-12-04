<?php

function ux_payment_icons( $atts ) {
	extract( ux_builder_shortcode_atts( array(
		'_id'        => '',
		'link'       => '',
		'link_label' => '',
		'target'     => '',
		'rel'        => '',
		'icons'      => get_theme_mod( 'payment_icons', array( 'visa', 'paypal', 'stripe', 'mastercard', 'cashondelivery' ) ),
		'custom'     => get_theme_mod( 'payment_icons_custom' ),
		'class'      => '',
		'visibility' => '',
	), $atts ) );

	$classes   = array( 'payment-icons', 'inline-block' );
	$is_custom = ! empty( $custom );

	if ( $class ) $classes[] = $class;

	if ( $visibility ) $classes[] = $visibility;

	$classes = implode( ' ', $classes );

	$element_atts = array(
		'class'      => $classes,
		'role'       => $is_custom ? null : 'group',
		'aria-label' => $is_custom || $link ? null : esc_attr__( 'Payment icons', 'silver' ),
	);

	$link_atts = array(
		'href'       => esc_url( $link ),
		'target'     => esc_attr( $target ),
		'rel'        => esc_attr( $rel ),
		// Label, else "Payment icons" (custom image: its alt text names the link).
		'aria-label' => '' !== trim( $link_label ) ? esc_attr( trim( wp_strip_all_tags( $link_label ) ) ) : ( $is_custom ? null : esc_attr__( 'Payment icons', 'silver' ) ),
	);

	$link_start = $link ? '<a ' . silver_html_atts( $link_atts ) . '>' : '';
	$link_end   = $link ? '</a>' : '';

	// Get custom icons if set.
	if ( $is_custom ) {
		return do_shortcode( '<div' . ( $_id ? ' id="' . esc_attr( $_id ) . '"' : '' ) . ' class="' . esc_attr( $classes ) . '">' . $link_start . silver_get_image( $custom ) . $link_end . '</div>' );
	} elseif ( empty( $icons ) ) {
		return false;
	}

	if ( ! is_array( $icons ) ) {
		$icons = explode( ',', $icons );
	}

	$payment_icons = silver_get_payment_icons_list();
	$element_atts['id'] = $_id;

	ob_start();

	echo '<div ' . silver_html_atts( $element_atts ) . '>';
	echo $link_start; // phpcs:disable WordPress.Security.EscapeOutput
	foreach ( $icons as $key => $value ) {
		$icon_atts = array(
			'class' => 'payment-icon',
		);
		echo '<div ' . silver_html_atts( $icon_atts ) . '>';
		if ( array_key_exists( $value, $payment_icons ) ) {
			echo Silver_Icon::get_payment_icon( $value );
			echo '<span class="screen-reader-text">' . esc_html( $payment_icons[ $value ] ) . '</span>';
		}
		echo '</div>';
	}
	echo $link_end; // phpcs:disable WordPress.Security.EscapeOutput
	echo '</div>';

	$content = ob_get_contents();
	ob_end_clean();

	return $content;
}

add_shortcode( 'ux_payment_icons', 'ux_payment_icons' );
