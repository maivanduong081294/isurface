<?php
/** Render semantic, nested table builder elements. */
function silver_table_spacing_css( $value ) {
	$parts = preg_split( '/\s+/', trim( (string) $value ) );
	if ( ! $parts || count( $parts ) > 4 ) {
		return '';
	}
	$css_parts = array();
	foreach ( $parts as $part ) {
		if ( '' === $part ) {
			continue;
		}
		if ( preg_match( '/^-?(?:\d+(?:\.\d*)?|\.\d+)$/D', $part ) ) {
			$part .= 'px';
		}
		if ( preg_match( '/^-?(?:\d+(?:\.\d*)?|\.\d+)(?:px|rem|em|%)$/iD', $part ) ) {
			$css_parts[] = $part;
		} else {
			return '';
		}
	}
	return implode( ' ', $css_parts );
}

/** Sanitize a colour attribute; '' when it is not a valid colour. */
function silver_table_color( $value ) {
	return function_exists( 'silver_css_color_value' ) ? silver_css_color_value( $value ) : '';
}

/**
 * Background of a colour option with 'gradient' => true: a gradient goes to
 * background-image (background-color can not hold one), a colour removes the
 * gradient of a smaller screen. '' when the value is neither.
 */
function silver_table_background( $value ) {
	$value = trim( (string) $value );
	if ( function_exists( 'silver_css_is_gradient' ) && silver_css_is_gradient( $value ) ) {
		return 'background-image: ' . $value;
	}
	$color = silver_table_color( $value );
	return '' !== $color ? 'background-color: ' . $color . '; background-image: none' : '';
}

/** Sanitize a space separated class list. */
function silver_table_classes( $value ) {
	$classes = array();
	foreach ( preg_split( '/\s+/', trim( (string) $value ) ) as $class ) {
		$class = sanitize_html_class( $class );
		if ( $class ) {
			$classes[] = $class;
		}
	}
	return $classes;
}

