<?php
/**
 * Combined taxonomy URLs: list the posts that belong to a prefix term (e.g. a
 * product category) and a term of a taxonomy set with "url_prefix_taxonomy".
 *
 * Three URL sources ("combo_source" of the taxonomy), as the breadcrumbs:
 * - auto (default): "{prefix term link}/{term}/", e.g.
 *   /product-category/men/t-shirts/may-lanh/, for every pair with posts (or
 *   with a combined page);
 * - child: the slug of the combined page under the prefix term, e.g.
 *   /product-category/men/t-shirts/t-shirts-may-lanh/;
 * - page: the slug of the combined page in place of the prefix term, e.g.
 *   /product-category/men/t-shirts-may-lanh/.
 * With child / page, a pair without a combined page has no URL. Every
 * combined page (hidden CPT silver_combo_page, one per pair, any source)
 * gives the title, content and Rank Math SEO of its URL.
 *
 * The URL is only resolved when WordPress finds nothing else at the path
 * (pages, posts and other archives keep priority).
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

const SILVER_COMBO_PAGE_TYPE = 'silver_combo_page';

/** Post meta of a combined page: its layout ('' = the taxonomy's), and its UX Block ID. */
const SILVER_COMBO_LAYOUT       = '_silver_combo_layout';
const SILVER_COMBO_LAYOUT_BLOCK = '_silver_combo_layout_block';

/**
 * Taxonomies that can be the prefix of a combined URL.
 *
 * @return string[]
 */
function silver_content_combo_prefix_choices() {
	$names = array();
	foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $name => $taxonomy ) {
		if ( 'post_format' !== $name && $taxonomy->rewrite && $taxonomy->publicly_queryable ) {
			$names[] = $name;
		}
	}
	return $names;
}

/**
 * Configured combinations.
 *
 * @return array<string, string> taxonomy => prefix taxonomy
 */
function silver_content_combo_taxonomies( $config ) {
	$combos = array();
	foreach ( $config['taxonomies'] as $key => $settings ) {
		$prefix = $settings['url_prefix_taxonomy'] ?? '';
		if ( '' !== $prefix && $prefix !== $key && ! empty( $settings['public'] ) && taxonomy_exists( $key ) && taxonomy_exists( $prefix ) ) {
			$combos[ $key ] = $prefix;
		}
	}
	return $combos;
}

/**
 * URL source of a combined taxonomy: "auto", "child" or "page".
 */
function silver_content_combo_source( $taxonomy, $config = null ) {
	$config = $config ?? silver_content_types_config();
	$source = $config['taxonomies'][ $taxonomy ]['combo_source'] ?? '';
	return in_array( $source, array( 'page', 'child' ), true ) ? $source : 'auto';
}

/**
 * Whether the URLs of a combined taxonomy come from its combined pages.
 */
function silver_content_combo_uses_page( $taxonomy, $config = null ) {
	return 'auto' !== silver_content_combo_source( $taxonomy, $config );
}

/**
 * Combinations whose URLs come from combined pages.
 *
 * @return array<string, string> taxonomy => prefix taxonomy
 */
function silver_content_combo_page_taxonomies( $config = null ) {
	$config = $config ?? silver_content_types_config();
	return array_filter( silver_content_combo_taxonomies( $config ), static function ( $taxonomy ) use ( $config ) {
		return silver_content_combo_uses_page( $taxonomy, $config );
	}, ARRAY_FILTER_USE_KEY );
}

/**
 * Whether a combined URL is free: no post, page or term link uses it.
 */
function silver_content_combo_url_available( $url, $config ) {
	static $cache = array();
	if ( isset( $cache[ $url ] ) ) {
		return $cache[ $url ];
	}

	$path = silver_content_link_path( $url );
	$available = ! url_to_postid( $url );
	if ( $available ) {
		// A term at the same path, e.g. a child category with the same slug.
		$terms = get_terms( array(
			'taxonomy'   => silver_content_combo_prefix_choices(),
			'slug'       => sanitize_title( rawurldecode( basename( $path ) ) ),
			'hide_empty' => false,
		) );
		foreach ( is_wp_error( $terms ) ? array() : $terms as $other ) {
			$other_url = get_term_link( $other );
			if ( ! is_wp_error( $other_url ) && $path === silver_content_link_path( $other_url ) ) {
				$available = false;
				break;
			}
		}
	}
	if ( $available ) {
		global $wp_rewrite;
		$relative = trim( substr( $path, strlen( trim( (string) wp_parse_url( get_option( 'home' ), PHP_URL_PATH ), '/' ) ) ), '/' );
		if ( $wp_rewrite->root && str_starts_with( $relative, trim( $wp_rewrite->root, '/' ) . '/' ) ) {
			$relative = substr( $relative, strlen( trim( $wp_rewrite->root, '/' ) ) + 1 );
		}
		$available = ! silver_content_post_at_taxonomy_path( $relative, $config );
	}
	$cache[ $url ] = $available;
	return $available;
}

/**
 * Term link usable as the base of a combined URL, or ''.
 */
function silver_content_combo_prefix_url( $prefix_term ) {
	$url = get_term_link( $prefix_term );
	if ( is_wp_error( $url ) || ! $url || wp_parse_url( $url, PHP_URL_QUERY ) || wp_parse_url( $url, PHP_URL_FRAGMENT ) ) {
		return '';
	}
	return $url;
}

