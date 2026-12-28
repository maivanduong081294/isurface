<?php

/**
 * Remove recent comments style
 */
function silver_remove_recent_comments_style() {
	add_filter( 'show_recent_comments_widget_style', '__return_false' );
}

add_action( 'widgets_init', 'silver_remove_recent_comments_style' );

/**
 * Generate excerpts without running the full the_content filter pipeline.
 */
function silver_trim_excerpt( $text = '', $post = null ) {
	$raw_excerpt = $text;

	if ( '' === trim( $text ) ) {
		$post = get_post( $post );
		$text = get_the_content( '', false, $post );
		$text = strip_shortcodes( $text );
		$text = excerpt_remove_blocks( $text );
		$text = excerpt_remove_footnotes( $text );
		$text = str_replace( ']]>', ']]&gt;', $text );

		$excerpt_length = (int) apply_filters( 'excerpt_length', (int) _x( '55', 'excerpt_length' ) );
		$excerpt_more   = apply_filters( 'excerpt_more', ' [&hellip;]' );
		$text           = wp_trim_words( $text, $excerpt_length, $excerpt_more );
	}

	return apply_filters( 'wp_trim_excerpt', $text, $raw_excerpt );
}

remove_filter( 'get_the_excerpt', 'wp_trim_excerpt' );
add_filter( 'get_the_excerpt', 'silver_trim_excerpt', 10, 2 );

/**
 * Apply custom post excerpt suffix based on user setting.
 */
function silver_excerpt_suffix() {
	return get_theme_mod( 'blog_excerpt_suffix', ' [...]' );
}
add_filter( 'excerpt_more', 'silver_excerpt_suffix' );


// Blog Article Classes
function silver_blog_article_classes() {
	$classes = array();
	if ( get_theme_mod( 'blog_posts_depth', 0 ) ) $classes[]       = 'has-shadow box-shadow-' . get_theme_mod( 'blog_posts_depth', 0 );
	if ( get_theme_mod( 'blog_posts_depth_hover', 0 ) ) $classes[] = 'box-shadow-' . get_theme_mod( 'blog_posts_depth_hover', 0 ) . '-hover';
	if ( ! empty( $classes ) ) echo implode( ' ', $classes );
}

// Add Custom Blog Header
function silver_custom_blog_header() {
	if ( get_theme_mod( 'blog_header' ) && is_home() ) {
		echo '<div class="blog-header-wrapper">' . do_shortcode( get_theme_mod( 'blog_header' ) ) . '</div>';
	}
}
add_action( 'silver_after_header', 'silver_custom_blog_header', 10 );

// Add transparent headers
function silver_blog_header_classes( $classes ) {
	// Add transparent header to product page if set.
	if ( is_singular( 'post' ) && get_theme_mod( 'blog_single_transparent', 0 ) ) {
		$classes[] = 'transparent has-transparent nav-dark toggle-nav-dark';
	}
	if ( get_theme_mod( 'blog_archive_transparent', 0 ) && is_home() ) {
		$classes[] = 'transparent has-transparent nav-dark toggle-nav-dark';
	}
	return $classes;
}

add_filter( 'silver_header_class', 'silver_blog_header_classes', 10 );


// Add Big blog header
function silver_single_page_header(){
  if(is_singular('post') && get_theme_mod('blog_post_style') == 'top'){
	   get_template_part( 'template-parts/posts/partials/single-featured', get_theme_mod('blog_post_style'));
	}
}
add_action('silver_after_header','silver_single_page_header', 10);


// Add Blog Archive title (and the archive breadcrumbs, which can show without it).
function silver_archive_title() {
	// The bar under the header may already print the title (silver_breadcrumbs_bar()).
	$show_title       = get_theme_mod( 'blog_archive_title', 1 ) && ( is_archive() || is_search() ) && ! silver_page_header_title_printed();
	$show_breadcrumbs = ! is_singular() && silver_blog_breadcrumbs_enabled() && ! silver_breadcrumbs_bar_printed();

	if ( $show_title || $show_breadcrumbs ) {
		get_template_part( 'template-parts/posts/partials/archive-title', null, array( 'show_title' => $show_title ) );
	}
}
add_action( 'silver_before_blog', 'silver_archive_title', 15 );

/**
 * Category list above the posts of the blog page and post categories.
 *
 * Customizer > Blog > Blog Layout > Category list: "Above the posts", or
 * "In the bar under the header" when the bar does not print the page title
 * (Breadcrumbs position = Default, transparent header...).
 */
function silver_blog_category_list() {
	if ( is_singular() || ! ( is_home() || is_category() ) ) {
		return;
	}

	$position = silver_blog_category_list_position();
	if ( 'content' !== $position && ! ( 'bar' === $position && ! silver_page_header_title_printed() ) ) {
		return;
	}

	$chips = silver_page_header_term_chips( 'category' );
	$html  = $chips ? silver_page_header_cats_html( $chips['cats'], $chips['cats_all'] ) : '';

	if ( '' !== $html ) {
		echo '<div class="row blog-category-list"><div class="col xlarge-12">' . $html . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in silver_page_header_cats_html().
	}
}
add_action( 'silver_before_blog', 'silver_blog_category_list', 20 );

