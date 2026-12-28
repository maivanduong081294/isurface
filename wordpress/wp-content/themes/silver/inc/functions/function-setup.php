<?php

if ( ! isset( $content_width ) ) {
	$content_width = 1020; // Pixels.
}

/**
 * Initialized Envato and Silver Account implementation.
 */
flatsome_envato();

/**
 * Only load styles for used blocks.
 */
add_filter( 'should_load_separate_core_block_assets', '__return_true' );

/**
 * Use shortcodes for cart & checkout, since WC 8.3 cart & checkout are blocks by default upon first installation.
 *
 * @param array $pages Pages.
 *
 * @return array
 */
function silver_woocommerce_create_pages( $pages ) {
	if ( ! fl_woocommerce_version_check( '8.3' ) ) {
		return $pages;
	}

	if ( apply_filters( 'experimental_silver_woocommerce_blockify', false ) ) {
		return $pages;
	}

	$pages['cart']['content']     = '<!-- wp:shortcode -->[woocommerce_cart]<!-- /wp:shortcode -->';
	$pages['checkout']['content'] = '<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->';

	return $pages;
}

add_filter( 'woocommerce_create_pages', 'silver_woocommerce_create_pages' );

/**
 * Remove the "CustomizeStore" task from each task list.
 *
 * @param array $task_lists An array of task lists.
 *
 * @return array The modified task lists.
 */
function experimental_silver_woocommerce_admin_onboarding_tasklists( $task_lists ) {
	if ( isset( $task_lists ) && is_array( $task_lists ) ) {
		foreach ( $task_lists as $task_list ) {
			if ( isset( $task_list->tasks ) && is_array( $task_list->tasks ) ) {
				foreach ( $task_list->tasks as $key => $task ) {
					if ( is_object( $task ) && get_class( $task ) == 'Automattic\WooCommerce\Admin\Features\OnboardingTasks\Tasks\CustomizeStore' ) {
						unset( $task_list->tasks[ $key ] );
					}
				}
			}
		}
	}

	return $task_lists;
}

add_filter( 'woocommerce_admin_experimental_onboarding_tasklists', 'experimental_silver_woocommerce_admin_onboarding_tasklists' );

/**
 * Setup Silver.
 */
function silver_setup() {

	/* add woocommerce support */
	add_theme_support( 'woocommerce' );

	if ( get_theme_mod( 'wpseo_breadcrumb' ) ) {
		add_theme_support( 'yoast-seo-breadcrumbs' );
	}

	/* add title tag support */
	add_theme_support( 'title-tag' );

	/* Load child theme languages */
	load_theme_textdomain( 'silver', get_stylesheet_directory() . '/languages' );

	/* load theme languages */
	load_theme_textdomain( 'silver', get_template_directory() . '/languages' );

	/* Add default posts and comments RSS feed links to head */
	add_theme_support( 'automatic-feed-links' );

	/* Add excerpt to pages */
	add_post_type_support( 'page', 'excerpt' );

	/* Add support for post thumbnails */
	add_theme_support( 'post-thumbnails' );

	/* Add support for Selective Widget refresh */
	add_theme_support( 'customize-selective-refresh-widgets' );

	/** Add sensei support */
	add_theme_support( 'sensei' );

	/* Add support for HTML5 */
	add_theme_support( 'html5', array(
		'search-form',
		'comment-form',
		'comment-list',
		'gallery',
		'caption',
		'widgets',
	) );

	/*  Register menus. */
	register_nav_menus( array(
		'primary'        => __( 'Main Menu', 'silver' ),
		'primary_mobile' => __( 'Main Menu - Mobile', 'silver' ),
		'secondary'      => __( 'Secondary Menu', 'silver' ),
		'footer'         => __( 'Footer Menu', 'silver' ),
		'top_bar_nav'    => __( 'Top Bar Menu', 'silver' ),
		'my_account'     => __( 'My Account Menu', 'silver' ),
		'vertical'       => __( 'Vertical Menu', 'silver' ),
	) );

	/*  Register post meta. */
	register_post_meta( 'page', '_footer', array(
		'show_in_rest'  => current_user_can( 'edit_posts' ),
		'single'        => true,
		'type'          => 'string',
		'default'       => 'normal',
		'auth_callback' => function () {
			return current_user_can( 'edit_posts' );
		},
	) );

	/*  Enable support for Post Formats */
	add_theme_support( 'post-formats', array( 'video' ) );

	// Disable widgets-block-editor for now.
	remove_theme_support( 'widgets-block-editor' );
}