/**
 * Automatic combined URL "{prefix term link}/{term}/", without any check.
 */
function silver_content_combo_auto_url( $prefix_term, $term ) {
	$prefix_url = silver_content_combo_prefix_url( $prefix_term );
	return '' === $prefix_url ? '' : user_trailingslashit( trailingslashit( $prefix_url ) . $term->slug, 'category' );
}

/**
 * URL of a combined page: its slug next to the prefix term ("page", e.g.
 * /product-category/men/t-shirts-may-lanh/ for the prefix "T-Shirts") or
 * under it ("child", /product-category/men/t-shirts/t-shirts-may-lanh/).
 *
 * @param string $source page or child.
 */
function silver_content_combo_page_url( $prefix_term, $page, $source = 'page' ) {
	$prefix_url = silver_content_combo_prefix_url( $prefix_term );
	if ( '' === $prefix_url || '' === $page->post_name ) {
		return '';
	}
	$parent = 'child' === $source ? $prefix_url : preg_replace( '~/[^/]+/?$~', '', $prefix_url );
	return user_trailingslashit( trailingslashit( $parent ) . $page->post_name, 'category' );
}

/**
 * Pair of terms of a combined page.
 *
 * @return WP_Term[]|null array( prefix term, term )
 */
function silver_content_combo_page_pair( $page ) {
	$taxonomy = (string) get_post_meta( $page->ID, '_silver_combo_taxonomy', true );
	$prefix = silver_content_combo_taxonomies( silver_content_types_config() )[ $taxonomy ] ?? '';
	if ( '' === $prefix ) {
		return null;
	}
	$prefix_term = get_term( (int) get_post_meta( $page->ID, '_silver_combo_prefix', true ), $prefix );
	$term = get_term( (int) get_post_meta( $page->ID, '_silver_combo_term', true ), $taxonomy );
	return $prefix_term instanceof WP_Term && $term instanceof WP_Term ? array( $prefix_term, $term ) : null;
}

/**
 * Published combined page of a pair in the current language (oldest first).
 */
function silver_content_combo_page_for( $prefix_term, $term ) {
	static $map = null;
	if ( null === $map ) {
		if ( ! post_type_exists( SILVER_COMBO_PAGE_TYPE ) ) {
			return null;
		}
		$map = array();
		$pages = get_posts( array(
			'post_type'        => SILVER_COMBO_PAGE_TYPE,
			'post_status'      => 'publish',
			'posts_per_page'   => -1,
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'lang'             => '',
			'no_found_rows'    => true,
			'suppress_filters' => true,
		) );
		foreach ( $pages as $page ) {
			$key = get_post_meta( $page->ID, '_silver_combo_taxonomy', true ) . '|' . (int) get_post_meta( $page->ID, '_silver_combo_prefix', true ) . '|' . (int) get_post_meta( $page->ID, '_silver_combo_term', true );
			$map[ $key ][] = $page;
		}
	}
	foreach ( $map[ $term->taxonomy . '|' . $prefix_term->term_id . '|' . $term->term_id ] ?? array() as $page ) {
		if ( silver_content_language_matches( $page->ID ) ) {
			return $page;
		}
	}
	return null;
}

/**
 * Combined page of a pair (title, content, SEO). Every combined taxonomy can
 * have them; with the "page" URL source the page also gives the URL.
 */
function silver_content_combo_page( $prefix_term, $term ) {
	return silver_content_combo_page_for( $prefix_term, $term );
}

/**
 * URL a combined page is shown at: its slug next to the prefix term (page
 * source), else the automatic URL of its pair. No availability check.
 *
 * @param WP_Post   $page Combined page.
 * @param WP_Term[] $pair array( prefix term, term ).
 */
function silver_content_combo_page_link( $page, $pair ) {
	$source = silver_content_combo_source( $pair[1]->taxonomy );
	return 'auto' !== $source
		? silver_content_combo_page_url( $pair[0], $page, $source )
		: silver_content_combo_auto_url( $pair[0], $pair[1] );
}

/**
 * Combined URL of two terms, or '' when the pair is not configured, has no
 * combined page (page source) or the URL is used by something else.
 *
 * @param WP_Term|int $prefix_term Term of the prefix taxonomy (e.g. category).
 * @param WP_Term|int $term        Term of the taxonomy with url_prefix_taxonomy.
 */
function silver_content_combo_link( $prefix_term, $term ) {
	global $wp_rewrite;
	$prefix_term = get_term( $prefix_term );
	$term = get_term( $term );
	if ( ! $wp_rewrite->using_permalinks() || ! $prefix_term instanceof WP_Term || ! $term instanceof WP_Term ) {
		return '';
	}
	$config = silver_content_types_config();
	if ( ( silver_content_combo_taxonomies( $config )[ $term->taxonomy ] ?? '' ) !== $prefix_term->taxonomy ) {
		return '';
	}

	$source = silver_content_combo_source( $term->taxonomy, $config );
	if ( 'auto' !== $source ) {
		$page = silver_content_combo_page_for( $prefix_term, $term );
		$url = $page ? silver_content_combo_page_url( $prefix_term, $page, $source ) : '';
	} else {
		$url = silver_content_combo_auto_url( $prefix_term, $term );
	}
	return '' !== $url && silver_content_combo_url_available( $url, $config ) ? $url : '';
}

