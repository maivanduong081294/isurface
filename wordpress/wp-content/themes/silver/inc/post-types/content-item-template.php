<?php
/**
 * Template of the items of posts, products and CPTs in the listings
 * (blog and archive pages, Blog posts / Posts elements without a template,
 * shop pages, Products elements, related products...).
 *
 * - Products: the UX Block of the theme options (WooCommerce > Product card >
 *   "UX Block làm item sản phẩm"), else the product item
 *   (woocommerce/content-product.php), also in a list of posts.
 * - Blog posts: the UX Block of the theme options (Blog > Posts layout >
 *   "UX Block làm item bài viết"), else the post item.
 * - CPTs of the tool: the UX Block of the CPT (Loại nội dung > Item trong
 *   danh sách), else as the blog posts.
 *
 * A Posts element with its own template keeps it. The UX Block shows the
 * post of the item with the Post Item elements (Post Title, Post Image...).
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

/**
 * UX Block used as the item of the posts of a post type.
 *
 * @param string $post_type Post type.
 * @return WP_Post|null null: the item of the theme (product item for the
 *                      products, post item for the others).
 */
function silver_item_template_block( $post_type ) {
	static $cache = array();
	$post_type = (string) $post_type;
	if ( array_key_exists( $post_type, $cache ) ) {
		return $cache[ $post_type ];
	}

	if ( 'product' === $post_type ) {
		$path = (string) get_theme_mod( 'product_item_block', '' );
		$block = silver_item_template_get_block( $path );
	} elseif ( 'post' === $post_type ) {
		$block = silver_item_template_get_block( (string) get_theme_mod( 'blog_item_block', '' ) );
	} else {
		$type = silver_content_types_config()['post_types'][ $post_type ] ?? null;
		$block = is_array( $type ) ? silver_item_template_get_block( (string) ( $type['item_block'] ?? '' ) ) : null;
		// CPTs without their own block: as the blog posts.
		$block = $block ?: silver_item_template_block( 'post' );
	}

	$cache[ $post_type ] = $block;
	return $block;
}

/**
 * Published UX Block by its path ('' or '0' = none).
 *
 * @param string $path Block path (slug).
 * @return WP_Post|null
 */
function silver_item_template_get_block( $path ) {
	if ( '' === $path || '0' === $path || ! function_exists( 'silver_content_get_layout_block' ) ) {
		return null;
	}
	return silver_content_get_layout_block( $path );
}

/**
 * Whether a query shows a post (not a product) with a UX Block item: the
 * archive templates with their own markup then show their posts as items.
 *
 * @param WP_Query|null $query Query; null = the main query.
 * @return bool
 */
function silver_item_template_query_uses_block( $query = null ) {
	$query = $query ?? $GLOBALS['wp_query'];
	if ( ! $query instanceof WP_Query || empty( $query->posts ) ) {
		return false;
	}
	foreach ( array_unique( wp_list_pluck( $query->posts, 'post_type' ) ) as $post_type ) {
		if ( 'product' !== $post_type && silver_item_template_block( $post_type ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Content of a UX Block item for the current post of the loop.
 *
 * @param WP_Post $block UX Block.
 * @return string
 */
function silver_item_template_render( $block ) {
	static $depth = 0;
	// A block showing a list of posts that uses this block again.
	if ( $depth >= 3 ) {
		return '';
	}
	$depth++;
	// "Link hiện tại" of the elements of the block: the post of the item.
	$GLOBALS['silver_ux_posts_item'] = ( $GLOBALS['silver_ux_posts_item'] ?? 0 ) + 1;
	$html = do_shortcode( $block->post_content );
	$GLOBALS['silver_ux_posts_item']--;
	$depth--;
	return $html;
}
