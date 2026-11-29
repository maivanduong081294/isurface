<?php
/**
 * WooCommerce translations the site may lack.
 *
 * 1. Fallback language pack: languages/woocommerce/woocommerce-{locale}.l10n.php
 *    (the wordpress.org pack, Vietnamese for WooCommerce 11.3.1), loaded only
 *    while WooCommerce's own pack is not installed (wp-content/languages/plugins,
 *    Dashboard > Updates > Update translations), which then takes over.
 * 2. Strings the wordpress.org pack does not translate yet
 *    (silver_wc_missing_translations()).
 * 3. Texts WooCommerce stores in the database in the language of the site
 *    when they were first saved (payment gateway titles and descriptions,
 *    shipping method names): translated when they still are WooCommerce's
 *    English default; a text edited in WooCommerce > Settings stays as typed.
 *
 * @package Silver\WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads the theme's copy of the WooCommerce pack when the site has none.
 */
function silver_wc_load_fallback_translations() {
	$locale = determine_locale();

	if ( 'en_US' === $locale ) {
		return;
	}

	$installed = WP_LANG_DIR . '/plugins/woocommerce-' . $locale;
	if ( is_readable( $installed . '.mo' ) || is_readable( $installed . '.l10n.php' ) ) {
		return;
	}

	// load_textdomain() reads the .l10n.php file next to the given .mo path.
	$fallback = get_template_directory() . '/languages/woocommerce/woocommerce-' . $locale . '.mo';
	if ( is_readable( substr_replace( $fallback, '.l10n.php', -3 ) ) || is_readable( $fallback ) ) {
		load_textdomain( 'woocommerce', $fallback, $locale );
	}
}
add_action( 'after_setup_theme', 'silver_wc_load_fallback_translations', 1 );

/**
 * Strings missing from the wordpress.org pack, per locale:
 * context ('' for none) => original => translation.
 *
 * @return array
 */
function silver_wc_missing_translations() {
	static $map = null;

	if ( null === $map ) {
		$all = array(
			'vi' => array(
				''                  => array(
					'Check payments' => 'Thanh toán bằng séc',
				),
				'shipping packages'              => array(
					'Shipment'    => 'Vận chuyển',
					'Shipment %d' => 'Vận chuyển %d',
				),
				'Product quantity input tooltip' => array(
					'Qty' => 'Số lượng',
				),
				// Plurals (singular => translation), see silver_wc_ngettext().
				'plural'                         => array(
					'Showing all %d result' => 'Hiển thị tất cả %d kết quả',
				),
			),
		);

		$lang = strtok( determine_locale(), '_' );
		$map  = isset( $all[ $lang ] ) ? $all[ $lang ] : array();
	}

	return $map;
}

/**
 * Fills a string the pack leaves untranslated.
 *
 * @param string $translation Translated text (the original when missing).
 * @param string $text        Original text.
 * @return string
 */
function silver_wc_gettext( $translation, $text ) {
	$map = silver_wc_missing_translations();

	if ( $translation === $text && isset( $map[''][ $text ] ) ) {
		return $map[''][ $text ];
	}

	return $translation;
}
add_filter( 'gettext_woocommerce', 'silver_wc_gettext', 10, 2 );

/**
 * Fills a string with context the pack leaves untranslated.
 *
 * @param string $translation Translated text (the original when missing).
 * @param string $text        Original text.
 * @param string $context     Context.
 * @return string
 */
function silver_wc_gettext_with_context( $translation, $text, $context ) {
	$map = silver_wc_missing_translations();

	if ( $translation === $text && isset( $map[ $context ][ $text ] ) ) {
		return $map[ $context ][ $text ];
	}

	return $translation;
}
add_filter( 'gettext_with_context_woocommerce', 'silver_wc_gettext_with_context', 10, 3 );

/**
 * Fills a plural string the pack leaves untranslated (Vietnamese has one
 * plural form, so the translation serves every number).
 *
 * @param string $translation Translated text (an original when missing).
 * @param string $single      Singular original.
 * @param string $plural      Plural original.
 * @return string
 */
function silver_wc_ngettext( $translation, $single, $plural ) {
	$map = silver_wc_missing_translations();

	if ( ( $translation === $single || $translation === $plural ) && isset( $map['plural'][ $single ] ) ) {
		return $map['plural'][ $single ];
	}

	return $translation;
}
add_filter( 'ngettext_woocommerce', 'silver_wc_ngettext', 10, 3 );

/**
 * Translates a text WooCommerce stored in the database, when it is still one
 * of its own English strings (a custom text does not match and stays).
 *
 * @param string $text Stored text.
 * @return string
 */
function silver_wc_translate_stored( $text ) {
	if ( ! is_string( $text ) || '' === $text ) {
		return $text;
	}

	// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- stored WooCommerce default.
	return __( $text, 'woocommerce' );
}

/**
 * Payment gateway title (checkout, order, emails).
 *
 * @param string $title Gateway title.
 * @return string
 */
function silver_wc_gateway_title( $title ) {
	return silver_wc_translate_stored( $title );
}
add_filter( 'woocommerce_gateway_title', 'silver_wc_gateway_title' );

/**
 * Payment gateway description (checkout).
 *
 * @param string $description Gateway description.
 * @return string
 */
function silver_wc_gateway_description( $description ) {
	return silver_wc_translate_stored( $description );
}
add_filter( 'woocommerce_gateway_description', 'silver_wc_gateway_description' );

/**
 * Privacy policy notes (checkout, registration): stored with "[privacy_policy]"
 * in place of the "%s" of WooCommerce's string.
 *
 * @param string $text Note.
 * @param string $type checkout|registration.
 * @return string
 */
function silver_wc_privacy_policy_text( $text, $type ) {
	$defaults = array(
		'checkout'     => 'Your personal data will be used to process your order, support your experience throughout this website, and for other purposes described in our %s.',
		'registration' => 'Your personal data will be used to support your experience throughout this website, to manage access to your account, and for other purposes described in our %s.',
	);

	if ( isset( $defaults[ $type ] ) && trim( $text ) === sprintf( $defaults[ $type ], '[privacy_policy]' ) ) {
		// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- WooCommerce's own strings above.
		return sprintf( __( $defaults[ $type ], 'woocommerce' ), '[privacy_policy]' );
	}

	return $text;
}
add_filter( 'woocommerce_get_privacy_policy_text', 'silver_wc_privacy_policy_text', 10, 2 );

/**
 * Cart fragments (mini cart, header cart) are kept in the browser's
 * sessionStorage and only rebuilt when the cart changes: after a language
 * or theme change a visitor would still see the old HTML (untranslated
 * "Subtotal:", "Checkout"). The storage name now carries the language and
 * the theme version, so they are rebuilt once after either changes.
 *
 * @param string $name Fragment storage name.
 * @return string
 */
function silver_wc_cart_fragment_name( $name ) {
	return $name . '_' . substr( md5( determine_locale() . '|' . wp_get_theme( get_template() )->get( 'Version' ) ), 0, 8 );
}
add_filter( 'woocommerce_cart_fragment_name', 'silver_wc_cart_fragment_name' );

/**
 * Shipping method name of a rate ("Flat rate", "Free shipping", "Local pickup").
 *
 * @param string $label Rate label.
 * @return string
 */
function silver_wc_shipping_rate_label( $label ) {
	return silver_wc_translate_stored( $label );
}
add_filter( 'woocommerce_shipping_rate_label', 'silver_wc_shipping_rate_label' );
