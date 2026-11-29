<?php
/**
 * Checkout fields: order, visibility, label, required and width (per screen)
 * of every billing / shipping field.
 *
 * Options: Customizer > WooCommerce > Checkout
 * (control silver-checkout-fields, inc/admin/customizer/customizer-checkout-fields-control.php):
 * - `checkout_fields_layout`: billing fields (and order notes).
 * - `checkout_fields_shipping_custom` + `checkout_fields_shipping_layout`:
 *   the fields of "Ship to a different address"; when off they follow the
 *   billing settings.
 * - `checkout_fields_full_name`: one "Full name" field (first name) instead
 *   of first + last name, in both forms.
 *
 * Settings of a group:
 * - Empty value: WooCommerce fields as they are (each country keeps its own
 *   order, labels and required fields).
 * - Saved value: one order for every country. Per field:
 *   - hidden: removed from the form (so no longer required);
 *   - label: replaces WooCommerce's label, for every country;
 *   - required: forced on or off for every country, or WooCommerce's
 *     (country) rule when not set; a field the country hides is never required;
 *   - columns of 12 on 4 screens: desktop (>= 1200px), tablet landscape
 *     (850-1199px), tablet (550-849px), mobile (< 550px). Classes
 *     silver-col-N / -tl-N / -t-N / -m-N, grid in silver-modern.css.
 *   The settings also apply to the address forms of My account.
 *
 * Settings are applied per group (woocommerce_billing_fields /
 * woocommerce_shipping_fields). WooCommerce's address-i18n.js applies the
 * country locale again when the country changes, the same for both forms:
 * silver-checkout-fields.js puts each form's order, labels and required
 * fields back afterwards.
 *
 * Order notes always sit in the billing fields (last by default): the
 * "Additional information" block is not printed.
 *
 * @package Silver\WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fields of a group, in WooCommerce's default order: key => label.
 * Address keys have no prefix (billing_ / shipping_).
 *
 * @param string $group billing|shipping.
 * @return array
 */
function silver_checkout_fields_choices( $group = 'billing' ) {
	$choices = array(
		'first_name'     => __( 'First name', 'woocommerce' ),
		'last_name'      => __( 'Last name', 'woocommerce' ),
		'company'        => __( 'Company name', 'woocommerce' ),
		'country'        => __( 'Country / Region', 'woocommerce' ),
		'address_1'      => __( 'Street address', 'woocommerce' ),
		'address_2'      => __( 'Apartment, suite, unit, etc.', 'woocommerce' ),
		'city'           => __( 'Town / City', 'woocommerce' ),
		'state'          => __( 'State / County', 'woocommerce' ),
		'postcode'       => __( 'Postcode / ZIP', 'woocommerce' ),
		'phone'          => __( 'Phone', 'woocommerce' ),
		'email'          => __( 'Email address', 'woocommerce' ),
		'order_comments' => __( 'Order notes', 'woocommerce' ),
	);

	if ( 'shipping' === $group ) {
		unset( $choices['email'], $choices['order_comments'] );
	}

	return $choices;
}

/**
 * Screens of the widths: key => label. Desktop first; each smaller screen
 * takes the width of the bigger one when it has none (0), except mobile,
 * which is automatic then (see silver_checkout_fields_layout()).
 *
 * @return array
 */
function silver_checkout_fields_screens() {
	return array(
		'd'  => __( 'Desktop', 'silver' ),
		'tl' => __( 'Tablet ngang', 'silver' ),
		't'  => __( 'Tablet', 'silver' ),
		'm'  => __( 'Mobile', 'silver' ),
	);
}

/**
 * The only country of a group, or '' when customers can choose: billing
 * follows "Selling location(s)", shipping "Shipping location(s)"
 * (WooCommerce > Settings > General).
 *
 * @param string $group billing|shipping.
 * @return string Country code or ''.
 */
function silver_checkout_fields_single_country( $group = 'billing' ) {
	if ( ! function_exists( 'WC' ) || ! WC()->countries ) {
		return '';
	}

	$countries = 'shipping' === $group ? WC()->countries->get_shipping_countries() : WC()->countries->get_allowed_countries();

	return 1 === count( $countries ) ? (string) key( $countries ) : '';
}