add_action( 'after_setup_theme', 'silver_setup' );


/**
 * Setup Theme Widgets
 */
function silver_widgets_init() {

	$title_before = '';
	$title_class  = '';
	$title_after  = '<div class="is-divider small"></div>';

	register_sidebar( array(
		'name'          => __( 'Sidebar', 'silver' ),
		'id'            => 'sidebar-main',
		'before_widget' => '<aside id="%1$s" class="widget %2$s">',
		'after_widget'  => '</aside>',
		'before_title'  => $title_before . '<span class="widget-title ' . $title_class . '"><span>',
		'after_title'   => '</span></span>' . $title_after,
	) );


	register_sidebar( array(
		'name'          => __( 'Footer 1', 'silver' ),
		'id'            => 'sidebar-footer-1',
		'before_widget' => '<div id="%1$s" class="col pb-0 widget %2$s">',
		'after_widget'  => '</div>',
		'before_title'  => '<span class="widget-title">',
		'after_title'   => '</span><div class="is-divider small"></div>',
	) );


	register_sidebar( array(
		'name'          => __( 'Footer 2', 'silver' ),
		'id'            => 'sidebar-footer-2',
		'before_widget' => '<div id="%1$s" class="col pb-0 widget %2$s">',
		'after_widget'  => '</div>',
		'before_title'  => '<span class="widget-title">',
		'after_title'   => '</span><div class="is-divider small"></div>',
	) );
}

add_action( 'widgets_init', 'silver_widgets_init' );


/**
 * Setup Silver Styles and Scripts
 */
