<?php
/**
 * Content types configured per site.
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/content-taxonomy-urls.php';
require_once __DIR__ . '/content-taxonomy-combo.php';
require_once __DIR__ . '/content-single-layout.php';
require_once __DIR__ . '/content-term-layout.php';
require_once __DIR__ . '/content-author-layout.php';
require_once __DIR__ . '/content-item-template.php';

function silver_content_types_config() {
	return (array) get_option( 'silver_content_types', array() ) + array(
		'version'    => 1,
		'post_types' => array(),
		'taxonomies' => array(),
	);
}

/**
 * Primary taxonomy of a CPT: the one chosen in the tool (configurations
 * saved before the field: the taxonomy in the URL of its posts, else the
 * one its posts took their UX Blocks from). It picks
 * the main term of a post (layout, breadcrumbs) and, with the "primary
 * taxonomy" link structure, the term in the URL.
 *
 * @param array $type  CPT settings.
 * @param bool  $check Only a registered taxonomy.
 * @return string '' when none.
 */
function silver_content_primary_taxonomy( $type, $check = true ) {
	$taxonomy = $type['primary_taxonomy'] ?? ( empty( $type['url_root'] ) && ! empty( $type['url_taxonomy'] ) ? $type['url_taxonomy'] : ( $type['block_taxonomy'] ?? '' ) );
	if ( ! is_string( $taxonomy ) || '' === $taxonomy ) {
		return '';
	}
	return ! $check || taxonomy_exists( $taxonomy ) ? $taxonomy : '';
}

/**
 * Rank Math "Primary Taxonomy" (Titles & Meta) of the CPTs of the tool: the
 * primary taxonomy chosen in the tool, so the editor offers its primary term.
 *
 * @param mixed $options Rank Math Titles options.
 * @return mixed
 */
function silver_content_rank_math_primary_taxonomy( $options ) {
	if ( ! is_array( $options ) ) {
		return $options;
	}
	foreach ( silver_content_types_config()['post_types'] as $key => $type ) {
		$taxonomy = silver_content_primary_taxonomy( $type, false );
		if ( '' !== $taxonomy ) {
			$options[ 'pt_' . $key . '_primary_taxonomy' ] = $taxonomy;
		}
	}
	return $options;
}
add_filter( 'option_rank-math-options-titles', 'silver_content_rank_math_primary_taxonomy' );
add_action( 'after_setup_theme', static function () {
	// Settings Rank Math read before the theme loaded.
	if ( function_exists( 'rank_math' ) && isset( rank_math()->settings ) && is_callable( array( rank_math()->settings, 'reset' ) ) ) {
		rank_math()->settings->reset();
	}
} );

function silver_content_taxonomy_base( $config, $key ) {
	$base = $config['taxonomies'][ $key ]['slug'];
	$owners = array_filter( $config['post_types'], static function ( $type ) use ( $key ) {
		return $key === ( $type['url_taxonomy'] ?? '' );
	} );

	// A taxonomy used in the URLs of multiple CPTs keeps its own distinct base.
	return 1 === count( $owners ) ? reset( $owners )['slug'] : $base;
}

function silver_content_taxonomy_post_types() {
	return get_post_types( array( 'public' => true, 'publicly_queryable' => true, 'show_ui' => true ), 'objects', 'or' );
}

function silver_register_content_taxonomy( $key, $taxonomy, $base ) {
	if ( taxonomy_exists( $key ) ) {
		return;
	}

	$register = static function ( $post_type = '' ) use ( $key, $taxonomy, $base ) {
		global $wp_rewrite;
		static $registered = null;

		$types = array_values( array_intersect( $taxonomy['post_types'], array_keys( silver_content_taxonomy_post_types() ) ) );
		if ( taxonomy_exists( $key ) ) {
			if ( get_taxonomy( $key ) === $registered && in_array( $post_type, $types, true ) ) {
				register_taxonomy_for_object_type( $key, $post_type );
			}
			return;
		}
		if ( ! $types ) {
			return;
		}

		$registered = register_taxonomy( $key, $types, array(
			'labels'            => array( 'name' => $taxonomy['label'], 'singular_name' => $taxonomy['singular'] ),
			'public'            => $taxonomy['public'],
			'show_ui'           => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'hierarchical'      => $taxonomy['hierarchical'],
			'rewrite'           => $taxonomy['public'] ? array( 'slug' => $base, 'with_front' => false ) : false,
		) );
		if ( ! is_wp_error( $registered ) && $base !== $taxonomy['slug'] && isset( $wp_rewrite->extra_permastructs[ $key ] ) ) {
			add_permastruct( 'silver_content_legacy_' . $key, $taxonomy['slug'] . '/%' . $key . '%', $registered->rewrite );
		}
	};

	// Associate configured types even when their providers register them later.
	foreach ( array_diff( $taxonomy['post_types'], array_keys( silver_content_taxonomy_post_types() ) ) as $post_type ) {
		add_action( 'registered_post_type_' . $post_type, $register );
	}
	$register();
}

function silver_register_content_types() {
	global $wp, $wp_rewrite;

	$config = silver_content_types_config();
	$registered = array();

	foreach ( $config['post_types'] as $key => $type ) {
		if ( post_type_exists( $key ) ) {
			continue;
		}

		$rewrite = array( 'slug' => $type['slug'], 'with_front' => false );
		$archive = $type['archive'];
		if ( ! empty( $type['url_taxonomy'] ) ) {
			add_rewrite_tag( '%silver_content_term%', '([^/]+)' );
			$rewrite['slug'] .= '/%silver_content_term%';
			// Leave the two-segment URL to the taxonomy archive.
			$rewrite['walk_dirs'] = false;
			$archive = $archive ? $type['slug'] : false;
		}

		$result = register_post_type( $key, array(
			'labels'       => array( 'name' => $type['label'], 'singular_name' => $type['singular'] ),
			'public'       => true,
			'show_in_rest' => true,
			'show_in_menu' => $type['menu'],
			'has_archive'  => $archive,
			'rewrite'      => $rewrite,
			'supports'     => array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions' ),
		) );

		if ( ! is_wp_error( $result ) ) {
			$registered[] = $key;
			if ( silver_content_layout_is_available( 'builder' ) && silver_content_builder_enabled( $type ) ) {
				add_ux_builder_post_type( $key );
			}
		}
	}

	foreach ( $config['taxonomies'] as $key => $taxonomy ) {
		silver_register_content_taxonomy( $key, $taxonomy, silver_content_taxonomy_base( $config, $key ) );
	}

	// Match taxonomy feeds and pagination before nested single-post URLs.
	foreach ( $registered as $key ) {
		if ( empty( $config['post_types'][ $key ]['url_taxonomy'] ) || ! isset( $wp_rewrite->extra_permastructs[ $key ] ) ) {
			continue;
		}
		$structure = $wp_rewrite->extra_permastructs[ $key ];
		unset( $wp_rewrite->extra_permastructs[ $key ] );
		$wp_rewrite->extra_permastructs[ $key ] = $structure;

		$wp->add_query_var( 'silver_content_flat' );
		$base = preg_quote( $wp_rewrite->root . $config['post_types'][ $key ]['slug'], '#' );
		add_rewrite_rule( '^' . $base . '/([^/]+)/?$', 'index.php?post_type=' . $key . '&name=$matches[1]&silver_content_flat=1', 'top' );
	}
}
add_action( 'init', 'silver_register_content_types', 20 );