/**
 * Term whose template and layout the combined archive uses: the prefix term
 * (default: category → blog layout, product_cat → WooCommerce shop template)
 * or, with "combo_template" = "self", the term itself.
 */
function silver_content_combo_main_term( $prefix_term, $term ) {
	$settings = silver_content_types_config()['taxonomies'][ $term->taxonomy ] ?? array();
	return 'self' === ( $settings['combo_template'] ?? '' ) ? $term : $prefix_term;
}

function silver_content_combo_tax_query( $prefix_term, $term ) {
	$main = silver_content_combo_main_term( $prefix_term, $term );
	$other = $main === $term ? $prefix_term : $term;
	// The main term first: it becomes the queried object of the archive
	// (also in pre_get_posts, e.g. for the WooCommerce product query).
	return array(
		'relation' => 'AND',
		array( 'taxonomy' => $main->taxonomy, 'field' => 'slug', 'terms' => $main->slug ),
		array( 'taxonomy' => $other->taxonomy, 'field' => 'slug', 'terms' => $other->slug ),
	);
}

function silver_content_combo_has_posts( $prefix_term, $term ) {
	$query = new WP_Query( array(
		'tax_query'              => silver_content_combo_tax_query( $prefix_term, $term ),
		'posts_per_page'         => 1,
		'fields'                 => 'ids',
		'no_found_rows'          => true,
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
	) );
	return (bool) $query->posts;
}

/**
 * What a request path is: a combined archive, or an old automatic URL of a
 * taxonomy that now uses combined pages.
 *
 * @return array|null array( 'terms' => array( prefix term, term ), 'page' => WP_Post|null )
 *                    or array( 'redirect' => url ).
 */
function silver_content_combo_match_path( $path, $config ) {
	$parts = explode( '/', $path );
	if ( ! silver_content_combo_taxonomies( $config ) || in_array( '', $parts, true ) ) {
		return null;
	}
	$requested = silver_content_link_path( silver_content_taxonomy_path_url( $path ) );
	$slug = sanitize_title( rawurldecode( end( $parts ) ) );

	// Combined page: the last segment is its slug.
	if ( silver_content_combo_page_taxonomies( $config ) ) {
		$pages = get_posts( array(
			'post_type'        => SILVER_COMBO_PAGE_TYPE,
			'name'             => $slug,
			'post_status'      => 'publish',
			'posts_per_page'   => -1,
			'lang'             => '',
			'no_found_rows'    => true,
			'suppress_filters' => true,
		) );
		foreach ( $pages as $page ) {
			$pair = silver_content_language_matches( $page->ID ) ? silver_content_combo_page_pair( $page ) : null;
			$current = $pair ? silver_content_combo_page_for( $pair[0], $pair[1] ) : null;
			if ( $current && $current->ID === $page->ID && $requested === silver_content_link_path( silver_content_combo_link( $pair[0], $pair[1] ) ) ) {
				return array( 'terms' => $pair, 'page' => $page );
			}
		}
	}

	// Automatic URL: "{prefix term path}/{term-slug}".
	if ( count( $parts ) < 2 ) {
		return null;
	}
	$prefix_slug = sanitize_title( rawurldecode( $parts[ count( $parts ) - 2 ] ) );
	foreach ( silver_content_combo_taxonomies( $config ) as $taxonomy => $prefix ) {
		$term = get_term_by( 'slug', $slug, $taxonomy );
		$prefix_term = $term ? get_term_by( 'slug', $prefix_slug, $prefix ) : null;
		if ( ! $term || ! $prefix_term
			|| ! silver_content_language_matches( $term->term_id, 'term' ) || ! silver_content_language_matches( $prefix_term->term_id, 'term' ) ) {
			continue;
		}
		$auto = silver_content_combo_auto_url( $prefix_term, $term );
		if ( '' === $auto || $requested !== silver_content_link_path( $auto ) ) {
			continue;
		}
		if ( silver_content_combo_uses_page( $taxonomy, $config ) ) {
			// Old automatic URL: moved to the combined page, if any.
			$url = silver_content_combo_link( $prefix_term, $term );
			if ( '' !== $url ) {
				return array( 'redirect' => $url );
			}
			continue;
		}
		if ( silver_content_combo_url_available( $auto, $config ) ) {
			// Its combined page, if any, gives the title, content and SEO.
			return array( 'terms' => array( $prefix_term, $term ), 'page' => silver_content_combo_page_for( $prefix_term, $term ) );
		}
	}
	return null;
}

/**
 * Current combined archive. Kept in a static variable: WordPress copies the
 * query vars into $GLOBALS after the request (WP::register_globals()).
 *
 * @param array|null $set array( prefix term, term, combined page or null ) to store.
 * @return array|null array( prefix term, term, combined page or null )
 */
function silver_content_combo_current( $set = null ) {
	global $wp_query;
	static $combo = null;
	if ( null !== $set ) {
		$combo = $set;
	}
	return $combo && $wp_query instanceof WP_Query && $wp_query->get( 'silver_content_combo' ) ? $combo : null;
}

/**
 * Combined page of the current combined archive.
 */
function silver_content_combo_current_page() {
	$combo = silver_content_combo_current();
	return $combo && ( $combo[2] ?? null ) instanceof WP_Post ? $combo[2] : null;
}