function silver_scripts() {
	$uri     = get_template_directory_uri();
	$theme   = wp_get_theme( get_template() );
	$version = $theme->get( 'Version' );
	$css_dir = get_template_directory() . '/assets/css/';
	$style_version = $version . '.' . max(
		filemtime( $css_dir . 'silver.css' ),
		filemtime( $css_dir . 'silver-rtl.css' ),
		filemtime( $css_dir . 'silver-shop.css' ),
		filemtime( $css_dir . 'silver-shop-rtl.css' )
	);

	// Styles.
	wp_enqueue_style( 'silver-main', $uri . '/assets/css/silver.css', array( 'silver-fontawesome' ), $style_version, 'all' );
	wp_style_add_data( 'silver-main', 'rtl', 'replace' );


	if ( is_woocommerce_activated() ) {
		wp_enqueue_style( 'silver-shop', $uri . '/assets/css/silver-shop.css', array(), $style_version, 'all' );
		wp_style_add_data( 'silver-shop', 'rtl', 'replace' );
	}

	// Modern UI design layer (Customizer > Style > Global Styles > Modern UI).
	if ( get_theme_mod( 'silver_modern_ui', 1 ) ) {
		$modern_file = $css_dir . 'silver-modern.css';
		wp_enqueue_style(
			'silver-modern',
			$uri . '/assets/css/silver-modern.css',
			is_woocommerce_activated() ? array( 'silver-main', 'silver-shop' ) : array( 'silver-main' ),
			file_exists( $modern_file ) ? filemtime( $modern_file ) : $style_version
		);

		// Text of the empty state of the Recent Comments widget in the sidebar
		// (it prints an empty list); same string as the Latest Comments block.
		$empty_comments = addcslashes( wp_strip_all_tags( __( 'No comments to show.' ) ), "\"\\\n\r" );
		wp_add_inline_style( 'silver-modern', ':root{--sv-widget-empty-comments:"' . $empty_comments . '"}' );

		// Vivid UI: color accents on top of Modern UI (Global Styles > Vivid UI).
		if ( get_theme_mod( 'silver_vivid_ui', 0 ) ) {
			$vivid_file = $css_dir . 'silver-vivid.css';
			wp_enqueue_style(
				'silver-vivid',
				$uri . '/assets/css/silver-vivid.css',
				array( 'silver-modern' ),
				file_exists( $vivid_file ) ? filemtime( $vivid_file ) : $style_version
			);
		}
	}

	// Load current theme styles.css file.
	if ( ! silver_perf( 'flatsome_disable_style_css' ) ) {
		// The file time in the version: browsers keep the file for a year and
		// must load it again when it changes, also without a new theme version.
		$style_file = get_stylesheet_directory() . '/style.css';
		wp_enqueue_style( 'silver-style', get_stylesheet_uri(), array(), wp_get_theme()->get( 'Version' ) . ( is_file( $style_file ) ? '.' . filemtime( $style_file ) : '' ), 'all' );
	}

	// Register styles (Loaded on request).
	wp_register_style( 'silver-effects', $uri . '/assets/css/effects.css', array(), $version, 'all' );

	// Register scripts (Loaded on request).
	wp_register_script( 'silver-masonry-js', $uri . '/assets/libs/packery.pkgd.min.js', array( 'jquery' ), $version, true );
	wp_register_script( 'silver-isotope-js', $uri . '/assets/libs/isotope.pkgd.min.js', array( 'jquery', 'silver-js' ), $version, true );

	// Google maps.
	$maps_api = trim( get_theme_mod( 'google_map_api' ) );
	if ( ! empty( $maps_api ) ) {
		wp_register_script( 'silver-maps', "//maps.googleapis.com/maps/api/js?key=$maps_api&callback=jQuery.noop", array( 'jquery' ), $version, true );
	}

	// Enqueue theme scripts.
	silver_enqueue_asset( 'silver-js', 'silver', array( 'jquery', 'hoverIntent' ) );

	// silver.js is rebuilt by build/build.mjs, which merges the theme bundle
	// with the scripts in assets/js/src (slider, dialog, counter, mega menu):
	// version it by file time, so browsers reload it after a build.
	$main_js = get_template_directory() . '/assets/js/silver.js';
	if ( file_exists( $main_js ) && isset( wp_scripts()->registered['silver-js'] ) ) {
		wp_scripts()->registered['silver-js']->ver .= '.' . filemtime( $main_js );
	}

	// Swiper slider engine (replaces Flickity on the frontend), part of
	// silver.js. It keeps the .flickity() API for the rest of the theme and
	// loads the Swiper library on demand from `silver.swiper`. The UX Builder
	// iframe keeps its own bundled slider for editing: without the library URL
	// the engine stays off there.
	if ( ! ( function_exists( 'ux_builder_is_iframe' ) && ux_builder_is_iframe() ) ) {
		wp_add_inline_script(
			'silver-js',
			'window.silver = Object.assign( window.silver || {}, ' . wp_json_encode( array( 'swiper' => $uri . '/assets/libs/swiper-bundle.min.js?ver=11.2.10' ) ) . ' );',
			'before'
		);
	}

	// Register theme assets.
	silver_register_asset( 'silver-relay', 'silver-relay', array( 'silver-js', 'jquery' ) );

	$sticky_height = get_theme_mod( 'header_height_sticky', 70 );

	if ( is_admin_bar_showing() ) {
		$sticky_height = $sticky_height + 30;
	}

	$lightbox_close_markup = apply_filters('silver_lightbox_close_button', '<button title="%title%" type="button" class="mfp-close"><svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-x"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>');

	$localize_data = array(
		'theme'              => array( 'version' => $version ),
		'ajaxurl'            => admin_url( 'admin-ajax.php' ),
		'rtl'                => is_rtl(),
		'sticky_height'      => $sticky_height, // Deprecated.
		'stickyHeaderHeight' => 0,
		'scrollPaddingTop'   => 0,
		'assets_url'         => $uri . '/assets/',
		'lightbox'           => array(
			'photo'            => __( 'Photo', 'silver' ),
			'prev'             => __( 'Previous photo', 'silver' ),
			'next'             => __( 'Next photo', 'silver' ),
			'close_markup'     => $lightbox_close_markup,
			'close_btn_inside' => apply_filters( 'silver_lightbox_close_btn_inside', false ),
		),
		'user'               => array(
			'can_edit_pages' => current_user_can( 'edit_pages' ),
		),
		'i18n'               => array(
			'mainMenu'     => __( 'Main Menu', 'silver' ),
			'toggleButton' => __( 'Toggle', 'silver' ),
		),
		'options'            => array(
			'cookie_notice_version'                 => get_theme_mod( 'cookie_notice_version', '1' ),
			'swatches_layout'                       => get_theme_mod( 'swatches_layout' ),
			'swatches_disable_deselect'             => get_theme_mod( 'swatches_disable_deselect' ),
			'swatches_box_select_event'             => get_theme_mod( 'swatches_box_select_event' ),
			'swatches_box_behavior_selected'        => get_theme_mod( 'swatches_box_behavior_selected' ),
			'swatches_box_update_urls'              => get_theme_mod( 'swatches_box_update_urls', '1' ),
			'swatches_box_reset'                    => get_theme_mod( 'swatches_box_reset' ),
			'swatches_box_reset_limited'            => get_theme_mod( 'swatches_box_reset_limited' ),
			'swatches_box_reset_extent'             => get_theme_mod( 'swatches_box_reset_extent' ),
			'swatches_box_reset_time'               => get_theme_mod( 'swatches_box_reset_time', 300 ),
			'search_result_latency'                 => get_theme_mod( 'search_result_latency', '0' ),
			'header_nav_vertical_fly_out_frontpage' => get_theme_mod( 'header_nav_vertical_fly_out_frontpage', 1 ),
		),
	);

	if ( is_woocommerce_activated() ) {
		$wc_localize_data = array(
			'is_mini_cart_reveal' => silver_is_mini_cart_reveal(),
		);

		$localize_data = array_merge( $localize_data, $wc_localize_data );
	}

	// Add variables to scripts.
	wp_localize_script( 'silver-js', 'silverVars', $localize_data );

	if ( apply_filters( 'experimental_silver_pjax_enabled', true ) ) {
		$pjax = apply_filters( 'experimental_silver_pjax', array(
			'cache_bust' => false,
			'elements'   => array( '#wrapper' ),
			'entries'    => array(),
			'scroll_to'  => get_theme_mod( 'pjax_scroll_to_top' ) ? 'top' : '',
			'timeout'    => 5000,
		) );

		if ( ! empty( $pjax['entries'] ) ) {
			silver_enqueue_asset( 'silver-pjax', 'silver-pjax', array( 'silver-js', 'jquery' ) );
			wp_add_inline_script( 'silver-pjax', 'var silverPjax = ' . wp_json_encode( $pjax ), 'before' );
		}
	}

	if ( is_woocommerce_activated() ) {
		silver_enqueue_asset( 'silver-theme-woocommerce-js', 'woocommerce', array( 'silver-js', 'woocommerce' ) );
	}

	if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
		wp_enqueue_script( 'comment-reply' );
	}
}

