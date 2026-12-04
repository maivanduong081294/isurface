<?php
/**
 * [ux_breadcrumbs] — Breadcrumbs of the current link (the page being shown).
 *
 * Same trail as the theme breadcrumbs: WooCommerce, Yoast SEO, Rank Math,
 * AIOSEO or SEOPress when they print one, else silver_blog_breadcrumb_fallback()
 * (pages, blog, CPTs of Công cụ > Loại nội dung and their taxonomies).
 * On a CPT/taxonomy archive shown with a Page layout, it follows the archive,
 * not the layout page (silver_content_with_archive_query()). The Breadcrumbs
 * field of the post or term set to Hide removes it.
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

/**
 * Trail of the current view, or ''.
 *
 * @return string
 */
function silver_ux_breadcrumbs_html() {
	if ( is_front_page() || ( function_exists( 'silver_breadcrumbs_override' ) && 'hide' === silver_breadcrumbs_override() ) ) {
		return '';
	}
	ob_start();
	silver_breadcrumb();
	$html = trim( ob_get_clean() );

	return '' !== $html ? $html : silver_blog_breadcrumb_fallback();
}

function silver_ux_breadcrumbs_shortcode( $atts, $content = null, $tag = 'ux_breadcrumbs' ) {
	$atts = shortcode_atts( array(
		'_id'        => '',
		'class'      => '',
		'visibility' => '',
		'align'      => '',
	), $atts, $tag );

	if ( 'hidden' === $atts['visibility'] ) {
		return '';
	}

	$html = function_exists( 'silver_content_with_archive_query' )
		? silver_content_with_archive_query( 'silver_ux_breadcrumbs_html' )
		: silver_ux_breadcrumbs_html();

	if ( '' === $html ) {
		if ( ! function_exists( 'ux_builder_is_active' ) || ! ux_builder_is_active() ) {
			return '';
		}
		$html = '<nav class="breadcrumbs" aria-label="Breadcrumb">' . esc_html__( 'Trang chủ / … / Trang hiện tại', 'silver' ) . '</nav>';
	}

	$classes = array( 'ux-breadcrumbs' );
	if ( in_array( $atts['align'], array( 'left', 'center', 'right' ), true ) ) {
		$classes[] = 'text-' . $atts['align'];
	}
	foreach ( array( $atts['class'], $atts['visibility'] ) as $extra ) {
		if ( '' !== $extra ) {
			$classes[] = $extra;
		}
	}
	$id = '' !== $atts['_id'] ? ' id="' . esc_attr( $atts['_id'] ) . '"' : '';

	return '<div' . $id . ' class="' . esc_attr( implode( ' ', $classes ) ) . '">' . $html . '</div>'; // Escaped by the breadcrumb source.
}
add_shortcode( 'ux_breadcrumbs', 'silver_ux_breadcrumbs_shortcode' );
