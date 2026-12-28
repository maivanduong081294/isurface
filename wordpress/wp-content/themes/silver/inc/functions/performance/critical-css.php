<?php
/**
 * Critical CSS (Advanced > Performance > Critical CSS).
 *
 * The theme CSS of the first screen is printed in the page and the full theme
 * stylesheets load without blocking the display: the page shows at once and
 * looks as before (the full files are not cut; once loaded they apply again,
 * in their order).
 *
 * Made in the browser of the admin (button "Generate critical CSS"): the
 * pages of the site (homepage, posts, pages and every kind of listing page)
 * open in hidden frames at the 4 screen sizes of the theme (mobile, tablet
 * portrait, tablet landscape, desktop), the rules of the theme stylesheets
 * that style (or hide) an element of the first screen are kept, in the order of the file (assets/js/src/admin/silver-critical-css.js).
 * Saved in wp-content/cache/silver-critical/: no Node, any hosting.
 *
 * A stylesheet changed since (theme update) loads as usual until generated
 * again (its md5 is checked).
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

/**
 * Folder of the critical CSS files.
 *
 * @return string
 */
function silver_critical_dir() {
	return WP_CONTENT_DIR . '/cache/silver-critical';
}

/**
 * Stylesheets of the parent theme: handle => file in the theme.
 *
 * @return array
 */
function silver_critical_theme_sheets() {
	return array(
		'silver-main'   => 'assets/css/silver.css',
		'silver-shop'   => 'assets/css/silver-shop.css',
		'silver-modern' => 'assets/css/silver-modern.css',
		'silver-vivid'  => 'assets/css/silver-vivid.css',
	);
}

/**
 * Stylesheets handled (wp-admin: generator and save): handle => absolute
 * file. The parent theme stylesheets, then every .css file of the child
 * theme (style.css is silver-style, function-setup.php; the others are
 * found by their URL in the pages, whatever handle the child theme gives
 * them). A file no sample page loads is left out when generating.
 *
 * @return array
 */
function silver_critical_stylesheets() {
	$sheets = array();
	foreach ( silver_critical_theme_sheets() as $handle => $file ) {
		$sheets[ $handle ] = get_template_directory() . '/' . $file;
	}

	if ( is_child_theme() ) {
		$dir = wp_normalize_path( get_stylesheet_directory() );
		foreach ( silver_critical_child_css_files( $dir ) as $file ) {
			$relative = substr( $file, strlen( $dir ) + 1 );
			if ( 'style.css' === $relative ) {
				if ( ! silver_perf( 'flatsome_disable_style_css' ) ) {
					$sheets['silver-style'] = $file;
				}
				continue;
			}
			$sheets[ 'child-' . sanitize_key( str_replace( array( '/', '.' ), '-', substr( $relative, 0, -4 ) ) ) ] = $file;
		}
	}

	return array_filter( (array) apply_filters( 'silver_critical_stylesheets', $sheets ), 'is_file' );
}

/**
 * .css files of the child theme (not node_modules, vendor, .git...), at
 * most 50.
 *
 * @param string $dir Child theme folder (normalized).
 * @return string[] Absolute files (normalized).
 */
function silver_critical_child_css_files( $dir ) {
	$files = array();
	if ( ! is_dir( $dir ) ) {
		return $files;
	}
	$skip     = array( 'node_modules', 'vendor', 'bower_components', 'cache' );
	$iterator = new RecursiveIteratorIterator(
		new RecursiveCallbackFilterIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			static function ( $item ) use ( $skip ) {
				$name = $item->getFilename();
				if ( $item->isDir() ) {
					return '.' !== $name[0] && ! in_array( $name, $skip, true );
				}
				return 'css' === strtolower( $item->getExtension() );
			}
		)
	);
	$iterator->setMaxDepth( 4 );
	foreach ( $iterator as $item ) {
		$files[] = wp_normalize_path( $item->getPathname() );
		if ( count( $files ) >= 50 ) {
			break;
		}
	}
	sort( $files );

	return $files;
}

/**
 * End of the URL of a stylesheet, to find it in the pages
 * (/themes/silver/assets/css/silver.css).
 *
 * @param string $file Absolute file.
 * @return string
 */
function silver_critical_sheet_path( $file ) {
	$file    = wp_normalize_path( $file );
	$content = wp_normalize_path( WP_CONTENT_DIR );

	return 0 === strpos( $file, $content ) ? substr( $file, strlen( $content ) ) : '/' . basename( $file );
}

/**
 * Manifest of the generated files (generated, urls, sheets: handle => md5 of
 * the stylesheet it was made from, size, path of the stylesheet in
 * wp-content).
 *
 * @return array|null
 */
function silver_critical_manifest() {
	$file = silver_critical_dir() . '/manifest.json';
	$data = is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions

	return is_array( $data ) && ! empty( $data['sheets'] ) ? $data : null;
}

/**
 * md5 of a file, computed again only when the file changes.
 *
 * @param string $file File.
 * @return string
 */
function silver_critical_file_md5( $file ) {
	$key = 'silver_md5_' . md5( $file . '|' . filemtime( $file ) . '|' . filesize( $file ) );
	$md5 = get_transient( $key );
	if ( false === $md5 ) {
		$md5 = (string) md5_file( $file );
		set_transient( $key, $md5, MONTH_IN_SECONDS );
	}
	return $md5;
}

