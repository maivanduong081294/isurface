<?php
/**
 * Content types configured per site.
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

function silver_content_types_config() {
	return (array) get_option( 'silver_content_types', array() ) + array(
		'version'    => 1,
		'post_types' => array(),
		'taxonomies' => array(),
	);
}

function silver_content_taxonomy_base( $config, $key ) {
	$base = $config['taxonomies'][ $key ]['slug'];
	$owners = array_filter( $config['post_types'], static function ( $type ) use ( $key ) {
		return $key === ( $type['url_taxonomy'] ?? '' );
	} );

	// A taxonomy used in the URLs of multiple CPTs keeps its own distinct base.
	return 1 === count( $owners ) ? reset( $owners )['slug'] : $base;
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
			if ( function_exists( 'add_ux_builder_post_type' ) && silver_content_builder_enabled( $type ) ) {
				add_ux_builder_post_type( $key );
			}
		}
	}

	foreach ( $config['taxonomies'] as $key => $taxonomy ) {
		$post_types = array_intersect( $taxonomy['post_types'], $registered );
		if ( ! $post_types || taxonomy_exists( $key ) ) {
			continue;
		}

		$base = silver_content_taxonomy_base( $config, $key );
		$result = register_taxonomy( $key, $post_types, array(
			'labels'            => array( 'name' => $taxonomy['label'], 'singular_name' => $taxonomy['singular'] ),
			'public'            => $taxonomy['public'],
			'show_ui'           => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'hierarchical'      => $taxonomy['hierarchical'],
			'rewrite'           => $taxonomy['public'] ? array( 'slug' => $base, 'with_front' => false ) : false,
		) );
		if ( ! is_wp_error( $result ) && $base !== $taxonomy['slug'] && isset( $wp_rewrite->extra_permastructs[ $key ] ) ) {
			add_permastruct( 'silver_content_legacy_' . $key, $taxonomy['slug'] . '/%' . $key . '%', $result->rewrite );
		}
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

	if ( ! is_tax() ) {
		return;
	}
	$term = get_queried_object();
	$config = silver_content_types_config();
	$old_base = $config['taxonomies'][ $term->taxonomy ]['slug'] ?? '';
	if ( '' === $old_base ) {
		return;
	}
	$new_base = silver_content_taxonomy_base( $config, $term->taxonomy );
	$prefix = $wp_rewrite->root . $old_base . '/';
	if ( $old_base === $new_base || ! str_starts_with( $wp->request, $prefix ) ) {
		return;
	}

	$path = $wp_rewrite->root . $new_base . substr( $wp->request, strlen( $prefix ) - 1 );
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
	if ( false === strpos( $url, $tag ) ) {
		return $url;
	}

	$config = silver_content_types_config();
	$taxonomy = $config['post_types'][ $post->post_type ]['url_taxonomy'] ?? '';
	if ( '' === $taxonomy ) {
		return $url;
	}

	$term = silver_content_url_term( $post->ID, $taxonomy );
	if ( $term ) {
		return str_replace( $tag, $term->slug, $url );
	}

	// A real taxonomy term keeps the shared path when both slugs are identical.
	if ( silver_content_shared_term( $config, $post->post_type, $post->post_name ) ) {
		return add_query_arg( array( 'post_type' => $post->post_type, 'p' => $post->ID ), home_url( '/' ) );
	}
	return str_replace( $tag . '/', '', $url );
}
add_filter( 'post_type_link', 'silver_content_type_permalink', 10, 2 );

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
	if ( $flat ) {
		if ( $term && wp_safe_redirect( get_permalink( $post ), 301 ) ) {
			exit;
		}
		return;
	}

	if ( $term && rawurldecode( $term->slug ) === rawurldecode( $slug ) ) {
		return;
	}

	$wp_query->set_404();
	status_header( 404 );
	nocache_headers();
	remove_action( 'template_redirect', 'redirect_canonical' );
	remove_action( 'template_redirect', 'wp_old_slug_redirect' );
}
add_action( 'template_redirect', 'silver_content_type_check_url_term', 9 );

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
	$fields = array(
		'archive_layout' => array( __( 'Bố cục trang danh sách', 'silver' ), $layouts + $block_layouts ),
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
			'single_layout' => array( __( 'Bố cục bài chi tiết', 'silver' ), $layouts + $block_layouts ),
		) + $fields;
	}
	return $fields;
}

function silver_content_get_layout_block( $path ) {
	if ( '' === $path ) {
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

function silver_content_use_layout_block( $layout, $path, $template_filter ) {
	$block = silver_content_get_layout_block( $path );
	if ( ! $block ) {
		return;
	}
	set_query_var( 'silver_content_layout_block_id', $block->ID );
	set_query_var( 'silver_content_layout_with_header_footer', 'ux-block-main' === $layout );
	add_filter( $template_filter, static function ( $template ) {
		return locate_template( 'template-parts/posts/single-content-block.php' ) ?: $template;
	} );
}

function silver_content_archive_posts( $atts, $content, $tag ) {
	$is_taxonomy_element = 'ux_content_taxonomy_posts' === $tag;
	if ( $is_taxonomy_element ? ! is_tax() : ! is_post_type_archive() ) {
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
	get_template_part( 'template-parts/posts/archive', $style );
	return ob_get_clean();
}
add_shortcode( 'ux_content_taxonomy_posts', 'silver_content_archive_posts' );
add_shortcode( 'ux_content_post_type_posts', 'silver_content_archive_posts' );

function silver_content_apply_layout() {
	if ( ! is_singular() && ! is_post_type_archive() && ! is_tax() ) {
		return;
	}
	$object = get_queried_object();
	if ( ! $object ) {
		return;
	}
	$config = silver_content_types_config();

	if ( is_singular() ) {
		$type = $config['post_types'][ $object->post_type ] ?? array();
		$layout = $type['single_layout'] ?? '';
		if ( in_array( $layout, array( 'ux-block', 'ux-block-main' ), true ) ) {
			silver_content_use_layout_block( $layout, $type['single_block'] ?? '', 'single_template' );
		} elseif ( 'builder' === $layout ) {
			add_filter( 'single_template', static function ( $template ) {
				return locate_template( 'page-blank.php' ) ?: $template;
			} );
		} elseif ( '' !== $layout ) {
			add_filter( 'theme_mod_blog_post_layout', static function () use ( $layout ) {
				return $layout;
			} );
		}
		return;
	}

	$settings = is_tax()
		? ( $config['taxonomies'][ $object->taxonomy ] ?? array() )
		: ( $config['post_types'][ $object->name ] ?? array() );
	$layout = $settings['archive_layout'] ?? '';
	if ( in_array( $layout, array( 'ux-block', 'ux-block-main' ), true ) ) {
		$template_filter = is_tax() ? 'taxonomy_template' : 'archive_template';
		silver_content_use_layout_block( $layout, $settings['archive_block'] ?? '', $template_filter );
		unset( $settings['archive_layout'] );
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