/**
 * Rank Math caches its post type names (Helper::choices_post_types()) on the
 * first call, which can run before these types exist (init 20/21): their tabs
 * in Titles & Meta, General and Sitemap then show an icon without a name.
 * Rebuild the list for the settings pages.
 */
foreach ( array( 'titles', 'general', 'sitemap' ) as $silver_rank_math_page ) {
	add_filter( "rank_math/admin/options/{$silver_rank_math_page}_data", static function ( $data ) {
		if ( isset( $data['choices'] ) && is_array( $data['choices'] ) && class_exists( '\RankMath\Helper' ) ) {
			$data['choices']['postTypes'] = \RankMath\Helper::choices_post_types( true );
		}
		return $data;
	} );
}
unset( $silver_rank_math_page );

function silver_content_refresh_rewrites() {
	if ( (int) get_option( 'silver_content_flat_rewrites' ) >= 2 ) {
		return;
	}
	$config = silver_content_types_config();
	if ( array_filter( array_column( $config['post_types'], 'url_taxonomy' ) ) ) {
		flush_rewrite_rules( false );
		update_option( 'silver_content_flat_rewrites', 2 );
	}
}
add_action( 'wp_loaded', 'silver_content_refresh_rewrites' );

function silver_content_shared_term( $config, $post_type, $slug ) {
	$type = $config['post_types'][ $post_type ] ?? array();
	$key = $type['url_taxonomy'] ?? '';
	if ( empty( $config['taxonomies'][ $key ]['public'] ) || silver_content_taxonomy_base( $config, $key ) !== $type['slug'] ) {
		return false;
	}
	return get_term_by( 'slug', $slug, $key );
}

function silver_content_resolve_flat_request( $query ) {
	if ( empty( $query['silver_content_flat'] ) || ! is_string( $query['post_type'] ?? null ) || ! is_string( $query['name'] ?? null ) ) {
		return $query;
	}

	$term = silver_content_shared_term( silver_content_types_config(), $query['post_type'], $query['name'] );
	if ( $term ) {
		unset( $query['post_type'], $query['name'], $query['silver_content_flat'] );
		$query['taxonomy'] = $term->taxonomy;
		$query['term'] = $term->slug;
	}
	return $query;
}
add_filter( 'request', 'silver_content_resolve_flat_request' );

function silver_content_redirect_legacy_taxonomy() {
	global $wp, $wp_rewrite;

	if ( ! is_tax() || silver_content_combo_current() ) {
		return;
	}
	$term = get_queried_object();
	$config = silver_content_types_config();
	$old_base = $config['taxonomies'][ $term->taxonomy ]['slug'] ?? '';
	if ( '' === $old_base ) {
		return;
	}

	if ( silver_content_taxonomy_has_custom_url( $config['taxonomies'][ $term->taxonomy ] ) ) {
		silver_content_redirect_taxonomy_url( $term, $config );
		return;
	}
	$new_base = silver_content_taxonomy_base( $config, $term->taxonomy );
	$request = $wp->request;
	if ( $wp_rewrite->root && str_starts_with( $request, $wp_rewrite->root ) ) {
		$request = substr( $request, strlen( $wp_rewrite->root ) );
	}
	list( $language, $request ) = silver_content_split_language( $request );
	$prefix = $old_base . '/';
	if ( $old_base === $new_base || ! str_starts_with( $request, $prefix ) ) {
		return;
	}

	$path = $wp_rewrite->root . $language . $new_base . substr( $request, strlen( $prefix ) - 1 );
	if ( isset( $_SERVER['REQUEST_URI'] ) && str_ends_with( wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) ?? '', '/' ) ) {
		$path .= '/';
	}
	$query = isset( $_SERVER['QUERY_STRING'] ) ? wp_unslash( $_SERVER['QUERY_STRING'] ) : '';
	if ( wp_safe_redirect( home_url( '/' . $path ) . ( '' === $query ? '' : '?' . $query ), 301 ) ) {
		exit;
	}
}
add_action( 'template_redirect', 'silver_content_redirect_legacy_taxonomy', 9 );

function silver_content_url_term( $post_id, $taxonomy ) {
	$terms = get_the_terms( $post_id, $taxonomy );
	if ( ! is_array( $terms ) || ! $terms ) {
		return null;
	}

	// Respect an assigned Rank Math primary term and use a stable fallback.
	$primary = (int) get_post_meta( $post_id, 'rank_math_primary_' . $taxonomy, true );
	$oldest = reset( $terms );
	foreach ( $terms as $term ) {
		if ( (int) $term->term_id === $primary ) {
			return $term;
		}
		if ( $term->term_id < $oldest->term_id ) {
			$oldest = $term;
		}
	}
	return $oldest;
}

function silver_content_type_permalink( $url, $post ) {
	$tag = '%silver_content_term%';
	$tag_position = strpos( $url, $tag );
	if ( false === $tag_position ) {
		return $url;
	}

	$config = silver_content_types_config();
	$taxonomy = $config['post_types'][ $post->post_type ]['url_taxonomy'] ?? '';
	if ( '' === $taxonomy ) {
		return $url;
	}

	$term = silver_content_url_term( $post->ID, $taxonomy );
	if ( $term ) {
		$legacy = str_replace( $tag, $term->slug, $url );
		$term_url = get_term_link( $term );
		if ( is_wp_error( $term_url ) || ! $term_url || wp_parse_url( $term_url, PHP_URL_QUERY ) || wp_parse_url( $term_url, PHP_URL_FRAGMENT ) ) {
			return $legacy;
		}

		$candidate = untrailingslashit( $term_url ) . substr( $url, $tag_position + strlen( $tag ) );
		if ( $candidate !== $legacy && silver_content_post_url_conflicts( $candidate, $post, $term, $config ) ) {
			return $legacy;
		}
		return $candidate;
	}

	// A real taxonomy term keeps the shared path when both slugs are identical.
	if ( silver_content_shared_term( $config, $post->post_type, $post->post_name ) ) {
		return add_query_arg( array( 'post_type' => $post->post_type, 'p' => $post->ID ), home_url( '/' ) );
	}
	return str_replace( $tag . '/', '', $url );
}
// Before Polylang (10), which then adds the post's language to the link.
add_filter( 'post_type_link', 'silver_content_type_permalink', 5, 2 );

/**
 * Path of a site URL without the language prefix, so URLs compare the same
 * way in every language (the language is checked separately).
 */