/**
 * Layouts of a combined archive, as the term pages ('' = the layout of the
 * main term, silver_content_combo_main_term()).
 *
 * @return array<string, string>
 */
function silver_content_combo_layout_choices() {
	$choices = array(
		'no-sidebar'    => __( 'Không có sidebar', 'silver' ),
		'left-sidebar'  => __( 'Sidebar trái', 'silver' ),
		'right-sidebar' => __( 'Sidebar phải', 'silver' ),
	);
	if ( function_exists( 'silver_content_layout_is_available' ) && silver_content_layout_is_available( 'ux-block' ) ) {
		$choices['ux-block-main'] = __( 'UX Block trong #main (có header, footer)', 'silver' );
		$choices['ux-block']      = __( 'UX Block toàn trang (không header, footer)', 'silver' );
	}
	return $choices;
}

/**
 * Layout of a combined archive: the one of its combined page, else the one
 * of its taxonomy ("combo_layout" in the tool), else null (the layout of the
 * main term). A UX Block layout whose block is gone falls to the next level.
 *
 * @param array|null $combo silver_content_combo_current() (default: the current one).
 * @return array|null array( layout, block (WP_Post|null), source (page|taxonomy) ).
 */
function silver_content_combo_layout( $combo = null ) {
	$combo = $combo ?? silver_content_combo_current();
	if ( ! $combo || ! ( $combo[1] ?? null ) instanceof WP_Term ) {
		return null;
	}
	$choices = silver_content_combo_layout_choices();
	$page = $combo[2] ?? null;
	if ( $page instanceof WP_Post ) {
		$layout = (string) get_post_meta( $page->ID, SILVER_COMBO_LAYOUT, true );
		if ( isset( $choices[ $layout ] ) ) {
			if ( ! silver_content_single_layout_uses_block( $layout ) ) {
				return array( 'layout' => $layout, 'block' => null, 'source' => 'page' );
			}
			$block = silver_content_layout_block_by_id( get_post_meta( $page->ID, SILVER_COMBO_LAYOUT_BLOCK, true ) );
			if ( $block ) {
				return array( 'layout' => $layout, 'block' => $block, 'source' => 'page' );
			}
		}
	}
	$settings = silver_content_types_config()['taxonomies'][ $combo[1]->taxonomy ] ?? array();
	$layout = (string) ( $settings['combo_layout'] ?? '' );
	if ( ! isset( $choices[ $layout ] ) ) {
		return null;
	}
	if ( ! silver_content_single_layout_uses_block( $layout ) ) {
		return array( 'layout' => $layout, 'block' => null, 'source' => 'taxonomy' );
	}
	$block = silver_content_get_layout_block( (string) ( $settings['combo_block'] ?? '' ) );
	return $block ? array( 'layout' => $layout, 'block' => $block, 'source' => 'taxonomy' ) : null;
}

/**
 * Applies the layout of the current combined archive (silver_content_combo_layout()).
 *
 * @return bool Whether the combined archive has its own layout.
 */
function silver_content_combo_apply_layout() {
	$resolved = is_404() ? null : silver_content_combo_layout();
	if ( ! $resolved ) {
		return false;
	}
	if ( $resolved['block'] ) {
		// A block without the list of the posts: /page/2/... would repeat page 1.
		if ( is_paged() && ! silver_content_block_lists_posts( $resolved['block'] ) ) {
			wp_safe_redirect( get_pagenum_link( 1 ), 301 );
			exit;
		}
		silver_content_use_layout_block( $resolved['layout'], $resolved['block'], 'template_include' );
		return true;
	}
	// Sidebar: the shop setting on product pages, the blog one elsewhere.
	$is_products = function_exists( 'is_product_taxonomy' ) && is_product_taxonomy();
	$mod = $is_products ? 'category_sidebar' : 'blog_layout';
	$value = $is_products && 'no-sidebar' === $resolved['layout'] ? 'none' : $resolved['layout'];
	add_filter( 'theme_mod_' . $mod, static function () use ( $value ) {
		return $value;
	}, 20 );
	return true;
}

/**
 * Resolve combined URLs after WordPress's own routes return 404.
 */
