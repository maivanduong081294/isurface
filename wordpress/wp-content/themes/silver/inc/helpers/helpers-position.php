<?php
/**
 * Vị trí & Biến đổi group of every UX Builder element
 * (inc/builder/shortcodes/commons/position-transform.php): position, the four
 * sides, z-index, translate / rotate / scale and their origin, per screen, on
 * the root element of the output.
 *
 * Translate, rotate and scale are the individual CSS properties: they add to
 * the transform an element already has (centering of Text box / Image,
 * animations, hover zoom) instead of replacing it.
 *
 * The builder preview prints it with assets/js/builder/custom/css-value.js.
 */

/**
 * Value of an option of the group as CSS, '' when not valid.
 *
 * @param string $value Option value.
 * @param string $kind  offset, translate, rotate, scale or z.
 * @return string
 */
function silver_position_css_value( $value, $kind ) {
	$value = trim( (string) $value );
	if ( '' === $value || preg_match( '/[;{}<>"\'\\\\]/', $value ) ) {
		return '';
	}
	if ( in_array( $value, array( 'inherit', 'initial', 'unset', 'revert' ), true ) ) {
		return $value;
	}
	$number = '-?(?:\d+(?:\.\d*)?|\.\d+)';
	switch ( $kind ) {
		case 'z':
			return 'auto' === $value || preg_match( '/^-?\d+$/D', $value ) ? $value : '';
		case 'rotate':
			if ( 'none' === $value ) return $value;
			if ( preg_match( '/^' . $number . '$/D', $value ) ) return $value . 'deg';
			return preg_match( '/^' . $number . '(?:deg|turn|rad|grad)$/iD', $value ) ? $value : '';
		case 'scale':
			if ( 'none' === $value ) return $value;
			return preg_match( '/^' . $number . '%?(?:\s+' . $number . '%?){0,2}$/D', $value ) ? $value : '';
		case 'offset':
		case 'translate':
			if ( 'auto' === $value && 'offset' === $kind ) return $value;
			if ( 'none' === $value && 'translate' === $kind ) return $value;
			// Negative lengths: the sign, then a length of the builder.
			if ( '-' === $value[0] ) {
				$length = silver_builder_css_value( substr( $value, 1 ), 'px' );
				return '' !== $length && '-' !== $length[0] && ! preg_match( '/^[a-z]/i', $length ) ? '-' . $length : '';
			}
			return silver_builder_css_value( $value, 'px' );
	}
	return '';
}

/**
 * Whether the attributes set an option of the group.
 *
 * @param array $atts Shortcode attributes.
 * @return bool
 */
