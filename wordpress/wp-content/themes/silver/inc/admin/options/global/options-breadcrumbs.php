<?php
/**
 * Breadcrumbs: options shared by every breadcrumb of the theme (shop, blog,
 * portfolio), so they are available with or without WooCommerce.
 *
 * Where breadcrumbs show is set where they show: Blog > Archives / Single
 * post > Breadcrumbs. The size of the shop ones (breadcrumb_size, registered
 * in options-shop-category.php) shows in this section too
 * (customizer-layout.php).
 *
 * @package Silver
 */

Silver_Option::add_section( 'breadcrumbs', array(
	'title'       => __( 'Breadcrumbs', 'silver' ),
	'description' => __( 'Applies to the shop, blog and portfolio breadcrumbs.', 'silver' ),
) );

// Pages (structure-breadcrumbs-visibility.php): each page can choose with its
// own Breadcrumbs field.
Silver_Option::add_field( 'option', array(
	'type'        => 'checkbox',
	'settings'    => 'page_breadcrumbs',
	'label'       => __( 'Show breadcrumbs on pages', 'silver' ),
	'description' => __( 'Above the page content, or in the bar under the header (Breadcrumbs position). Not on the front page. Each page, post, product and category can Hide or Show its breadcrumbs (Breadcrumbs field).', 'silver' ),
	'section'     => 'breadcrumbs',
	'default'     => 0,
) );

// CPTs of Công cụ > Loại nội dung (silver_content_breadcrumbs_enabled()):
// "{cpt}:single" = posts, "{cpt}:archive" = archive and its taxonomies.
// Only layouts printed by the theme templates (sidebar layouts); Page, UX
// Block and UX Builder layouts place the Breadcrumbs element themselves.
if ( function_exists( 'silver_content_types_config' ) ) {
	$silver_breadcrumbs_cpt_choices = array();
	foreach ( silver_content_types_config()['post_types'] as $silver_cpt_key => $silver_cpt ) {
		/* translators: %s: CPT name. */
		$silver_breadcrumbs_cpt_choices[ $silver_cpt_key . ':single' ] = sprintf( __( '%s: bài chi tiết', 'silver' ), $silver_cpt['label'] );
		if ( ! empty( $silver_cpt['archive'] ) ) {
			/* translators: %s: CPT name. */
			$silver_breadcrumbs_cpt_choices[ $silver_cpt_key . ':archive' ] = sprintf( __( '%s: trang danh sách và danh mục', 'silver' ), $silver_cpt['label'] );
		}
	}
	if ( $silver_breadcrumbs_cpt_choices ) {
		Silver_Option::add_field( 'option', array(
			'type'        => 'multicheck',
			'settings'    => 'content_breadcrumbs',
			'label'       => __( 'Breadcrumbs cho CPT', 'silver' ),
			'description' => __( 'Chỉ với bố cục mặc định. Bố cục Page, UX Block, UX Builder: dùng phần tử Breadcrumbs.', 'silver' ),
			'section'     => 'breadcrumbs',
			'default'     => array(),
			'choices'     => $silver_breadcrumbs_cpt_choices,
		) );
	}
	unset( $silver_breadcrumbs_cpt_choices, $silver_cpt_key, $silver_cpt );
}

// Posts and pages whose trail ends at the parent (silver_breadcrumb_hide_last()):
// the post title is dropped, the category before it stays a link. CPTs of
// Công cụ > Loại nội dung: their Trang chi tiết section. Products keep their
// own rule (no product name above the product title).
Silver_Option::add_field( 'option', array(
	'type'        => 'multicheck',
	'settings'    => 'breadcrumb_hide_last',
	'label'       => __( 'Ẩn mục cuối ở trang chi tiết', 'silver' ),
	'description' => __( 'Bỏ tên bài (mục cuối) khỏi breadcrumb, mục trước đó vẫn là link. Dữ liệu cấu trúc (schema) vẫn giữ đủ. CPT: Công cụ → Loại nội dung → Trang chi tiết. Sản phẩm: theo vị trí breadcrumb.', 'silver' ),
	'section'     => 'breadcrumbs',
	'default'     => array(),
	'choices'     => array(
		'post' => __( 'Bài viết', 'silver' ),
		'page' => __( 'Trang', 'silver' ),
	),
) );