function silver_content_link_path( $url ) {
	global $wp_rewrite;
	$path = wp_parse_url( $url, PHP_URL_PATH );
	if ( ! is_string( $path ) ) {
		return '';
	}
	$path = trim( rawurldecode( $path ), '/' );
	$home = trim( (string) wp_parse_url( get_option( 'home' ), PHP_URL_PATH ), '/' );
	if ( '' !== $home ) {
		if ( $path !== $home && ! str_starts_with( $path, $home . '/' ) ) {
			return $path;
		}
		$path = ltrim( substr( $path, strlen( $home ) ), '/' );
	}
	$root = trim( $wp_rewrite->root, '/' );
	if ( '' !== $root && ( $path === $root || str_starts_with( $path, $root . '/' ) ) ) {
		$path = ltrim( substr( $path, strlen( $root ) ), '/' );
	} else {
		$root = '';
	}
	return trim( $home . '/' . $root . '/' . silver_content_strip_language( $path ), '/' );
}

function silver_content_post_url_conflicts( $url, $post, $term, $config ) {
	$existing = url_to_postid( $url );
	if ( $existing && (int) $existing !== (int) $post->ID ) {
		return true;
	}

	$path = silver_content_link_path( $url );
	foreach ( silver_content_taxonomy_url_terms( $path, $config ) as $archive ) {
		$archive_url = get_term_link( $archive );
		if ( ! is_wp_error( $archive_url ) && $path === silver_content_link_path( $archive_url ) ) {
			return true;
		}
	}

	foreach ( $config['post_types'] as $post_type => $settings ) {
		if ( $post_type === $post->post_type || ( $settings['url_taxonomy'] ?? '' ) !== $term->taxonomy || ! post_type_exists( $post_type ) ) {
			continue;
		}
		$other = get_page_by_path( $post->post_name, OBJECT, array( $post_type ) );
		if ( $other && is_post_publicly_viewable( $other ) ) {
			$other_term = silver_content_url_term( $other->ID, $term->taxonomy );
			if ( $other_term && $other_term->term_id === $term->term_id ) {
				return true;
			}
		}
	}
	return false;
}

function silver_content_post_at_taxonomy_path( $path, $config ) {
	if ( ! str_contains( $path, '/' ) ) {
		return null;
	}
	$slug = basename( $path );
	$requested = silver_content_link_path( silver_content_taxonomy_path_url( $path ) );
	foreach ( $config['post_types'] as $post_type => $settings ) {
		if ( empty( $settings['url_taxonomy'] ) || ! post_type_exists( $post_type ) ) {
			continue;
		}
		$post = get_page_by_path( $slug, OBJECT, array( $post_type ) );
		if ( $post && silver_content_post_is_readable( $post ) && silver_content_language_matches( $post->ID ) ) {
			$url = get_permalink( $post );
			if ( $url && $requested === silver_content_link_path( $url ) ) {
				return $post;
			}
		}
	}
	return null;
}

function silver_content_redirect_post_url( $post, $legacy_path ) {
	global $wp;
	if ( is_preview() || ! in_array( $_SERVER['REQUEST_METHOD'] ?? 'GET', array( 'GET', 'HEAD' ), true ) ) {
		return;
	}

	$variants = silver_content_taxonomy_request_variants( $wp->request );
	$request = $variants[0][0];
	$legacy_path = rawurldecode( $legacy_path );
	if ( rawurldecode( $request ) !== $legacy_path && ! str_starts_with( rawurldecode( $request ), $legacy_path . '/' ) ) {
		return;
	}

	$url = get_permalink( $post );
	if ( ! $url || wp_parse_url( $url, PHP_URL_QUERY ) || silver_content_link_path( $url ) === silver_content_link_path( silver_content_taxonomy_path_url( $legacy_path ) ) ) {
		return;
	}
	$suffix = implode( '/', array_slice( explode( '/', $request ), substr_count( $legacy_path, '/' ) + 1 ) );
	if ( '' !== $suffix ) {
		$url = user_trailingslashit( trailingslashit( $url ) . $suffix, 'single' );
	}
	$query = isset( $_SERVER['QUERY_STRING'] ) ? wp_unslash( $_SERVER['QUERY_STRING'] ) : '';
	if ( $query ) {
		$url .= ( str_contains( $url, '?' ) ? '&' : '?' ) . $query;
	}
	if ( wp_safe_redirect( $url, 301 ) ) {
		exit;
	}
}

function silver_content_type_check_url_term() {
	global $wp_query;
	$slug = get_query_var( 'silver_content_term' );
	$flat = (bool) get_query_var( 'silver_content_flat' );
	if ( ( ! $flat && ( ! is_string( $slug ) || '' === $slug ) ) || ! is_singular() ) {
		return;
	}

	$post = get_queried_object();
	$config = silver_content_types_config();
	$taxonomy = $config['post_types'][ $post->post_type ]['url_taxonomy'] ?? '';
	if ( '' === $taxonomy ) {
		return;
	}

	$term = silver_content_url_term( $post->ID, $taxonomy );
	$base = $config['post_types'][ $post->post_type ]['slug'];
	if ( $flat ) {
		if ( $term ) {
			silver_content_redirect_post_url( $post, $base . '/' . $post->post_name );
		}
		return;
	}

	if ( $term && rawurldecode( $term->slug ) === rawurldecode( $slug ) ) {
		silver_content_redirect_post_url( $post, $base . '/' . $term->slug . '/' . $post->post_name );
		return;
	}

	$wp_query->set_404();
	status_header( 404 );
	nocache_headers();
	remove_action( 'template_redirect', 'redirect_canonical' );
	remove_action( 'template_redirect', 'wp_old_slug_redirect' );
}
add_action( 'template_redirect', 'silver_content_type_check_url_term', 9 );

function silver_content_post_is_readable( $post ) {
	return is_post_publicly_viewable( $post ) || ( 'private' === $post->post_status && current_user_can( 'read_post', $post->ID ) );
}

/**
 * CPTs whose posts sit right after the home page of their language.
 *
 * @return string[]
 */
function silver_content_root_post_types( $config ) {
	return array_values( array_filter( array_keys( $config['post_types'] ), static function ( $key ) use ( $config ) {
		return ! empty( $config['post_types'][ $key ]['url_root'] ) && post_type_exists( $key );
	} ) );
}

/**
 * Whether the short URL "/{slug}/" of a root CPT post is used by something
 * else in the same language: a reserved base, a top-level page, a post (with
 * /%postname%/ permalinks), an older root CPT post or a short taxonomy URL.
 */
