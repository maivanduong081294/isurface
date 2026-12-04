<?php
/**
 * Optional permalink formats for Silver taxonomy archives.
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

/**
 * Language prefix of a request path (Polylang directory mode), e.g. "en/".
 *
 * @return string[] array( prefix, path without the prefix )
 */
function silver_content_split_language( $path ) {
	static $pattern = null;
	if ( null === $pattern ) {
		if ( ! function_exists( 'PLL' ) || ! function_exists( 'pll_languages_list' ) || ! did_action( 'pll_init' ) ) {
			return array( '', $path );
		}
		$pattern = '';
		$options = PLL()->options ?? array();
		$slugs = 1 === (int) ( $options['force_lang'] ?? 0 ) ? pll_languages_list( array( 'fields' => 'slug' ) ) : array();
		if ( $slugs ) {
			$base = empty( $options['rewrite'] ) ? 'language/' : '';
			$pattern = '~^' . preg_quote( $base, '~' ) . '(?:' . implode( '|', array_map( static function ( $slug ) {
				return preg_quote( $slug, '~' );
			}, $slugs ) ) . ')(?:/|$)~';
		}
	}
	if ( '' === $pattern || ! preg_match( $pattern, $path, $match ) ) {
		return array( '', $path );
	}
	return array( trailingslashit( $match[0] ), (string) substr( $path, strlen( $match[0] ) ) );
}

function silver_content_strip_language( $path ) {
	return silver_content_split_language( $path )[1];
}

/**
 * Whether a post or term belongs to the language of the current request.
 * Untranslated objects match every language.
 */
function silver_content_language_matches( $id, $type = 'post' ) {
	if ( ! function_exists( 'pll_current_language' ) ) {
		return true;
	}
	$current = pll_current_language();
	$language = 'term' === $type ? pll_get_term_language( $id ) : pll_get_post_language( $id );
	return ! $current || ! $language || $current === $language;
}

/**
 * Whether two objects can share a URL path because they are in different languages.
 */
function silver_content_same_language( $post_id, $other_id, $other_type = 'post' ) {
	if ( ! function_exists( 'pll_get_post_language' ) ) {
		return true;
	}
	$language = pll_get_post_language( $post_id );
	$other = 'term' === $other_type ? pll_get_term_language( $other_id ) : pll_get_post_language( $other_id );
	return ! $language || ! $other || $language === $other;
}

function silver_content_taxonomy_has_custom_url( $settings ) {
	return ! empty( $settings['public'] ) && ( ! empty( $settings['strip_base'] ) || ( ! empty( $settings['hierarchical'] ) && ! empty( $settings['parent_slugs'] ) ) );
}

function silver_content_taxonomy_term_path( $term, $settings ) {
	$slugs = array( $term->slug );
	if ( ! empty( $settings['hierarchical'] ) && ! empty( $settings['parent_slugs'] ) ) {
		foreach ( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) as $ancestor_id ) {
			$ancestor = get_term( $ancestor_id, $term->taxonomy );
			if ( $ancestor && ! is_wp_error( $ancestor ) ) {
				$slugs[] = $ancestor->slug;
			}
		}
	}
	return implode( '/', array_reverse( $slugs ) );
}

function silver_content_taxonomy_path_url( $path ) {
	global $wp_rewrite;
	return home_url( '/' . user_trailingslashit( $wp_rewrite->root . $path, 'category' ) );
}

function silver_content_taxonomy_path_has_post( $path ) {
	static $matches = array();
	if ( ! isset( $matches[ $path ] ) ) {
		$matches[ $path ] = (bool) url_to_postid( silver_content_taxonomy_path_url( $path ) );
	}
	return $matches[ $path ];
}