/**
 * Fields that cannot be hidden: the country, unless the group has a single
 * country (WooCommerce prints a one-option select, still sent when hidden; the row
 * is only hidden from view, see silver_checkout_fields_group_layout()).
 *
 * @param string $group billing|shipping.
 * @return array Keys.
 */
function silver_checkout_fields_locked( $group = 'billing' ) {
	return silver_checkout_fields_single_country( $group ) ? array() : array( 'country' );
}

/**
 * Fields that cannot be made optional: the country decides shipping, taxes
 * and which address fields a customer must fill in.
 *
 * @return array Keys.
 */
function silver_checkout_fields_required_locked() {
	return array( 'country' );
}

/**
 * Desktop width of each field before the option is saved (the theme puts the
 * street address and the apartment on one line, structure-wc-checkout.php).
 *
 * @return array Key => columns of 12.
 */
function silver_checkout_fields_default_widths() {
	return array(
		'first_name' => 6,
		'last_name'  => 6,
		'address_1'  => 6,
		'address_2'  => 6,
	);
}

/**
 * Sanitizes WooCommerce's "Shipping destination" option when it is edited in
 * Customizer > Checkout ("Giao tới địa chỉ khác").
 *
 * @param string $value shipping|billing|billing_only.
 * @return string
 */
function silver_sanitize_ship_to_destination( $value ) {
	return in_array( $value, array( 'shipping', 'billing', 'billing_only' ), true ) ? $value : 'billing';
}

/**
 * Customizer: shipping is on (WooCommerce > Settings > General > Shipping
 * location(s) is not "Disable shipping"), so the checkout can ask for a
 * shipping address.
 *
 * @return bool
 */
function silver_checkout_shipping_enabled() {
	return function_exists( 'wc_shipping_enabled' ) && wc_shipping_enabled();
}

/**
 * Customizer: the checkout shows "Ship to a different address?" (shipping on,
 * destination not forced to the billing address).
 *
 * @return bool
 */
function silver_checkout_shipping_address_enabled() {
	return silver_checkout_shipping_enabled() && 'billing_only' !== get_option( 'woocommerce_ship_to_destination' );
}

/**
 * Customizer: the shipping fields have their own settings.
 *
 * @return bool
 */
function silver_checkout_shipping_fields_custom_enabled() {
	return silver_checkout_shipping_address_enabled() && get_theme_mod( 'checkout_fields_shipping_custom', 0 );
}

/**
 * Whether the first and last name are one "Full name" field.
 *
 * @return bool
 */
function silver_checkout_fields_full_name() {
	return (bool) get_theme_mod( 'checkout_fields_full_name', 0 );
}

/**
 * Saved value as a clean JSON list, or '' for the WooCommerce default.
 * Also the sanitize callback of the settings (the shipping fields are a
 * subset of the billing ones).
 *
 * Row: {"k":"first_name","w":{"d":6,"tl":0,"t":0,"m":0},"h":1,"l":"Họ tên","r":"yes"}
 * ("h", "l" and "r" only when set; a number as "w" is the desktop width).
 *
 * @param mixed $value JSON string or array.
 * @return string
 */
function silver_sanitize_checkout_fields_layout( $value ) {
	$rows = is_string( $value ) ? json_decode( wp_unslash( $value ), true ) : $value;

	if ( ! is_array( $rows ) || ! $rows ) {
		return '';
	}

	$choices = silver_checkout_fields_choices( 'billing' );
	$locked  = silver_checkout_fields_required_locked();
	$clean   = array();
	$seen    = array();

	foreach ( $rows as $row ) {
		$key = is_array( $row ) && isset( $row['k'] ) ? sanitize_key( $row['k'] ) : '';

		if ( ! isset( $choices[ $key ] ) || isset( $seen[ $key ] ) ) {
			continue;
		}
		$seen[ $key ] = true;

		$w     = isset( $row['w'] ) ? $row['w'] : 12;
		$w     = is_array( $w ) ? $w : array( 'd' => $w );
		$width = array();
		foreach ( array_keys( silver_checkout_fields_screens() ) as $screen ) {
			$columns          = isset( $w[ $screen ] ) ? absint( $w[ $screen ] ) : 0;
			$width[ $screen ] = $columns <= 12 ? $columns : 0;
		}
		if ( ! $width['d'] ) {
			$width['d'] = 12;
		}

		$item = array(
			'k' => $key,
			'w' => $width,
		);

		$is_locked = in_array( $key, $locked, true );

		// The country keeps its "hidden" choice; it only applies while the store has a single country.
		if ( ! empty( $row['h'] ) ) {
			$item['h'] = 1;
		}

		$label = isset( $row['l'] ) && is_string( $row['l'] ) ? trim( sanitize_text_field( $row['l'] ) ) : '';
		if ( '' !== $label ) {
			$item['l'] = function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 100 ) : substr( $label, 0, 100 );
		}

		if ( isset( $row['r'] ) && in_array( $row['r'], array( 'yes', 'no' ), true ) && ! $is_locked ) {
			$item['r'] = $row['r'];
		}

		$clean[] = $item;
	}

	return $clean ? wp_json_encode( $clean ) : '';
}