add_action( 'wp_enqueue_scripts', 'silver_scripts', 100 );

/**
 * Silver Dialog: popup alert / confirm / notice shared by every script
 * (sources in assets/js/src/silver-dialog.js and assets/css/src/silver-dialog.css).
 *
 * Frontend: the dialog is part of silver.js / silver.css (merged by
 * build/build.mjs), so every script can call silverDialog.alert() /
 * silverDialog.confirm(). wp-admin: it is a file of its own, loaded by the
 * scripts that depend on it.
 *
 * In both cases a script declares the 'silver-dialog' dependency:
 *
 *   wp_enqueue_script( 'my-script', $src, array( 'silver-dialog' ), $ver, true );
 *
 * @return array Options of the dialog (window.silverDialogConfig).
 */
function silver_dialog_config() {
	return apply_filters(
		'silver_dialog_config',
		array(
			'okText'        => __( 'Đóng', 'silver' ),
			'yesText'       => __( 'Đồng ý', 'silver' ),
			'noText'        => __( 'Huỷ', 'silver' ),
			'closeLabel'    => __( 'Đóng', 'silver' ),
			// true: every window.alert() (theme, plugins) opens as a popup, and
			// the code after alert() no longer waits for the user. Set it to
			// false through the 'silver_dialog_config' filter to keep the
			// browser alert. window.confirm() can not be replaced this way.
			'overrideAlert' => true,
		)
	);
}

/**
 * Frontend: the dialog is inside silver.js / silver.css. 'silver-dialog' is
 * kept as a handle without a file, so depending on it loads the main files.
 */
function silver_register_dialog_frontend() {
	wp_register_script( 'silver-dialog', false, array( 'silver-js' ), null, true );
	wp_register_style( 'silver-dialog', false, array( 'silver-main' ), null );

	wp_add_inline_script( 'silver-js', 'window.silverDialogConfig = ' . wp_json_encode( silver_dialog_config() ) . ';', 'before' );
}
// After silver_scripts() (priority 100), which registers silver-js.
add_action( 'wp_enqueue_scripts', 'silver_register_dialog_frontend', 101 );

/**
 * wp-admin: silver.js / silver.css are not loaded there, so the dialog is
 * registered as a file of its own. The script adds its stylesheet itself
 * (`styleUrl`), so depending on the script is enough.
 */