// Moved from Shop > Product Catalog: same setting, saved values are kept.
Silver_Option::add_field( 'option', array(
	'type'            => 'checkbox',
	'settings'        => 'breadcrumb_home',
	'transport'       => silver_customizer_transport(),
	'label'           => __( 'Show home link in breadcrumb', 'silver' ),
	'section'         => 'breadcrumbs',
	'active_callback' => function () {
		$wpseo     = class_exists( 'WPSEO_Options' ) && get_theme_mod( 'wpseo_breadcrumb' ) ? true : false;
		$rank_math = class_exists( 'RankMath' ) && get_theme_mod( 'rank_math_breadcrumb' ) ? true : false;

		return ! $wpseo && ! $rank_math;
	},
	'default'         => 1,
) );

// Moved from Shop > Product Catalog: same setting, saved values are kept.
Silver_Option::add_field( 'option', array(
	'type'     => 'radio-buttonset',
	'settings' => 'breadcrumb_case',
	'label'    => esc_attr__( 'Breadcrumbs Case', 'silver' ),
	'section'  => 'breadcrumbs',
	'default'  => '',
	'choices'  => array(
		'uppercase' => 'UPPERCASE',
		''          => 'Normal',
	),
) );

// Icon picker of UX Builder (inc/admin/customizer/customizer-icon-control.php).
// Printed by silver_breadcrumb_divider().
Silver_Option::add_field( 'option', array(
	'type'              => 'silver-icon',
	'settings'          => 'breadcrumb_divider_icon',
	'label'             => __( 'Divider icon', 'silver' ),
	'description'       => __( 'Font Awesome icon between the breadcrumb links. Without an icon the divider is a slash ( / ). Rank Math and SEOPress breadcrumbs keep the separator set in the plugin.', 'silver' ),
	'section'           => 'breadcrumbs',
	'default'           => '',
	'empty_label'       => __( 'Slash ( / )', 'silver' ),
	'sanitize_callback' => 'silver_sanitize_icon_class',
) );

// Where the breadcrumbs go (silver_breadcrumbs_position(), silver_breadcrumbs_bar()).
// Blog breadcrumbs are turned on in Blog > Blog Archive / Blog Single Post.
Silver_Option::add_field( 'option', array(
	'type'        => 'radio-buttonset',
	'settings'    => 'breadcrumbs_position',
	'label'       => __( 'Breadcrumbs position', 'silver' ),
	'description' => __( 'Default: above the blog title, in the shop toolbar and above the product title. Below header: in a bar under the header on blog, shop, product category and product pages; on the shop, categories and blog archives the bar also shows the page title. Pages with a transparent header and UX Builder product layouts keep the default.', 'silver' ),
	'section'     => 'breadcrumbs',
	// Until it is saved, show the value of the first, blog-only version of
	// this option (same fallback as silver_breadcrumbs_position()).
	'default'     => 'header' === get_theme_mod( 'blog_breadcrumbs_position', 'title' ) ? 'header' : 'title',
	'choices'     => array(
		'title'  => __( 'Default', 'silver' ),
		'header' => __( 'Below header', 'silver' ),
	),
) );

// Background of the bar under the header: printed as --sv-breadcrumbs-bar-bg
// (silver_custom_css()), white when empty.
Silver_Option::add_field( 'option', array(
	'type'            => 'color',
	'settings'        => 'breadcrumbs_bar_bg',
	'label'           => __( 'Bar background color', 'silver' ),
	'section'         => 'breadcrumbs',
	'default'         => '',
	'active_callback' => array(
		array(
			'setting'  => 'breadcrumbs_position',
			'operator' => '===',
			'value'    => 'header',
		),
	),
) );

// Text color of the bar: "dark" adds the .dark class (light text).
Silver_Option::add_field( 'option', array(
	'type'            => 'radio-buttonset',
	'settings'        => 'breadcrumbs_bar_text',
	'label'           => __( 'Bar text color', 'silver' ),
	'description'     => __( 'Choose light text when the background color is dark.', 'silver' ),
	'section'         => 'breadcrumbs',
	'default'         => '',
	'choices'         => array(
		''     => __( 'Dark', 'silver' ),
		'dark' => __( 'Light', 'silver' ),
	),
	'active_callback' => array(
		array(
			'setting'  => 'breadcrumbs_position',
			'operator' => '===',
			'value'    => 'header',
		),
	),
) );