/**
 * Main taxonomy of a post type: its first public hierarchical taxonomy
 * (category, product_cat, the taxonomy of a custom post type...).
 *
 * @param string $post_type Post type.
 * @return string '' when none.
 */
function silver_critical_main_taxonomy( $post_type ) {
	// Known ones first (products also have brands), then the primary taxonomy of
	// a post type of Công cụ > Loại nội dung (its primary taxonomy).
	$preferred = array( 'post' => 'category', 'product' => 'product_cat', 'featured_item' => 'featured_item_category' );
	if ( function_exists( 'silver_content_primary_taxonomy' ) ) {
		$primary = silver_content_primary_taxonomy( silver_content_types_config()['post_types'][ $post_type ] ?? array(), false );
		if ( '' !== $primary ) {
			$preferred[ $post_type ] = $primary;
		}
	}
	if ( isset( $preferred[ $post_type ] ) && is_object_in_taxonomy( $post_type, $preferred[ $post_type ] ) ) {
		return (string) apply_filters( 'silver_critical_main_taxonomy', $preferred[ $post_type ], $post_type );
	}
	foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
		if ( $taxonomy->public && $taxonomy->hierarchical ) {
			return $taxonomy->name;
		}
	}
	return '';
}

/**
 * Whether a post of a CPT of the tool is shown with the full width UX
 * Builder layout (its own, its term's or its CPT's): its content is its
 * first screen, different for each post.
 *
 * @param int|WP_Post $post Post.
 * @return bool
 */
function silver_critical_is_builder_post( $post ) {
	$resolved = function_exists( 'silver_content_single_layout' ) ? silver_content_single_layout( $post ) : null;
	return is_array( $resolved ) && 'builder' === ( $resolved['layout'] ?? '' );
}

/**
 * Sample posts of a CPT laid out with UX Builder, latest changed first: one
 * set each ("post-{ID}"). The posts after the limit use the set of their
 * layout / CPT.
 *
 * @param string $post_type Post type.
 * @return int[]
 */
function silver_critical_builder_posts( $post_type ) {
	$type = function_exists( 'silver_content_single_layout_type' ) ? silver_content_single_layout_type( $post_type ) : null;
	if ( null === $type || ! function_exists( 'silver_content_single_layout_choices' ) || ! isset( silver_content_single_layout_choices( $type )['builder'] ) ) {
		return array();
	}
	$limit = max( 0, (int) apply_filters( 'silver_critical_max_builder_posts', 50, $post_type ) );
	if ( ! $limit ) {
		return array();
	}
	// Read a few more than the limit: some may use another layout.
	$ids = get_posts( array(
		'post_type'   => $post_type,
		'post_status' => 'publish',
		'numberposts' => $limit * 4,
		'fields'      => 'ids',
		'orderby'     => 'modified',
		'order'       => 'DESC',
	) );
	$out = array();
	foreach ( $ids as $id ) {
		if ( silver_critical_is_builder_post( (int) $id ) ) {
			$out[] = (int) $id;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
	}
	return $out;
}

/**
 * Sets a post can use, the most specific first: its own set when laid out
 * with UX Builder ("post-{ID}"), its own or its term's layout
 * of the tool ("single-{type}-lay-{layout}[-b{block ID}]"), its template
 * ("single-{type}-tpl-{template}"), the top-level terms of its main taxonomy
 * ("single-{type}-t{term ID}"), then the post type ("single-{type}").
 *
 * @param int|WP_Post $post Post.
 * @return string[]
 */
function silver_critical_single_groups( $post ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return array();
	}
	$type   = $post->post_type;
	$groups = array();

	// Laid out with UX Builder (full width UX Builder layout): its own
	// content, like a page, so a set of its own ("post-{ID}").
	if ( silver_critical_is_builder_post( $post ) ) {
		$groups[] = 'post-' . $post->ID;
	}

	// Own layout of the post or of its term (Công cụ > Loại nội dung).
	$layout = function_exists( 'silver_content_single_layout_group' ) ? silver_content_single_layout_group( $post ) : '';
	if ( '' === $layout && function_exists( 'silver_product_layout_group' ) ) {
		$layout = silver_product_layout_group( $post );
	}
	if ( '' !== $layout ) {
		$groups[] = $layout;
	}

	$template = get_page_template_slug( $post );
	if ( $template ) {
		$groups[] = 'single-' . $type . '-tpl-' . basename( $template, '.php' );
	}

	$taxonomy = silver_critical_main_taxonomy( $type );
	if ( $taxonomy ) {
		$ids = wp_get_post_terms( $post->ID, $taxonomy, array( 'fields' => 'ids', 'orderby' => 'term_id' ) );
		if ( ! is_wp_error( $ids ) ) {
			foreach ( $ids as $id ) {
				$ancestors = get_ancestors( $id, $taxonomy, 'taxonomy' );
				$groups[]  = 'single-' . $type . '-t' . ( $ancestors ? end( $ancestors ) : $id );
			}
		}
	}

	$groups[] = 'single-' . $type;

	return array_values( array_unique( array_map( 'sanitize_key', $groups ) ) );
}

