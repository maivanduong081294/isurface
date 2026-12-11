<?php
/**
 * Màu chữ (font_color) and Căn chữ (text_align): default options of the UX
 * Builder elements that have no text color / text align of their own
 * (inc/builder/option-normalize.php), per screen; printed here.
 *
 * Màu chữ goes through silver_responsive_color_map() (class has-silver-text:
 * headings, paragraphs... inherit it). The builder preview prints both with
 * assets/js/builder/custom/css-value.js.
 */

/**
 * Elements that get the options and the part they go on.
 *
 * - color: the others have their own (Màu chữ of Section, Col, Text box,
 *   grids, Text, Title, Banner, Container, Hotspot, Search, Row, Map) or no
 *   text (Divider, Gap, Spacer, Lottie, thumbnails, Video);
 * - align: the others have their own (Căn chữ, Căn lề of Col, Page header,
 *   Tabs, Counter, Nav, Breadcrumbs, Follow, Share) or no text;
 * - own_align: elements that print the option themselves. Testimonial and
 *   Banner had the attribute without the option: their class stays, the CSS
 *   here (!important) adds the larger screens.
 *
 * @return array
 */
function silver_text_map() {
	static $map = null;
	if ( null === $map ) {
		$map = apply_filters( 'silver_text_map', array(
			'color'     => array(
				'accordion', 'accordion-item', 'best_selling_products', 'block', 'bullet_item', 'button', 'col_grid', 'featured_box',
				'featured_products', 'follow', 'logo', 'post_author', 'post_comments_count', 'post_content', 'post_created', 'post_excerpt', 'post_meta',
				'post_share', 'post_terms', 'post_title', 'product_item_add_to_cart', 'product_item_attrs', 'product_item_badge', 'product_item_price',
				'product_item_rating', 'products', 'recent_products', 'sale_products', 'scroll_to', 'share', 'tab', 'tabgroup',
				'term_count', 'term_description', 'term_meta', 'term_title', 'testimonial', 'top_rated_products', 'ux_banner_grid',
				'ux_breadcrumbs', 'ux_content_post_type_posts', 'ux_content_taxonomy_posts', 'ux_product_archive', 'ux_counter', 'ux_gutenberg', 'ux_html',
				'ux_image', 'ux_instagram_feed', 'ux_mega_menu', 'ux_mega_menu_item', 'ux_menu', 'ux_menu_link', 'ux_menu_title',
				'ux_nav', 'ux_payment_icons', 'ux_product_flip', 'ux_products_list', 'ux_quick_cart', 'ux_readmore', 'ux_shortcode',
				'ux_sidebar', 'ux_slider', 'ux_stack', 'ux_terms', 'ux_toc', 'ux_wp_menu', 'video_button', 'woocommerce_cart',
				'woocommerce_checkout',
			),
			'align'     => array(
				'accordion', 'accordion-item', 'best_selling_products', 'block', 'bullet_item', 'col_grid', 'featured_box',
				'featured_products', 'logo', 'message_box', 'post_author', 'post_content', 'post_created', 'post_excerpt', 'post_meta',
				'post_share', 'post_title', 'products', 'recent_products', 'row', 'sale_products', 'scroll_to', 'search', 'section',
				'tab', 'term_count', 'term_description', 'term_meta', 'term_title', 'testimonial', 'top_rated_products', 'ux_banner',
				'ux_banner_grid', 'ux_container', 'ux_content_post_type_posts', 'ux_content_taxonomy_posts', 'ux_countdown',
				'ux_gutenberg', 'ux_product_archive', 'ux_hotspot', 'ux_html', 'ux_instagram_feed', 'ux_mega_menu', 'ux_mega_menu_item', 'ux_menu',
				'ux_menu_link', 'ux_menu_title', 'ux_payment_icons', 'ux_price_table', 'ux_product_flip', 'ux_products_list',
				'ux_shortcode', 'ux_sidebar', 'ux_slider', 'ux_stack', 'ux_toc', 'video_button', 'woocommerce_cart',
				'woocommerce_checkout',
			),
			// Printed by the element itself (no generic CSS).
			'own_align' => array(),
			'targets'   => array(
				'button'   => '> .button',
				'col_grid' => '> .col-inner',
			),
		) );
	}
	return $map;
}

/**
 * Base tag of a shortcode tag.
 *
 * @param string $tag Shortcode tag.
 * @return string
 */
function silver_text_base_tag( $tag ) {
	return preg_replace( '/_inner(?:_\d+)?$/', '', (string) $tag );
}

/**
 * Màu chữ of the elements of the map, with the other colors of the element.
 *
 * @param array  $map Color map of the element.
 * @param string $tag Base tag.
 * @return array
 */
function silver_text_color_map( $map, $tag ) {
	$text = silver_text_map();
	if ( in_array( $tag, $text['color'], true ) && ! isset( $map['font_color'] ) ) {
		$target            = $text['targets'][ $tag ] ?? '';
		$map['font_color'] = array( '' === $target ? '' : ', ' . $target, 'color', '', 'text' );
	}
	return $map;
}
add_filter( 'silver_responsive_color_map', 'silver_text_color_map', 10, 2 );

/**
 * Prints Căn chữ after the output, on its root element (its ID, else a new
 * one), else on a wrapper div when the output is not one element.
 *
 * @param string       $output Shortcode output.
 * @param string       $tag    Shortcode tag.
 * @param array|string $attr   Shortcode attributes.
 * @return string
 */
function silver_text_align_tag( $output, $tag, $attr ) {
	$map  = silver_text_map();
	$base = silver_text_base_tag( $tag );
	if ( ! is_array( $attr ) || ! is_string( $output ) || '' === trim( $output ) || ! in_array( $base, $map['align'], true ) || in_array( $base, $map['own_align'], true ) ) {
		return $output;
	}
	$atts = array();
	foreach ( $attr as $name => $value ) {
		if ( preg_match( '/^text_align(?:__[a-z]+)?$/', (string) $name ) ) {
			$value         = trim( (string) $value );
			$atts[ $name ] = in_array( $value, array( 'left', 'center', 'right', 'justify' ), true ) ? $value : '';
		}
	}
	if ( ! array_filter( $atts ) ) {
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
		$id  = 'silver-text-' . wp_rand();
		$new = substr_replace( $output, ' id="' . esc_attr( $id ) . '"', $root[0] + 1 + strlen( $root[1] ), 0 );
	} else {
		$id  = 'silver-text-' . wp_rand();
		$new = '<div id="' . esc_attr( $id ) . '" class="silver-text-wrap">' . $output . '</div>';
	}
	if ( ! preg_match( '/^[a-z_][\w-]*$/i', $id ) ) {
		return $output;
	}
	return $new . silver_responsive_style_tag( $id, $atts, array(
		'text_align' => array( 'selector' => $map['targets'][ $base ] ?? '&', 'property' => 'text-align' ),
	) );
}
// After Định vị, Khoảng cách, Viền and Màu nền (10, added first): it reuses their ID.
add_filter( 'do_shortcode_tag', 'silver_text_align_tag', 10, 3 );