function silver_content_combo_route( $preempt, $query ) {
	global $wp, $wp_rewrite;
	if ( false !== $preempt || is_admin() || ! $wp_rewrite->using_permalinks() || ! $wp->request || ! $query->is_main_query()
		|| ( ! $query->is_404() && ( $query->posts || $query->get_queried_object() ) )
		|| $query->is_home() || $query->is_search() || $query->is_robots() || $query->is_favicon() || $query->is_sitemap() ) {
		return $preempt;
	}
	$config = silver_content_types_config();
	if ( ! silver_content_combo_taxonomies( $config ) ) {
		return $preempt;
	}

	foreach ( silver_content_taxonomy_request_variants( $wp->request ) as list( $path, $public_vars ) ) {
		if ( isset( $public_vars['feed'] ) ) {
			continue;
		}
		$match = silver_content_combo_match_path( $path, $config );
		if ( ! $match ) {
			continue;
		}

		if ( isset( $match['redirect'] ) ) {
			if ( ! in_array( $_SERVER['REQUEST_METHOD'] ?? 'GET', array( 'GET', 'HEAD' ), true ) ) {
				continue;
			}
			$url = $match['redirect'];
			if ( isset( $public_vars['paged'] ) ) {
				$url = user_trailingslashit( trailingslashit( $url ) . $wp_rewrite->pagination_base . '/' . $public_vars['paged'], 'paged' );
			}
			$query_string = isset( $_SERVER['QUERY_STRING'] ) ? wp_unslash( $_SERVER['QUERY_STRING'] ) : '';
			if ( wp_safe_redirect( $url . ( '' === $query_string ? '' : '?' . $query_string ), 301 ) ) {
				exit;
			}
			continue;
		}

		list( $prefix_term, $term ) = $match['terms'];
		// A combined page is shown even without posts; an automatic URL is not.
		if ( ! $match['page'] && ! silver_content_combo_has_posts( $prefix_term, $term ) ) {
			continue;
		}

		silver_content_combo_current( array( $prefix_term, $term, $match['page'] ) );
		$wp->query_vars = $public_vars + array(
			'tax_query'            => silver_content_combo_tax_query( $prefix_term, $term ),
			'silver_content_combo' => 1,
		);
		$query->query( $wp->query_vars );
		$main = silver_content_combo_main_term( $prefix_term, $term );
		$query->queried_object = $main;
		$query->queried_object_id = (int) $main->term_id;
		// A category or tag archive is not a custom taxonomy archive: the
		// category template and blog settings apply.
		if ( in_array( $main->taxonomy, array( 'category', 'post_tag' ), true ) ) {
			$query->is_tax = false;
		}
		return $preempt;
	}
	return $preempt;
}
add_filter( 'pre_handle_404', 'silver_content_combo_route', 11, 2 );

function silver_content_combo_title( $prefix_term, $term ) {
	$page = silver_content_combo_page( $prefix_term, $term );
	/**
	 * Title of a combined archive: the title of its combined page, else the
	 * term name, e.g. "Máy lạnh" (the prefix term is shown before it in the
	 * breadcrumbs).
	 */
	return (string) apply_filters( 'silver_content_combo_title', $page ? $page->post_title : $term->name, $prefix_term, $term );
}

/**
 * URL of the current combined archive, with its page number.
 */
function silver_content_combo_current_url() {
	global $wp_rewrite;
	$combo = silver_content_combo_current();
	$url = $combo ? silver_content_combo_link( $combo[0], $combo[1] ) : '';
	if ( '' === $url ) {
		return '';
	}
	$paged = (int) get_query_var( 'paged' );
	return $paged > 1 ? user_trailingslashit( trailingslashit( $url ) . $wp_rewrite->pagination_base . '/' . $paged, 'paged' ) : $url;
}

// The combined URL is canonical: WordPress must not send it to a term link.
add_filter( 'redirect_canonical', static function ( $redirect ) {
	return silver_content_combo_current() ? false : $redirect;
} );

add_filter( 'document_title_parts', static function ( $parts ) {
	$combo = silver_content_combo_current();
	if ( $combo ) {
		$parts['title'] = silver_content_combo_title( $combo[0], $combo[1] );
	}
	return $parts;
} );

add_filter( 'get_the_archive_title', static function ( $title ) {
	$combo = silver_content_combo_current();
	return $combo ? esc_html( silver_content_combo_title( $combo[0], $combo[1] ) ) : $title;
} );

add_filter( 'single_term_title', static function ( $title ) {
	$combo = silver_content_combo_current();
	// The queried term (prefix or term, see silver_content_combo_main_term()).
	return $combo && $title === silver_content_combo_main_term( $combo[0], $combo[1] )->name ? silver_content_combo_title( $combo[0], $combo[1] ) : $title;
} );

/*
 * Descriptions: a combined archive never shows the description of the prefix
 * term (its queried object). The combined page gives them instead:
 * - its content = the term description (product taxonomies: under or above
 *   the products, with the table of contents and Read more; blog: in the bar);
 * - its excerpt = the short description in the bar (else the product count
 *   for products, as on a category page).
 * Without a combined page (automatic URLs) there is no description.
 */
function silver_content_combo_description() {
	$page = silver_content_combo_current_page();
	return $page ? (string) $page->post_content : '';
}

add_filter( 'woocommerce_taxonomy_archive_description_raw', static function ( $description, $term ) {
	return silver_content_combo_current() && $term instanceof WP_Term && (int) $term->term_id === get_queried_object_id()
		? silver_content_combo_description()
		: $description;
}, 20, 2 );

add_filter( 'get_the_archive_description', static function ( $description ) {
	if ( ! silver_content_combo_current() ) {
		return $description;
	}
	$content = silver_content_combo_description();
	return '' === trim( $content ) ? '' : do_shortcode( wpautop( wptexturize( $content ) ) );
} );

add_filter( 'silver_page_header_title_data', static function ( $data, $shop ) {
	if ( ! $data || ! silver_content_combo_current() ) {
		return $data;
	}
	$page = silver_content_combo_current_page();
	if ( $page && has_excerpt( $page ) ) {
		$data['desc'] = wpautop( esc_html( get_the_excerpt( $page ) ) );
	} elseif ( 'category' === $shop ) {
		$count = (int) $GLOBALS['wp_query']->found_posts;
		/* translators: %s: Number of products. */
		$data['desc'] = get_theme_mod( 'category_show_result_count', 1 ) ? esc_html( sprintf( _n( '%s product available', '%s products available', $count, 'silver' ), number_format_i18n( $count ) ) ) : '';
	} else {
		$data['desc'] = get_the_archive_description();
	}
	return $data;
}, 10, 2 );