/**
 * Sets of critical CSS the view being shown can use, the most specific
 * first: "page-{ID}" (each page), the sets of a post
 * (silver_critical_single_groups()), "archive-{post type}", "tax-{taxonomy}",
 * "author", "home" (blog posts index), "search", "404". The "all" set is used when none
 * was generated. The generator gives its sample URLs the same names
 * (silver_critical_sample_urls()).
 *
 * @return string[]
 */
function silver_critical_current_groups() {
	$groups = array();
	if ( function_exists( 'is_shop' ) && is_shop() ) {
		$groups[] = 'archive-product';
	} elseif ( is_page() ) {
		$groups[] = 'page-' . get_queried_object_id();
	} elseif ( is_home() ) {
		$groups[] = 'home';
	} elseif ( is_singular() ) {
		$groups = silver_critical_single_groups( get_queried_object_id() );
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			// Own layout of the term or of its parent (Công cụ > Loại nội dung).
			$layout = function_exists( 'silver_content_term_archive_group' ) ? silver_content_term_archive_group( $term ) : '';
			if ( '' === $layout && function_exists( 'silver_category_layout_group' ) ) {
				$layout = silver_category_layout_group( $term );
			}
			if ( '' !== $layout ) {
				$groups[] = $layout;
			}
			$groups[] = 'tax-' . $term->taxonomy;
		}
	} elseif ( is_author() ) {
		// Own layout of the author, else the one of all author pages.
		$groups[] = function_exists( 'silver_content_author_group' ) ? silver_content_author_group( get_queried_object_id() ) : '';
		$groups[] = 'author';
	} elseif ( is_post_type_archive() ) {
		$type = get_queried_object();
		if ( $type instanceof WP_Post_Type ) {
			$groups[] = 'archive-' . $type->name;
		}
	} elseif ( is_search() ) {
		$groups[] = 'search';
	} elseif ( is_404() ) {
		$groups[] = '404';
	}

	return array_values( array_filter( array_map( 'sanitize_key', (array) apply_filters( 'silver_critical_current_groups', $groups ) ) ) );
}

/**
 * Critical files usable now (made from the current version of their
 * stylesheet), read from the manifest: no folder scan on the site.
 *
 * With a set for the view (page, post type, taxonomy...), its files only: a
 * stylesheet without a file there needs nothing on the first screen and
 * loads without blocking, with no rules printed. Else the "all" set (every
 * sample page together).
 *
 * @param string[]|null $groups Sets to try (default: the view being shown).
 * @return array handle => array( file: critical file or '', path: URL end of the stylesheet ).
 */
function silver_critical_fresh_sheets( $groups = null ) {
	$manifest = silver_critical_manifest();
	$fresh    = array();

	if ( ! $manifest ) {
		return $fresh;
	}

	$dir = silver_critical_dir();
	if ( ! empty( $manifest['build'] ) ) {
		$set = 'all';
		foreach ( null === $groups ? silver_critical_current_groups() : (array) $groups as $group ) {
			if ( isset( $manifest['groups'][ $group ] ) ) {
				$set = $group;
				break;
			}
		}
		$base = $dir . '/' . sanitize_key( $manifest['build'] ) . '/' . $set . '/';
		$own  = 'all' !== $set;
	} else {
		// Generated before the sets: one file per stylesheet.
		$base = $dir . '/';
		$own  = false;
	}

	$theme = silver_critical_theme_sheets();
	foreach ( $manifest['sheets'] as $handle => $info ) {
		$handle = (string) $handle;
		// Manifests made before the paths were saved: parent theme files.
		$path = isset( $info['path'] ) ? (string) $info['path']
			: ( isset( $theme[ $handle ] ) ? silver_critical_sheet_path( get_template_directory() . '/' . $theme[ $handle ] ) : '' );
		$source = WP_CONTENT_DIR . $path;
		$file   = $base . sanitize_key( $handle ) . '.css';
		if ( '' === $path || false !== strpos( $path, '..' ) || ! isset( $info['md5'] ) || ! is_file( $source )
			|| silver_critical_file_md5( $source ) !== $info['md5'] ) {
			continue;
		}
		if ( is_file( $file ) ) {
			$fresh[ $handle ] = array( 'file' => $file, 'path' => $path );
		} elseif ( $own ) {
			$fresh[ $handle ] = array( 'file' => '', 'path' => $path );
		}
	}

	return $fresh;
}

/**
 * Whether the stylesheets changed since the critical CSS was generated.
 *
 * @return bool
 */
function silver_critical_is_stale() {
	$manifest = silver_critical_manifest();
	if ( ! $manifest ) {
		return false;
	}
	$theme = silver_critical_theme_sheets();
	foreach ( $manifest['sheets'] as $handle => $info ) {
		$path   = isset( $info['path'] ) ? (string) $info['path']
			: ( isset( $theme[ $handle ] ) ? silver_critical_sheet_path( get_template_directory() . '/' . $theme[ $handle ] ) : '' );
		$source = WP_CONTENT_DIR . $path;
		if ( '' === $path || ! isset( $info['md5'] ) || ! is_file( $source ) || silver_critical_file_md5( $source ) !== $info['md5'] ) {
			return true;
		}
	}
	return false;
}

/**
 * A request of the generator (hidden frame of the admin): the page with the
 * full stylesheets as usual, no admin bar.
 *
 * @return bool
 */
function silver_critical_is_generating() {
	return isset( $_GET['silver_critical'] ) && is_user_logged_in() && current_user_can( 'manage_options' ); // phpcs:ignore WordPress.Security.NonceVerification
}