function silver_content_taxonomy_path_reserved( $path, $config ) {
	global $wp_rewrite;

	$first = strtok( $path, '/' );
	$reserved = array_merge(
		array( $wp_rewrite->pagination_base, $wp_rewrite->feed_base, $wp_rewrite->author_base, $wp_rewrite->search_base, $wp_rewrite->comments_base, rest_get_url_prefix(), 'embed', 'index.php', 'wp-admin', 'wp-sitemap.xml', 'robots.txt', 'favicon.ico' ),
		$wp_rewrite->feeds,
		array_column( $config['post_types'], 'slug' ),
		array_column( array_filter( $config['taxonomies'], static function ( $settings ) {
			return ! empty( $settings['public'] );
		} ), 'slug' )
	);
	if ( in_array( $first, $reserved, true ) || preg_match( '/^[0-9]{4}$/D', $first ) ) {
		return true;
	}

	$structures = array_column( $wp_rewrite->extra_permastructs, 'struct' );
	$structures[] = $wp_rewrite->permalink_structure;
	foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
		if ( is_string( $type->has_archive ) && $type->rewrite ) {
			$structures[] = ( $type->rewrite['with_front'] ? $wp_rewrite->front : $wp_rewrite->root ) . $type->has_archive;
		}
	}
	foreach ( $structures as $structure ) {
		$structure = ltrim( $structure, '/' );
		if ( $wp_rewrite->root && str_starts_with( $structure, $wp_rewrite->root ) ) {
			$structure = substr( $structure, strlen( $wp_rewrite->root ) );
		}
		if ( strtok( $structure, '/' ) === $first ) {
			return true;
		}
	}
	return false;
}

function silver_content_taxonomy_url_terms( $path, $config, $without_base = false ) {
	$taxonomies = array_filter( $config['taxonomies'], static function ( $settings, $key ) use ( $without_base ) {
		return silver_content_taxonomy_has_custom_url( $settings ) && ( ! $without_base || ! empty( $settings['strip_base'] ) ) && taxonomy_exists( $key );
	}, ARRAY_FILTER_USE_BOTH );
	if ( ! $taxonomies ) {
		return array();
	}

	$terms = get_terms( array(
		'taxonomy'   => array_keys( $taxonomies ),
		'slug'       => sanitize_title( rawurldecode( basename( $path ) ) ),
		'hide_empty' => false,
	) );
	return is_wp_error( $terms ) ? array() : $terms;
}

function silver_content_taxonomy_short_path_conflicts( $term, $path, $config ) {
	if ( silver_content_taxonomy_path_reserved( $path, $config ) || silver_content_taxonomy_path_has_post( $path ) ) {
		return true;
	}

	foreach ( silver_content_taxonomy_url_terms( $path, $config, true ) as $other ) {
		if ( ( $term->taxonomy !== $other->taxonomy || $term->term_id !== $other->term_id )
			&& $path === silver_content_taxonomy_term_path( $other, $config['taxonomies'][ $other->taxonomy ] ) ) {
			return true;
		}
	}
	return false;
}

function silver_content_taxonomy_canonical_path( $term, $config ) {
	$settings = $config['taxonomies'][ $term->taxonomy ];
	$term_path = silver_content_taxonomy_term_path( $term, $settings );
	if ( ! empty( $settings['strip_base'] ) && ! silver_content_taxonomy_short_path_conflicts( $term, $term_path, $config ) ) {
		return $term_path;
	}

	$base = silver_content_taxonomy_base( $config, $term->taxonomy );
	$path = $base . '/' . $term_path;
	return $term_path !== $term->slug && silver_content_taxonomy_path_has_post( $path ) ? $base . '/' . $term->slug : $path;
}

function silver_content_taxonomy_term_link( $url, $term ) {
	global $wp_rewrite;
	$config = silver_content_types_config();
	if ( ! $wp_rewrite->using_permalinks() || ! silver_content_taxonomy_has_custom_url( $config['taxonomies'][ $term->taxonomy ] ?? array() ) ) {
		return $url;
	}
	return silver_content_taxonomy_path_url( silver_content_taxonomy_canonical_path( $term, $config ) );
}
// Before Polylang (10), which then adds the term's language to the link.
add_filter( 'term_link', 'silver_content_taxonomy_term_link', 5, 2 );