function silver_content_root_path_taken( $post, $config ) {
	global $wp_rewrite;
	$slug = $post->post_name;
	$cache_key = md5( $post->ID . ':' . $slug . ':' . wp_cache_get_last_changed( 'posts' ) . ':' . wp_cache_get_last_changed( 'terms' ) . ':' . wp_json_encode( $config ) );
	$taken = wp_cache_get( $cache_key, 'silver_content_root' );
	if ( false !== $taken ) {
		return 'yes' === $taken;
	}

	$taken = silver_content_taxonomy_path_reserved( rawurldecode( $slug ), $config );
	if ( ! $taken ) {
		$types = array_merge( array( 'page' ), silver_content_root_post_types( $config ) );
		if ( '%postname%' === trim( $wp_rewrite->permalink_structure, '/' ) ) {
			$types[] = 'post';
		}
		$others = get_posts( array(
			'post_type'        => array_unique( $types ),
			'name'             => rawurldecode( $slug ),
			'post_parent'      => 0,
			'post_status'      => array( 'publish', 'private' ),
			'post__not_in'     => array( $post->ID ),
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'lang'             => '',
			'no_found_rows'    => true,
			'suppress_filters' => true,
		) );
		foreach ( $others as $other_id ) {
			$other_type = get_post_type( $other_id );
			// Between root CPT posts the oldest keeps the short URL.
			if ( 'page' !== $other_type && 'post' !== $other_type && $other_id > $post->ID ) {
				continue;
			}
			if ( silver_content_same_language( $post->ID, $other_id ) ) {
				$taken = true;
				break;
			}
		}
	}
	if ( ! $taken ) {
		foreach ( silver_content_taxonomy_url_terms( $slug, $config, true ) as $term ) {
			if ( $slug === silver_content_taxonomy_canonical_path( $term, $config ) && silver_content_same_language( $post->ID, $term->term_id, 'term' ) ) {
				$taken = true;
				break;
			}
		}
	}
	wp_cache_set( $cache_key, $taken ? 'yes' : 'no', 'silver_content_root', HOUR_IN_SECONDS );
	return $taken;
}

function silver_content_root_permalink( $url, $post ) {
	global $wp_rewrite;
	$config = silver_content_types_config();
	// Drafts keep their query-string preview link.
	if ( empty( $config['post_types'][ $post->post_type ]['url_root'] ) || ! $wp_rewrite->using_permalinks() || '' === $post->post_name || str_contains( $url, '?' ) ) {
		return $url;
	}
	if ( silver_content_root_path_taken( $post, $config ) ) {
		return $url;
	}
	return home_url( '/' . user_trailingslashit( $wp_rewrite->root . $post->post_name, 'single' ) );
}
// Before Polylang (10), which then adds the post's language to the link.
add_filter( 'post_type_link', 'silver_content_root_permalink', 5, 2 );

/**
 * Root CPT post served at a one-segment path of the current language.
 */
function silver_content_root_post_at_path( $path, $config ) {
	$types = silver_content_root_post_types( $config );
	if ( '' === $path || str_contains( $path, '/' ) || ! $types ) {
		return null;
	}
	$ids = get_posts( array(
		'post_type'        => $types,
		'name'             => rawurldecode( $path ),
		'post_status'      => array( 'publish', 'private' ),
		'posts_per_page'   => -1,
		'fields'           => 'ids',
		'orderby'          => 'ID',
		'order'            => 'ASC',
		'lang'             => '',
		'no_found_rows'    => true,
		'suppress_filters' => true,
	) );
	$requested = silver_content_link_path( silver_content_taxonomy_path_url( $path ) );
	foreach ( $ids as $id ) {
		$post = get_post( $id );
		if ( $post && silver_content_post_is_readable( $post ) && silver_content_language_matches( $post->ID ) ) {
			$url = get_permalink( $post );
			if ( $url && $requested === silver_content_link_path( $url ) ) {
				return $post;
			}
		}
	}
	return null;
}

/**
 * Old "/{cpt-slug}/{term}/{post}/" links (taxonomy URL format used before)
 * of a root CPT move to the post's current URL.
 */
function silver_content_redirect_root_legacy( $path, $config ) {
	foreach ( silver_content_root_post_types( $config ) as $post_type ) {
		if ( ! str_starts_with( $path, $config['post_types'][ $post_type ]['slug'] . '/' ) ) {
			continue;
		}
		// "/{cpt-slug}/{term}/": term archive that shared the CPT base before.
		if ( 1 === substr_count( $path, '/' ) ) {
			foreach ( $config['taxonomies'] as $taxonomy => $settings ) {
				if ( empty( $settings['public'] ) || ! in_array( $post_type, $settings['post_types'], true ) || ! taxonomy_exists( $taxonomy ) ) {
					continue;
				}
				$term = get_term_by( 'slug', rawurldecode( basename( $path ) ), $taxonomy );
				$url = $term && silver_content_language_matches( $term->term_id, 'term' ) ? get_term_link( $term ) : '';
				if ( $url && ! is_wp_error( $url ) && silver_content_link_path( $url ) !== silver_content_link_path( silver_content_taxonomy_path_url( $path ) )
					&& in_array( $_SERVER['REQUEST_METHOD'] ?? 'GET', array( 'GET', 'HEAD' ), true ) ) {
					$query = isset( $_SERVER['QUERY_STRING'] ) ? wp_unslash( $_SERVER['QUERY_STRING'] ) : '';
					if ( wp_safe_redirect( $url . ( '' === $query ? '' : '?' . $query ), 301 ) ) {
						exit;
					}
					return;
				}
			}
		}
		$ids = get_posts( array(
			'post_type'        => $post_type,
			'name'             => rawurldecode( basename( $path ) ),
			'post_status'      => array( 'publish', 'private' ),
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'lang'             => '',
			'no_found_rows'    => true,
			'suppress_filters' => true,
		) );
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post && silver_content_post_is_readable( $post ) && silver_content_language_matches( $post->ID ) ) {
				silver_content_redirect_post_url( $post, $path );
				return;
			}
		}
	}
}

/**
 * Old "/{cpt-slug}/{post}/" links of a root CPT move to the short URL.
 */
function silver_content_redirect_root_post() {
	if ( ! is_singular() ) {
		return;
	}
	$post = get_queried_object();
	$config = silver_content_types_config();
	if ( ! $post instanceof WP_Post || empty( $config['post_types'][ $post->post_type ]['url_root'] ) ) {
		return;
	}
	silver_content_redirect_post_url( $post, $config['post_types'][ $post->post_type ]['slug'] . '/' . $post->post_name );
}
add_action( 'template_redirect', 'silver_content_redirect_root_post', 9 );

function silver_content_builder_enabled( $type ) {
	$access = $type['builder_access'] ?? '';
	return 'editors' === $access || ( 'admins' === $access && current_user_can( 'manage_options' ) );
}

function silver_content_builder_can_edit( $allowed, $post ) {
	if ( ! $allowed || ! $post ) {
		return $allowed;
	}
	$config = silver_content_types_config();
	$type = $config['post_types'][ $post->post_type ] ?? null;
	return null === $type ? $allowed : silver_content_builder_enabled( $type ) && current_user_can( 'edit_post', $post->ID );
}
add_filter( 'ux_builder_can_edit_post', 'silver_content_builder_can_edit', 10, 2 );

add_filter( 'ux_builder_can_save', static function ( $allowed, $data ) {
	if ( ! $allowed || empty( $data['id'] ) ) {
		return $allowed;
	}
	return apply_filters( 'ux_builder_can_edit_post', $allowed, get_post( (int) $data['id'] ) );
}, PHP_INT_MAX, 2 );

