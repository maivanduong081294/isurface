<?php
/**
 * [ux_product_archive] — Products of the shop page, product category, tag or
 * attribute being shown, for the UX Block layouts of those pages
 * (inc/woocommerce/structure-wc-layouts.php): the main query of WooCommerce,
 * with its notices, ordering, product cards and pagination, as the archive
 * template (woocommerce/layouts/category-*.php).
 *
 * The category header bar (title, breadcrumbs, result count, ordering) is
 * printed by the header (silver_after_header); with the full page layout
 * (no header) the element prints it, unless turned off.
 *
 * In UX Builder (the block, not a product page) it shows sample products.
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the main query is a product listing.
 *
 * @return bool
 */
function silver_ux_product_archive_is_listing() {
	return ! is_admin() && ! wp_doing_ajax() && function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() );
}

/**
 * The products of the main query, as the archive template prints them.
 *
 * @param array $atts Element attributes.
 */
function silver_ux_product_archive_loop( $atts ) {
	// Category header bar: the header prints it, except on the full page.
	if ( 'true' === $atts['header'] || ( '' === $atts['header'] && ! did_action( 'silver_after_header' ) ) ) {
		if ( function_exists( 'silver_category_header' ) ) {
			silver_category_header();
		}
	}

	do_action( 'silver_products_before' );

	if ( 'false' !== $atts['description'] ) {
		// Description above the products (when set there), as the archive template.
		if ( function_exists( 'fl_woocommerce_version_check' ) && fl_woocommerce_version_check( '8.8.0' ) ) {
			do_action( 'woocommerce_shop_loop_header' );
		} else {
			do_action( 'woocommerce_archive_description' );
		}
	}

	if ( woocommerce_product_loop() ) {
		// Notices (wc_print_notices); the count and ordering are in the header bar.
		do_action( 'woocommerce_before_shop_loop' );

		woocommerce_product_loop_start();
		if ( wc_get_loop_prop( 'total' ) ) {
			while ( have_posts() ) {
				the_post();
				do_action( 'woocommerce_shop_loop' );
				wc_get_template_part( 'content', 'product' );
			}
		}
		woocommerce_product_loop_end();

		if ( 'false' !== $atts['pagination'] ) {
			do_action( 'woocommerce_after_shop_loop' );
		}
	} else {
		do_action( 'woocommerce_no_products_found' );
	}

	if ( 'false' !== $atts['content'] ) {
		// Bottom content of the category ("Nội dung dưới cùng").
		do_action( 'silver_products_after' );
	}
	if ( 'false' !== $atts['description'] ) {
		// Description below the products (when set there), FAQs and the
		// "Sau nội dung" UX Block of the category.
		do_action( 'silver_after_category_layout' );
	}
}

function silver_ux_product_archive_shortcode( $atts, $content = null, $tag = 'ux_product_archive' ) {
	$atts = shortcode_atts( array(
		'_id'         => '',
		'class'       => '',
		'visibility'  => '',
		'header'      => '',
		'content'     => 'true',
		'description' => 'true',
		'pagination'  => 'true',
	), $atts, $tag );

	if ( 'hidden' === $atts['visibility'] || ! function_exists( 'woocommerce_product_loop' ) ) {
		return '';
	}

	ob_start();
	if ( silver_ux_product_archive_is_listing() ) {
		silver_ux_product_archive_loop( $atts );
	} elseif ( function_exists( 'ux_builder_is_active' ) && ux_builder_is_active() ) {
		// Editing the block: sample products in the shop columns.
		echo '<p class="text-center">' . esc_html__( 'Sản phẩm, sắp xếp và phân trang sẽ hiển thị theo trang cửa hàng / danh mục đang mở.', 'silver' ) . '</p>';
		echo do_shortcode( '[products limit="' . absint( get_theme_mod( 'category_row_count', 3 ) ) * 2 . '" columns="' . absint( get_theme_mod( 'category_row_count', 3 ) ) . '"]' );
	}
	$html = trim( ob_get_clean() );
	if ( '' === $html ) {
		return '';
	}

	$classes = array( 'ux-product-archive', 'shop-container' );
	foreach ( array( $atts['class'], $atts['visibility'] ) as $extra ) {
		if ( '' !== $extra ) {
			$classes[] = $extra;
		}
	}
	$id = '' !== $atts['_id'] ? ' id="' . esc_attr( $atts['_id'] ) . '"' : '';

	return '<div' . $id . ' class="' . esc_attr( implode( ' ', $classes ) ) . '">' . $html . '</div>'; // WooCommerce templates.
}
add_shortcode( 'ux_product_archive', 'silver_ux_product_archive_shortcode' );