function silver_register_dialog_admin() {
	$uri     = get_template_directory_uri();
	$dir     = get_template_directory();
	$js      = '/assets/js/silver-dialog.js';
	$css     = '/assets/css/silver-dialog.css';
	$ver     = wp_get_theme( get_template() )->get( 'Version' );
	$css_ver = file_exists( $dir . $css ) ? filemtime( $dir . $css ) : $ver;

	wp_register_style( 'silver-dialog', $uri . $css, array(), $css_ver );
	wp_register_script( 'silver-dialog', $uri . $js, array(), file_exists( $dir . $js ) ? filemtime( $dir . $js ) : $ver, true );

	$config             = silver_dialog_config();
	$config['styleUrl'] = add_query_arg( 'ver', $css_ver, $uri . $css );

	wp_add_inline_script( 'silver-dialog', 'window.silverDialogConfig = ' . wp_json_encode( $config ) . ';', 'before' );
}
add_action( 'admin_enqueue_scripts', 'silver_register_dialog_admin', 1 );

/**
 * Set up UX Builder.
 */
function silver_ux_builder_setup() {
	// Add Ux Builder to post types.
	add_ux_builder_post_type( 'blocks' );
	add_ux_builder_post_type( 'product' );
	add_ux_builder_post_type( 'featured_item' );
}

add_action( 'init', 'silver_ux_builder_setup', 10 );

/**
 * Enqueue UX Builder scripts.
 *
 * @param  string $context Context is «editor» or content.
 */
function silver_ux_builder_scripts( $context ) {
	$uri     = get_template_directory_uri();
	$theme   = wp_get_theme( get_template() );
	$version = $theme->get( 'Version' );
	$builder_css = '/assets/css/builder/custom/builder.css';
	$css_version = $version . '.' . filemtime( get_template_directory() . $builder_css );

	// Add UxBuilder assets.
	if ( $context == 'editor' ) {
		silver_enqueue_asset( 'ux-builder-silver', 'builder/custom/editor', array( 'ux-builder-core' ) );
		wp_enqueue_style( 'ux-builder-silver', $uri . $builder_css, array( 'ux-builder-core' ), $css_version );
	}
	if ( $context == 'content' ) {
		wp_enqueue_style( 'ux-builder-silver', $uri . $builder_css, null, $css_version );
		silver_enqueue_asset( 'ux-builder-silver', 'builder/custom/content', array(
			'silver-js',
			'silver-masonry-js',
		) );
	}
}

add_action( 'ux_builder_enqueue_scripts', 'silver_ux_builder_scripts', 10 );


/**
 * Remove MediaElement.js scripts and styles.
 */
function silver_deregister_mejs() {
	if ( silver_perf( 'disable_mejs' ) ) {
		wp_deregister_script( 'wp-mediaelement' );
		wp_deregister_style( 'wp-mediaelement' );
	}
}

add_action( 'wp_enqueue_scripts', 'silver_deregister_mejs', PHP_INT_MAX );

/**
 * Remove jQuery migrate.
 *
 * @param WP_Scripts $scripts WP_Scripts object.
 */
function silver_remove_jquery_migrate( $scripts ) {
	if ( ! silver_perf( 'jquery_migrate' ) ) return;
	if ( ! is_admin() && isset( $scripts->registered['jquery'] ) ) {
		$script = $scripts->registered['jquery'];

		if ( $script->deps ) { // Check whether the script has any dependencies.
			$script->deps = array_diff( $script->deps, array(
				'jquery-migrate',
			) );
		}
	}
}

add_action( 'wp_default_scripts', 'silver_remove_jquery_migrate' );

// Disable emoji scripts: inc/functions/function-performance.php.

function silver_deregister_block_styles() {
	if ( ! is_admin() && silver_perf( 'disable_blockcss' ) ) {
    wp_dequeue_style( 'wp-block-library' );
  }
}
add_action( 'wp_print_styles', 'silver_deregister_block_styles', 100 );

/**
 * Prefetch lazy-loaded chunks.
 */
function silver_prefetch_scripts( $urls, $type ) {
	static $manifest;

	$manifest_path = get_template_directory() . '/assets/manifest.json';
	$assets_url    = get_template_directory_uri() . '/assets';
	$theme         = wp_get_theme( get_template() );
	$version       = $theme->get( 'Version' );

	if ( empty( $manifest ) ) {
		if ( ! file_exists( $manifest_path ) ) {
			return $urls;
		}
		$manifest = wp_json_file_decode( $manifest_path, [ 'associative' => true ] );
	}

	$asset_handle_map = array(
		'js/silver'    => 'silver-js',
		'js/woocommerce' => 'silver-theme-woocommerce-js',
	);

	foreach ( $manifest as $key => $asset ) {
		if ( empty( $asset_handle_map[ $key ] ) ) continue;

		$handle = $asset_handle_map[ $key ];

		if ( wp_script_is( $handle, 'enqueued' ) ) {
			if ( $type === 'prefetch' ) {
				$script = wp_scripts()->registered[ $handle ];
				$urls[] = add_query_arg( 'ver', $script->ver, $script->src );
			}
			if ( ! empty( $asset[ $type ]['js'] ) ) {
				foreach ( $asset[ $type ]['js'] as $path ) {
					$urls[] = $assets_url . "/$path?ver=" . $version;
				}
			}
		}
	}
	return $urls;
}
add_filter( 'wp_resource_hints', 'silver_prefetch_scripts', 10, 2 );