function silver_content_layout_is_available( $layout ) {
	return match ( $layout ) {
		'builder' => function_exists( 'add_ux_builder_post_type' ),
		'ux-block', 'ux-block-main', 'term-block' => post_type_exists( 'blocks' ) && shortcode_exists( 'block' ),
		default => true,
	};
}

function silver_content_layout_options( $is_post_type ) {
	$layouts = array(
		''              => __( 'Theo cài đặt theme', 'silver' ),
		'no-sidebar'    => __( 'Không có sidebar', 'silver' ),
		'left-sidebar'  => __( 'Sidebar trái', 'silver' ),
		'right-sidebar' => __( 'Sidebar phải', 'silver' ),
	);
	$block_layouts = array(
		'ux-block'      => __( 'Dùng UX Block toàn trang', 'silver' ),
		'ux-block-main' => __( 'Dùng UX Block trong #main', 'silver' ),
	);
	$page_layouts = array(
		'page' => __( 'Dùng Page', 'silver' ),
	);
	$fields = array(
		'archive_layout' => array( __( 'Bố cục trang danh sách', 'silver' ), $layouts + $block_layouts + $page_layouts ),
		'archive_style'  => array(
			__( 'Kiểu hiển thị danh sách', 'silver' ),
			array(
				''       => __( 'Theo cài đặt theme', 'silver' ),
				'normal' => __( 'Bài đầy đủ', 'silver' ),
				'list'   => __( 'Danh sách', 'silver' ),
				'grid'   => __( 'Lưới', 'silver' ),
			),
		),
	);
	if ( $is_post_type ) {
		$layouts['builder'] = __( 'Toàn chiều rộng cho UX Builder', 'silver' );
		$fields = array(
			'builder_access' => array(
				__( 'Quyền sử dụng UX Builder', 'silver' ),
				array(
					''        => __( 'Tắt UX Builder', 'silver' ),
					'editors' => __( 'Người có quyền sửa bài', 'silver' ),
					'admins'  => __( 'Người có quyền quản lý cài đặt và sửa bài', 'silver' ),
				),
			),
			'single_layout' => array( __( 'Bố cục bài chi tiết', 'silver' ), $layouts + $block_layouts + $page_layouts ),
		) + $fields;
	} else {
		// Taxonomies: each term can pick its own UX Block (term meta), the
		// shared block of the taxonomy otherwise.
		$fields['archive_layout'][1] = array_slice( $fields['archive_layout'][1], 0, -1, true )
			+ array( 'term-block' => __( 'UX Block riêng từng mục (trong #main)', 'silver' ) )
			+ $page_layouts;
	}
	return $fields;
}

/** Term meta: UX Block ID used as the layout of the term ("term-block"). */
const SILVER_TERM_LAYOUT_BLOCK = 'silver_layout_block';

/**
 * UX Block laid out on a term page with the "term-block" layout: the block
 * of the term, else the shared block of the taxonomy.
 *
 * @param WP_Term $term     Term.
 * @param array   $settings Taxonomy settings.
 * @return WP_Post|null
 */
function silver_content_term_layout_block( $term, $settings ) {
	$resolved = $term instanceof WP_Term ? silver_content_term_archive_layout( $term ) : null;
	return $resolved['block'] ?? null;
}

/**
 * Whether a layout block lists the posts of the archive (the "Bài theo danh
 * mục" element or a Posts element set to "Query hiện tại"); without one the
 * paginated URLs only repeat the first page.
 */
function silver_content_block_lists_posts( $block ) {
	if ( ! $block instanceof WP_Post ) {
		return false;
	}
	foreach ( array( 'ux_content_taxonomy_posts', 'ux_content_post_type_posts', 'ux_product_archive' ) as $tag ) {
		if ( has_shortcode( $block->post_content, $tag ) ) {
			return true;
		}
	}
	return function_exists( 'silver_ux_posts_find_current' ) && null !== silver_ux_posts_find_current( $block->post_content );
}

function silver_content_get_layout_block( $path ) {
	if ( '' === $path || ! silver_content_layout_is_available( 'ux-block' ) ) {
		return null;
	}
	$block = get_page_by_path( $path, OBJECT, array( 'blocks' ) );
	if ( $block ) {
		$localized_id = (int) silver_get_block_id( $block->ID );
		if ( $localized_id && $localized_id !== $block->ID ) {
			$block = get_post( $localized_id );
		}
	}
	if ( ! $block || 'blocks' !== $block->post_type || 'publish' !== $block->post_status || '' !== $block->post_password || '' === trim( $block->post_content ) ) {
		return null;
	}
	return $block;
}

/**
 * Published page used as an archive layout, by its path.
 */
function silver_content_get_layout_page( $path ) {
	if ( ! is_string( $path ) || '' === $path ) {
		return null;
	}
	$page = get_page_by_path( $path, OBJECT, 'page' );
	if ( $page && function_exists( 'pll_get_post' ) ) {
		$localized_id = (int) pll_get_post( $page->ID );
		if ( $localized_id && $localized_id !== $page->ID ) {
			$page = get_post( $localized_id );
		}
	}
	// A new, still empty page can be chosen and built afterwards in UX Builder.
	if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status || '' !== $page->post_password ) {
		return null;
	}
	return $page;
}

/**
 * UX Block or page used as the archive layout of a CPT or taxonomy.
 */
function silver_content_archive_layout_post( $settings, $term = null ) {
	// Term page: its own layout, else its parent's, else the taxonomy's.
	if ( $term instanceof WP_Term ) {
		$resolved = silver_content_term_archive_layout( $term );
		return $resolved ? ( $resolved['block'] ?? $resolved['page'] ) : null;
	}
	$layout = $settings['archive_layout'] ?? '';
	if ( 'term-block' === $layout ) {
		return silver_content_term_layout_block( $term, $settings );
	}
	if ( in_array( $layout, array( 'ux-block', 'ux-block-main' ), true ) ) {
		return silver_content_get_layout_block( $settings['archive_block'] ?? '' );
	}
	if ( 'page' === $layout ) {
		return silver_content_get_layout_page( $settings['archive_page'] ?? '' );
	}
	return null;
}

/**
 * Layout fields that can use a page: the layout option and its page path.
 */
function silver_content_page_layout_fields() {
	return array( 'archive_layout' => 'archive_page', 'single_layout' => 'single_page' );
}

/**
 * CPTs and taxonomies whose archive (or CPT single) layout is the given page.
 *
 * @return array[] Each item: array( group, key, layout field ), archives first.
 */
function silver_content_layout_page_targets( $page ) {
	$path = get_page_uri( $page );
	$targets = array();
	foreach ( silver_content_page_layout_fields() as $layout_field => $page_field ) {
		foreach ( array( 'post_types', 'taxonomies' ) as $group ) {
			foreach ( silver_content_types_config()[ $group ] as $key => $settings ) {
				if ( 'page' === ( $settings[ $layout_field ] ?? '' ) && $path === ( $settings[ $page_field ] ?? '' ) ) {
					$targets[] = array( $group, $key, $layout_field );
				}
			}
		}
	}
	return $targets;
}

