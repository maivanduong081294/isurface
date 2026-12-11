<?php
/**
 * Custom CSS of a UX Builder element (Advanced > Custom CSS), like Elementor:
 * "selector" stands for the element itself (#its-id).
 *
 * The builder saves the value as "b64:" + base64 (ArrayToString, option
 * 'encode' => 'base64'), so quotes and brackets of the CSS can not break the
 * shortcode; a hand-written plain value works too. Only users who may post
 * unfiltered HTML can save it (silver_custom_css_strip_on_save()).
 *
 * The builder preview prints it with assets/js/builder/custom/css-value.js.
 */

/**
 * Attribute of the option.
 */
const SILVER_CUSTOM_CSS_ATTR = 'custom_css';

/**
 * Value of the attribute as CSS ("b64:" decoded).
 *
 * @param string $value Attribute value.
 * @return string
 */
function silver_custom_css_decode( $value ) {
	$value = (string) $value;
	if ( 0 === strpos( $value, 'b64:' ) ) {
		$decoded = base64_decode( substr( $value, 4 ), true );
		$value   = false === $decoded ? '' : $decoded;
	}
	return $value;
}

/**
 * Value of the attribute as saved ("b64:" + base64).
 *
 * @param string $css CSS.
 * @return string
 */
function silver_custom_css_encode( $css ) {
	$css = (string) $css;
	if ( '' === trim( $css ) || 0 === strpos( $css, 'b64:' ) ) {
		return trim( $css );
	}
	return 'b64:' . base64_encode( $css );
}

/**
 * CSS of the element: "selector" replaced by the selector of the element,
 * CSS without a rule (only declarations) put on the element, no markup.
 *
 * @param string $css      Custom CSS.
 * @param string $selector Selector of the element (e.g. "#ux-container-12").
 * @return string
 */
function silver_custom_css_compile( $css, $selector ) {
	// No markup in a style tag: "<" never belongs to CSS ("</style>" would
	// close the tag).
	$css = trim( str_replace( '<', '', (string) $css ) );
	if ( '' === $css ) {
		return '';
	}
	if ( strlen( $css ) > 20000 ) {
		$css = substr( $css, 0, 20000 );
	}
	if ( false === strpos( $css, '{' ) ) {
		$css = 'selector{' . $css . '}';
	}
	// "selector" as a word: not ".my-selector" or "selector-x".
	return preg_replace( '/(?<![\w-])selector(?![\w-])/', $selector, $css );
}

/**
 * End of the element that starts at $start: offset after its closing tag, or
 * after its opening tag for a void element; -1 when it is not closed.
 *
 * @param string $html  Markup.
 * @param int    $start Offset of the opening tag.
 * @param string $name  Tag name.
 * @param int    $open_end Offset after the opening tag.
 * @return int
 */
function silver_custom_css_element_end( $html, $start, $name, $open_end ) {
	$void = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr' );
	if ( in_array( strtolower( $name ), $void, true ) || '/>' === substr( $html, $open_end - 2, 2 ) ) {
		return $open_end;
	}
	if ( ! preg_match_all( '/<(\/?)' . preg_quote( $name, '/' ) . '\b[^>]*>/i', $html, $tags, PREG_OFFSET_CAPTURE | PREG_SET_ORDER, $open_end ) ) {
		return -1;
	}
	$depth = 1;
	foreach ( $tags as $tag ) {
		$depth += '/' === $tag[1][0] ? -1 : 1;
		if ( 0 === $depth ) {
			return $tag[0][1] + strlen( $tag[0][0] );
		}
	}
	return -1;
}

/**
 * Root element of a shortcode output when the output is one element (leading
 * and trailing style / script tags, comments and whitespace left out).
 *
 * @param string $output Shortcode output.
 * @return array|null array( offset of the opening tag, tag name, opening tag ).
 */
function silver_shortcode_single_root( $output ) {
	$skip   = '/\G(?:\s+|<!--.*?-->|<(style|script)\b[^>]*>.*?<\/\1>)*/is';
	$offset = preg_match( $skip, $output, $lead ) ? strlen( $lead[0] ) : 0;
	if ( ! preg_match( '/\G<([a-z][a-z0-9-]*)\b[^>]*>/i', $output, $open, PREG_OFFSET_CAPTURE, $offset ) ) {
		return null;
	}
	$open_end = $open[0][1] + strlen( $open[0][0] );
	$end      = silver_custom_css_element_end( $output, $open[0][1], $open[1][0], $open_end );
	if ( $end < 0 || '' !== preg_replace( $skip, '', substr( $output, $end ) ) ) {
		return null;
	}
	return array( $open[0][1], $open[1][0], $open[0][0] );
}