/**
 * Heading of the list of posts on the blog page, archives and search results.
 * Customizer > Blog > Blog Layout > Posts list title, %s = the name of the
 * page (category, tag, author, blog page, search query). Empty: no heading.
 *
 * @return string Plain text, or ''.
 */
function silver_blog_list_title() {
	if ( is_singular() ) {
		return '';
	}

	$format = trim( (string) get_theme_mod( 'blog_list_title', '' ) );
	if ( '' === $format ) {
		return '';
	}

	if ( is_category() || is_tag() || is_tax() ) {
		$name = single_term_title( '', false );
	} elseif ( is_search() ) {
		$name = get_search_query();
	} elseif ( is_home() && ! is_front_page() && get_option( 'page_for_posts' ) ) {
		$name = get_the_title( (int) get_option( 'page_for_posts' ) );
	} else {
		add_filter( 'get_the_archive_title_prefix', '__return_empty_string' );
		$name = wp_strip_all_tags( get_the_archive_title() );
		remove_filter( 'get_the_archive_title_prefix', '__return_empty_string' );
	}

	$title = false !== strpos( $format, '%s' ) ? str_replace( '%s', (string) $name, $format ) : $format;

	return trim( (string) apply_filters( 'silver_blog_list_title', $title, $format, $name ) );
}

/**
 * The list heading as HTML (an H2 above the posts), or ''.
 *
 * Blog Layout > Posts list title display: "visible", or "sr" (screen
 * readers only: in the page outline, hidden on screen with the
 * .screen-reader-text class, no space in the layout).
 *
 * @return string
 */
function silver_blog_list_title_html() {
	$title = silver_blog_list_title();
	if ( '' === $title ) {
		return '';
	}

	$class = 'sr' === get_theme_mod( 'blog_list_title_display', 'visible' ) ? 'blog-list-title screen-reader-text' : 'blog-list-title';

	return '<h2 class="' . esc_attr( $class ) . '">' . esc_html( $title ) . '</h2>';
}


/**
 * Whether blog breadcrumbs are on for the current view.
 *
 * Blog > Blog Archive > Breadcrumbs: posts page, categories, tags, post
 * formats, author, date and search pages. Blog > Blog Single Post >
 * Breadcrumbs: single posts.
 *
 * @return bool
 */
function silver_blog_breadcrumbs_enabled() {
	if ( is_singular( 'post' ) ) {
		$enabled = get_theme_mod( 'blog_single_breadcrumbs', 0 );
	} elseif ( ( is_home() && ! is_front_page() ) || is_category() || is_tag() || is_tax( 'post_format' ) || is_author() || is_date() || is_search() ) {
		$enabled = get_theme_mod( 'blog_archive_breadcrumbs', 0 );
	} else {
		$enabled = false;
	}

	return (bool) apply_filters( 'silver_blog_breadcrumbs_enabled', $enabled );
}


/**
 * Outputs the blog breadcrumbs when enabled for the current view.
 *
 * Uses silver_breadcrumb() so the trail comes from the same source as the
 * shop: WooCommerce, or Yoast SEO / Rank Math / AIOSEO / SEOPress when their
 * breadcrumbs are turned on. Without any of them it falls back to
 * silver_blog_breadcrumb_fallback(). On single posts it prints once, for the
 * main post only (not for posts listed inside it).
 *
 * @param string $location "title" (archive/post title templates) or "header"
 *                         (silver_breadcrumbs_bar()). The title templates
 *                         print nothing once the bar under the header has
 *                         printed the breadcrumbs.
 */
function silver_blog_breadcrumbs( $location = 'title' ) {
	static $single_done = false;

	if ( ! silver_blog_breadcrumbs_enabled() || ( 'title' === $location && silver_breadcrumbs_bar_printed() ) ) {
		return;
	}

	if ( is_singular() ) {
		if ( $single_done || get_the_ID() !== get_queried_object_id() ) {
			return;
		}
		$single_done = true;
	}

	ob_start();
	silver_breadcrumb();
	$breadcrumb = trim( ob_get_clean() );

	if ( '' === $breadcrumb ) {
		$breadcrumb = silver_blog_breadcrumb_fallback();
	}

	if ( '' !== $breadcrumb ) {
		echo '<div class="blog-breadcrumbs">' . $breadcrumb . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the breadcrumb source.
	}
}


/**
 * Builds a blog breadcrumb trail when no WooCommerce or SEO plugin prints one.
 *
 * Same markup and options (Show home link, Breadcrumbs case and divider) as
 * the shop breadcrumbs, so both look alike.
 *
 * @return string Breadcrumb HTML, or an empty string when there is no trail.
 */