/**
 * A page used as an archive layout must not compete with the archive:
 * its own URL redirects (301) to the archive. A page at the taxonomy base
 * stays as the index of the terms. Without an archive to send visitors to,
 * the page is kept out of search results (noindex, follow).
 * Editors still open the page to build it in UX Builder.
 */
function silver_content_redirect_layout_page() {
	if ( ! is_page() || is_preview() || is_customize_preview() || ( function_exists( 'ux_builder_is_active' ) && ux_builder_is_active() ) ) {
		return;
	}
	$page = get_queried_object();
	if ( ! $page instanceof WP_Post || current_user_can( 'edit_post', $page->ID ) ) {
		return;
	}
	$targets = silver_content_layout_page_targets( $page );
	if ( ! $targets ) {
		return;
	}

	$config = silver_content_types_config();
	list( $group, $key ) = $targets[0];
	$target = '';
	// A CPT archive or single layout page goes to the CPT archive.
	if ( 'post_types' === $group ) {
		$target = (string) get_post_type_archive_link( $key );
	} else {
		$settings = $config['taxonomies'][ $key ];
		if ( empty( $settings['strip_base'] ) && get_page_uri( $page ) === silver_content_taxonomy_base( $config, $key ) ) {
			return;
		}
		foreach ( $settings['post_types'] as $post_type ) {
			$target = (string) get_post_type_archive_link( $post_type );
			if ( '' !== $target ) {
				break;
			}
		}
	}

	if ( '' === $target ) {
		add_filter( 'wp_robots', static function ( $robots ) {
			unset( $robots['index'] );
			$robots['noindex'] = true;
			// Keep the site-wide nofollow of "Discourage search engines".
			if ( empty( $robots['nofollow'] ) ) {
				$robots['follow'] = true;
			}
			return $robots;
		}, 20 );
		return;
	}
	if ( untrailingslashit( $target ) !== untrailingslashit( (string) get_permalink( $page ) ) ) {
		wp_safe_redirect( $target, 301 );
		exit;
	}
}
add_action( 'template_redirect', 'silver_content_redirect_layout_page', 8 );

/**
 * The UX Builder iframe loads a page at its permalink. A page at the same
 * path as a CPT archive or taxonomy URL would get the archive instead, so the
 * iframe request is pinned to the page being edited.
 */