/**
 * Setting that holds the settings of a group.
 *
 * @param string $group billing|shipping.
 * @return string
 */
function silver_checkout_fields_setting( $group ) {
	if ( 'shipping' === $group && get_theme_mod( 'checkout_fields_shipping_custom', 0 ) ) {
		return 'checkout_fields_shipping_layout';
	}
	return 'checkout_fields_layout';
}

/**
 * Settings of each field of a group.
 *
 * @param string $group billing|shipping.
 * @return array Key => array(
 *                   'priority' => int,
 *                   'hidden'   => bool,
 *                   'label'    => string ('' = WooCommerce's),
 *                   'required' => null|bool (null = WooCommerce's),
 *                   'width'    => array( 'd' => int, 'tl' => int, 't' => int, 'm' => int ) (0 = as the bigger screen),
 *               ); empty when the group has no saved settings (WooCommerce default).
 */
function silver_checkout_fields_layout( $group = 'billing' ) {
	static $cache = array();

	$group = 'shipping' === $group ? 'shipping' : 'billing';
	$raw   = get_theme_mod( silver_checkout_fields_setting( $group ), '' );
	$raw   = is_string( $raw ) ? $raw : wp_json_encode( $raw );
	$id    = $group . '|' . $raw;

	if ( isset( $cache[ $id ] ) ) {
		return $cache[ $id ];
	}

	$value   = silver_sanitize_checkout_fields_layout( $raw );
	$choices = silver_checkout_fields_choices( $group );
	$layout  = array();

	if ( ! $value ) {
		$cache[ $id ] = $layout;
		return $layout;
	}

	$rows     = array_values( array_filter( json_decode( $value, true ), function ( $row ) use ( $choices ) {
		return isset( $choices[ $row['k'] ] );
	} ) );
	$seen     = wp_list_pluck( $rows, 'k' );
	$defaults = silver_checkout_fields_default_widths();

	// Fields not in the saved list (added to the option later) go last.
	foreach ( array_keys( $choices ) as $key ) {
		if ( ! in_array( $key, $seen, true ) ) {
			$rows[] = array(
				'k' => $key,
				'w' => array( 'd' => isset( $defaults[ $key ] ) ? $defaults[ $key ] : 12, 'tl' => 0, 't' => 0, 'm' => 0 ),
			);
		}
	}

	$locked   = silver_checkout_fields_locked( $group );
	$priority = 0;
	foreach ( $rows as $row ) {
		$priority += 10;
		$width     = $row['w'];

		// Mobile "automatic": a half for fields of half the form or less, else the full row.
		if ( ! $width['m'] ) {
			$above      = $width['t'] ? $width['t'] : ( $width['tl'] ? $width['tl'] : $width['d'] );
			$width['m'] = $above <= 6 ? 6 : 12;
		}

		$layout[ $row['k'] ] = array(
			'priority' => $priority,
			'hidden'   => ! empty( $row['h'] ) && ! in_array( $row['k'], $locked, true ),
			'label'    => isset( $row['l'] ) ? $row['l'] : '',
			'required' => isset( $row['r'] ) ? 'yes' === $row['r'] : null,
			'width'    => $width,
		);
	}

	$cache[ $id ] = $layout;

	return $layout;
}

/**
 * Applies the settings of a field: priority, width classes (instead of
 * WooCommerce's form-row-first / -last / -wide), label and required.
 *
 * @param array $field Field args.
 * @param array $conf  Settings from silver_checkout_fields_layout().
 * @return array
 */
