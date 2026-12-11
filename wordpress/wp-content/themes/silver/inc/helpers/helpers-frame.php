<?php
/**
 * Khung (border / rounded corners): one group for every UX Builder element
 * (inc/builder/option-normalize.php), printed here for all of them.
 *
 * Attributes, per screen: border ("top right bottom left" widths), border_style,
 * border_color, radius ("top-left top-right bottom-right bottom-left"). A side
 * or corner left empty ("-") keeps the theme value (or the one of a smaller
 * screen); empty border sides of the smallest screen are 0.
 *
 * The builder preview prints it with assets/js/builder/custom/css-value.js.
 */

/**
 * Where and how each element prints the group (tags: silver_spacing_map()).
 *
 * - targets: element part that gets the value (default: the element).
 * - exclude: attributes with another meaning in the element (the decorative
 *            border of Section / Col / Text box / Banner / Testimonial, the
 *            field radius and border color of Search).
 * - unset_zero: a value "0" of an old field = theme value.
 * - color:      border color without Màu viền.
 * - clip:       content clipped to the rounded corners.
 * - aliases:    old attributes of the same thing, moved to the group.
 *
 * @return array
 */
function silver_frame_map() {
	static $map = null;
	if ( null === $map ) {
		$decorative = array( 'border', 'border_style', 'border_color' );
		$map        = apply_filters( 'silver_frame_map', array(
			'targets'    => array(
				'button'         => array( 'border' => '> .button', 'border_style' => '> .button', 'border_color' => '> .button', 'radius' => '> .button' ),
				'col'            => array( 'radius' => '> .col-inner' ),
				'text_box'       => array( 'radius' => '.text-box-content' ),
				'ux_image'       => array( 'radius' => '&, .img-inner' ),
				'ux_price_table' => array( 'radius' => '> .pricing-table' ),
			),
			'exclude'    => array(
				'col'         => $decorative,
				'row'         => $decorative,
				'section'     => $decorative,
				'testimonial' => $decorative,
				'text_box'    => $decorative,
				'ux_banner'   => $decorative,
				'search'      => array( 'radius', 'border_color' ),
			),
			'unset_zero' => array(
				'ux_container' => array( 'radius' ),
				'featured_box' => array( 'radius' ),
				'ux_image_box' => array( 'radius' ),
			),
			// Border color without Màu viền ('' = the one of the element CSS).
			'color'      => array(
				'ux_image_box' => 'var(--sv-control-border, #ececec)',
			),
			// Content clipped to the rounded corners.
			// Post Thumbnail: the image (and its ratio frame) gets the corners.
			'clip'       => array( 'ux_image_box', 'post_thumbnail' ),
			// Old attributes of the same thing (the Hộp group of Icon Box and Image
			// Box): their values move to the group when the builder opens the content.
			'aliases'    => array(
				'featured_box' => array( 'box_padding' => 'padding', 'box_border' => 'border', 'box_border_style' => 'border_style', 'box_border_color' => 'border_color', 'box_radius' => 'radius' ),
				'ux_image_box' => array( 'box_padding' => 'padding', 'box_border' => 'border', 'box_border_style' => 'border_style', 'box_border_color' => 'border_color', 'box_radius' => 'radius' ),
			),
		) );
	}
	return $map;
}

/**
 * Attributes of the group in an element.
 *
 * @param string $tag Shortcode tag.
 * @return string[]
 */
function silver_frame_keys( $tag ) {
	if ( ! function_exists( 'silver_spacing_map' ) ) {
		return array();
	}
	$base = silver_spacing_base_tag( $tag );
	if ( ! in_array( $base, silver_spacing_map()['tags'], true ) ) {
		return array();
	}
	$map = silver_frame_map();
	return array_values( array_diff( array( 'border', 'border_style', 'border_color', 'radius' ), $map['exclude'][ $base ] ?? array() ) );
}

/**
 * Border styles of the group.
 *
 * @return string[]
 */
function silver_frame_styles() {
	return array( 'solid', 'dashed', 'dotted', 'double', 'none' );
}

/**
 * Declarations of one value.
 *
 * @param string $key   Attribute (without the screen suffix).
 * @param string $value Value.
 * @return string
 */
function silver_frame_css( $key, $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}
	switch ( $key ) {
		case 'border':
			$out = array();
			foreach ( silver_spacing_sides( $value ) as $side => $length ) {
				$out[] = 'border-' . $side . '-width: ' . $length;
			}
			return implode( '; ', $out );
		case 'radius':
			$corners = array( 'top' => 'top-left', 'right' => 'top-right', 'bottom' => 'bottom-right', 'left' => 'bottom-left' );
			$out     = array();
			foreach ( silver_spacing_sides( $value ) as $side => $length ) {
				$out[] = 'border-' . $corners[ $side ] . '-radius: ' . $length;
			}
			return implode( '; ', $out );
		case 'border_style':
			return in_array( $value, silver_frame_styles(), true ) ? 'border-style: ' . $value : '';
		case 'border_color':
			return preg_match( '/^(#[0-9a-f]{3,8}|(rgba?|hsla?)\([0-9.,%\s\/]+\)|transparent|currentcolor|var\(--[\w-]+(?:,\s*#[0-9a-f]{3,8})?\)|[a-z]+)$/i', $value ) ? 'border-color: ' . $value : '';
	}
	return '';
}