function silver_blog_breadcrumb_fallback() {
	$crumbs = array();

	if ( get_theme_mod( 'breadcrumb_home', 1 ) ) {
		$crumbs[] = array( _x( 'Home', 'breadcrumb', 'silver' ), home_url( '/' ) );
	}

	// CPTs of Công cụ > Loại nội dung: Home > CPT archive > terms > post.
	$content_crumbs = function_exists( 'silver_content_breadcrumb_crumbs' ) ? silver_content_breadcrumb_crumbs() : null;

	// Single posts: Home > root category > ... > main category > post, as the
	// WooCommerce breadcrumbs (no posts page crumb).
	$page_for_posts = (int) get_option( 'page_for_posts' );
	if ( $page_for_posts && null === $content_crumbs && ! is_home() && ! is_search() && ! is_singular() ) {
		$crumbs[] = array( get_the_title( $page_for_posts ), get_permalink( $page_for_posts ) );
	}

	if ( null !== $content_crumbs ) {
		$crumbs = array_merge( $crumbs, $content_crumbs );
	} elseif ( is_page() && ! is_front_page() ) {
		// Pages (Breadcrumbs element): Home > parent pages > page.
		foreach ( array_reverse( get_post_ancestors( get_queried_object_id() ) ) as $ancestor_id ) {
			$crumbs[] = array( get_the_title( $ancestor_id ), get_permalink( $ancestor_id ) );
		}
		$crumbs[] = array( single_post_title( '', false ), '' );
	} elseif ( is_singular() && ! is_singular( 'post' ) ) {
		// Other post types (Breadcrumbs element): Home > archive > post.
		$type = get_post_type_object( get_post_type( get_queried_object_id() ) );
		if ( $type && $type->has_archive ) {
			$crumbs[] = array( $type->labels->name, get_post_type_archive_link( $type->name ) );
		}
		$crumbs[] = array( single_post_title( '', false ), '' );
	} elseif ( is_post_type_archive() ) {
		$crumbs[] = array( post_type_archive_title( '', false ), '' );
	} elseif ( is_tax() && ! is_tax( 'post_format' ) ) {
		$crumbs = array_merge( $crumbs, silver_blog_breadcrumb_terms( get_queried_object() ) );
	} elseif ( is_singular( 'post' ) ) {
		$category = silver_post_main_category( get_queried_object_id() );
		if ( $category ) {
			$crumbs = array_merge( $crumbs, silver_blog_breadcrumb_terms( $category ) );
		}
		$crumbs[] = array( single_post_title( '', false ), '' );
	} elseif ( is_category() || is_tag() || is_tax( 'post_format' ) ) {
		$crumbs = array_merge( $crumbs, silver_blog_breadcrumb_terms( get_queried_object() ) );
	} elseif ( is_author() ) {
		$crumbs[] = array( get_the_author_meta( 'display_name', get_queried_object_id() ), '' );
	} elseif ( is_date() ) {
		// Pretty permalinks set year/monthnum/day, plain ones set m=YYYYMMDD.
		$m     = (string) get_query_var( 'm' );
		$year  = (int) ( get_query_var( 'year' ) ? get_query_var( 'year' ) : substr( $m, 0, 4 ) );
		$month = (int) ( get_query_var( 'monthnum' ) ? get_query_var( 'monthnum' ) : substr( $m, 4, 2 ) );
		$day   = (int) ( get_query_var( 'day' ) ? get_query_var( 'day' ) : substr( $m, 6, 2 ) );
		if ( $year ) {
			$crumbs[] = array( (string) $year, get_year_link( $year ) );
		}
		if ( $year && $month ) {
			$crumbs[] = array( $GLOBALS['wp_locale']->get_month( $month ), get_month_link( $year, $month ) );
		}
		if ( $year && $month && $day ) {
			$crumbs[] = array( (string) $day, get_day_link( $year, $month, $day ) );
		}
	} elseif ( is_search() ) {
		/* translators: %s: Search query. */
		$crumbs[] = array( sprintf( __( 'Search Results for: %s', 'silver' ), get_search_query() ), '' );
	} elseif ( is_home() && $page_for_posts ) {
		$crumbs[] = array( get_the_title( $page_for_posts ), '' );
	}

	$crumbs = apply_filters( 'silver_blog_breadcrumb_fallback_crumbs', $crumbs );

	if ( count( $crumbs ) < 2 ) {
		return '';
	}

	// Breadcrumbs > Ẩn mục cuối ở trang chi tiết: the trail ends at the
	// parent, which stays a link (at least two crumbs are kept).
	$link_last = false;
	if ( count( $crumbs ) > 2 && function_exists( 'silver_breadcrumb_hide_last' ) && silver_breadcrumb_hide_last() ) {
		array_pop( $crumbs );
		$link_last = true;
	}

	$items = array();
	$last  = count( $crumbs ) - 1;
	foreach ( array_values( $crumbs ) as $i => $crumb ) {
		if ( ( $i < $last || $link_last ) && ! empty( $crumb[1] ) ) {
			$items[] = '<a href="' . esc_url( $crumb[1] ) . '">' . esc_html( $crumb[0] ) . '</a>';
		} elseif ( $i === $last ) {
			$items[] = '<span class="breadcrumb-current" aria-current="page">' . esc_html( $crumb[0] ) . '</span>';
		} else {
			$items[] = esc_html( $crumb[0] );
		}
	}

	return '<nav class="breadcrumbs ' . esc_attr( get_theme_mod( 'breadcrumb_case', '' ) ) . '" aria-label="Breadcrumb">'
		. implode( ' <span class="divider" aria-hidden="true">' . silver_breadcrumb_divider() . '</span> ', $items )
		. '</nav>';
}