function silver_checkout_field_apply_layout( $field, $conf ) {
	$classes = isset( $field['class'] ) ? (array) $field['class'] : array();
	$classes = array_diff( $classes, array( 'form-row-first', 'form-row-last', 'form-row-wide' ) );
	$classes = preg_grep( '/^silver-col(-(tl|t|m))?(-\d+)?$/', $classes, PREG_GREP_INVERT );

	$classes[] = 'silver-col';
	$classes[] = 'silver-col-' . $conf['width']['d'];
	foreach ( array( 'tl', 't', 'm' ) as $screen ) {
		if ( $conf['width'][ $screen ] ) {
			$classes[] = 'silver-col-' . $screen . '-' . $conf['width'][ $screen ];
		}
	}

	$field['class']    = array_values( $classes );
	$field['priority'] = $conf['priority'];

	if ( '' !== $conf['label'] ) {
		$field['label'] = $conf['label'];
		// Floating labels show the placeholder (structure-wc-checkout.php copies the label into it).
		if ( get_theme_mod( 'checkout_floating_labels', 0 ) ) {
			$field['placeholder'] = $conf['label'];
		}
	}

	if ( null !== $conf['required'] ) {
		$field['required'] = $conf['required'];
	}

	return $field;
}

/**
 * Full name: the first name field holds the whole name (label "Full name",
 * browser autofill "name"), the last name field is removed. Orders, emails
 * and the admin show "first last", so the name reads as typed; the last
 * name stays empty.
 *
 * @param array  $fields Fields of the group (prefixed keys).
 * @param string $prefix billing_|shipping_.
 * @return array
 */
function silver_checkout_fields_apply_full_name( $fields, $prefix ) {
	if ( ! silver_checkout_fields_full_name() || ! isset( $fields[ $prefix . 'first_name' ] ) ) {
		return $fields;
	}

	unset( $fields[ $prefix . 'last_name' ] );

	$field                 = $fields[ $prefix . 'first_name' ];
	$field['label']        = __( 'Họ và tên', 'silver' );
	$field['autocomplete'] = preg_replace( '/\bgiven-name\b/', 'name', isset( $field['autocomplete'] ) ? $field['autocomplete'] : 'name' );
	if ( false === strpos( $field['autocomplete'], 'name' ) ) {
		$field['autocomplete'] = 'name';
	}
	if ( get_theme_mod( 'checkout_floating_labels', 0 ) ) {
		$field['placeholder'] = $field['label'];
	}

	$fields[ $prefix . 'first_name' ] = $field;

	return $fields;
}

/**
 * Billing / shipping fields (checkout and My account), after the country
 * locale: settings of the group, hidden fields removed (a removed field is
 * neither printed nor validated).
 *
 * @param array  $fields Fields of the group (prefixed keys).
 * @param string $group  billing|shipping.
 * @return array
 */
function silver_checkout_fields_group_layout( $fields, $group ) {
	$prefix = $group . '_';

	// Full name first: a custom label of the first name still wins.
	$fields = silver_checkout_fields_apply_full_name( $fields, $prefix );

	foreach ( silver_checkout_fields_layout( $group ) as $key => $conf ) {
		if ( ! isset( $fields[ $prefix . $key ] ) ) {
			continue;
		}
		if ( $conf['hidden'] && 'country' !== $key ) {
			unset( $fields[ $prefix . $key ] );
			continue;
		}

		$fields[ $prefix . $key ] = silver_checkout_field_apply_layout( $fields[ $prefix . $key ], $conf );

		// Hidden country (single country only): the row stays for its one-option
		// select, which still sends the country with the order; only the view hides it.
		if ( $conf['hidden'] ) {
			$fields[ $prefix . $key ]['class'][] = 'silver-field-hidden';
		}
	}

	return $fields;
}

/**
 * Billing fields.
 *
 * @param array $fields Billing fields.
 * @return array
 */
function silver_checkout_fields_billing( $fields ) {
	return silver_checkout_fields_group_layout( $fields, 'billing' );
}
add_filter( 'woocommerce_billing_fields', 'silver_checkout_fields_billing', 20 );

/**
 * Shipping fields.
 *
 * @param array $fields Shipping fields.
 * @return array
 */