/**
 * Separate archive pagination and feeds from the term path.
 */
function silver_content_taxonomy_request_variants( $request ) {
	global $wp_rewrite;
	if ( $wp_rewrite->root && str_starts_with( $request, $wp_rewrite->root ) ) {
		$request = substr( $request, strlen( $wp_rewrite->root ) );
	}
	$path = preg_replace_callback( '/%[a-f0-9]{2}/i', static function ( $part ) {
		return strtolower( $part[0] );
	}, trim( silver_content_strip_language( trim( $request, '/' ) ), '/' ) );
	$variants = array( array( $path, array() ) );
	$pagination = preg_quote( $wp_rewrite->pagination_base, '~' );
	$feed_base = preg_quote( $wp_rewrite->feed_base, '~' );
	$feeds = implode( '|', array_map( static function ( $feed ) {
		return preg_quote( $feed, '~' );
	}, $wp_rewrite->feeds ) );
	if ( preg_match( "~^(.+)/{$pagination}/([1-9][0-9]*)$~D", $path, $match ) ) {
		$variants[] = array( $match[1], array( 'paged' => (int) $match[2] ) );
	} elseif ( preg_match( "~^(.+?)/(?:{$feed_base}/)?({$feeds})$~D", $path, $match ) ) {
		$variants[] = array( $match[1], array( 'feed' => $match[2] ) );
	}
	return $variants;
}

/**
 * Only resolve new taxonomy URLs after WordPress's existing routes have had a chance to match.
 */
function silver_content_taxonomy_route( $preempt, $query ) {
	global $wp, $wp_rewrite;
	if ( false !== $preempt || is_admin() || ! $wp_rewrite->using_permalinks() || ! $wp->request || ( ! $query->is_404() && ( $query->posts || $query->get_queried_object() ) )
		|| $query->is_home() || $query->is_search() || $query->is_robots() || $query->is_favicon() || $query->is_sitemap() ) {
		return $preempt;
	}
	$config = silver_content_types_config();
	$variants = silver_content_taxonomy_request_variants( $wp->request );
	foreach ( $variants as list( $path, $public_vars ) ) {
		foreach ( silver_content_taxonomy_url_terms( $path, $config ) as $term ) {
			if ( ! silver_content_language_matches( $term->term_id, 'term' ) ) {
				continue;
			}
			$canonical = silver_content_taxonomy_canonical_path( $term, $config );
			$settings = $config['taxonomies'][ $term->taxonomy ];
			$based = silver_content_taxonomy_base( $config, $term->taxonomy ) . '/' . silver_content_taxonomy_term_path( $term, $settings );
			$legacy = ! empty( $settings['strip_base'] ) && $path === $term->slug && ! silver_content_taxonomy_short_path_conflicts( $term, $path, $config );
			if ( $path !== $canonical && $path !== $based && ! $legacy ) {
				continue;
			}

			$wp->query_vars = $public_vars + array( 'taxonomy' => $term->taxonomy, 'term' => $term->slug );
			$query->query( $wp->query_vars );
			return $preempt;
		}
	}

	if ( preg_match( '~^(.+)/([1-9][0-9]*)$~D', $variants[0][0], $match ) ) {
		$variants[] = array( $match[1], array( 'page' => (int) $match[2] ) );
	}
	foreach ( $variants as list( $path, $public_vars ) ) {
		if ( isset( $public_vars['paged'] ) ) {
			continue;
		}
		$post = silver_content_post_at_taxonomy_path( $path, $config ) ?: silver_content_root_post_at_path( $path, $config );
		if ( $post ) {
			$wp->query_vars = $public_vars + array( 'post_type' => $post->post_type, 'p' => $post->ID );
			$query->query( $wp->query_vars );
			return $preempt;
		}
	}
	silver_content_redirect_root_legacy( $variants[0][0], $config );
	return $preempt;
}
add_filter( 'pre_handle_404', 'silver_content_taxonomy_route', 10, 2 );

