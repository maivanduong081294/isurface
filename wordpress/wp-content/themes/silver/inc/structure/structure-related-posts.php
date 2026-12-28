<?php
/**
 * Related posts under a single post (Blog > Blog Single Post > Related
 * posts), with the cards of the blog listings. Two positions:
 * - section: a full width section of its own after the section of the post
 *   (template-parts/posts/layout*.php, silver_after_blog), before the related
 *   products;
 * - article: at the end of the article (.article-inner,
 *   template-parts/posts/content-single.php), as wide as the post.
 *
 * Posts, in this order until the number is reached ("topic": a term of the
 * other taxonomies of the posts, e.g. a "service" taxonomy of the content
 * type tool):
 * 1. same topic and a tag in common;
 * 2. same topic and same category;
 * 3. same topic;
 * 4. a tag in common;
 * 5. same category.
 * Steps on a taxonomy the post has no term of are left out: a site with
 * categories and tags only goes by tag, then category.
 * Each step takes the posts published just before the current one, then the
 * latest ones: every post is linked by its neighbours, instead of all posts
 * linking to the same few recent ones.
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

/**
 * IDs of the related posts.
 *
 * @param int $post_id Post ID.
 * @param int $number  Most posts.
 * @return int[]
 */
function silver_related_post_ids( $post_id, $number ) {
	$category = null;
	$tags     = null;
	$topics   = array();
	foreach ( get_object_taxonomies( get_post_type( $post_id ), 'objects' ) as $taxonomy ) {
		if ( ! $taxonomy->public || 'post_format' === $taxonomy->name ) {
			continue;
		}
		$terms = get_the_terms( $post_id, $taxonomy->name );
		if ( ! $terms || is_wp_error( $terms ) ) {
			continue;
		}
		$clause = array(
			'taxonomy'         => $taxonomy->name,
			'terms'            => wp_list_pluck( $terms, 'term_id' ),
			'include_children' => false,
		);
		if ( 'category' === $taxonomy->name ) {
			$category = $clause;
		} elseif ( 'post_tag' === $taxonomy->name ) {
			$tags = $clause;
		} else {
			$topics[] = $clause;
		}
	}

	$steps = array();
	if ( $topics ) {
		$topics = array_merge( array( 'relation' => 'OR' ), $topics );
		if ( $tags ) {
			$steps[] = array( 'relation' => 'AND', $tags, $topics );
		}
		if ( $category ) {
			$steps[] = array( 'relation' => 'AND', $category, $topics );
		}
		$steps[] = $topics;
	}
	if ( $tags ) {
		$steps[] = array( $tags );
	}
	if ( $category ) {
		$steps[] = array( $category );
	}

	$ids  = array();
	$date = get_post_field( 'post_date', $post_id );
	foreach ( $steps as $tax_query ) {
		// Older posts first, then the latest ones.
		foreach ( array( array( array( 'before' => $date, 'inclusive' => true ) ), array() ) as $date_query ) {
			$missing = $number - count( $ids );
			if ( $missing < 1 ) {
				break 2;
			}
			$ids = array_merge( $ids, get_posts( array(
				'post_type'      => get_post_type( $post_id ),
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => $missing,
				'post__not_in'   => array_merge( array( $post_id ), $ids ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
				'tax_query'      => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery
				'date_query'     => $date_query,
				'orderby'        => array( 'date' => 'DESC', 'ID' => 'DESC' ),
				'fields'         => 'ids',
			) ) );
		}
	}

	return array_map( 'intval', apply_filters( 'silver_related_post_ids', $ids, $post_id, $number ) );
}

/**
 * Prints the related posts when they are on and set to this position.
 *
 * @param string $position article or section.
 */
function silver_related_posts( $position ) {
	$saved = 'article' === get_theme_mod( 'blog_related_position', 'section' ) ? 'article' : 'section';
	if ( $position !== $saved || ! is_singular( 'post' ) || ! get_theme_mod( 'blog_related', 0 ) ) {
		return;
	}

	$number = max( 1, min( 12, (int) get_theme_mod( 'blog_related_number', 6 ) ) );
	$ids    = silver_related_post_ids( (int) get_queried_object_id(), $number );
	if ( ! $ids ) {
		return;
	}

	$heading = trim( (string) get_theme_mod( 'blog_related_title', __( 'Bài viết liên quan', 'silver' ) ) );
	$title   = '' === $heading ? '' : silver_apply_shortcode( 'title', array(
		'text'     => esc_html( $heading ),
		'tag_name' => 'h2',
	) );

	// The cards of the blog listings (template-parts/posts/archive-items.php).
	$posts = silver_apply_shortcode( 'blog_posts', array_merge(
		array(
			'type'        => 'row',
			'depth'       => get_theme_mod( 'blog_posts_depth', 0 ),
			'depth_hover' => get_theme_mod( 'blog_posts_depth_hover', 0 ),
			'text_align'  => get_theme_mod( 'blog_posts_title_align', 'center' ),
			'show_date'   => get_theme_mod( 'blog_badge', 1 ) ? 'true' : 'false',
			'query'       => new WP_Query( array(
				'post_type'           => 'post',
				'post__in'            => $ids,
				'orderby'             => 'post__in',
				'posts_per_page'      => count( $ids ),
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			) ),
		),
		silver_blog_grid_columns(),
		silver_blog_item_default_atts()
	) );
	wp_reset_postdata();

	// Same band and spacing as the related products (silver-modern.css,
	// .blog-promo-section, .blog-promo-inner).
	$html = 'article' === $position
		? '<div class="blog-related-posts blog-promo-inner">' . $title . $posts . '</div>'
		: '<section class="section blog-promo-section blog-related-section"><div class="container blog-promo-inner">' . $title . $posts . '</div></section>';
	echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcode output.
}

/** The section, before the related products (5). */
function silver_related_posts_section() {
	silver_related_posts( 'section' );
}
add_action( 'silver_after_blog', 'silver_related_posts_section', 4 );
