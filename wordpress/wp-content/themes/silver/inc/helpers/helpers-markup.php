<?php
/**
 * Markup wrappers and shortcode style collection.
 *
 * @package Silver
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Run an action and print its output inside a wrapper. When the action prints
 * nothing, nothing is printed: no empty wrapper is left in the DOM.
 *
 * The action runs exactly as before (same hook, same priority order), so
 * doing_action() checks in callbacks keep working.
 *
 * @param string $hook  Action name.
 * @param string $class Class attribute of the wrapper.
 */
function silver_action_wrapper( $hook, $class ) {
	ob_start();
	do_action( $hook );
	$html = ob_get_clean();

	if ( '' === trim( $html ) ) {
		return;
	}

	echo '<div class="' . esc_attr( trim( $class ) ) . '">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
}

/**
 * Whether element styles are merged on the front end.
 *
 * Off in UX Builder: the editor re-renders a single element and needs its
 * styles next to it.
 *
 * @return bool
 */
function silver_merge_inline_styles() {
	static $enabled = null;

	if ( null === $enabled ) {
		$enabled = ! is_admin()
			&& ! ( function_exists( 'ux_builder_is_active' ) && ux_builder_is_active() )
			&& ! ( function_exists( 'ux_builder_is_iframe' ) && ux_builder_is_iframe() );

		/**
		 * Filters whether element styles are merged.
		 *
		 * @param bool $enabled
		 */
		$enabled = (bool) apply_filters( 'silver_merge_inline_styles', $enabled );
	}

	return $enabled;
}

/**
 * State of the style collector: shortcode nesting depth and collected CSS.
 *
 * @return array
 */
function &silver_inline_style_state() {
	static $state = array(
		'depth' => 0,
		'css'   => array(),
		'page_css' => null,
	);

	return $state;
}

/**
 * Wrap element CSS in a <style> tag, or collect it while a shortcode renders.
 *
 * Completed shortcode trees contribute their CSS to the page when rendering
 * a full document. Standalone shortcode output carries its own styles.
 *
 * @param string $css CSS without the <style> tag.
 * @return string The <style> tag, or '' when the CSS was collected.
 */
function silver_inline_style_tag( $css ) {
	$css = trim( $css );

	if ( '' === $css ) {
		return '';
	}

	$state = &silver_inline_style_state();

	if ( $state['depth'] > 0 && silver_merge_inline_styles() ) {
		$state['css'][] = $css;
		return '';
	}

	return '<style>' . $css . '</style>';
}

/**
 * Count shortcode nesting before a shortcode runs.
 *
 * @param false|string $return Short-circuit value of other filters.
 * @return false|string
 */
function silver_inline_style_enter( $return ) {
	if ( false === $return ) {
		$state = &silver_inline_style_state();
		$state['depth']++;
	}

	return $return;
}
add_filter( 'pre_do_shortcode_tag', 'silver_inline_style_enter', PHP_INT_MAX );

/**
 * Move a completed shortcode tree's rules into the page or fragment.
 *
 * @param string $output Shortcode output.
 * @return string
 */
function silver_inline_style_flush( $output ) {
	$state = &silver_inline_style_state();

	if ( $state['depth'] > 0 ) {
		$state['depth']--;
	}

	if ( 0 === $state['depth'] && $state['css'] ) {
		$css = implode( '', $state['css'] );
		if ( null !== $state['page_css'] ) {
			$state['page_css'][] = $css;
		} else {
			$output = '<style>' . $css . '</style>' . $output;
		}
		$state['css'] = array();
	}

	return $output;
}
add_filter( 'do_shortcode_tag', 'silver_inline_style_flush', PHP_INT_MAX );

/**
 * Buffer from the end of wp_head so CSS generated later, even by the footer,
 * can be printed at this exact position without rendering shortcodes twice.
 */
function silver_start_page_styles() {
	if ( ! silver_merge_inline_styles() || wp_doing_ajax() || wp_is_json_request() || is_feed() ) {
		return;
	}

	$state = &silver_inline_style_state();
	if ( null !== $state['page_css'] ) {
		return;
	}

	$state['page_css'] = array();
	ob_start( static function ( $html ) use ( &$state ) {
		// If another component flushes early, later trees carry their own CSS.
		$css = $state['page_css'];
		$state['page_css'] = null;
		return $css ? '<style id="silver-shortcode-css">' . implode( "\n", $css ) . '</style>' . $html : $html;
	} );
}
add_action( 'wp_head', 'silver_start_page_styles', PHP_INT_MAX );

/**
 * Close every open shortcode level and return the collected CSS as a <style>
 * tag. For code that catches an exception thrown while a shortcode renders.
 *
 * @return string
 */
function silver_inline_style_reset() {
	$state          = &silver_inline_style_state();
	$css            = $state['css'];
	$state['depth'] = 0;
	$state['css']   = array();

	return $css ? '<style>' . implode( '', $css ) . '</style>' : '';
}
