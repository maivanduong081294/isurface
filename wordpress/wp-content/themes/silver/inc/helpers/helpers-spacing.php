<?php
/**
 * Khoảng cách (margin / padding): one group for every UX Builder element
 * (inc/builder/option-normalize.php), printed here for all of them.
 *
 * Value: "top right bottom left", per screen (margin, margin__md...). A side
 * left empty ("-") keeps the theme value (or the one of a smaller screen).
 * Old one-value fields keep their meaning (silver_spacing_map() "legacy").
 *
 * The builder preview prints it with assets/js/builder/custom/css-value.js.
 */

/**
 * Where and how each element prints the group.
 *
 * - tags:    builder elements (base tag, without _inner).
 * - targets: element part that gets the value (default: the element).
 * - legacy:  sides of an old one-value field ("30px" = top and bottom...).
 * - exclude: attributes with another meaning in the element (row "padding"
 *            is the padding of its columns), not in the group.
 *
 * @return array
 */
function silver_spacing_map() {
	static $map = null;
	if ( null === $map ) {
		$map = apply_filters( 'silver_spacing_map', array(
			'tags'    => array(
				'accordion', 'accordion-item', 'best_selling_products', 'block', 'blog_posts', 'bullet_item', 'button', 'col', 'col_grid',
				'divider', 'featured_box', 'featured_products', 'follow', 'gap', 'logo', 'map', 'message_box', 'page_header', 'post_author',
				'post_comments_count', 'post_content', 'post_created', 'post_excerpt', 'post_meta', 'post_share', 'post_terms', 'post_thumbnail', 'post_title',
				'product_item_add_to_cart', 'product_item_attrs', 'product_item_badge', 'product_item_price', 'product_item_rating', 'products',
				'recent_products', 'row', 'sale_products', 'scroll_to', 'search', 'section', 'share', 'tab', 'tabgroup', 'team_member',
				'term_count', 'term_description', 'term_meta', 'term_thumbnail', 'term_title', 'testimonial', 'text', 'text_box', 'title',
				'top_rated_products', 'ux_banner', 'ux_banner_grid', 'ux_breadcrumbs', 'ux_container', 'ux_content_post_type_posts',
				'ux_content_taxonomy_posts', 'ux_product_archive', 'ux_countdown', 'ux_counter', 'ux_gallery', 'ux_gutenberg', 'ux_hotspot', 'ux_html', 'ux_image',
				'ux_image_box', 'ux_instagram_feed', 'ux_lottie', 'ux_mega_menu', 'ux_mega_menu_item', 'ux_menu', 'ux_menu_link',
				'ux_menu_title', 'ux_nav', 'ux_pages', 'ux_payment_icons', 'ux_portfolio', 'ux_posts', 'ux_price_table',
				'ux_product_categories', 'ux_product_flip', 'ux_products', 'ux_products_list', 'ux_quick_cart', 'ux_readmore',
				'ux_shortcode', 'ux_sidebar', 'ux_slider', 'ux_stack', 'ux_stack_spacer', 'ux_terms', 'ux_toc', 'ux_video', 'ux_wp_menu',
				'video_button', 'woocommerce_cart', 'woocommerce_checkout',
			),
			'targets' => array(
				'button'       => array( 'padding' => '> .button' ),
				'col'          => array( 'padding' => '> .col-inner', 'margin' => '> .col-inner' ),
				'text_box'     => array( 'padding' => '.text-inner' ),
				'ux_container' => array( 'padding' => '> .ux-container-content' ),
				'ux_image'     => array( 'margin' => '.img-inner' ),
				'ux_lottie'    => array( 'padding' => '.ux-lottie__player', 'margin' => '.ux-lottie__player' ),
			),
			'legacy'  => array(
				'divider'     => array( 'margin' => array( 'top', 'bottom' ) ),
				'message_box' => array( 'padding' => array( 'top', 'bottom' ) ),
				'page_header' => array( 'margin' => array( 'bottom' ) ),
				'section'     => array( 'padding' => array( 'top', 'bottom' ), 'margin' => array( 'bottom' ) ),
				'ux_slider'   => array( 'margin' => array( 'bottom' ) ),
			),
			'exclude' => array(
				'row'            => array( 'padding' ),
				'ux_banner'      => array( 'padding' ),
				'ux_banner_grid' => array( 'padding' ),
				'logo'           => array( 'padding' ),
				'map'            => array( 'margin' ),
			),
		) );
	}
	return $map;
}

/**
 * Base tag of an element (col_inner, row_inner_1... = col, row).
 *
 * @param string $tag Shortcode tag.
 * @return string
 */
function silver_spacing_base_tag( $tag ) {
	return preg_replace( '/_inner(?:_\d+)?$/', '', (string) $tag );
}

/**
 * Attributes of the group in an element: margin, padding (or less).
 *
 * @param string $tag Shortcode tag.
 * @return string[]
 */
function silver_spacing_keys( $tag ) {
	$map  = silver_spacing_map();
	$base = silver_spacing_base_tag( $tag );
	if ( ! in_array( $base, $map['tags'], true ) ) {
		return array();
	}
	return array_values( array_diff( array( 'margin', 'padding' ), $map['exclude'][ $base ] ?? array() ) );
}

/**
 * One side: a length, "auto" or a CSS variable; '' when empty or not valid.
 *
 * @param string $value Side value.
 * @return string
 */