// Page header of the bar under the header (silver_page_header_title_data()).
Silver_Option::add_field( 'option', array(
	'type'            => 'checkbox',
	'settings'        => 'breadcrumbs_bar_title',
	'label'           => __( 'Show page title and description in the bar', 'silver' ),
	'description'     => __( 'Shop, product categories, blog page and blog archives: the title (H1) and the description move from the content to the bar under the header.', 'silver' ),
	'section'         => 'breadcrumbs',
	'default'         => 1,
	'active_callback' => array(
		array(
			'setting'  => 'breadcrumbs_position',
			'operator' => '===',
			'value'    => 'header',
		),
	),
) );

// Tag of the bar title on the shop pages (silver_page_header_has_own_h1()):
// H1, or a <div> when the page has its own H1. The blog has its own setting
// (Blog > Blog Layout > Page title tag). Replaces the "Use H1 for the bar
// title" checkbox (breadcrumbs_bar_title_h1), which applied to every page.
Silver_Option::add_field( 'option', array(
	'type'            => 'radio-buttonset',
	'settings'        => 'breadcrumbs_bar_title_tag',
	'label'           => __( 'Bar title tag (shop)', 'silver' ),
	'description'     => __( 'Shop page and product categories. Auto: H1, or a div with the same look when the page prints an H1 of its own (in the category description, first page only, or in the shop page content). Blog: Blog > Blog page.', 'silver' ),
	'section'         => 'breadcrumbs',
	'default'         => 'auto',
	'choices'         => array(
		'auto' => __( 'Auto', 'silver' ),
		'h1'   => 'H1',
		'div'  => 'Div',
	),
	'active_callback' => array(
		array(
			'setting'  => 'breadcrumbs_position',
			'operator' => '===',
			'value'    => 'header',
		),
		array(
			'setting'  => 'breadcrumbs_bar_title',
			'operator' => '==',
			'value'    => true,
		),
	),
) );

// Product category chips of the bar under the header
// (silver_page_header_term_chips()). The blog has its own settings:
// Blog > Blog Layout > Category list.
$silver_breadcrumbs_bar_title_on = array(
	array(
		'setting'  => 'breadcrumbs_position',
		'operator' => '===',
		'value'    => 'header',
	),
	array(
		'setting'  => 'breadcrumbs_bar_title',
		'operator' => '==',
		'value'    => true,
	),
);

Silver_Option::add_field( 'option', array(
	'type'            => 'checkbox',
	'settings'        => 'breadcrumbs_bar_subcategories',
	'label'           => __( 'Show category chips on shop pages', 'silver' ),
	'description'     => __( 'Shop page and product categories.', 'silver' ),
	'section'         => 'breadcrumbs',
	'default'         => 1,
	'active_callback' => $silver_breadcrumbs_bar_title_on,
) );

$silver_breadcrumbs_bar_chips_on = array_merge( $silver_breadcrumbs_bar_title_on, array(
	array(
		'setting'  => 'breadcrumbs_bar_subcategories',
		'operator' => '==',
		'value'    => true,
	),
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'select',
	'settings'        => 'breadcrumbs_bar_cats_level',
	'label'           => __( 'Category chips: level', 'silver' ),
	'description'     => __( 'Shop page: always the top-level categories.', 'silver' ),
	'section'         => 'breadcrumbs',
	'default'         => 'context',
	'choices'         => array(
		'context' => __( 'Subcategories of the current category (its siblings when it has none)', 'silver' ),
		'top'     => __( 'Top-level categories only (the parent of the current one is active)', 'silver' ),
	),
	'active_callback' => $silver_breadcrumbs_bar_chips_on,
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'checkbox',
	'settings'        => 'breadcrumbs_bar_cats_all',
	'label'           => __( 'Category chips: show "All" chip', 'silver' ),
	'description'     => __( 'First chip. Links to the category whose subcategories are shown, else to the shop page.', 'silver' ),
	'section'         => 'breadcrumbs',
	'default'         => 1,
	'active_callback' => $silver_breadcrumbs_bar_chips_on,
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'slider',
	'settings'        => 'breadcrumbs_bar_cats_number',
	'label'           => __( 'Category chips: maximum number', 'silver' ),
	'description'     => __( '0 = no limit.', 'silver' ),
	'section'         => 'breadcrumbs',
	'default'         => 12,
	'choices'         => array(
		'min'  => 0,
		'max'  => 50,
		'step' => 1,
	),
	'active_callback' => $silver_breadcrumbs_bar_chips_on,
) );

unset( $silver_breadcrumbs_bar_title_on, $silver_breadcrumbs_bar_chips_on );