function silver_table_shortcode( $atts, $content = null ) {
	$raw_atts = (array) $atts;
	$defaults = array(
		'_id'               => '',
		'class'             => '',
		'visibility'        => '',
		'margin'            => '',
		'background'        => '',
		'min_width'         => '',
		'table_layout'      => '',
		'border_width'      => '',
		'border_style'      => 'solid',
		'border_color'      => '',
		'radius'            => '',
		'grid_lines'        => '',
		'line_color'        => '',
		'cell_padding'      => '',
		'text_align'        => '',
		'vertical_align'    => '',
		'text_color'        => '',
		'header_background' => '',
		'header_color'      => '',
		'striped'           => 'false',
		'stripe_color'      => 'rgba(0,0,0,0.03)',
		'hover_color'       => '',
	);
	foreach ( array( 'margin', 'background', 'min_width', 'border_width', 'border_style', 'radius', 'cell_padding', 'text_align' ) as $responsive_key ) {
		foreach ( array( '__lg', '__md', '__ml' ) as $suffix ) {
			$defaults[ $responsive_key . $suffix ] = null;
		}
	}
	if ( function_exists( 'silver_builder_box_shadow_atts' ) ) {
		$defaults += silver_builder_box_shadow_atts();
	}
	$atts = function_exists( 'ux_builder_shortcode_atts' )
		? ux_builder_shortcode_atts( $defaults, $raw_atts, 'ux_table' )
		: shortcode_atts( $defaults, $raw_atts, 'ux_table' );

	$classes      = array_merge( array( 'silver-table' ), silver_table_classes( $atts['class'] ) );
	$wrap_classes = array_merge( array( 'silver-table-wrap' ), silver_table_classes( $atts['visibility'] ) );

	$id = sanitize_html_class( $atts['_id'] );
	if ( ! $id ) {
		$id = wp_unique_id( 'silver-table-' );
	}

	// Cell lines: own colour, else the outer border colour (tables made before Line color).
	$line_color = silver_table_color( $atts['line_color'] );
	if ( '' === $line_color ) {
		$line_color = silver_table_color( $atts['border_color'] );
	}
	$line       = '1px solid ' . ( '' !== $line_color ? $line_color : '#ececec' );
	$grid_map   = array(
		'horizontal' => 'border: 0; border-bottom: ' . $line,
		'all'        => 'border: ' . $line . '; padding-left: .5em; padding-right: .5em',
		'none'       => 'border: 0',
	);
	$valign = array( 'top' => 'vertical-align: top', 'middle' => 'vertical-align: middle', 'bottom' => 'vertical-align: bottom' );
	$align  = array( 'left' => 'text-align: left', 'center' => 'text-align: center', 'right' => 'text-align: right' );
	$color_rule = static function ( $property ) {
		return static function ( $value ) use ( $property ) {
			$css = silver_table_color( $value );
			return '' !== $css ? $property . ': ' . $css : '';
		};
	};
	$px_rule = static function ( $property ) {
		return static function ( $value ) use ( $property ) {
			$css = silver_builder_css_value( $value, 'px' );
			return '' !== $css ? $property . ': ' . $css : '';
		};
	};

	$rules = array(
		'margin'       => array(
			'selector'  => '&',
			'important' => false,
			'callback'  => static function ( $value ) {
				$css = silver_table_spacing_css( $value );
				return '' !== $css ? 'margin: ' . $css : '';
			},
		),
		'background'   => array( 'selector' => '&', 'callback' => 'silver_table_background' ),
		'border_width' => array( 'selector' => '&', 'callback' => $px_rule( 'border-width' ) ),
		'border_style' => array(
			'selector' => '&',
			'map'      => array( 'solid' => 'border-style: solid', 'dashed' => 'border-style: dashed', 'dotted' => 'border-style: dotted', 'double' => 'border-style: double' ),
		),
		'border_color' => array( 'selector' => '&', 'callback' => $color_rule( 'border-color' ) ),
		'radius'       => array( 'selector' => '&', 'callback' => $px_rule( 'border-radius' ) ),
		'min_width'    => array(
			'selector' => 'table',
			'callback' => static function ( $value ) {
				$css = silver_builder_css_value( $value, 'px' );
				return '' !== $css && '0px' !== $css ? 'min-width: ' . $css : '';
			},
		),
		'table_layout' => array( 'selector' => 'table', 'map' => array( 'fixed' => 'table-layout: fixed' ) ),
		// Cell rules: no !important, so row / cell settings (inline) win.
		// Lines first: cell padding / colour below override what they set.
		'grid_lines'   => array( 'important' => false, 'selector' => 'th, td', 'map' => $grid_map ),
		'line_color'   => array(
			'important' => false,
			'option'   => 'line_color',
			'selector' => 'th, td',
			'values'   => '' !== $line_color && '' === $atts['grid_lines'] ? array( 'border-color: ' . $line_color ) : array(),
			'callback' => static function ( $value ) {
				return $value;
			},
		),
		'cell_padding' => array(
			'important' => false,
			'selector' => 'th, td',
			'callback' => static function ( $value ) {
				$css = silver_table_spacing_css( $value );
				return '' !== $css ? 'padding: ' . $css : '';
			},
		),
		'text_align'        => array( 'important' => false, 'selector' => 'th, td', 'map' => $align ),
		'vertical_align'    => array( 'important' => false, 'selector' => 'th, td', 'map' => $valign ),
		'text_color'        => array( 'important' => false, 'selector' => 'th, td', 'callback' => $color_rule( 'color' ) ),
		// On the row, so a gradient spans the header instead of repeating per cell.
		'header_background' => array( 'important' => false, 'selector' => 'thead > tr', 'callback' => 'silver_table_background' ),
		'header_color'      => array( 'important' => false, 'selector' => 'thead th, thead td', 'callback' => $color_rule( 'color' ) ),
		'stripe_color'      => array(
			'important' => false,
			'selector' => 'tbody tr:nth-child(even)',
			'values'   => 'true' === $atts['striped'] ? array( $atts['stripe_color'] ) : array(),
			'callback' => $color_rule( 'background-color' ),
		),
		// With an outer border, the line under the last row would double it.
		'last_line'         => array(
			'option'    => 'border_width',
			'important' => false,
			'selector'  => 'table > :last-child > tr:last-child > *',
			'callback'  => static function ( $value ) {
				return (float) $value > 0 ? 'border-bottom: 0' : 'border-bottom-width: 1px';
			},
		),
		'hover_color'       => array( 'important' => false, 'selector' => 'tbody tr:hover', 'callback' => $color_rule( 'background-color' ) ),
	);

	// Base: horizontal scroll instead of squeezed columns, theme spacing below,
	// no outer border until a width is set (border-style alone would draw a
	// "medium" border). :where() has no specificity, so Margin, Border and
	// Box Shadow > Overflow override it whatever the order of the style tags.
	$style  = '<style>:where(#' . $id . '){overflow-x:auto;margin-bottom:1em;border:0 solid}#' . $id . ' .has-row-color>*{color:inherit}</style>';
	$style .= function_exists( 'silver_responsive_style_tag' ) ? silver_responsive_style_tag( $id, $atts, $rules ) : '';
	$style .= function_exists( 'silver_builder_box_shadow_style' ) ? silver_builder_box_shadow_style( $id, $atts ) : '';

	return $style . '<div id="' . esc_attr( $id ) . '" class="' . esc_attr( implode( ' ', $wrap_classes ) ) . '"><table class="' . esc_attr( implode( ' ', $classes ) ) . '" style="width:100%;margin:0;background:transparent;border-collapse:collapse">' . do_shortcode( $content ) . '</table></div>';
}