function silver_position_transform_has( $atts ) {
	foreach ( (array) $atts as $key => $value ) {
		if ( '' !== (string) $value && preg_match( '/^(pos|tf)_[a-z]+(__(?:sm|md|ml|lg))?$/', (string) $key ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Number for CSS: no trailing zeros.
 *
 * @param float $number Number.
 * @return string
 */
function silver_position_number( $number ) {
	$text = rtrim( rtrim( number_format( (float) $number, 4, '.', '' ), '0' ), '.' );
	return '-0' === $text ? '0' : $text;
}

/**
 * Hover effects of Biến đổi > Khi rê chuột: declarations on top of the values
 * of the element (CSS variables of silver_position_transform_vars()).
 *
 * @return array
 */
function silver_position_hover_effects() {
	return array(
		'zoom-in'  => 'scale: calc(var(--sv-sx) * 1.05) calc(var(--sv-sy) * 1.05)',
		'zoom'     => 'scale: calc(var(--sv-sx) * 1.1) calc(var(--sv-sy) * 1.1)',
		'zoom-out' => 'scale: calc(var(--sv-sx) * 0.95) calc(var(--sv-sy) * 0.95)',
		'lift'     => 'translate: var(--sv-tx) calc(var(--sv-ty) - 6px)',
		'rotate'   => 'rotate: calc(var(--sv-r) + 3deg)',
	);
}

/**
 * Translate, rotate, scale and flip per screen as CSS variables of the
 * element (--sv-tx, --sv-ty, --sv-r, --sv-sx, --sv-sy), each one kept from
 * the smaller screen when empty. Every variable is set on the first screen,
 * so the element never takes the values of a parent.
 *
 * @param array $atts Shortcode attributes.
 * @return array Breakpoint index => declarations; empty without a transform.
 */
function silver_position_transform_vars( $atts ) {
	$names  = array( 'tf_x', 'tf_y', 'tf_rotate', 'tf_scale', 'tf_flip' );
	$values = array();
	foreach ( $names as $name ) {
		$values[ $name ] = silver_responsive_values( $atts, $name );
	}
	$hover = isset( $atts['tf_hover'] ) ? (string) $atts['tf_hover'] : '';
	if ( ! array_filter( $values ) && ! isset( silver_position_hover_effects()[ $hover ] ) ) {
		return array();
	}

	$state = array( 'tx' => '0px', 'ty' => '0px', 'r' => '0deg', 'sx' => 1.0, 'sy' => 1.0, 'fx' => 1, 'fy' => 1 );
	$out   = array();
	$count = count( get_ux_builder_breakpoints() );
	for ( $i = 0; $i < $count; $i++ ) {
		foreach ( array( 'tf_x' => 'tx', 'tf_y' => 'ty' ) as $name => $var ) {
			if ( isset( $values[ $name ][ $i ] ) ) {
				$css = silver_position_css_value( $values[ $name ][ $i ], 'translate' );
				if ( '' !== $css ) $state[ $var ] = 'none' === $css ? '0px' : $css;
			}
		}
		if ( isset( $values['tf_rotate'][ $i ] ) ) {
			$css = silver_position_css_value( $values['tf_rotate'][ $i ], 'rotate' );
			if ( '' !== $css ) $state['r'] = 'none' === $css ? '0deg' : $css;
		}
		if ( isset( $values['tf_scale'][ $i ] ) ) {
			$css = silver_position_css_value( $values['tf_scale'][ $i ], 'scale' );
			if ( 'none' === $css ) {
				$state['sx'] = $state['sy'] = 1.0;
			} elseif ( '' !== $css && ! in_array( $css, array( 'inherit', 'initial', 'unset', 'revert' ), true ) ) {
				$parts = array_map( static function ( $part ) {
					return '%' === substr( $part, -1 ) ? (float) $part / 100 : (float) $part;
				}, preg_split( '/\s+/', $css ) );
				$state['sx'] = $parts[0];
				$state['sy'] = isset( $parts[1] ) ? $parts[1] : $parts[0];
			}
		}
		if ( isset( $values['tf_flip'][ $i ] ) ) {
			$flip        = (string) $values['tf_flip'][ $i ];
			$state['fx'] = in_array( $flip, array( 'x', 'xy' ), true ) ? -1 : 1;
			$state['fy'] = in_array( $flip, array( 'y', 'xy' ), true ) ? -1 : 1;
		}
		$out[ $i ] = '--sv-tx: ' . $state['tx'] . '; --sv-ty: ' . $state['ty'] . '; --sv-r: ' . $state['r']
			. '; --sv-sx: ' . silver_position_number( $state['sx'] * $state['fx'] )
			. '; --sv-sy: ' . silver_position_number( $state['sy'] * $state['fy'] );
	}
	return $out;
}

/**
 * Style of the group for an element.
 *
 * @param string $id   Element ID.
 * @param array  $atts Shortcode attributes.
 * @return string Style tag, '' when nothing is set.
 */
function silver_position_transform_style( $id, $atts ) {
	$declare = static function ( $property, $kind ) {
		return static function ( $value ) use ( $property, $kind ) {
			$css = silver_position_css_value( $value, $kind );
			return '' === $css ? '' : $property . ': ' . $css;
		};
	};
	$positions = array();
	foreach ( array( 'static', 'relative', 'absolute', 'fixed', 'sticky' ) as $position ) {
		$positions[ $position ] = 'position: ' . $position;
	}
	$origins = array();
	foreach ( array( 'center', 'top left', 'top', 'top right', 'left', 'right', 'bottom left', 'bottom', 'bottom right' ) as $origin ) {
		$origins[ $origin ] = 'transform-origin: ' . $origin;
	}
	$rules = array(
		'pos_type'   => array( 'selector' => '&', 'map' => $positions ),
		'pos_top'    => array( 'selector' => '&', 'callback' => $declare( 'top', 'offset' ) ),
		'pos_right'  => array( 'selector' => '&', 'callback' => $declare( 'right', 'offset' ) ),
		'pos_bottom' => array( 'selector' => '&', 'callback' => $declare( 'bottom', 'offset' ) ),
		'pos_left'   => array( 'selector' => '&', 'callback' => $declare( 'left', 'offset' ) ),
		'pos_z'      => array( 'selector' => '&', 'callback' => $declare( 'z-index', 'z' ) ),
		'tf_origin'  => array( 'selector' => '&', 'map' => $origins ),
	);
	$extra = '';
	$vars  = silver_position_transform_vars( $atts );
	if ( $vars ) {
		$rules['tf_vars']    = array( 'selector' => '&', 'values' => $vars, 'callback' => 'strval', 'important' => false );
		$rules['tf_compose'] = array(
			'selector' => '&',
			'values'   => array( 'translate: var(--sv-tx) var(--sv-ty); rotate: var(--sv-r); scale: var(--sv-sx) var(--sv-sy)' ),
			'callback' => 'strval',
		);
		$effects = silver_position_hover_effects();
		$hover   = isset( $atts['tf_hover'] ) ? (string) $atts['tf_hover'] : '';
		if ( isset( $effects[ $hover ] ) ) {
			$rules['tf_hover']      = array( 'selector' => '&:hover', 'values' => array( $effects[ $hover ] ), 'callback' => 'strval' );
			$rules['tf_transition'] = array(
				'selector'  => '&',
				'values'    => array( 'transition: translate .3s, rotate .3s, scale .3s, box-shadow .3s, color .3s, background-color .3s, border-color .3s, opacity .3s' ),
				'callback'  => 'strval',
				'important' => false,
			);
			// Moving is a choice of the visitor's system.
			$extra = '@media (prefers-reduced-motion:reduce){#' . $id . '{transition:none}#' . $id . ':hover{translate:var(--sv-tx) var(--sv-ty) !important;rotate:var(--sv-r) !important;scale:var(--sv-sx) var(--sv-sy) !important}}';
		}
	}
	$style = silver_responsive_style_tag( $id, $atts, $rules );
	return '' === $extra ? $style : $style . silver_inline_style_tag( $extra );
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
function silver_position_transform_tag( $output, $tag, $attr ) {
	if ( ! is_array( $attr ) || ! is_string( $output ) || '' === trim( $output ) || ! silver_position_transform_has( $attr ) ) {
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
		$id  = 'silver-pos-' . wp_rand();
		$new = substr_replace( $output, ' id="' . esc_attr( $id ) . '"', $root[0] + 1 + strlen( $root[1] ), 0 );
	} else {
		$id  = 'silver-pos-' . wp_rand();
		$new = '<div id="' . esc_attr( $id ) . '" class="silver-pos-wrap">' . $output . '</div>';
	}
	// "&" in the rules is the element: an ID that needs no escaping only.
	if ( ! preg_match( '/^[a-z_][\w-]*$/i', $id ) ) {
		return $output;
	}
	// The style may be collected for the page (silver_inline_style_tag()) and
	// come back empty: the ID is needed either way.
	return $new . silver_position_transform_style( $id, $attr );
}
// Before Custom CSS (11): Custom CSS reuses the ID (or the wrapper).
add_filter( 'do_shortcode_tag', 'silver_position_transform_tag', 10, 3 );