/**
 * The main category of a post: the primary category set in Yoast SEO or
 * Rank Math, else the first category.
 *
 * @param int $post_id Post ID.
 *
 * @return WP_Term|null
 */
function silver_post_main_category( $post_id ) {
	$categories = get_the_category( $post_id );

	if ( empty( $categories ) ) {
		return null;
	}

	foreach ( array( '_yoast_wpseo_primary_category', 'rank_math_primary_category' ) as $meta_key ) {
		$primary = (int) get_post_meta( $post_id, $meta_key, true );
		if ( ! $primary ) {
			continue;
		}
		foreach ( $categories as $category ) {
			if ( (int) $category->term_id === $primary ) {
				return $category;
			}
		}
	}

	return apply_filters( 'silver_post_main_category', $categories[0], $post_id );
}


/**
 * Crumbs for a term and its parents, top-level first.
 *
 * @param WP_Term $term Term.
 *
 * @return array List of array( name, url ).
 */
function silver_blog_breadcrumb_terms( $term ) {
	$crumbs = array();

	if ( ! $term instanceof WP_Term ) {
		return $crumbs;
	}

	foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $ancestor_id ) {
		$ancestor = get_term( $ancestor_id, $term->taxonomy );
		if ( $ancestor instanceof WP_Term ) {
			$crumbs[] = array( $ancestor->name, get_term_link( $ancestor ) );
		}
	}

	$link     = get_term_link( $term );
	$crumbs[] = array( $term->name, is_wp_error( $link ) ? '' : $link );

	return $crumbs;
}


// Remove the Auto scrolling if a Read more link is clicked
function silver_remove_more_link_scroll( $link ) {
	$link = preg_replace( '|#more-[0-9]+|', '', $link );
	return $link;
}
add_filter( 'the_content_more_link', 'silver_remove_more_link_scroll' );

// Add HTML after blog posts
function silver_before_blog_comments(){
    if(get_theme_mod('blog_after_post')){
        echo '<div class="html-before-comments mb">'.do_shortcode(get_theme_mod('blog_after_post')).'</div>';
    }
}
add_action('silver_before_comments','silver_before_blog_comments');

// Add button class to read more link
if( ! function_exists('silver_add_morelink_class') ) {
  function silver_add_morelink_class( $link, $text ) {
      return str_replace(
           'more-link'
          ,'more-link button primary smaller is-outline'
          ,$link
      );
  }
}
add_action( 'the_content_more_link', 'silver_add_morelink_class', 10, 2 );


/**
 * Display navigation to next/previous pages when applicable
 */
if ( ! function_exists( 'silver_content_nav' ) ) :

function silver_content_nav( $nav_id ) {
    global $wp_query, $post;

    // Don't print empty markup on single pages if there's nowhere to navigate.
    if ( is_single() ) {
        $previous = ( is_attachment() ) ? get_post( $post->post_parent ) : get_adjacent_post( false, '', true );
        $next = get_adjacent_post( false, '', false );

        if ( ! $next && ! $previous )
            return;
    }

    // Don't print empty markup in archives if there's only one page.
    if ( $wp_query->max_num_pages < 2 && ( is_home() || is_archive() || is_search() ) )
        return;

    $nav_class = ( is_single() ) ? 'navigation-post' : 'navigation-paging';

    ?>
    <?php if ( is_single() ) : // navigation links for single posts ?>
    <nav role="navigation" id="<?php echo esc_attr( $nav_id ); ?>" class="<?php echo $nav_class; ?>">
	<div class="flex-row next-prev-nav bt bb">
		<?php // A label above each title (.nav-post-label, silver-modern.css): "Previous post" / "Next post". ?>
		<div class="flex-col flex-grow nav-prev text-left">
			    <?php previous_post_link( '<div class="nav-previous">%link</div>', '<span class="nav-post-label">' . get_silver_icon( 'icon-angle-left' ) . esc_html__( 'Previous post', 'silver' ) . '</span><span class="nav-post-title">%title</span>' ); ?>

		</div>
		<div class="flex-col flex-grow nav-next text-right">
			    <?php next_post_link( '<div class="nav-next">%link</div>', '<span class="nav-post-label">' . esc_html__( 'Next post', 'silver' ) . get_silver_icon( 'icon-angle-right' ) . '</span><span class="nav-post-title">%title</span>' ); ?>
		</div>
	</div>

	<?php elseif ( $wp_query->max_num_pages > 1 && ( is_home() || is_archive() || is_search() ) ) : // navigation links for home, archive, and search pages ?>

	<div class="flex-row">
		<div class="flex-col flex-grow">
   <?php if ( get_next_posts_link() ) : ?>
        <div class="nav-previous"><?php next_posts_link( __( '<span class="icon-angle-left"></span> Older posts', 'silver' ) ); ?></div>
        <?php endif; ?>
		</div>
		<div class="flex-col flex-grow">
		  <?php if ( get_previous_posts_link() ) : ?>
		     <div class="nav-next"><?php previous_posts_link( __( 'Newer posts <span class="icon-angle-right"></span>', 'silver' ) ); ?></div>
		 <?php endif; ?>		</div>
	</div>
	<?php endif; ?>
    </nav>

    <?php
}
endif; // silver_content_nav