function silver_content_builder_page_request( $query_vars ) {
	if ( empty( $_GET['uxb_iframe'] ) || empty( $_GET['post_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return $query_vars;
	}
	$page = get_post( absint( $_GET['post_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! $page || 'page' !== $page->post_type || ! current_user_can( 'edit_post', $page->ID ) ) {
		return $query_vars;
	}
	// ?page_id would be sent back to the pretty permalink, the archive.
	add_filter( 'redirect_canonical', '__return_false' );
	return array( 'page_id' => $page->ID );
}
add_filter( 'request', 'silver_content_builder_page_request', 99 );

/**
 * Whether a post is a UX Block or a page used as an archive layout.
 */
function silver_content_is_layout_post( $post ) {
	return $post instanceof WP_Post && ( 'blocks' === $post->post_type || ( 'page' === $post->post_type && silver_content_layout_page_targets( $post ) ) );
}

function silver_content_use_layout_block( $layout, $path, $template_filter ) {
	$block = $path instanceof WP_Post ? $path : silver_content_get_layout_block( $path );
	if ( ! $block ) {
		return;
	}
	$GLOBALS['silver_content_layout_post'] = $block;
	set_query_var( 'silver_content_layout_block_id', $block->ID );
	set_query_var( 'silver_content_layout_with_header_footer', 'ux-block-main' === $layout );
	add_filter( $template_filter, static function ( $template ) {
		return locate_template( 'template-parts/posts/single-content-block.php' ) ?: $template;
	} );
}

/**
 * Template file of a page, as WordPress picks it for the page itself:
 * the template chosen in Page Attributes, else page-{slug}.php, page-{id}.php, page.php.
 */
function silver_content_page_template_file( $page ) {
	$templates = array();
	$slug = get_page_template_slug( $page );
	if ( $slug && 0 === validate_file( $slug ) ) {
		$templates[] = $slug;
	}
	$templates[] = 'page-' . urldecode( $page->post_name ) . '.php';
	$templates[] = 'page-' . $page->ID . '.php';
	$templates[] = 'page.php';
	return locate_template( $templates );
}

/**
 * Renders the archive with the template of the layout page.
 *
 * The page template loops over the main query, so the main query holds the
 * page while the template runs. The archive query (posts, pagination) is kept
 * in $GLOBALS['silver_content_archive_query'] for Posts "Query hiện tại" and the
 * "Bài theo…" elements; conditionals (is_tax(), is_post_type_archive()) and the
 * queried object stay those of the archive.
 */
function silver_content_use_layout_page( $page ) {
	$file = silver_content_page_template_file( $page );
	if ( ! $file ) {
		return;
	}
	$GLOBALS['silver_content_layout_post'] = $page;
	add_filter( 'template_include', static function ( $template ) use ( $file, $page ) {
		global $wp_query, $post;
		// template_include may run more than once: swap the main query only once,
		// or the saved archive query would hold the page.
		if ( ! empty( $GLOBALS['silver_content_archive_query'] ) ) {
			return $file;
		}
		// The posts array can be a PHP reference shared by a clone: give the
		// archive query its own copy and break the reference on the main query.
		$posts = (array) $wp_query->posts;
		$archive = clone $wp_query;
		unset( $archive->posts, $wp_query->posts );
		$archive->posts = $posts;
		$GLOBALS['silver_content_archive_query'] = $archive;
		$wp_query->posts = array( $page );
		$wp_query->post_count = 1;
		$wp_query->rewind_posts();
		$wp_query->post = $page;
		$post = $page; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Header code reads the page template of get_the_ID().
		return $file;
	}, PHP_INT_MAX );

	silver_content_page_body_classes( $page );
}

/**
 * Renders a CPT single post with the template of the layout page.
 *
 * The main query keeps the post (title, comments, Post Item elements and the
 * current link stay those of the post); only the content of the post in the
 * template loop is replaced by the content of the page.
 */
function silver_content_use_single_layout_page( $page, $single ) {
	$file = silver_content_page_template_file( $page );
	if ( ! $file ) {
		return;
	}
	$GLOBALS['silver_content_layout_post'] = $page;
	add_filter( 'template_include', static function () use ( $file ) {
		return $file;
	}, PHP_INT_MAX );

	// Header code reads the page template of get_the_ID(): answer with the page's.
	add_filter( 'get_post_metadata', static function ( $value, $object_id, $meta_key ) use ( $page, $single ) {
		return ( (int) $object_id === (int) $single->ID && '_wp_page_template' === $meta_key )
			? array( (string) get_page_template_slug( $page ) )
			: $value;
	}, 10, 3 );

	// Only the outer the_content() of the post in the main loop gets the page
	// content; nested calls (Post Content inside the page) keep the post's.
	$depth = 0;
	add_filter( 'the_content', static function ( $content ) use ( $page, $single, &$depth ) {
		++$depth;
		if ( 1 === $depth && in_the_loop() && is_main_query() && get_the_ID() === (int) $single->ID && ! post_password_required( $single ) ) {
			return $page->post_content;
		}
		return $content;
	}, 0 );
	add_filter( 'the_content', static function ( $content ) use ( &$depth ) {
		--$depth;
		return $content;
	}, PHP_INT_MAX );

	silver_content_page_body_classes( $page );
}

/**
 * Toolbar links to the page or UX Block used as the layout of the current
 * CPT single, CPT archive or taxonomy archive: under "Sửa bài viết" /
 * "Sửa danh mục", or as their own menu on a CPT archive (no edit menu there).
 */
function silver_content_layout_admin_bar( $wp_admin_bar ) {
	$layout = $GLOBALS['silver_content_layout_post'] ?? null;
	if ( is_admin() || ! $layout instanceof WP_Post || ! current_user_can( 'edit_post', $layout->ID ) ) {
		return;
	}

	$edit_link = get_edit_post_link( $layout->ID, 'raw' );
	$parent = 'edit';
	if ( ! $wp_admin_bar->get_node( 'edit' ) ) {
		// CPT archive: "Sửa template" is the menu itself.
		$parent = 'silver-layout-template';
		$wp_admin_bar->add_node( array(
			'id'    => $parent,
			'title' => '<span class="ab-icon dashicons dashicons-layout" aria-hidden="true"></span>' . esc_html__( 'Sửa template', 'silver' ),
			'href'  => $edit_link,
		) );
	} else {
		$wp_admin_bar->add_node( array(
			'parent' => $parent,
			'id'     => 'silver-layout-template-backend',
			'title'  => esc_html__( 'Sửa template', 'silver' ),
			'href'   => $edit_link,
		) );
	}
	if ( function_exists( 'ux_builder_edit_url' ) ) {
		$wp_admin_bar->add_node( array(
			'parent' => $parent,
			'id'     => 'silver-layout-template-builder',
			'title'  => esc_html__( 'Sửa template với builder', 'silver' ),
			'href'   => ux_builder_edit_url( $layout->ID ),
		) );
	}
}
add_action( 'admin_bar_menu', 'silver_content_layout_admin_bar', 90 );

/**
 * Body classes of the page template (transparent header, blank page...).
 */
function silver_content_page_body_classes( $page ) {
	add_filter( 'body_class', static function ( $classes ) use ( $page ) {
		$classes[] = 'silver-content-layout-page';
		$slug = get_page_template_slug( $page );
		if ( ! $slug ) {
			$default = get_theme_mod( 'pages_template', 'default' );
			$slug = 'default' !== $default ? $default . '.php' : '';
		}
		if ( $slug ) {
			$classes[] = 'page-template';
			$classes[] = 'page-template-' . sanitize_html_class( str_replace( array( '.', '/' ), '-', basename( $slug, '.php' ) ) );
			$classes[] = 'page-template-' . sanitize_html_class( str_replace( array( '.', '/' ), '-', $slug ) );
		}
		return $classes;
	} );
}

/**
 * Runs a callback with the archive query as the main query when the archive
 * is rendered with a layout page (see silver_content_use_layout_page()).
 */
function silver_content_with_archive_query( $callback ) {
	if ( empty( $GLOBALS['silver_content_archive_query'] ) ) {
		return $callback();
	}
	global $wp_query;
	$main = $wp_query;
	$archive = $GLOBALS['silver_content_archive_query'];
	// Work on $archive directly: the callback may call wp_reset_query(), which
	// points the global back to the main query (the page loop in progress).
	$wp_query = $archive; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	$archive->rewind_posts();
	$result = $callback();
	$archive->rewind_posts();
	$wp_query = $main; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	wp_reset_postdata();
	return $result;
}

function silver_content_archive_posts( $atts, $content, $tag ) {
	$is_taxonomy_element = 'ux_content_taxonomy_posts' === $tag;
	if ( $is_taxonomy_element ? ! ( is_tax() || is_category() || is_tag() ) : ! is_post_type_archive() ) {
		$placeholder = $is_taxonomy_element
			? __( 'Bài và phân trang sẽ hiển thị theo danh mục đang mở.', 'silver' )
			: __( 'Bài và phân trang sẽ hiển thị theo loại nội dung đang mở.', 'silver' );
		return function_exists( 'ux_builder_is_active' ) && ux_builder_is_active()
			? '<p class="text-center">' . esc_html( $placeholder ) . '</p>'
			: '';
	}

	$atts = shortcode_atts( array( 'show_title' => 'true', 'show_description' => 'true' ), $atts, $tag );
	ob_start();
	if ( 'true' === $atts['show_title'] ) {
		$title = $is_taxonomy_element ? single_term_title( '', false ) : post_type_archive_title( '', false );
		$class = $is_taxonomy_element ? 'taxonomy-archive-title' : 'post-type-archive-title';
		echo '<h1 class="' . esc_attr( $class ) . '">' . esc_html( $title ) . '</h1>';
	}
	if ( 'true' === $atts['show_description'] ) {
		$class = $is_taxonomy_element ? 'taxonomy-archive-description' : 'post-type-archive-description';
		the_archive_description( '<div class="' . esc_attr( $class ) . '">', '</div>' );
	}

	$style = get_theme_mod( 'blog_style_archive', '' ) ?: get_theme_mod( 'blog_style', 'normal' );
	silver_content_with_archive_query( static function () use ( $style ) {
		get_template_part( 'template-parts/posts/archive', $style );
	} );
	return ob_get_clean();
}
add_shortcode( 'ux_content_taxonomy_posts', 'silver_content_archive_posts' );
add_shortcode( 'ux_content_post_type_posts', 'silver_content_archive_posts' );

/**
 * Lets a Posts element set to "Query hiện tại" in the archive layout block
 * control the archive's main query (posts per page, order, filters).
 */
function silver_content_archive_block_query( $query ) {
	if ( is_admin() || ! $query->is_main_query() || $query->is_feed() || ! function_exists( 'silver_ux_posts_apply_to_query' ) ) {
		return;
	}
	$config = silver_content_types_config();
	$settings = array();
	if ( $query->is_tax() ) {
		$object = $query->get_queried_object();
		$settings = $object instanceof WP_Term ? ( $config['taxonomies'][ $object->taxonomy ] ?? array() ) : array();
	} elseif ( $query->is_post_type_archive() ) {
		$post_type = $query->get( 'post_type' );
		$settings = is_string( $post_type ) ? ( $config['post_types'][ $post_type ] ?? array() ) : array();
	}
	$combo = silver_content_combo_layout();
	if ( $combo ) {
		$block = $combo['block'];
	} else {
		$block = silver_content_blog_listing( $query )
			? silver_content_blog_listing_layout( $query )['block']
			: silver_content_archive_layout_post( $settings, $query->is_tax() || $query->is_category() ? $query->get_queried_object() : null );
	}
	$atts = $block ? silver_ux_posts_find_current( $block->post_content ) : null;
	if ( null !== $atts ) {
		silver_ux_posts_apply_to_query( $query, $atts );
	}
}
add_action( 'pre_get_posts', 'silver_content_archive_block_query' );

/**
 * Whether a query lists blog posts outside a category: the blog page, a tag,
 * an author or a date archive (the categories have their own layout chain).
 *
 * @param WP_Query|null $query Query; null = the main query.
 * @return bool
 */
function silver_content_blog_listing( $query = null ) {
	$query = $query ?? $GLOBALS['wp_query'];
	if ( ! $query instanceof WP_Query || $query->is_search() || $query->is_feed() ) {
		return false;
	}
	if ( $query->is_home() || $query->is_tag() ) {
		return true;
	}
	$post_type = $query->get( 'post_type' );
	return ( $query->is_author() || $query->is_date() ) && ( empty( $post_type ) || 'post' === $post_type );
}

/**
 * Layout of a blog listing: an author page has its own chain
 * (content-author-layout.php), the others the UX Block of the theme options.
 *
 * @param WP_Query|null $query Query; null = the main query.
 * @return array layout ('' = sidebar layout of the blog), block (WP_Post|null).
 */
function silver_content_blog_listing_layout( $query = null ) {
	$query = $query ?? $GLOBALS['wp_query'];
	if ( $query->is_author() ) {
		return silver_content_author_layout( silver_content_author_query_id( $query ) );
	}
	list( $layout, $slug ) = silver_content_theme_block_layout( 'blog_archive_block', 'blog_archive_block_layout' );
	return array( 'layout' => $layout, 'block' => '' !== $layout ? silver_content_get_layout_block( $slug ) : null );
}

/**
 * Blog page, tags, authors and dates: the UX Block of the theme options
 * (Blog > Blog page), or the layout of the author. A block without the list
 * of the posts sends the paginated URLs to the first page (they would repeat
 * it).
 */
function silver_content_apply_blog_listing_layout() {
	$resolved = silver_content_blog_listing_layout();
	$layout = $resolved['layout'];
	$block = $resolved['block'];
	if ( ! $block ) {
		// Sidebar layout chosen for the author pages.
		if ( '' !== $layout ) {
			add_filter( 'theme_mod_blog_layout', static function () use ( $layout ) {
				return $layout;
			} );
		}
		return;
	}
	if ( is_paged() && ! silver_content_block_lists_posts( $block ) ) {
		wp_safe_redirect( get_pagenum_link( 1 ), 301 );
		exit;
	}
	silver_content_use_layout_block( $layout, $block, 'template_include' );
}

function silver_content_apply_layout() {
	// Combined archive: the layout of its combined page or taxonomy first.
	$combo_layout = silver_content_combo_apply_layout();
	if ( silver_content_blog_listing() ) {
		if ( ! $combo_layout ) {
			silver_content_apply_blog_listing_layout();
		}
		return;
	}
	if ( ! is_singular() && ! is_post_type_archive() && ! is_tax() && ! is_category() ) {
		return;
	}
	$object = get_queried_object();
	if ( ! $object ) {
		return;
	}
	$config = silver_content_types_config();

	if ( is_singular() ) {
		// The post's own layout, else its primary term's, else the CPT's.
		$resolved = silver_content_single_layout( $object );
		$layout = $resolved['layout'] ?? '';
		if ( ! silver_content_layout_is_available( $layout ) ) {
			return;
		}
		if ( 'page' === $layout ) {
			if ( $resolved['page'] ) {
				silver_content_use_single_layout_page( $resolved['page'], $object );
			}
		} elseif ( in_array( $layout, array( 'ux-block', 'ux-block-main' ), true ) ) {
			if ( $resolved['block'] ) {
				silver_content_use_layout_block( $layout, $resolved['block'], 'single_template' );
			}
		} elseif ( 'builder' === $layout ) {
			add_filter( 'single_template', static function ( $template ) {
				return locate_template( 'page-blank.php' ) ?: $template;
			} );
			// No comments under the content: the Post Comments element shows them.
			add_filter( 'comments_template', static function ( $template ) {
				return empty( $GLOBALS['silver_post_comments_element'] ) ? ( locate_template( 'template-parts/posts/comments-none.php' ) ?: $template ) : $template;
			} );
		} elseif ( '' !== $layout ) {
			add_filter( 'theme_mod_blog_post_layout', static function () use ( $layout ) {
				return $layout;
			} );
		}
		return;
	}

	if ( is_tax() || is_category() ) {
		// The term's own layout, else its closest parent's, else the taxonomy's.
		$resolved = $object instanceof WP_Term ? silver_content_term_archive_layout( $object ) : null;
		if ( null === $resolved ) {
			return;
		}
		$settings = array( 'archive_layout' => $resolved['layout'], 'archive_style' => silver_content_term_archive_style( $object ) );
		if ( $combo_layout ) {
			unset( $settings['archive_layout'] );
		} elseif ( 'page' === $resolved['layout'] ) {
			if ( $resolved['page'] ) {
				silver_content_use_layout_page( $resolved['page'] );
			}
			unset( $settings['archive_layout'] );
		} elseif ( in_array( $resolved['layout'], array( 'ux-block', 'ux-block-main' ), true ) ) {
			$block = $resolved['block'];
			if ( $block ) {
				// A block of terms without the posts of the term: /page/2/...
				// would repeat the first page.
				if ( $resolved['per_term'] && is_paged() && ! silver_content_block_lists_posts( $block ) ) {
					$link = get_term_link( $object );
					if ( ! is_wp_error( $link ) ) {
						wp_safe_redirect( $link, 301 );
						exit;
					}
				}
				silver_content_use_layout_block( $resolved['layout'], $block, is_category() ? 'category_template' : 'taxonomy_template' );
			}
			unset( $settings['archive_layout'] );
		}
	} else {
		$settings = $config['post_types'][ $object->name ] ?? array();
		$layout = $settings['archive_layout'] ?? '';
		if ( 'page' === $layout ) {
			$page = silver_content_get_layout_page( $settings['archive_page'] ?? '' );
			if ( $page ) {
				silver_content_use_layout_page( $page );
			}
			unset( $settings['archive_layout'] );
		} elseif ( in_array( $layout, array( 'ux-block', 'ux-block-main' ), true ) ) {
			silver_content_use_layout_block( $layout, $settings['archive_block'] ?? '', 'archive_template' );
			unset( $settings['archive_layout'] );
		}
	}
	foreach ( array( 'archive_layout' => 'blog_layout', 'archive_style' => 'blog_style_archive' ) as $field => $setting ) {
		if ( ! empty( $settings[ $field ] ) ) {
			$value = $settings[ $field ];
			add_filter( 'theme_mod_' . $setting, static function () use ( $value ) {
				return $value;
			} );
		}
	}
}
add_action( 'wp', 'silver_content_apply_layout' );

if ( is_admin() ) {
	require get_template_directory() . '/inc/admin/backend/content-types.php';
}