function silver_content_redirect_taxonomy_url( $term, $config ) {
	global $wp, $wp_rewrite;
	if ( ! $wp_rewrite->using_permalinks() || ! in_array( $_SERVER['REQUEST_METHOD'] ?? 'GET', array( 'GET', 'HEAD' ), true ) ) {
		return;
	}
	$settings = $config['taxonomies'][ $term->taxonomy ];
	$canonical = silver_content_taxonomy_canonical_path( $term, $config );
	$term_path = silver_content_taxonomy_term_path( $term, $settings );
	$base = silver_content_taxonomy_base( $config, $term->taxonomy );
	$old_base = $settings['slug'];
	$legacy_paths = array( $base . '/' . $term->slug, $old_base . '/' . $term->slug, $base . '/' . $term_path, $old_base . '/' . $term_path );
	if ( ! empty( $settings['strip_base'] ) ) {
		$legacy_paths[] = $term->slug;
	}
	foreach ( silver_content_taxonomy_request_variants( $wp->request ) as list( $path, $public_vars ) ) {
		if ( $path === $canonical ) {
			return;
		}
		if ( ! in_array( $path, $legacy_paths, true ) ) {
			continue;
		}
		$suffix = '';
		if ( isset( $public_vars['paged'] ) ) {
			$suffix = $wp_rewrite->pagination_base . '/' . $public_vars['paged'];
		} elseif ( isset( $public_vars['feed'] ) ) {
			$suffix = $wp_rewrite->feed_base;
			if ( $public_vars['feed'] !== 'feed' ) {
				$suffix .= '/' . $public_vars['feed'];
			}
		}
		// The term link carries the language prefix of the term.
		$url = get_term_link( $term );
		if ( is_wp_error( $url ) ) {
			$url = silver_content_taxonomy_path_url( $canonical );
		}
		if ( '' !== $suffix ) {
			$url = user_trailingslashit( trailingslashit( $url ) . $suffix, 'category' );
		}
		$query = isset( $_SERVER['QUERY_STRING'] ) ? wp_unslash( $_SERVER['QUERY_STRING'] ) : '';
		if ( wp_safe_redirect( $url . ( '' === $query ? '' : '?' . $query ), 301 ) ) {
			exit;
		}
		return;
	}
}

function silver_content_validate_taxonomy_urls( $config, $saved ) {
	global $wp_rewrite;
	if ( ! $wp_rewrite->using_permalinks() ) {
		return true;
	}
	foreach ( $config['taxonomies'] as $key => $settings ) {
		if ( ! silver_content_taxonomy_has_custom_url( $settings ) || ! taxonomy_exists( $key ) || ( $saved['taxonomies'][ $key ] ?? null ) === $settings ) {
			continue;
		}
		$terms = get_terms( array( 'taxonomy' => $key, 'hide_empty' => false ) );
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}
		foreach ( $terms as $term ) {
			$term_path = silver_content_taxonomy_term_path( $term, $settings );
			$expected = ! empty( $settings['strip_base'] ) ? $term_path : silver_content_taxonomy_base( $config, $key ) . '/' . $term_path;
			if ( $expected !== silver_content_taxonomy_canonical_path( $term, $config ) ) {
				return new WP_Error( 'taxonomy_url_conflict', sprintf(
					__( 'Không thể dùng URL “/%1$s/” cho mục “%2$s” vì đường dẫn đang được sử dụng. Hãy đổi slug của mục hoặc chọn định dạng URL khác.', 'silver' ),
					rawurldecode( $expected ),
					$term->name
				) );
			}
		}
	}
	return true;
}