/**
 * Visibility of the elements of silver_builder_generic_visibility_tags()
 * (their shortcode has no visibility of its own): the classes on the root
 * element, else on a wrapper with display:contents (the classes only hide).
 *
 * @param string       $output Shortcode output.
 * @param string       $tag    Shortcode tag.
 * @param array|string $attr   Shortcode attributes.
 * @return string
 */
function silver_builder_generic_visibility_tag( $output, $tag, $attr ) {
	if ( ! is_array( $attr ) || empty( $attr['visibility'] ) || ! is_string( $output ) || '' === trim( $output )
		|| ! function_exists( 'silver_builder_generic_visibility_tags' )
		|| ! in_array( preg_replace( '/_inner(?:_\d+)?$/', '', $tag ), silver_builder_generic_visibility_tags(), true ) ) {
		return $output;
	}
	$classes = implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', trim( (string) $attr['visibility'] ) ) ) );
	if ( '' === $classes ) {
		return $output;
	}
	$root = silver_shortcode_single_root( $output );
	if ( ! $root ) {
		return '<div class="silver-visibility-wrap ' . esc_attr( $classes ) . '" style="display:contents">' . $output . '</div>';
	}
	$open = $root[2];
	if ( preg_match( '/\sclass=(["\'])(.*?)\1/is', $open, $class, PREG_OFFSET_CAPTURE ) ) {
		$value = trim( $class[2][0] . ' ' . $classes );
		$open  = substr_replace( $open, esc_attr( $value ), $class[2][1], strlen( $class[2][0] ) );
	} else {
		$open = substr_replace( $open, ' class="' . esc_attr( $classes ) . '"', 1 + strlen( $root[1] ), 0 );
	}
	return substr_replace( $output, $open, $root[0], strlen( $root[2] ) );
}
// Before Custom CSS (11), which reuses the root.
add_filter( 'do_shortcode_tag', 'silver_builder_generic_visibility_tag', 9, 3 );

/**
 * Prints the Custom CSS of an element after its output: on the root element
 * (its ID, else a new one) when the output is one element, else on a wrapper
 * with display:contents (layout unchanged, "selector .child" still works).
 *
 * @param string       $output Shortcode output.
 * @param string       $tag    Shortcode tag.
 * @param array|string $attr   Shortcode attributes.
 * @return string
 */
function silver_custom_css_tag( $output, $tag, $attr ) {
	if ( ! is_array( $attr ) || empty( $attr[ SILVER_CUSTOM_CSS_ATTR ] ) || ! is_string( $output ) ) {
		return $output;
	}
	// UX Builder: the preview prints it (css-value.js) and an element keeps
	// its own root.
	if ( function_exists( 'ux_builder_is_active' ) && ux_builder_is_active() ) {
		return $output;
	}
	$css = silver_custom_css_decode( $attr[ SILVER_CUSTOM_CSS_ATTR ] );
	if ( '' === trim( $css ) ) {
		return $output;
	}

	$root = silver_shortcode_single_root( $output );
	$id   = '';
	if ( $root ) {
		if ( preg_match( '/\sid=(["\'])([^"\']+)\1/i', $root[2], $found ) ) {
			$id = $found[2];
		} else {
			$id     = 'silver-css-' . wp_rand();
			$output = substr_replace( $output, ' id="' . esc_attr( $id ) . '"', $root[0] + 1 + strlen( $root[1] ), 0 );
		}
	} else {
		$id     = 'silver-css-' . wp_rand();
		$output = '<div id="' . esc_attr( $id ) . '" class="silver-css-wrap" style="display:contents">' . $output . '</div>';
	}

	// An ID with characters CSS needs escaped: use an attribute selector.
	$selector = preg_match( '/^[a-z_][\w-]*$/i', $id ) ? '#' . $id : '[id="' . str_replace( array( '"', '\\' ), '', $id ) . '"]';
	$style    = silver_custom_css_compile( $css, $selector );

	return '' === $style ? $output : $output . silver_inline_style_tag( $style );
}
// After the Box Shadow (10), whose ID it reuses; before the style collector.
add_filter( 'do_shortcode_tag', 'silver_custom_css_tag', 11, 3 );

/**
 * Removes the Custom CSS from the content saved by a user who may not post
 * unfiltered HTML (as WordPress does for <style> in content).
 *
 * @param array $data Slashed post data.
 * @return array
 */
function silver_custom_css_strip_on_save( $data ) {
	if ( ! is_user_logged_in() || current_user_can( 'unfiltered_html' ) || empty( $data['post_content'] ) ) {
		return $data;
	}
	if ( false !== strpos( $data['post_content'], SILVER_CUSTOM_CSS_ATTR . '=' ) ) {
		$data['post_content'] = preg_replace( '/\s' . SILVER_CUSTOM_CSS_ATTR . '=(\\\\?["\'])(?:(?!\1).)*\1/s', '', $data['post_content'] );
	}
	return $data;
}
add_filter( 'wp_insert_post_data', 'silver_custom_css_strip_on_save', 99 );