function silver_checkout_fields_shipping( $fields ) {
	return silver_checkout_fields_group_layout( $fields, 'shipping' );
}
add_filter( 'woocommerce_shipping_fields', 'silver_checkout_fields_shipping', 20 );

/**
 * Order notes in the billing fields. WooCommerce reads the note from the
 * posted data by its key (order_comments), whatever its group; with the
 * "order" group empty, form-shipping.php no longer prints the "Additional
 * information" title. WooCommerce only adds the field when order notes are
 * on (WooCommerce > Settings > Checkout).
 *
 * @param array $fields Checkout fields by group.
 * @return array
 */
function silver_checkout_fields_move_order_notes( $fields ) {
	if ( ! isset( $fields['order']['order_comments'], $fields['billing'] ) ) {
		return $fields;
	}

	$notes  = $fields['order']['order_comments'];
	$layout = silver_checkout_fields_layout( 'billing' );

	unset( $fields['order']['order_comments'] );

	if ( ! empty( $layout['order_comments']['hidden'] ) ) {
		return $fields;
	}

	$notes['class'] = array_values( array_diff( (array) ( isset( $notes['class'] ) ? $notes['class'] : array() ), array( 'form-row-first', 'form-row-last' ) ) );

	if ( isset( $layout['order_comments'] ) ) {
		$notes = silver_checkout_field_apply_layout( $notes, $layout['order_comments'] );
	} else {
		$notes['class'][]  = 'form-row-wide';
		$notes['priority'] = 120; // After the email (110).
	}

	$fields['billing']['order_comments'] = $notes;

	return $fields;
}
add_filter( 'woocommerce_checkout_fields', 'silver_checkout_fields_move_order_notes', 20 );

/**
 * Body classes of the 12 column grid, per group with saved settings:
 * silver-fields-grid-billing / silver-fields-grid-shipping.
 *
 * @param array $classes Body classes.
 * @return array
 */
function silver_checkout_fields_body_class( $classes ) {
	foreach ( array( 'billing', 'shipping' ) as $group ) {
		if ( silver_checkout_fields_layout( $group ) ) {
			$classes[] = 'silver-fields-grid-' . $group;
		}
	}
	return $classes;
}
add_filter( 'body_class', 'silver_checkout_fields_body_class' );

/**
 * Settings sent to silver-checkout-fields.js: per group, field key =>
 * priority, label and required (null = the country's rule).
 *
 * @return array
 */
function silver_checkout_fields_script_data() {
	$data = array();

	foreach ( array( 'billing', 'shipping' ) as $group ) {
		$data[ $group ] = array();
		foreach ( silver_checkout_fields_layout( $group ) as $key => $conf ) {
			if ( $conf['hidden'] || 'order_comments' === $key ) {
				continue;
			}
			$data[ $group ][ $key ] = array(
				'priority' => $conf['priority'],
				'label'    => '' !== $conf['label'] ? $conf['label'] : null,
				'required' => $conf['required'],
			);
		}
		// Full name: its label must survive the country change too.
		if ( silver_checkout_fields_full_name() && empty( $data[ $group ]['first_name']['label'] ) ) {
			$data[ $group ]['first_name']['label'] = __( 'Họ và tên', 'silver' );
		}
	}

	return $data;
}

/**
 * Script that puts each form's settings back after WooCommerce's
 * address-i18n.js (checkout and the address forms of My account).
 */
function silver_checkout_fields_script() {
	if ( ! function_exists( 'is_checkout' ) || ! ( is_checkout() || is_wc_endpoint_url( 'edit-address' ) ) || ! wp_script_is( 'wc-address-i18n', 'registered' ) ) {
		return;
	}
	if ( ! silver_checkout_fields_layout( 'billing' ) && ! silver_checkout_fields_layout( 'shipping' ) && ! silver_checkout_fields_full_name() ) {
		return;
	}

	wp_enqueue_script(
		'silver-checkout-fields',
		get_template_directory_uri() . '/inc/extensions/silver-checkout/silver-checkout-fields.js',
		array( 'jquery', 'wc-address-i18n' ),
		wp_get_theme( get_template() )->get( 'Version' ),
		true
	);
	wp_localize_script( 'silver-checkout-fields', 'silverCheckoutFields', silver_checkout_fields_script_data() );
}
add_action( 'wp_enqueue_scripts', 'silver_checkout_fields_script', 20 );
