<?php
/**
 * Màu nền (bg_color): a default option of every UX Builder element that has
 * no background of its own (inc/builder/option-normalize.php), in its Màu &
 * Nền group, per screen, a gradient too; printed here.
 *
 * The builder preview prints it with assets/js/builder/custom/css-value.js.
 */

/**
 * Elements that get the option here (the others have their own background:
 * Section, Col, Banner, Container, Text box...) and the part it goes on.
 *
 * @return array
 */
function silver_background_map() {
	static $map = null;
	if ( null === $map ) {
		$map = apply_filters( 'silver_background_map', array(
			'tags'    => array(
				'accordion', 'accordion-item', 'best_selling_products', 'block', 'blog_posts', 'bullet_item', 'button', 'col_grid',
				'divider', 'featured_products', 'follow', 'gap', 'logo', 'post_author', 'post_comments_count', 'post_content', 'post_created',
				'post_excerpt', 'post_meta', 'post_share', 'post_terms', 'post_thumbnail', 'post_title', 'product_item_add_to_cart',
				'product_item_attrs', 'product_item_badge', 'product_item_price', 'product_item_rating', 'products', 'recent_products', 'row',
				'sale_products', 'scroll_to', 'share', 'tab', 'tabgroup', 'team_member', 'term_count', 'term_description',
				'term_meta', 'term_thumbnail', 'term_title', 'text', 'title', 'top_rated_products', 'ux_banner_grid',
				'ux_breadcrumbs', 'ux_content_post_type_posts', 'ux_content_taxonomy_posts', 'ux_product_archive', 'ux_counter', 'ux_gallery', 'ux_html',
				'ux_instagram_feed', 'ux_lottie', 'ux_mega_menu', 'ux_mega_menu_item', 'ux_menu', 'ux_menu_link', 'ux_menu_title',
				'ux_nav', 'ux_pages', 'ux_payment_icons', 'ux_portfolio', 'ux_posts', 'ux_product_categories', 'ux_product_flip',
				'ux_products', 'ux_products_list', 'ux_quick_cart', 'ux_readmore', 'ux_shortcode', 'ux_sidebar', 'ux_stack',
				'ux_stack_spacer', 'ux_terms', 'ux_toc', 'ux_video', 'ux_wp_menu', 'video_button',
			),
			'targets' => array(
				'button'   => '> .button',
				'col_grid' => '> .col-inner',
			),
		) );
	}
	return $map;
}

/**
 * Whether the element gets the option.
 *
 * @param string $tag Shortcode tag.
 * @return bool
 */
function silver_background_applies( $tag ) {
	return in_array( preg_replace( '/_inner(?:_\d+)?$/', '', (string) $tag ), silver_background_map()['tags'], true );
}

/**
 * Prints the option after the output, on its root element (its ID, else a new
 * one), else on a wrapper div when the output is not one element.
 *
 * @param string       $output Shortcode output.
 * @param string       $tag    Shortcode tag.
 * @param array|string $attr   Shortcode attributes.
 * @return string
 */
function silver_background_tag( $output, $tag, $attr ) {
	if ( ! is_array( $attr ) || ! is_string( $output ) || '' === trim( $output ) || ! silver_background_applies( $tag ) ) {
		return $output;
	}
	$set = false;
	foreach ( $attr as $name => $value ) {
		if ( preg_match( '/^bg_color(?:__[a-z]+)?$/', (string) $name ) && '' !== trim( (string) $value ) ) {
			$set = true;
			break;
		}
	}
	if ( ! $set ) {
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
		$id  = 'silver-bg-' . wp_rand();
		$new = substr_replace( $output, ' id="' . esc_attr( $id ) . '"', $root[0] + 1 + strlen( $root[1] ), 0 );
	} else {
		$id  = 'silver-bg-' . wp_rand();
		$new = '<div id="' . esc_attr( $id ) . '" class="silver-bg-wrap">' . $output . '</div>';
	}
	if ( ! preg_match( '/^[a-z_][\w-]*$/i', $id ) ) {
		return $output;
	}
	$base   = preg_replace( '/_inner(?:_\d+)?$/', '', (string) $tag );
	$target = silver_background_map()['targets'][ $base ] ?? '&';
	// Colors only (a gradient goes to background-image: silver_responsive_style_tag()).
	$atts = array();
	foreach ( $attr as $name => $value ) {
		if ( preg_match( '/^bg_color(?:__[a-z]+)?$/', (string) $name ) ) {
			$value         = trim( (string) $value );
			$atts[ $name ] = ( silver_css_is_gradient( $value ) || '' !== silver_css_color_value( $value ) ) ? $value : '';
		}
	}
	// The style may be collected for the page (silver_inline_style_tag()) and
	// come back empty: the ID is needed either way.
	return $new . silver_responsive_style_tag( $id, $atts, array(
		'bg_color' => array( 'selector' => $target, 'property' => 'background-color' ),
	) );
}
// After Định vị, Khoảng cách and Viền (10, added first): it reuses their ID.
add_filter( 'do_shortcode_tag', 'silver_background_tag', 10, 3 );