/**
 * Rank Math value of the combined page: its own field, else the default of
 * the post type in Rank Math > Titles & Meta, with variables replaced.
 */
function silver_content_combo_rank_math_value( $page, $field, $fallback ) {
	if ( ! class_exists( '\RankMath\Helper' ) ) {
		return '';
	}
	$template = (string) get_post_meta( $page->ID, 'rank_math_' . $field, true );
	if ( '' === $template && in_array( $field, array( 'title', 'description' ), true ) ) {
		$template = (string) \RankMath\Helper::get_settings( 'titles.pt_' . SILVER_COMBO_PAGE_TYPE . '_' . $field );
	}
	$template = '' !== $template ? $template : $fallback;
	return '' === $template ? '' : trim( (string) \RankMath\Helper::replace_vars( $template, $page ) );
}

// Rank Math: title, description, canonical, robots and social data.
add_filter( 'rank_math/frontend/title', static function ( $title ) {
	$combo = silver_content_combo_current();
	if ( ! $combo ) {
		return $title;
	}
	$separator = class_exists( '\RankMath\Helper' ) ? \RankMath\Helper::get_settings( 'titles.title_separator' ) : '-';
	$separator = html_entity_decode( (string) ( $separator ?: '-' ), ENT_QUOTES, 'UTF-8' );
	$page = silver_content_combo_current_page();
	$page_title = $page ? silver_content_combo_rank_math_value( $page, 'title', '%title% %sep% %sitename%' ) : '';
	$title = '' !== $page_title ? $page_title : silver_content_combo_title( $combo[0], $combo[1] ) . ' ' . $separator . ' ' . get_bloginfo( 'name' );
	$paged = (int) get_query_var( 'paged' );
	if ( $paged > 1 ) {
		$title .= ' ' . $separator . ' ' . sprintf( __( 'Trang %d', 'silver' ), $paged );
	}
	return $title;
} );

add_filter( 'rank_math/frontend/description', static function ( $description ) {
	$page = silver_content_combo_current_page();
	$value = $page ? silver_content_combo_rank_math_value( $page, 'description', '%excerpt%' ) : '';
	return '' !== $value ? $value : $description;
}, 20 );

/**
 * Whether a combined archive without its combined page has the prefix term as
 * canonical ("combo_self_canonical" off, the default): an automatic URL with
 * no content of its own is a filtered view of the prefix term.
 */
function silver_content_combo_canonical_prefix( $combo ) {
	if ( ! $combo || ( $combo[2] ?? null ) instanceof WP_Post ) {
		return false;
	}
	return empty( silver_content_types_config()['taxonomies'][ $combo[1]->taxonomy ]['combo_self_canonical'] );
}

add_filter( 'rank_math/frontend/canonical', static function ( $canonical ) {
	$combo = silver_content_combo_current();
	if ( silver_content_combo_canonical_prefix( $combo ) ) {
		$url = get_term_link( $combo[0] );
		return is_wp_error( $url ) ? $canonical : $url;
	}
	$url = silver_content_combo_current_url();
	return '' !== $url ? $url : $canonical;
} );

add_filter( 'rank_math/frontend/robots', static function ( $robots ) {
	$page = silver_content_combo_current_page();
	$values = $page ? get_post_meta( $page->ID, 'rank_math_robots', true ) : array();
	if ( is_array( $values ) && $values ) {
		$robots['index'] = in_array( 'noindex', $values, true ) ? 'noindex' : 'index';
		$robots['follow'] = in_array( 'nofollow', $values, true ) ? 'nofollow' : 'follow';
	}
	return $robots;
}, 20 );

foreach ( array( 'facebook' => 'og', 'twitter' => 'twitter' ) as $silver_network => $silver_prefix ) {
	add_filter( "rank_math/opengraph/{$silver_network}/{$silver_prefix}_title", static function ( $value ) use ( $silver_network ) {
		$page = silver_content_combo_current_page();
		$custom = $page ? silver_content_combo_rank_math_value( $page, $silver_network . '_title', '' ) : '';
		return '' !== $custom ? $custom : $value;
	}, 20 );
	add_filter( "rank_math/opengraph/{$silver_network}/{$silver_prefix}_description", static function ( $value ) use ( $silver_network ) {
		$page = silver_content_combo_current_page();
		if ( ! $page ) {
			return $value;
		}
		$custom = silver_content_combo_rank_math_value( $page, $silver_network . '_description', '' );
		$custom = '' !== $custom ? $custom : silver_content_combo_rank_math_value( $page, 'description', '%excerpt%' );
		return '' !== $custom ? $custom : $value;
	}, 20 );
	add_action( "rank_math/opengraph/{$silver_network}/add_images", static function ( $image ) use ( $silver_network ) {
		$page = silver_content_combo_current_page();
		if ( ! $page ) {
			return;
		}
		$image_id = (int) get_post_meta( $page->ID, 'rank_math_' . $silver_network . '_image_id', true );
		if ( ! $image_id && 'twitter' === $silver_network ) {
			$image_id = (int) get_post_meta( $page->ID, 'rank_math_facebook_image_id', true );
		}
		$image_id = $image_id ?: (int) get_post_thumbnail_id( $page );
		if ( $image_id ) {
			$image->add_image_by_id( $image_id );
		}
	} );
}
unset( $silver_network, $silver_prefix );