if ( ! function_exists( 'silver_comment' ) ) :
/**
 * Template for comments and pingbacks.
 *
 * Used as a callback by wp_list_comments() for displaying the comments.
 */
function silver_comment( $comment, $args, $depth ) {
	$GLOBALS['comment'] = $comment;
	switch ( $comment->comment_type ) :
		case 'pingback' :
		case 'trackback' :
	?>
	<li class="post pingback">
		<p><?php _e( 'Pingback:', 'silver' ); ?> <?php comment_author_link(); ?><?php edit_comment_link( __( 'Edit', 'silver' ), '<span class="edit-link">', '<span>' ); ?></p>
	<?php
			break;
		default :
	?>
	<li <?php comment_class(); ?> id="li-comment-<?php comment_ID(); ?>">
		<?php
		// Avatar on the left; author (and a "Post author" badge), date, the
		// text, then the reply / edit actions (silver-modern.css, .comment-list).
		// Product reviews have their own template (woocommerce_comments).
		$silver_by_author = $comment->user_id && (int) $comment->user_id === (int) get_post_field( 'post_author', $comment->comment_post_ID );
		?>
		<article id="comment-<?php comment_ID(); ?>" class="comment-inner">
			<div class="comment-author vcard">
				<?php echo get_avatar( $comment, 96 ); ?>
			</div>

			<div class="comment-main">
				<header class="comment-header">
					<cite class="fn"><?php echo get_comment_author_link( $comment ); // phpcs:ignore WordPress.Security.EscapeOutput ?></cite>
					<?php if ( $silver_by_author ) : ?>
						<span class="comment-badge"><?php esc_html_e( 'Post author', 'silver' ); ?></span>
					<?php endif; ?>
					<a class="comment-time" href="<?php echo esc_url( get_comment_link( $comment ) ); ?>">
						<time datetime="<?php comment_time( 'c' ); ?>"><?php printf( _x( '%1$s at %2$s', '1: date, 2: time', 'silver' ), get_comment_date(), get_comment_time() ); // phpcs:ignore WordPress.Security.EscapeOutput ?></time>
					</a>
				</header>

				<?php if ( '0' == $comment->comment_approved ) : ?>
					<p class="comment-awaiting-moderation"><?php esc_html_e( 'Your comment is awaiting moderation.', 'silver' ); ?></p>
				<?php endif; ?>

				<div class="comment-content"><?php comment_text(); ?></div>

				<div class="comment-actions">
					<?php
					comment_reply_link( array_merge( $args, array(
						'depth'     => $depth,
						'max_depth' => $args['max_depth'],
						'before'    => '<span class="reply">',
						'after'     => '</span>',
					) ) );
					edit_comment_link( __( 'Edit', 'silver' ), '<span class="edit-link">', '</span>' );
					?>
				</div>
			</div>
		</article>
	<?php
			break;
	endswitch;
}
endif; // ends check for silver_comment()

/**
 * Whether the theme links the author of a post to the author page
 * (Blog > Single post > Link to the author page).
 *
 * @return bool
 */
function silver_blog_author_link_enabled() {
	return (bool) get_theme_mod( 'blog_author_link', 1 );
}

if ( ! function_exists( 'silver_posted_on' ) ) :

	// Prints HTML with meta information for the current post-date/time and author.
	function silver_posted_on() {
		$time_string = '<time class="entry-date published updated" datetime="%1$s">%2$s</time>';
		if ( get_the_time( 'U' ) !== get_the_modified_time( 'U' ) ) {
			$time_string = '<time class="entry-date published" datetime="%1$s">%2$s</time><time class="updated" datetime="%3$s">%4$s</time>';
		}

		$time_string = sprintf( $time_string,
			esc_attr( get_the_date( 'c' ) ),
			esc_html( get_the_date() ),
			esc_attr( get_the_modified_date( 'c' ) ),
			esc_html( get_the_modified_date() )
		);

		$author = esc_html( get_the_author() );
		$author = silver_blog_author_link_enabled()
			? '<a class="url fn n" href="' . esc_url( get_author_posts_url( get_the_author_meta( 'ID' ) ) ) . '">' . $author . '</a>'
			: '<span class="fn n">' . $author . '</span>';

		echo sprintf(
			/* translators: %1$s: post date, %2$s: post author */
			wp_kses_post( _x( '<span class="posted-on">Posted on %1$s</span> <span class="byline">by %2$s</span>', 'post date by post author', 'silver' ) ),
			'<a href="' . esc_url( get_permalink() ) . '" rel="bookmark">' . $time_string . '</a>', // phpcs:ignore WordPress.Security.EscapeOutput
			'<span class="meta-author vcard">' . $author . '</span>' // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
		);
	}