function silver_spacing_length( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value || '-' === $value ) {
		return '';
	}
	if ( preg_match( '/^-?(?:\d+(?:\.\d*)?|\.\d+)$/', $value ) ) {
		return ( 0.0 === (float) $value ? '0' : $value ) . 'px';
	}
	if ( preg_match( '/^-?(?:\d+(?:\.\d*)?|\.\d+)(?:px|em|rem|%|vh|vw|vmin|vmax|svh|dvh|ch|ex)$/i', $value )
		|| 'auto' === strtolower( $value )
		|| preg_match( '/^var\(--[\w-]+\)$/', $value ) ) {
		return $value;
	}
	return '';
}

/**
 * Sides of a value: CSS shorthand (1 to 4 values), "-" = empty side, one
 * value of an old field = its sides.
 *
 * @param string   $value  Value.
 * @param string[] $legacy Sides of a one-value old field.
 * @return array Side => length, only the set sides.
 */
function silver_spacing_sides( $value, $legacy = array() ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return array();
	}
	$tokens = preg_split( '/\s+/', $value );
	$count  = count( $tokens );
	if ( $count > 4 ) {
		return array();
	}
	if ( 1 === $count && $legacy ) {
		$sides = array_fill_keys( $legacy, $tokens[0] );
	} else {
		$t     = $tokens;
		$t     = 1 === $count ? array( $t[0], $t[0], $t[0], $t[0] ) : ( 2 === $count ? array( $t[0], $t[1], $t[0], $t[1] ) : ( 3 === $count ? array( $t[0], $t[1], $t[2], $t[1] ) : $t ) );
		$sides = array_combine( array( 'top', 'right', 'bottom', 'left' ), $t );
	}
	$out = array();
	foreach ( $sides as $side => $length ) {
		$length = silver_spacing_length( $length );
		if ( '' !== $length ) {
			$out[ $side ] = $length;
		}
	}
	return $out;
}

/**
 * The value in the 4-side form of the builder field ("-" = empty side).
 *
 * @param string   $value  Value.
 * @param string[] $legacy Sides of a one-value old field.
 * @return string
 */
function silver_spacing_field_value( $value, $legacy = array() ) {
	$sides = silver_spacing_sides( $value, $legacy );
	if ( ! $sides ) {
		return '';
	}
	$parts = array();
	foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
		$parts[] = $sides[ $side ] ?? '-';
	}
	return implode( ' ', $parts );
}

/**
 * Declarations of a value: "padding-top: 10px; padding-bottom: 10px".
 *
 * @param string   $value    Value.
 * @param string   $property margin or padding.
 * @param string[] $legacy   Sides of a one-value old field.
 * @return string
 */
function silver_spacing_css( $value, $property, $legacy = array() ) {
	$declarations = array();
	foreach ( silver_spacing_sides( $value, $legacy ) as $side => $length ) {
		$declarations[] = $property . '-' . $side . ': ' . $length;
	}
	return implode( '; ', $declarations );
}

/**
 * Whether the attributes set the group.
 *
 * @param array    $atts Shortcode attributes.
 * @param string[] $keys Attributes of the group.
 * @return bool
 */
function silver_spacing_has( $atts, $keys ) {
	foreach ( $atts as $name => $value ) {
		if ( preg_match( '/^(margin|padding)(?:__[a-z]+)?$/', (string) $name, $found )
			&& in_array( $found[1], $keys, true ) && '' !== trim( (string) $value ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Prints the group after the output, on its root element (its ID, else a new
 * one), else on a wrapper div when the output is not one element.
 *
 * @param string       $output Shortcode output.
 * @param string       $tag    Shortcode tag.
 * @param array|string $attr   Shortcode attributes.
 * @return string
 */
function silver_spacing_tag( $output, $tag, $attr ) {
	if ( ! is_array( $attr ) || ! is_string( $output ) || '' === trim( $output ) ) {
		return $output;
	}
	$keys = silver_spacing_keys( $tag );
	if ( ! $keys || ! silver_spacing_has( $attr, $keys ) ) {
		return $output;
	}
	// UX Builder: the preview prints it (css-value.js).
	if ( function_exists( 'ux_builder_is_active' ) && ux_builder_is_active() ) {
		return $output;
	}
	$root = function_exists( 'silver_shortcode_single_root' ) ? silver_shortcode_single_root( $output ) : null;
	$new  = $output;
	if ( $root && preg_match( '/\sid=(["\'])([^"\']+)\1/i', $root[2], $found ) ) {
		$id = $found[2];
	} elseif ( $root ) {
		$id  = 'silver-space-' . wp_rand();
		$new = substr_replace( $output, ' id="' . esc_attr( $id ) . '"', $root[0] + 1 + strlen( $root[1] ), 0 );
	} else {
		$id  = 'silver-space-' . wp_rand();
		$new = '<div id="' . esc_attr( $id ) . '" class="silver-space-wrap">' . $output . '</div>';
	}
	if ( ! preg_match( '/^[a-z_][\w-]*$/i', $id ) ) {
		return $output;
	}
	$map   = silver_spacing_map();
	$base  = silver_spacing_base_tag( $tag );
	$rules = array();
	foreach ( $keys as $key ) {
		$legacy        = $map['legacy'][ $base ][ $key ] ?? array();
		$rules[ $key ] = array(
			'selector' => $map['targets'][ $base ][ $key ] ?? '&',
			'callback' => static function ( $value ) use ( $key, $legacy ) {
				return silver_spacing_css( $value, $key, $legacy );
			},
		);
	}
	// The style may be collected for the page (silver_inline_style_tag()) and
	// come back empty: the ID is needed either way.
	return $new . silver_responsive_style_tag( $id, $attr, $rules );
}
// After Định vị (10, added first): it reuses its ID.
add_filter( 'do_shortcode_tag', 'silver_spacing_tag', 10, 3 );