function silver_table_section_shortcode( $atts, $content = null ) {
	$atts = shortcode_atts( array( 'type' => 'tbody' ), $atts, 'ux_table_section' );
	$type = in_array( $atts['type'], array( 'thead', 'tbody', 'tfoot' ), true ) ? $atts['type'] : 'tbody';
	return '<' . $type . '>' . do_shortcode( $content ) . '</' . $type . '>';
}

/** Inline background / text colour shared by rows and cells. */
function silver_table_color_styles( $atts ) {
	$styles = array();
	$background = isset( $atts['background'] ) ? silver_table_background( $atts['background'] ) : '';
	if ( '' !== $background ) {
		$styles[] = str_replace( ': ', ':', explode( ';', $background )[0] );
	}
	$color = isset( $atts['text_color'] ) ? silver_table_color( $atts['text_color'] ) : '';
	if ( '' !== $color ) {
		$styles[] = 'color:' . $color;
	}
	return $styles;
}

function silver_table_row_shortcode( $atts, $content = null ) {
	$atts    = shortcode_atts( array( 'background' => '', 'text_color' => '', 'class' => '' ), $atts, 'ux_table_row' );
	$styles  = silver_table_color_styles( $atts );
	$classes = silver_table_classes( $atts['class'] );
	if ( '' !== silver_table_color( $atts['text_color'] ) ) {
		$classes[] = 'has-row-color'; // Cells inherit the row colour (silver_table_shortcode()).
	}
	$class   = $classes ? ' class="' . esc_attr( implode( ' ', $classes ) ) . '"' : '';
	$style   = $styles ? ' style="' . esc_attr( implode( ';', $styles ) ) . '"' : '';
	return '<tr' . $class . $style . '>' . do_shortcode( $content ) . '</tr>';
}

function silver_table_cell_shortcode( $atts, $content = null ) {
	$atts = shortcode_atts( array(
		'tag'            => 'td',
		'scope'          => 'col',
		'colspan'        => '1',
		'rowspan'        => '1',
		'width'          => '',
		'text_align'     => '',
		'vertical_align' => '',
		'background'     => '',
		'text_color'     => '',
		'class'          => '',
	), $atts, 'ux_table_cell' );
	$tag  = in_array( $atts['tag'], array( 'td', 'th' ), true ) ? $atts['tag'] : 'td';
	$attr = '';
	if ( 'th' === $tag && in_array( $atts['scope'], array( 'col', 'row' ), true ) ) {
		$attr .= ' scope="' . esc_attr( $atts['scope'] ) . '"';
	}
	foreach ( array( 'colspan' => 12, 'rowspan' => 20 ) as $span => $max ) {
		$value = min( $max, absint( $atts[ $span ] ) );
		if ( $value > 1 ) {
			$attr .= ' ' . $span . '="' . $value . '"';
		}
	}
	$classes = silver_table_classes( $atts['class'] );
	if ( $classes ) {
		$attr .= ' class="' . esc_attr( implode( ' ', $classes ) ) . '"';
	}
	$styles = silver_table_color_styles( $atts );
	$width  = silver_builder_css_value( $atts['width'], 'px' );
	if ( '' !== $width ) {
		$styles[] = 'width:' . $width;
	}
	if ( in_array( $atts['text_align'], array( 'left', 'center', 'right' ), true ) ) {
		$styles[] = 'text-align:' . $atts['text_align'];
	}
	if ( in_array( $atts['vertical_align'], array( 'top', 'middle', 'bottom' ), true ) ) {
		$styles[] = 'vertical-align:' . $atts['vertical_align'];
	}
	if ( $styles ) {
		$attr .= ' style="' . esc_attr( implode( ';', $styles ) ) . '"';
	}
	return '<' . $tag . $attr . '>' . do_shortcode( $content ) . '</' . $tag . '>';
}

add_shortcode( 'ux_table', 'silver_table_shortcode' );
add_shortcode( 'ux_table_section', 'silver_table_section_shortcode' );
add_shortcode( 'ux_table_row', 'silver_table_row_shortcode' );
add_shortcode( 'ux_table_cell', 'silver_table_cell_shortcode' );

// Old tags (before ux_): content saved with them still renders on the site.
add_shortcode( 'silver_table', 'silver_table_shortcode' );
add_shortcode( 'silver_table_section', 'silver_table_section_shortcode' );
add_shortcode( 'silver_table_row', 'silver_table_row_shortcode' );
add_shortcode( 'silver_table_cell', 'silver_table_cell_shortcode' );