/**
 * Add JSON to allowed file types.
 *
 * @param array $mimes Allowed file types.
 */
function silver_upload_mimes( $mimes ) {
	if ( ! isset( $mimes['json'] ) ) {
		$mimes['json'] = 'text/plain';
	}
	return $mimes;
}
add_filter( 'upload_mimes', 'silver_upload_mimes' );

/**
 * Configures Silver PJAX.
 *
 * If '$args['selectors'][]' or '$args['element'][]' array is empty, PJAX does not load & activate.
 *
 * @param array $args The original array of arguments provided by the 'silver_pjax' filter.
 *
 * @return array The modified array of arguments.
 */
function experimental_silver_pjax_config( $args ) {
	if ( get_theme_mod( 'blog_pagination' ) === 'ajax' ) {
		if ( silver_is_blog_archive() ) {
			$args['entries'][] = [
				'selectors'           => [ '.page-numbers.nav-pagination:not(.ux-relay__pagination) li a' ],
				'processing_elements' => [
					'#post-list' => [
						'style'    => 'spotlight',
						'position' => 'sticky',
					],
				],
			];
		}

		if ( is_single() && get_post_type() === 'post' ) {
			$args['entries'][] = [
				'selectors'           => [ '.navigation-post a' ],
				'processing_elements' => [
					'.blog-single .post' => [
						'style'    => 'spotlight',
						'position' => 'sticky',
					],
				],
			];
		}
	}

	if ( is_woocommerce_activated() ) {
		$is_shop_archive          = silver_is_shop_archive();
		$shop_ajax_pagination     = get_theme_mod( 'shop_pagination' ) === 'ajax';
		$processing_elements_shop = [
			'.shop-container' => [
				'style'    => 'spotlight',
				'position' => 'sticky',
			],
		];

		if ( $shop_ajax_pagination && $is_shop_archive ) {
			$args['entries'][] = [
				'selectors'           => [ '.woocommerce-pagination a' ],
				'processing_elements' => $processing_elements_shop,
			];
		}

		if ( $shop_ajax_pagination && is_product() ) {
			$args['entries'][] = [
				'selectors'           => [ '#reviews .woocommerce-pagination a' ],
				'elements'            => [ '#reviews #comments' ],
				'processing_elements' => [ '#comments .commentlist' => [ 'position' => 'sticky' ] ],
				'scroll_to'           => '#reviews #comments',
			];
		}

		if ( get_theme_mod( 'shop_filter_widgets_pjax' ) && $is_shop_archive ) {
			$args['entries'][] = [
				'selectors'           => [
					'.widget_layered_nav li',
					'.widget_rating_filter li',
					'.widget_layered_nav_filters li',
					'.widget_product_categories ul a',
				],
				'processing_elements' => $processing_elements_shop,
			];

			add_filter( 'body_class', function ( $classes ) {
				$classes[] = 'ux-shop-ajax-filters';

				return $classes;
			} );
		}
	}

	return $args;
}

add_filter( 'experimental_silver_pjax', 'experimental_silver_pjax_config' );

/**
 * srcset never lists a file wider than the image size that was chosen
 * (medium: 300w at most, large: 1024w...): the chosen size is the largest
 * file a visitor may download. Smaller files stay for smaller screens.
 * WordPress drops srcset when one file is left (the chosen one).
 *
 * @param int   $max_width  Largest width in srcset.
 * @param array $size_array Width and height of the chosen size.
 * @return int
 */
function silver_srcset_max_chosen_size( $max_width, $size_array ) {
	return isset( $size_array[0] ) && (int) $size_array[0] > 0
		? min( (int) $max_width, (int) $size_array[0] )
		: $max_width;
}
add_filter( 'max_srcset_image_width', 'silver_srcset_max_chosen_size', 10, 2 );