/**
 * Attributes ready to print: a border with a width and no style is solid
 * (its color: the one of the element CSS, else the text color), and 0 on its
 * empty sides of the smallest screen (else a solid style draws a medium
 * border there).
 *
 * @param array    $atts Shortcode attributes.
 * @param string[] $keys Attributes of the group.
 * @param string   $base Base tag.
 * @return array
 */
function silver_frame_prepare( $atts, $keys, $base ) {
	$set = static function ( $name ) use ( $atts ) {
		foreach ( $atts as $key => $value ) {
			if ( preg_match( '/^' . $name . '(?:__[a-z]+)?$/', (string) $key ) && '' !== trim( (string) $value ) ) {
				return true;
			}
		}
		return false;
	};
	foreach ( silver_frame_map()['unset_zero'][ $base ] ?? array() as $key ) {
		foreach ( $atts as $name => $value ) {
			if ( preg_match( '/^' . $key . '(?:__[a-z]+)?$/', (string) $name ) && '0' === trim( (string) $value ) ) {
				unset( $atts[ $name ] );
			}
		}
	}
	if ( in_array( 'border', $keys, true ) && $set( 'border' ) ) {
		$sides          = silver_spacing_sides( $atts['border'] ?? '' );
		$atts['border'] = implode( ' ', array_map( static function ( $side ) use ( $sides ) {
			return $sides[ $side ] ?? '0';
		}, array( 'top', 'right', 'bottom', 'left' ) ) );
		if ( in_array( 'border_style', $keys, true ) && ! $set( 'border_style' ) ) {
			$atts['border_style'] = 'solid';
		}
		$color = silver_frame_map()['color'][ $base ] ?? '';
		if ( '' !== $color && in_array( 'border_color', $keys, true ) && ! $set( 'border_color' ) ) {
			$atts['border_color'] = $color;
		}
	}
	return $atts;
}

/**
 * Whether the attributes set the group.
 *
 * @param array    $atts Shortcode attributes.
 * @param string[] $keys Attributes of the group.
 * @return bool
 */
function silver_frame_has( $atts, $keys ) {
	foreach ( $atts as $name => $value ) {
		if ( preg_match( '/^(border|border_style|border_color|radius)(?:__[a-z]+)?$/', (string) $name, $found )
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
function silver_frame_tag( $output, $tag, $attr ) {
	if ( ! is_array( $attr ) || ! is_string( $output ) || '' === trim( $output ) ) {
		return $output;
	}
	$keys = silver_frame_keys( $tag );
	if ( ! $keys || ! silver_frame_has( $attr, $keys ) ) {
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
		$id  = 'silver-frame-' . wp_rand();
		$new = substr_replace( $output, ' id="' . esc_attr( $id ) . '"', $root[0] + 1 + strlen( $root[1] ), 0 );
	} else {
		$id  = 'silver-frame-' . wp_rand();
		$new = '<div id="' . esc_attr( $id ) . '" class="silver-frame-wrap">' . $output . '</div>';
	}
	if ( ! preg_match( '/^[a-z_][\w-]*$/i', $id ) ) {
		return $output;
	}
	$base  = silver_spacing_base_tag( $tag );
	$map   = silver_frame_map();
	$atts  = silver_frame_prepare( $attr, $keys, $base );
	$rules = array();
	if ( in_array( $base, $map['clip'], true ) && in_array( 'radius', $keys, true ) && silver_frame_has( $atts, array( 'radius' ) ) ) {
		$rules['frame_clip'] = array( 'selector' => '&', 'values' => array( 'overflow: hidden' ), 'callback' => 'strval' );
	}
	foreach ( $keys as $key ) {
		$rules[ $key ] = array(
			'selector' => $map['targets'][ $base ][ $key ] ?? '&',
			'callback' => static function ( $value ) use ( $key ) {
				return silver_frame_css( $key, $value );
			},
		);
	}
	// The style may be collected for the page (silver_inline_style_tag()) and
	// come back empty: the ID is needed either way.
	return $new . silver_responsive_style_tag( $id, $atts, $rules );
}
// After Định vị and Khoảng cách (10, added first): it reuses their ID.
add_filter( 'do_shortcode_tag', 'silver_frame_tag', 10, 3 );