endif;

/**
 * Alignment of the category, title and meta above a post
 * (template-parts/posts/partials/entry-header*.php): Blog Single Post > Title
 * align on single posts (it falls back to Blog Layout > Posts Title Align
 * until saved), Blog Layout > Posts Title Align elsewhere.
 *
 * @return string left, center or right.
 */
function silver_blog_title_align() {
	$align = get_theme_mod( 'blog_posts_title_align', 'center' );
	if ( is_single() ) {
		$align = get_theme_mod( 'blog_single_title_align', $align );
	}

	return in_array( $align, array( 'left', 'center', 'right' ), true ) ? $align : 'center';
}

/**
 * Meta line under the title of a single post (template-parts/posts/partials/
 * entry-title.php): the avatar and name of the author, the date (and the
 * update date when later).
 */
function silver_single_post_meta() {
	$author_id   = (int) get_the_author_meta( 'ID' );
	$author_link = silver_blog_author_link_enabled();
	$items       = array();

	$published = '<time class="entry-date published" datetime="' . esc_attr( get_the_date( 'c' ) ) . '">' . esc_html( get_the_date() ) . '</time>';
	$items[]   = '<span class="entry-meta__item posted-on">' . $published . '</span>';

	// Updated a day or more after it was published.
	if ( get_the_modified_time( 'U' ) - get_the_time( 'U' ) >= DAY_IN_SECONDS ) {
		$items[] = '<span class="entry-meta__item entry-meta__updated">' . sprintf(
			/* translators: %s: date the post was last updated */
			esc_html__( 'Updated %s', 'silver' ),
			'<time class="entry-date-updated" datetime="' . esc_attr( get_the_modified_date( 'c' ) ) . '">' . esc_html( get_the_modified_date() ) . '</time>'
		) . '</span>';
	}
	?>
	<div class="entry-meta entry-meta--single">
		<?php if ( $author_link ) : ?>
		<a class="entry-meta__author byline vcard" href="<?php echo esc_url( get_author_posts_url( $author_id ) ); ?>">
		<?php else : ?>
		<span class="entry-meta__author byline vcard">
		<?php endif; ?>
			<?php echo silver_author_avatar( $author_id, 64, 'entry-meta__avatar' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the function. ?>
			<span class="fn"><?php echo esc_html( get_the_author() ); ?></span>
		<?php echo $author_link ? '</a>' : '</span>'; ?>
		<?php echo implode( '', $items ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?>
	</div>
	<?php
}

/**
 * Content with a table of contents in the article style ([ux_toc],
 * inc/shortcodes/ux_toc.php): after the first paragraph (the introduction),
 * a card "Table of contents" that opens and closes, open at first; the
 * sections in two columns from 850px (silver-modern.css, .post-toc). Used by
 * blog posts (silver_single_post_toc()) and the Description tab of products
 * (silver_product_description_toc_tab()).
 *
 * @param string $html Content (filtered).
 * @param array  $atts [ux_toc] attributes, over the article defaults.
 * @param int    $min  Fewest headings of the first two levels for a list.
 *
 * @return string The content, with the list when there are enough headings.
 */
function silver_content_toc( $html, $atts = array(), $min = 3 ) {
	if ( ! function_exists( 'silver_toc_shortcode' ) ) {
		return $html;
	}

	$atts = wp_parse_args( $atts, array(
		'_id'      => 'post-toc',
		'class'    => 'post-toc',
		'title'    => __( 'Table of contents', 'silver' ),
		'levels'   => 'h2,h3',
		'position' => 'top',
		'mobile'   => 'bar',
		'collapse' => 'open',
	) );

	// Headings of the listed levels ("h2,h3" -> h2|h3).
	$tags = implode( '|', array_filter( array_map( 'trim', explode( ',', strtolower( $atts['levels'] ) ) ), function ( $tag ) {
		return (bool) preg_match( '/^h[2-6]$/', $tag );
	} ) );
	if ( '' === $tags || preg_match_all( '/<(?:' . $tags . ')[\s>]/i', $html ) < $min ) {
		return $html;
	}

	// The introduction stays above the list (list at the top only; a list
	// next to the content runs along all of it).
	$intro = '';
	if ( 'top' === $atts['position'] && preg_match( '#^\s*<p\b[^>]*>.*?</p>#is', $html, $match ) ) {
		$intro = $match[0];
		$html  = substr( $html, strlen( $match[0] ) );
	}

	return $intro . silver_toc_shortcode( $atts, $html, 'ux_toc' );
}

/**
 * Content of a single post with the table of contents of its h2 / h3
 * headings. Blog Single Post > Table of contents; only from 3 headings.
 * - With a sidebar: a card after the introduction (silver_content_toc()).
 * - Without one (Blog Post Single Layout > No sidebar): the headings get
 *   their ids here and the list is kept for silver_single_post_side_toc(),
 *   which template-parts/posts/layout.php prints in a sidebar column, in the
 *   place of the sidebar.
 *
 * @param string $html Filtered content (the_content).
 *
 * @return string
 */
function silver_single_post_toc( $html ) {
	if ( ! get_theme_mod( 'blog_single_toc', 1 ) || ! function_exists( 'silver_toc_parse' ) ) {
		return $html;
	}

	$min = (int) apply_filters( 'silver_single_post_toc_min_headings', 3 );

	if ( 'no-sidebar' === get_theme_mod( 'blog_post_layout', 'right-sidebar' ) ) {
		$parsed = silver_toc_parse( $html, array( 'h2', 'h3' ) );
		if ( count( $parsed['headings'] ) < $min ) {
			return $html;
		}
		$title = __( 'Table of contents', 'silver' );

		$GLOBALS['silver_post_side_toc'] = '<nav class="ux-toc is-sticky" aria-label="' . esc_attr( $title ) . '" data-title="' . esc_attr( $title ) . '">'
			. '<div class="ux-toc__title">' . esc_html( $title ) . '</div>'
			. silver_toc_list_html( $parsed['headings'], 'h2' )
			. '</nav>';

		return $parsed['html'];
	}

	return silver_content_toc( $html, apply_filters( 'silver_single_post_toc_atts', array() ), $min );
}

/**
 * The table of contents of the post in the sidebar column (No sidebar
 * layout, silver_single_post_toc()), once the content has been printed.
 *
 * @return string The <nav>, or '' when the post has no list.
 */
function silver_single_post_side_toc() {
	return isset( $GLOBALS['silver_post_side_toc'] ) ? (string) $GLOBALS['silver_post_side_toc'] : '';
}

function silver_featured_sticky_posts( $query ) {
	if ( get_theme_mod( 'blog_featured', '' ) && $query->is_home() && $query->is_main_query() ) {
		$query->set( 'ignore_sticky_posts', 1 );
		if ( get_theme_mod( 'blog_hide_sticky', 0 ) ) $query->set( 'post__not_in', get_option( 'sticky_posts' ) );
	}
}
add_action( 'pre_get_posts', 'silver_featured_sticky_posts' );


// Filter in a link to a content ID attribute for the next/previous image links on image attachment pages
function silver_enhanced_image_navigation( $url, $id ) {
  if ( ! is_attachment() && ! wp_attachment_is_image( $id ) )
    return $url;

  $image = get_post( $id );
  if ( ! empty( $image->post_parent ) && $image->post_parent != $id )
    $url .= '#main';

  return $url;
}
add_filter( 'attachment_link', 'silver_enhanced_image_navigation', 10, 2 );


/**
 * The older Two Col / Three Col posts layouts are the Grid layout now. They
 * read as "grid" everywhere (templates and the Customizer, whose image
 * choices no longer list them and would otherwise fall back to the default
 * "normal"); the saved value stays as it is (see silver_blog_grid_columns()).
 *
 * @param mixed $value Saved Posts Layout.
 * @return mixed
 */
function silver_blog_style_legacy_grid( $value ) {
	return in_array( $value, array( '2-col', '3-col' ), true ) ? 'grid' : $value;
}
add_filter( 'theme_mod_blog_style', 'silver_blog_style_legacy_grid' );
add_filter( 'theme_mod_blog_style_archive', 'silver_blog_style_legacy_grid' );

if ( ! function_exists( 'silver_blog_grid_columns' ) ) {
	/**
	 * Columns of the blog Grid layout as blog_posts / repeater attributes,
	 * mobile first: "columns" (Mobile), "columns__md" (Tablet portrait),
	 * "columns__ml" (Tablet landscape, empty = Tablet portrait carries on) and
	 * "columns__lg" (Desktop), from Blog Layout > Posts per row.
	 *
	 * @param int|null $desktop Desktop columns while "Posts per row - Desktop"
	 *                          was never saved. Null: 2 when the layout in use
	 *                          is still saved as the older Two Col, else 3
	 *                          (the option default).
	 * @return array
	 */
	function silver_blog_grid_columns( $desktop = null ) {
		$saved = get_theme_mod( 'blog_columns', '' );

		if ( null === $desktop ) {
			// The raw saved layout (get_theme_mod() reads "2-col" as "grid").
			$mods    = (array) get_theme_mods();
			$setting = ( ! empty( $mods['blog_style_archive'] ) && ( is_archive() || is_search() ) ) ? 'blog_style_archive' : 'blog_style';
			$desktop = isset( $mods[ $setting ] ) && '2-col' === $mods[ $setting ] ? 2 : 3;
		}

		return array(
			'columns'     => max( 1, (int) get_theme_mod( 'blog_columns_mobile', 1 ) ),
			'columns__md' => max( 1, (int) get_theme_mod( 'blog_columns_tablet', 2 ) ),
			'columns__ml' => (int) get_theme_mod( 'blog_columns_tablet_landscape', 0 ) ?: '',
			'columns__lg' => max( 1, (int) ( '' === $saved || null === $saved ? $desktop : $saved ) ),
		);
	}
}

if ( ! function_exists( 'silver_blog_item_atts' ) ) {
	/**
	 * Saved post card options (Blog > Post card) as blog_posts attributes.
	 * Options left on "Use style default" are not in the result.
	 *
	 * @return array
	 */
	function silver_blog_item_atts() {
		$atts = array();
		foreach ( require get_template_directory() . '/inc/helpers/blog-post-item-options.php' as $attribute => $field ) {
			$value = get_theme_mod( 'blog_item_' . $attribute, '' );
			if ( '' === $value || null === $value ) {
				continue;
			}
			if ( isset( $field['choices'] ) && 'select' === $field['type'] && ! array_key_exists( $value, $field['choices'] ) ) {
				continue;
			}
			$atts[ $attribute ] = 'excerpt_length' === $attribute ? max( 5, min( 100, (int) $value ) ) : $value;
		}
		return $atts;
	}
}

if ( ! function_exists( 'silver_blog_item_default_atts' ) ) {
	/**
	 * Defaults of the blog_posts element from the theme options: Post Item
	 * Style and the post card options.
	 *
	 * @return array
	 */
	function silver_blog_item_default_atts() {
		$atts  = silver_blog_item_atts();
		$style = (string) get_theme_mod( 'blog_post_item_style', '' );
		if ( in_array( $style, array( 'none', 'default', 'normal', 'overlay', 'shade', 'vertical', 'label', 'push', 'badge', 'bounce' ), true ) ) {
			$atts['style'] = $style;
		}
		return $atts;
	}
}

if ( ! function_exists( 'silver_blog_has_item_atts' ) ) {
	/**
	 * Whether a post card option is set: the Normal and Inline layouts, which
	 * have their own markup, then show their posts as cards. The column spacing
	 * alone does not count (one post per row).
	 *
	 * @return bool
	 */
	function silver_blog_has_item_atts() {
		return (bool) array_diff_key( silver_blog_item_atts(), array( 'col_spacing' => '' ) );
	}
}

// Numbered Pagination
if ( !function_exists( 'silver_posts_pagination' ) ) {

    function  silver_posts_pagination() {

        $prev_arrow = is_rtl() ? get_silver_icon('icon-angle-right') : get_silver_icon('icon-angle-left');
        $next_arrow = is_rtl() ? get_silver_icon('icon-angle-left') : get_silver_icon('icon-angle-right');

        global $wp_query;
        $total = $wp_query->max_num_pages;
        $big = 999999999; // need an unlikely integer
        if( $total > 1 )  {

             if( !$current_page = get_query_var('paged') )
                 $current_page = 1;
             if( get_option('permalink_structure') ) {
                 $format = 'page/%#%/';
             } else {
                 $format = '&paged=%#%';
             }
            $pages = paginate_links(array(
                'base'          => str_replace( $big, '%#%', esc_url( get_pagenum_link( $big ) ) ),
                'format'        => $format,
                'current'       => max( 1, get_query_var('paged') ),
                'total'         => $total,
                'end_size'      => 1, // Short enough for one line on phones: ‹ 1 … 3 4 5 … 15 ›.
                'mid_size'      => 1,
                'type'          => 'array',
                'prev_text'     => $prev_arrow,
                'next_text'     => $next_arrow,
             ) );

            if( is_array( $pages ) ) {
                $paged = ( get_query_var('paged') == 0 ) ? 1 : get_query_var('paged');
                echo '<ul class="page-numbers nav-pagination links text-center">';
                foreach ( $pages as $page ) {
					$page = str_replace("page-numbers","page-number",$page);
					$page = str_replace( '<a class="next page-number', '<a aria-label="' . esc_attr__( 'Next', 'silver' ) . '" class="next page-number', $page );
					$page = str_replace( '<a class="prev page-number', '<a aria-label="' . esc_attr__( 'Previous', 'silver' ) . '" class="prev page-number', $page );
					echo "<li>$page</li>";
                }
               echo '</ul>';

               /**
                * After the numbered pagination of a blog archive (there is
                * a next page). The Load more button hooks in here.
                */
               do_action( 'silver_after_posts_pagination' );
            }
        }
    }

}