/**
 * No admin bar in the generator frames (same layout as visitors).
 *
 * @param bool $show Show the admin bar.
 * @return bool
 */
function silver_critical_admin_bar( $show ) {
	return silver_critical_is_generating() ? false : $show;
}
add_filter( 'show_admin_bar', 'silver_critical_admin_bar', 100 );

/*
 * On the site --------------------------------------------------------------
 */

/**
 * Critical rules where the stylesheet was, the full stylesheet without
 * blocking the display.
 *
 * @param string $html   Link tag.
 * @param string $handle Style handle.
 * @param string $href   Stylesheet URL.
 * @param string $media  Media attribute.
 * @return string
 */
function silver_critical_style_tag( $html, $handle, $href, $media ) {
	static $sheets = null;

	if ( null === $sheets ) {
		$sheets = silver_perf( 'perf_critical_css' ) && silver_perf_is_frontend() && ! is_rtl() && ! silver_critical_is_generating()
			? silver_critical_fresh_sheets()
			: array();
	}
	if ( ! $sheets || false !== strpos( $html, 'onload=' ) ) {
		return $html;
	}

	// The stylesheet found by its URL (the handles of the child theme files
	// are its own); each critical file is printed once.
	$url_path = (string) wp_parse_url( html_entity_decode( $href ), PHP_URL_PATH );
	$key      = null;
	foreach ( $sheets as $sheet_handle => $sheet ) {
		if ( '' !== $sheet['path'] && substr( $url_path, -strlen( $sheet['path'] ) ) === $sheet['path'] ) {
			$key = $sheet_handle;
			break;
		}
	}
	if ( null === $key ) {
		return $html;
	}
	$critical_file = $sheets[ $key ]['file'];
	unset( $sheets[ $key ] );

	// No file: the set of this view needs nothing of this stylesheet on the
	// first screen, it only loads without blocking.
	$css = '' !== $critical_file ? (string) file_get_contents( $critical_file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( false !== stripos( $css, '</style' ) || ( '' === trim( $css ) && '' !== $critical_file ) ) {
		return $html;
	}

	// url() are relative to the full stylesheet.
	$dir = trailingslashit( dirname( strtok( html_entity_decode( $href ), '?' ) ) );
	$css = preg_replace_callback(
		'/url\(\s*([\'"]?)(?!data:|https?:|\/\/|\/|#|about:)([^\'")]+)\1\s*\)/i',
		static function ( $match ) use ( $dir ) {
			return 'url(' . $match[1] . $dir . $match[2] . $match[1] . ')';
		},
		$css
	);

	// Non-blocking full stylesheet; once loaded, scripts that measured the
	// page (sliders, sticky header) measure it again.
	$media = $media ? $media : 'all';
	$async = preg_replace( '/\smedia=([\'"])[^\'"]*\1/', '', $html );
	$async = preg_replace(
		'/<link\s/',
		'<link media="print" onload="this.onload=null;this.media=\'' . esc_attr( $media ) . '\';window.dispatchEvent(new Event(\'resize\'))" ',
		$async,
		1
	);

	// Rules kept whatever the pages were when the critical CSS was made, so
	// content added since (a mega menu) does not show before the full file.
	$css .= silver_critical_always_css( $key );

	$style = '' !== trim( $css ) ? '<style id="' . esc_attr( $handle ) . '-critical-css">' . $css . "</style>\n" : '';

	return $style . $async . '<noscript>' . trim( $html ) . "</noscript>\n";
}
// Before the non-blocking (20) and inline (30) filters.
add_filter( 'style_loader_tag', 'silver_critical_style_tag', 10, 4 );

/**
 * Rules of a stylesheet printed with its critical CSS even when the generator
 * did not keep them: the critical CSS is made from the pages as they were
 * then, and it is not made again when only the content changes (the theme
 * files keep their md5). Header dropdowns (menu items with a UX Block
 * dropdown, added after the generation) would otherwise show in the header
 * until the full stylesheet loads: the header grows, then shrinks (CLS).
 * Same values as silver.css, which comes after and keeps the open states.
 *
 * Filter silver_critical_always_css to add rules.
 *
 * @param string $handle Style handle of the critical file.
 * @return string
 */
function silver_critical_always_css( $handle ) {
	$css = '';
	if ( 'silver-main' === $handle ) {
		$css = '.nav-dropdown{opacity:0;visibility:hidden;max-height:0;position:absolute;left:-99999px}';
	}

	return (string) apply_filters( 'silver_critical_always_css', $css, $handle );
}

/*
 * Generator (wp-admin) -----------------------------------------------------
 */

/**
 * Most used term of a taxonomy (the listing page with the most items).
 *
 * @param string $taxonomy Taxonomy.
 * @return string|null Term link.
 */
function silver_critical_term_url( $taxonomy ) {
	if ( ! taxonomy_exists( $taxonomy ) ) {
		return null;
	}
	$terms = get_terms( array( 'taxonomy' => $taxonomy, 'number' => 1, 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC' ) );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return null;
	}
	$link = get_term_link( reset( $terms ) );
	return is_wp_error( $link ) ? null : $link;
}

/**
 * Pages the generator opens, each with the set of critical CSS it makes
 * (silver_critical_current_group()):
 * - every page (its own set; not cart, checkout, my account), at most
 *   silver_critical_max_pages (200);
 * - the other public post types (posts, products, portfolio, the custom
 *   post types of Công cụ > Loại nội dung or a plugin): a post, the archive,
 *   and the term with the most items of each of their public taxonomies
 *   (custom taxonomies too);
 * - the blog posts index, search results, 404.
 *
 * Filter silver_critical_sample_urls: items array( url, group ); a plain URL
 * only adds to the "all" set.
 *
 * @return array[] array( url, groups: sets it fills ).
 */
function silver_critical_sample_urls() {
	global $wpdb;

	$items = array();
	$add   = static function ( $url, $group ) use ( &$items ) {
		if ( is_string( $url ) && '' !== $url ) {
			$items[] = array( 'url' => $url, 'group' => sanitize_key( $group ) );
		}
	};

	$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	$blog  = (int) get_option( 'page_for_posts' );

	// Homepage listing the latest posts.
	if ( ! $front ) {
		$add( home_url( '/' ), 'home' );
	}

	// Pages: one set each (the homepage first).
	$skip = array( $blog );
	if ( function_exists( 'wc_get_page_id' ) ) {
		foreach ( array( 'shop', 'cart', 'checkout', 'myaccount' ) as $wc_page ) {
			$skip[] = wc_get_page_id( $wc_page );
		}
	}
	$skip  = array_filter( $skip, static function ( $id ) {
		return $id > 0;
	} );
	$pages = get_posts( array(
		'post_type'   => 'page',
		'post_status' => 'publish',
		'numberposts' => max( 1, (int) apply_filters( 'silver_critical_max_pages', 200 ) ),
		'fields'      => 'ids',
		'exclude'     => $skip,
		'orderby'     => 'menu_order title',
		'order'       => 'ASC',
	) );
	if ( $front && in_array( $front, $pages, true ) ) {
		$pages = array_merge( array( $front ), array_diff( $pages, array( $front ) ) );
	}
	foreach ( $pages as $page_id ) {
		$add( get_permalink( $page_id ), 'page-' . $page_id );
	}

	// Blog posts index on its own page.
	if ( $blog && $front ) {
		$add( get_permalink( $blog ), 'home' );
	}

	// Other public post types and their taxonomies: one sample each.
	$skip_types = (array) apply_filters( 'silver_critical_skip_post_types', array( 'page', 'attachment', 'blocks', 'elementor_library', 'e-landing-page' ) );
	$taxonomies = array();
	foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
		if ( in_array( $type->name, $skip_types, true ) || ! $type->publicly_queryable ) {
			continue;
		}
		$post = get_posts( array( 'post_type' => $type->name, 'numberposts' => 1, 'post_status' => 'publish', 'fields' => 'ids' ) );
		if ( $post ) {
			$add( get_permalink( $post[0] ), 'single-' . $type->name );
		}
		// Posts of the type with another template, or in another top-level
		// term of its main taxonomy: one sample each (their own set).
		$templates = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_wp_page_template' AND pm.meta_value NOT IN ('', 'default') AND p.post_type = %s AND p.post_status = 'publish' LIMIT 10",
			$type->name
		) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $templates as $template ) {
			$sample = get_posts( array( 'post_type' => $type->name, 'numberposts' => 1, 'post_status' => 'publish', 'fields' => 'ids', 'meta_key' => '_wp_page_template', 'meta_value' => $template ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			if ( $sample ) {
				$add( get_permalink( $sample[0] ), 'single-' . $type->name . '-tpl-' . basename( $template, '.php' ) );
			}
		}
		$main = silver_critical_main_taxonomy( $type->name );
		if ( $main ) {
			$roots = get_terms( array( 'taxonomy' => $main, 'parent' => 0, 'hide_empty' => true, 'number' => max( 1, (int) apply_filters( 'silver_critical_max_terms', 20 ) ), 'orderby' => 'count', 'order' => 'DESC' ) );
			foreach ( is_wp_error( $roots ) ? array() : $roots as $root ) {
				$sample = get_posts( array( 'post_type' => $type->name, 'numberposts' => 1, 'post_status' => 'publish', 'fields' => 'ids', 'tax_query' => array( array( 'taxonomy' => $main, 'terms' => $root->term_id, 'include_children' => true ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
				if ( $sample ) {
					$add( get_permalink( $sample[0] ), 'single-' . $type->name . '-t' . $root->term_id );
				}
			}
		}
		// Posts laid out with UX Builder: one set each, like the pages.
		foreach ( silver_critical_builder_posts( $type->name ) as $builder_id ) {
			$add( get_permalink( $builder_id ), 'post-' . $builder_id );
		}
		// Posts with their own layout or their term's: one sample per layout.
		if ( function_exists( 'silver_content_single_layout_samples' ) ) {
			foreach ( silver_content_single_layout_samples( $type->name ) as $group => $sample_id ) {
				$add( get_permalink( $sample_id ), $group );
			}
		}
		// Products and category pages with the layout of a category.
		if ( 'product' === $type->name && function_exists( 'silver_product_layout_samples' ) ) {
			foreach ( silver_product_layout_samples() as $group => $url ) {
				$add( $url, $group );
			}
		}
		if ( 'product' === $type->name && function_exists( 'wc_get_page_permalink' ) ) {
			$add( wc_get_page_permalink( 'shop' ), 'archive-product' );
		} elseif ( 'post' !== $type->name && $type->has_archive ) {
			$add( get_post_type_archive_link( $type->name ), 'archive-' . $type->name );
		}
		foreach ( get_object_taxonomies( $type->name, 'objects' ) as $taxonomy ) {
			if ( $taxonomy->public && $taxonomy->publicly_queryable && ! isset( $taxonomies[ $taxonomy->name ] ) && 'post_format' !== $taxonomy->name ) {
				$taxonomies[ $taxonomy->name ] = true;
				$add( silver_critical_term_url( $taxonomy->name ), 'tax-' . $taxonomy->name );
				// Terms with their own layout: one sample per layout.
				if ( function_exists( 'silver_content_term_archive_samples' ) ) {
					foreach ( silver_content_term_archive_samples( $taxonomy->name ) as $group => $link ) {
						$add( $link, $group );
					}
				}
			}
		}
	}

	// Author pages: the shared layout, and one sample per layout of an author.
	if ( function_exists( 'silver_content_author_samples' ) ) {
		foreach ( silver_content_author_samples() as $group => $link ) {
			$add( $link, $group );
		}
	}

	// Search results: a word of the latest product (or post) title, so the
	// page lists items.
	$source = get_posts( array( 'post_type' => post_type_exists( 'product' ) ? 'product' : 'post', 'numberposts' => 1, 'post_status' => 'publish' ) );
	$word   = $source ? (string) strtok( wp_strip_all_tags( $source[0]->post_title ), ' ' ) : '';
	$add( add_query_arg( 's', rawurlencode( '' !== $word ? $word : 'a' ), home_url( '/' ) ), 'search' );

	// Not found page.
	$add( home_url( '/silver-critical-css-404/' ), '404' );

	// One visit per URL: a page that is the sample of several sets (the
	// latest post is also the one of its term) fills them all.
	$filtered = (array) apply_filters( 'silver_critical_sample_urls', $items );
	$out      = array();
	foreach ( $filtered as $item ) {
		$item  = is_string( $item ) ? array( 'url' => $item ) : (array) $item;
		$url   = isset( $item['url'] ) && is_string( $item['url'] ) ? $item['url'] : '';
		$group = sanitize_key( isset( $item['group'] ) ? (string) $item['group'] : '' );
		if ( '' === $url ) {
			continue;
		}
		if ( ! isset( $out[ $url ] ) ) {
			$out[ $url ] = array( 'url' => $url, 'groups' => array() );
		}
		if ( '' !== $group && ! in_array( $group, $out[ $url ]['groups'], true ) ) {
			$out[ $url ]['groups'][] = $group;
		}
	}

	return array_values( $out );
}

/**
 * Screens the generator reads: the 4 tiers of the theme CSS (min-max width
 * of the tier, frame size). A @media block is read when it can match a width
 * of the tier.
 *
 * @return array
 */
function silver_critical_viewports() {
	return (array) apply_filters( 'silver_critical_viewports', array(
		array( 'name' => 'Mobile', 'width' => 375, 'height' => 812, 'min' => 0, 'max' => 549 ),
		array( 'name' => 'Tablet portrait', 'width' => 768, 'height' => 1024, 'min' => 550, 'max' => 849 ),
		array( 'name' => 'Tablet landscape', 'width' => 1024, 'height' => 768, 'min' => 850, 'max' => 1199 ),
		array( 'name' => 'Desktop', 'width' => 1440, 'height' => 1080, 'min' => 1200, 'max' => 99999 ),
	) );
}

/**
 * Layout classes: their rules are kept when they match an element anywhere
 * in the page, not only on the first screen (grid columns, image ratio,
 * containers, icon boxes). A part of the page seen before the full
 * stylesheet loads (scroll position restored on reload, #anchor link, tall
 * screen) then has its final size and does not jump (CLS).
 *
 * "name" for one class, "prefix-*" for every class starting with it.
 * Filter silver_critical_layout_classes; generate the critical CSS again
 * after a change.
 *
 * @return string[]
 */
function silver_critical_layout_classes() {
	$classes = (array) apply_filters( 'silver_critical_layout_classes', array(
		// Grid.
		'row', 'col', 'col-inner', 'small-*', 'medium-*', 'large-*',
		// Sections and containers.
		'section', 'section-bg', 'section-content', 'fill',
		'ux-container', 'ux-container-content',
		'section-title-container', 'section-title', 'section-title-*',
		// Images and media (ratio box, cover).
		'img', 'img-inner', 'image-cover', 'image-cover--ratio', 'video-fit',
		'banner', 'banner-inner', 'banner-layers', 'banner-bg',
		// Icon boxes and icons.
		'icon-box', 'icon-box-*', 'icon-inner', 'lucide',
	) );

	return array_values( array_filter( array_map( 'strval', $classes ), static function ( $name ) {
		return (bool) preg_match( '/^[a-z0-9_-]+\*?$/i', $name );
	} ) );
}

/**
 * Status of the option (Advanced > Performance), HTML.
 *
 * @return string
 */
function silver_critical_status_html() {
	$manifest = silver_critical_manifest();

	if ( ! $manifest ) {
		return '<span style="color:#b32d2e">Not generated yet: click "Generate critical CSS" (the option does nothing until then).</span>';
	}

	$stale = silver_critical_is_stale();
	$parts = array();
	foreach ( $manifest['sheets'] as $handle => $info ) {
		$parts[] = esc_html( $handle ) . ( isset( $info['size'] ) ? ' ' . size_format( (int) $info['size'], 1 ) : '' );
	}

	$groups = isset( $manifest['groups'] ) ? (array) $manifest['groups'] : array();
	$pages  = count( array_filter( array_keys( $groups ), static function ( $group ) {
		return 0 === strpos( $group, 'page-' ) || 0 === strpos( $group, 'post-' );
	} ) );

	return '<span style="color:#008a20">Generated ' . esc_html( wp_date( 'd/m/Y H:i', (int) $manifest['generated'] ) )
		. ' from ' . count( (array) $manifest['urls'] ) . ' page(s)'
		. ( empty( $manifest['viewports'] ) ? '' : ' at ' . count( $manifest['viewports'] ) . ' screen sizes (' . esc_html( implode( ', ', $manifest['viewports'] ) ) . 'px)' )
		. ( $groups ? ': ' . count( $groups ) . ' sets (' . $pages . ' pages of their own, the others by post type / taxonomy, "all" for the rest)' : '' )
		. ', "all" ' . size_format( (int) $manifest['gzip'], 1 ) . ' compressed (' . implode( ', ', $parts ) . ').</span>'
		. ( $stale ? ' <strong style="color:#b32d2e">The theme CSS changed since: it loads as usual until generated again.</strong>' : '' );
}

/**
 * Generator script on the Advanced options page.
 *
 * @param string $hook Admin page.
 */
function silver_critical_admin_script( $hook ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$options_page = isset( $_GET['page'] ) && 'optionsframework' === $_GET['page']; // phpcs:ignore WordPress.Security.NonceVerification
	$auto         = silver_critical_auto_due();
	if ( ! $options_page && ! $auto ) {
		return;
	}
	if ( $auto ) {
		// One run at a time (other tabs, other admins); a run left before the
		// end lets the next one start once the lock expires.
		set_transient( 'silver_critical_auto_lock', time(), 15 * MINUTE_IN_SECONDS );
	}

	$file = '/assets/js/admin/silver-critical-css.js';
	wp_enqueue_script( 'silver-critical-css', get_template_directory_uri() . $file, array(), filemtime( get_template_directory() . $file ), true );

	$sheets = array();
	foreach ( silver_critical_stylesheets() as $handle => $source ) {
		$sheets[ $handle ] = silver_critical_sheet_path( $source );
	}

	wp_localize_script( 'silver-critical-css', 'silverCritical', array(
		'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
		'nonce'       => wp_create_nonce( 'silver_critical_css' ),
		'urls'        => silver_critical_sample_urls(),
		'sheets'      => $sheets,
		'viewports'   => silver_critical_viewports(),
		'layout'      => silver_critical_layout_classes(),
		'concurrency' => 2,
		'auto'        => $auto,
	) );
}
add_action( 'admin_enqueue_scripts', 'silver_critical_admin_script' );

/**
 * Whether this wp-admin page regenerates the critical CSS in the background:
 * option "Regenerate automatically" on, critical CSS on and generated once,
 * the theme CSS changed since, no run going on. Not in UX Builder, the
 * editor frames and other frame requests.
 *
 * @return bool
 */
function silver_critical_auto_due() {
	if ( ! silver_perf( 'perf_critical_css' ) || ! silver_perf( 'perf_critical_auto' ) || ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	if ( wp_doing_ajax() || ( defined( 'IFRAME_REQUEST' ) && IFRAME_REQUEST ) || isset( $_GET['app'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return false;
	}
	if ( get_transient( 'silver_critical_auto_lock' ) ) {
		return false;
	}
	return silver_critical_is_stale();
}

/**
 * Saves the critical CSS sent by the generator, one set per request (step
 * "group": into a new build folder), then "finish": the manifest points to
 * the new build and the older ones are removed. The site keeps the previous
 * build until then.
 */
function silver_critical_save() {
	check_ajax_referer( 'silver_critical_css', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Not allowed.' ), 403 );
	}

	$step  = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$build = isset( $_POST['build'] ) ? sanitize_key( wp_unslash( $_POST['build'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$dir   = silver_critical_dir();

	if ( ! preg_match( '/^b[a-z0-9]{4,20}$/', $build ) ) {
		wp_send_json_error( array( 'message' => 'Invalid build.' ) );
	}
	$build_dir = $dir . '/' . $build;
	if ( ! wp_mkdir_p( $build_dir ) ) {
		wp_send_json_error( array( 'message' => 'wp-content/cache/silver-critical/ can not be created.' ) );
	}

	if ( 'group' === $step ) {
		$group  = isset( $_POST['group'] ) ? sanitize_key( wp_unslash( $_POST['group'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$posted = isset( $_POST['css'] ) && is_array( $_POST['css'] ) ? wp_unslash( $_POST['css'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- CSS, checked below.
		$sheets = silver_critical_stylesheets();
		if ( '' === $group || ! wp_mkdir_p( $build_dir . '/' . $group ) ) {
			wp_send_json_error( array( 'message' => 'Invalid set.' ) );
		}
		$sizes = array();
		foreach ( $posted as $handle => $css ) {
			$handle = (string) $handle;
			$css    = (string) $css;
			// Known stylesheets only; CSS can not close the <style> it goes in.
			if ( ! isset( $sheets[ $handle ] ) || '' === trim( $css ) || strlen( $css ) > 300 * KB_IN_BYTES || false !== strpos( $css, '<' ) ) {
				continue;
			}
			if ( false === file_put_contents( $build_dir . '/' . $group . '/' . $handle . '.css', $css ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				wp_send_json_error( array( 'message' => 'The files can not be written in wp-content/cache/silver-critical/.' ) );
			}
			$sizes[ $handle ] = strlen( $css );
		}
		wp_send_json_success( array( 'sizes' => $sizes ) );
	}

	if ( 'finish' !== $step || ! is_dir( $build_dir . '/all' ) ) {
		wp_send_json_error( array( 'message' => 'Nothing saved.' ) );
	}

	$urls    = isset( $_POST['urls'] ) && is_array( $_POST['urls'] ) ? array_map( 'esc_url_raw', wp_unslash( $_POST['urls'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$screens = isset( $_POST['viewports'] ) && is_array( $_POST['viewports'] ) ? array_filter( array_map( 'absint', wp_unslash( $_POST['viewports'] ) ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$sheets  = silver_critical_stylesheets();

	$manifest = array(
		'generated' => time(),
		'build'     => $build,
		'urls'      => array_values( $urls ),
		'viewports' => array_values( $screens ),
		'sheets'    => array(),
		'groups'    => array(),
		'gzip'      => 0,
	);
	foreach ( (array) glob( $build_dir . '/*', GLOB_ONLYDIR ) as $group_dir ) {
		$group = basename( $group_dir );
		$size  = 0;
		foreach ( (array) glob( $group_dir . '/*.css' ) as $file ) {
			$handle = basename( $file, '.css' );
			if ( ! isset( $sheets[ $handle ] ) ) {
				continue;
			}
			$size += filesize( $file );
			if ( ! isset( $manifest['sheets'][ $handle ] ) ) {
				$manifest['sheets'][ $handle ] = array(
					'md5'  => md5_file( $sheets[ $handle ] ),
					'path' => silver_critical_sheet_path( $sheets[ $handle ] ),
				);
			}
			if ( 'all' === $group ) {
				$css = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				$manifest['sheets'][ $handle ]['size'] = strlen( $css );
				$manifest['gzip'] += function_exists( 'gzencode' ) ? strlen( gzencode( $css, 6 ) ) : strlen( $css );
			}
		}
		if ( $size > 0 ) {
			$manifest['groups'][ $group ] = $size;
		}
	}

	if ( false === file_put_contents( $dir . '/manifest.json', wp_json_encode( $manifest ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_send_json_error( array( 'message' => 'The manifest can not be written.' ) );
	}

	// Older builds and the files of the first version (one per stylesheet).
	foreach ( (array) glob( $dir . '/*' ) as $item ) {
		if ( basename( $item ) === $build || 'manifest.json' === basename( $item ) ) {
			continue;
		}
		silver_critical_remove( $item );
	}

	if ( function_exists( 'silver_page_cache_clear' ) ) {
		silver_page_cache_clear();
	}
	delete_transient( 'silver_critical_auto_lock' );

	wp_send_json_success( array( 'status' => silver_critical_status_html() ) );
}
add_action( 'wp_ajax_silver_save_critical_css', 'silver_critical_save' );

/**
 * Removes a file or folder of wp-content/cache/silver-critical/.
 *
 * @param string $path Path.
 */
function silver_critical_remove( $path ) {
	$root = wp_normalize_path( silver_critical_dir() ) . '/';
	if ( 0 !== strpos( wp_normalize_path( $path ), $root ) ) {
		return;
	}
	if ( is_dir( $path ) && ! is_link( $path ) ) {
		foreach ( (array) glob( $path . '/{,.}[!.,!..]*', GLOB_BRACE ) as $child ) {
			silver_critical_remove( $child );
		}
		@rmdir( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	} elseif ( is_file( $path ) ) {
		wp_delete_file( $path );
	}
}

/**
 * Warning in wp-admin when the option is on and the theme CSS changed since
 * the critical CSS was made.
 */
function silver_critical_stale_notice() {
	if ( ! current_user_can( 'manage_options' ) || ! silver_perf( 'perf_critical_css' ) || ! silver_critical_is_stale() ) {
		return;
	}
	$url = admin_url( 'admin.php?page=optionsframework&tab=of-option-performance' );
	if ( silver_perf( 'perf_critical_auto' ) ) {
		echo '<div class="notice notice-info"><p>' . wp_kses_post( sprintf(
			/* translators: %s: link to the Performance options */
			__( 'Critical CSS: the theme CSS changed since it was generated, it is generated again automatically in the background (keep a wp-admin page open a few minutes). <a href="%s">Options</a>.', 'silver' ),
			esc_url( $url )
		) ) . '</p></div>';
		return;
	}
	echo '<div class="notice notice-warning"><p>' . wp_kses_post( sprintf(
		/* translators: %s: link to the Performance options */
		__( 'Critical CSS: the theme CSS changed since it was generated, the theme stylesheets load as usual (blocking). <a href="%s">Generate it again</a>.', 'silver' ),
		esc_url( $url )
	) ) . '</p></div>';
}
add_action( 'admin_notices', 'silver_critical_stale_notice' );