/**
 * Toolbar on a combined archive: the core "Edit" item (which would edit the
 * prefix term, the queried object) edits its combined page instead, named
 * after the "combo_label" of the taxonomy tool.
 */
add_action( 'admin_bar_menu', static function ( $wp_admin_bar ) {
	$combo = is_admin() ? null : silver_content_combo_current();
	$page  = $combo ? silver_content_combo_current_page() : null;
	if ( ! $page || ! current_user_can( 'edit_post', $page->ID ) ) {
		return;
	}
	$label = trim( (string) ( silver_content_types_config()['taxonomies'][ $combo[1]->taxonomy ]['combo_label'] ?? '' ) );
	$label = '' !== $label ? $label : __( 'trang kết hợp', 'silver' );
	$wp_admin_bar->add_node( array(
		'id'    => 'edit',
		/* translators: %s: Name of the combined pages. */
		'title' => esc_html( sprintf( __( 'Sửa %s', 'silver' ), $label ) ),
		'href'  => get_edit_post_link( $page->ID, 'raw' ),
		'meta'  => array( 'title' => $page->post_title ),
	) );
}, 85 );

/**
 * Breadcrumb trail (without Home) of the combined archive, by the
 * "combo_breadcrumb" setting of the taxonomy:
 * - "" (default): prefix parents › prefix term › combined title
 *   (Men › T-Shirts › T shirts - máy lạnh);
 * - "term": prefix parents › prefix term › term name (Men › T-Shirts › Máy lạnh);
 * - "replace": prefix parents › combined title, in place of the prefix term
 *   (Men › T shirts - máy lạnh).
 * Single posts and products keep their own breadcrumbs.
 *
 * @return array[]|null List of array( name, url ), or null outside a combined archive.
 */
function silver_content_combo_breadcrumb_trail() {
	$combo = silver_content_combo_current();
	if ( ! $combo ) {
		return null;
	}

	list( $prefix_term, $term ) = $combo;
	if ( function_exists( 'silver_blog_breadcrumb_terms' ) ) {
		$trail = silver_blog_breadcrumb_terms( $prefix_term );
	} else {
		$prefix_link = get_term_link( $prefix_term );
		$trail = array( array( $prefix_term->name, is_wp_error( $prefix_link ) ? '' : $prefix_link ) );
	}

	$mode = silver_content_types_config()['taxonomies'][ $term->taxonomy ]['combo_breadcrumb'] ?? '';
	if ( 'replace' === $mode ) {
		array_pop( $trail );
	}
	$name = 'term' === $mode ? $term->name : silver_content_combo_title( $prefix_term, $term );
	$trail[] = array( $name, silver_content_combo_link( $prefix_term, $term ) );
	return $trail;
}

/**
 * Replace a breadcrumb list with the combined trail, keeping its Home crumb.
 *
 * @param array $crumbs Crumbs whose items start with array( name, url ).
 * @param array $extra  Values appended to each new item (Rank Math: hide_in_schema).
 */
function silver_content_combo_breadcrumb_items( $crumbs, $extra = array() ) {
	$trail = silver_content_combo_breadcrumb_trail();
	if ( null === $trail ) {
		return $crumbs;
	}
	$items = array();
	$first = $crumbs ? reset( $crumbs ) : null;
	$homes = array( untrailingslashit( home_url( '/' ) ) );
	if ( function_exists( 'pll_home_url' ) ) {
		$homes[] = untrailingslashit( pll_home_url() );
	}
	if ( is_array( $first ) && ! empty( $first[1] ) && in_array( untrailingslashit( $first[1] ), $homes, true ) ) {
		$items[] = $first;
	}
	foreach ( $trail as $crumb ) {
		$items[] = array_merge( $crumb, $extra );
	}
	return $items;
}

// Rank Math, WooCommerce (theme breadcrumb bar and its schema) and the theme fallback.
add_filter( 'rank_math/frontend/breadcrumb/items', static function ( $crumbs ) {
	return silver_content_combo_breadcrumb_items( $crumbs, array( false ) );
}, 30 );
add_filter( 'woocommerce_get_breadcrumb', 'silver_content_combo_breadcrumb_items', 30 );
add_filter( 'silver_blog_breadcrumb_fallback_crumbs', 'silver_content_combo_breadcrumb_items', 30 );

/**
 * Combined URLs of a post: each pair of its prefix terms and terms.
 *
 * @return array[] Each item: url, title, prefix_term, term.
 */
function silver_content_post_combo_links( $post = null ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return array();
	}
	$links = array();
	foreach ( silver_content_combo_taxonomies( silver_content_types_config() ) as $taxonomy => $prefix ) {
		$terms = get_the_terms( $post, $taxonomy );
		$prefix_terms = get_the_terms( $post, $prefix );
		if ( ! is_array( $terms ) || ! is_array( $prefix_terms ) ) {
			continue;
		}
		foreach ( $prefix_terms as $prefix_term ) {
			foreach ( $terms as $term ) {
				$url = silver_content_combo_link( $prefix_term, $term );
				if ( '' !== $url ) {
					$links[] = array(
						'url'         => $url,
						'title'       => silver_content_combo_title( $prefix_term, $term ),
						'prefix_term' => $prefix_term,
						'term'        => $term,
					);
				}
			}
		}
	}
	return $links;
}

/**
 * [silver_content_combo_links] Combined URLs of the current post.
 */
add_shortcode( 'silver_content_combo_links', static function () {
	$links = silver_content_post_combo_links();
	if ( ! $links ) {
		return '';
	}
	$html = '<ul class="silver-content-combo-links">';
	foreach ( $links as $link ) {
		$html .= '<li><a href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['title'] ) . '</a></li>';
	}
	return $html . '</ul>';
} );

/*
 * Combined pages: hidden CPT, one post per pair, registered when a taxonomy
 * has combined URLs (automatic or page source). Public for the Rank Math meta
 * box, but without its own URL: its permalink is the combined URL.
 */
add_action( 'init', static function () {
	if ( ! silver_content_combo_taxonomies( silver_content_types_config() ) || post_type_exists( SILVER_COMBO_PAGE_TYPE ) ) {
		return;
	}
	register_post_type( SILVER_COMBO_PAGE_TYPE, array(
		'labels'              => array(
			'name'          => __( 'Trang kết hợp', 'silver' ),
			'singular_name' => __( 'Trang kết hợp', 'silver' ),
			'add_new_item'  => __( 'Thêm trang kết hợp', 'silver' ),
			'edit_item'     => __( 'Sửa trang kết hợp', 'silver' ),
			'search_items'  => __( 'Tìm trang kết hợp', 'silver' ),
			'not_found'     => __( 'Chưa có trang kết hợp.', 'silver' ),
		),
		// Viewable, for the default permalink box (slug from the title, Edit
		// button); its permalink is the combined URL, where its own query URL
		// redirects (silver_content_combo_page_redirect()).
		'public'              => true,
		'publicly_queryable'  => true,
		'exclude_from_search' => true,
		'show_ui'             => true,
		// One submenu per combination, next to its prefix taxonomy
		// (inc/admin/backend/content-combo-pages.php).
		'show_in_menu'        => false,
		'show_in_nav_menus'   => false,
		'show_in_rest'        => false,
		'menu_icon'           => 'dashicons-randomize',
		'has_archive'         => false,
		'rewrite'             => false,
		'query_var'           => false,
		'supports'            => array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions' ),
	) );
}, 21 );

/**
 * Permalink of a combined page: the combined URL. With $leavename (sample
 * permalink of the edit screen) the slug is a placeholder, so the default
 * permalink box can edit it.
 */
add_filter( 'post_type_link', static function ( $url, $post, $leavename ) {
	if ( SILVER_COMBO_PAGE_TYPE !== $post->post_type ) {
		return $url;
	}
	$pair = silver_content_combo_page_pair( $post );
	if ( ! $pair ) {
		return $url;
	}
	// Automatic URL source: the URL of the pair, the slug plays no part.
	$source = silver_content_combo_source( $pair[1]->taxonomy );
	if ( 'auto' === $source ) {
		$link = silver_content_combo_auto_url( $pair[0], $pair[1] );
		return '' !== $link ? $link : $url;
	}
	if ( $leavename ) {
		$sample = clone $post;
		$sample->post_name = 'silverslugplaceholder';
		$link = silver_content_combo_page_url( $pair[0], $sample, $source );
		return '' !== $link ? str_replace( 'silverslugplaceholder', '%' . SILVER_COMBO_PAGE_TYPE . '%', $link ) : $url;
	}
	$link = silver_content_combo_page_url( $pair[0], $post, $source );
	return '' !== $link ? $link : $url;
}, 10, 3 );

/**
 * The query URL of a combined page (?post_type=…&p=…) moves to its combined
 * URL. Previews are shown as is.
 */
function silver_content_combo_page_redirect() {
	if ( ! is_singular( SILVER_COMBO_PAGE_TYPE ) || is_preview() ) {
		return;
	}
	$url = get_permalink( get_queried_object() );
	if ( $url && ! wp_parse_url( $url, PHP_URL_QUERY ) && wp_safe_redirect( $url, 301 ) ) {
		exit;
	}
}
add_action( 'template_redirect', 'silver_content_combo_page_redirect', 1 );

// Not in sitemaps (the combined URL is not a post URL).
add_filter( 'rank_math/sitemap/exclude_post_type', static function ( $exclude, $type ) {
	return SILVER_COMBO_PAGE_TYPE === $type ? true : $exclude;
}, 10, 2 );
add_filter( 'wp_sitemaps_post_types', static function ( $types ) {
	unset( $types[ SILVER_COMBO_PAGE_TYPE ] );
	return $types;
} );

// Polylang: combined pages are translated, one page per language.
add_filter( 'pll_get_post_types', static function ( $types ) {
	if ( post_type_exists( SILVER_COMBO_PAGE_TYPE ) ) {
		$types[ SILVER_COMBO_PAGE_TYPE ] = SILVER_COMBO_PAGE_TYPE;
	}
	return $types;
} );

if ( is_admin() ) {
	require get_template_directory() . '/inc/admin/backend/content-combo-pages.php';
}
