<?php

Silver_Option::add_section( 'woocommerce_product_catalog', array(
  'title' => __( 'Product Catalog', 'woocommerce' ),
  'panel' => 'woocommerce',
) );

Silver_Option::add_field( '', array(
	'type'     => 'custom',
	'settings' => 'custom_title_category_homepage',
	'label'    => '',
	'section'  => 'woocommerce_product_catalog',
	'default'  => '<div class="options-title-divider">Shop Page</div>',
) );

Silver_Option::add_field( 'option', array(
	'type'        => 'textarea',
	'settings'    => 'html_shop_page',
	'label'       => __( 'Shop Page Header', 'silver' ),
	'description' => __( 'Enter HTML that should be placed on top of main shop page. Shortcodes are allowed. This will replace Shop Homepage Header', 'silver' ),
	'section'     => 'woocommerce_product_catalog',
	'default'     => '',
) );

Silver_Option::add_field( 'option', array(
	'type'        => 'textarea',
	'settings'    => 'html_shop_page_content',
	'label'       => __( 'Shop Page Content', 'silver' ),
	'description' => __( 'Enter HTML/Shortcodes that should replace Shop Homepage content.', 'silver' ),
	'section'     => 'woocommerce_product_catalog',
	'default'     => '',
) );

Silver_Option::add_field( '', array(
	'type'     => 'custom',
	'settings' => 'custom_title_category_layout',
	'label'    => '',
	'section'  => 'woocommerce_product_catalog',
	'default'  => '<div class="options-title-divider">Catalog Layout</div>',
) );

Silver_Option::add_field( 'option', array(
	'type'     => 'radio-image',
	'settings' => 'category_sidebar',
	'label'    => __( 'Layout', 'silver' ),
	'section'  => 'woocommerce_product_catalog',
	'default'  => 'left-sidebar',
	'choices'  => array(
		'none'          => $image_url . 'category-no-sidebar.svg',
		'left-sidebar'  => $image_url . 'category-left-sidebar.svg',
		'right-sidebar' => $image_url . 'category-right-sidebar.svg',
		'off-canvas'    => $image_url . 'category-off-canvas.svg',
	),
) );

// UX Block layout of the shop page and the product categories, tags and
// attributes (inc/woocommerce/structure-wc-layouts.php), after the layout of
// the category and of its parents.
Silver_Option::add_field( 'option', array(
	'type'        => 'select',
	'settings'    => 'shop_archive_block',
	'label'       => __( 'UX Block trang cửa hàng', 'silver' ),
	'description' => __( 'Thay bố cục trang cửa hàng, danh mục, thẻ và thuộc tính sản phẩm bằng UX Block. Danh mục đã chọn Bố cục trang mục riêng (hoặc mục cha đã chọn) vẫn theo lựa chọn đó. Để liệt kê sản phẩm, block cần phần tử Product Archive. Không chọn: dùng bố cục ở trên.', 'silver' ),
	'section'     => 'woocommerce_product_catalog',
	'default'     => '',
	'choices'     => silver_customizer_blocks(),
) );

Silver_Option::add_field( 'option', array(
	'type'     => 'select',
	'settings' => 'shop_archive_block_layout',
	'label'    => __( 'Hiển thị UX Block trang cửa hàng', 'silver' ),
	'section'  => 'woocommerce_product_catalog',
	'default'  => 'ux-block-main',
	'choices'  => silver_content_theme_block_displays(),
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'checkbox',
	'settings'        => 'category_sticky_sidebar',
	'label'           => __( 'Sticky sidebar', 'silver' ),
	'section'         => 'woocommerce_product_catalog',
	'active_callback' => array(
		array(
			'setting'  => 'category_sidebar',
			'operator' => '!==',
			'value'    => 'none',
		),
		array(
			'setting'  => 'category_sidebar',
			'operator' => '!==',
			'value'    => 'off-canvas',
		),
	),
	'default'         => 0,
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'select',
	'settings'        => 'category_sticky_sidebar_mode',
	'label'           => __( 'Sticky mode', 'silver' ),
	'section'         => 'woocommerce_product_catalog',
	'default'         => '',
	'choices'         => array(
		''           => __( 'CSS (native)', 'silver' ),
		'javascript' => __( 'JavaScript (enhanced)', 'silver' ),
	),
	'active_callback' => array(
		array(
			'setting'  => 'category_sidebar',
			'operator' => '!==',
			'value'    => 'none',
		),
		array(
			'setting'  => 'category_sidebar',
			'operator' => '!==',
			'value'    => 'off-canvas',
		),
		array(
			'setting'  => 'category_sticky_sidebar',
			'operator' => '==',
			'value'    => true,
		),
	),
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'radio-image',
	'settings'  => 'category_grid_style',
	'label'     => __( 'List Style', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'transport' => silver_customizer_transport(),
	'default'   => 'grid',
	'choices'   => array(
		'grid'    => $image_url . 'category-style-grid.svg',
		'list'    => $image_url . 'category-style-list.svg',
		'masonry' => $image_url . 'category-style-masonry.svg',
	),
) );

// Product image ratio (silver_product_image_ratio()): the image box of every
// product card of the site, CSS only. Replaces "Equal image heights"
// (category_force_image_height / category_image_height): until it is saved,
// a site that used it keeps its height as a custom ratio.
Silver_Option::add_field( 'option', array(
	'type'        => 'select',
	'settings'    => 'product_image_ratio',
	'label'       => __( 'Product image ratio', 'silver' ),
	'description' => __( 'Display box of every product card of the site (shop, categories, related products, upsells, product sliders, blog), with CSS: the image files stay as they are, nothing is regenerated. Thumbnail cropping above crops the files themselves; keep it Uncropped to change the ratio here only.', 'silver' ),
	'section'     => 'woocommerce_product_images',
	'priority'        => 100,
	'default'     => get_theme_mod( 'category_force_image_height' ) ? 'custom' : 'original',
	'choices'     => array(
		'original' => __( 'Original (each image its own)', 'silver' ),
		'1-1'      => '1:1',
		'4-3'      => '4:3',
		'3-4'      => '3:4',
		'4-5'      => '4:5',
		'16-9'     => '16:9',
		'custom'   => __( 'Custom', 'silver' ),
	),
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'slider',
	'settings'        => 'product_image_height',
	'label'           => __( 'Product image height (%)', 'silver' ),
	'description'     => __( 'Height as a % of the width: 100 = 1:1, 75 = 4:3, 133 = 3:4.', 'silver' ),
	'section'         => 'woocommerce_product_images',
	'priority'        => 101,
	'default'         => (int) get_theme_mod( 'category_image_height', 100 ),
	'choices'         => array(
		'min'  => 20,
		'max'  => 250,
		'step' => 1,
	),
	'active_callback' => array(
		array(
			'setting'  => 'product_image_ratio',
			'operator' => '===',
			'value'    => 'custom',
		),
	),
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'radio-buttonset',
	'settings'        => 'product_image_fit',
	'label'           => __( 'Product image fit', 'silver' ),
	'description'     => __( 'Fill: the image covers the box (edges cut). Whole image: no crop, empty space around.', 'silver' ),
	'section'         => 'woocommerce_product_images',
	'priority'        => 102,
	'default'         => 'cover',
	'choices'         => array(
		'cover'   => __( 'Fill', 'silver' ),
		'contain' => __( 'Whole image', 'silver' ),
	),
	'active_callback' => array(
		array(
			'setting'  => 'product_image_ratio',
			'operator' => '!==',
			'value'    => 'original',
		),
	),
) );

// Product page gallery ratio (silver_product_gallery_ratio()): the main
// images and the thumbnails of every gallery layout, CSS only.
Silver_Option::add_field( 'option', array(
	'type'        => 'select',
	'settings'    => 'product_gallery_ratio',
	'label'       => __( 'Gallery image ratio', 'silver' ),
	'description' => __( 'Product page: the main images and the thumbnails in a box of the same ratio, with CSS (the image files stay as they are). The gallery no longer changes height from one image to the next.', 'silver' ),
	'section'     => 'woocommerce_product_images',
	'priority'    => 110,
	'default'     => 'original',
	'choices'     => array(
		'original' => __( 'Original (each image its own)', 'silver' ),
		'1-1'      => '1:1',
		'4-3'      => '4:3',
		'3-4'      => '3:4',
		'4-5'      => '4:5',
		'16-9'     => '16:9',
		'custom'   => __( 'Custom', 'silver' ),
	),
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'slider',
	'settings'        => 'product_gallery_height',
	'label'           => __( 'Gallery image height (%)', 'silver' ),
	'description'     => __( 'Height as a % of the width: 100 = 1:1, 75 = 4:3, 133 = 3:4.', 'silver' ),
	'section'         => 'woocommerce_product_images',
	'priority'        => 111,
	'default'         => 100,
	'choices'         => array(
		'min'  => 20,
		'max'  => 250,
		'step' => 1,
	),
	'active_callback' => array(
		array(
			'setting'  => 'product_gallery_ratio',
			'operator' => '===',
			'value'    => 'custom',
		),
	),
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'radio-buttonset',
	'settings'        => 'product_gallery_fit',
	'label'           => __( 'Gallery image fit', 'silver' ),
	'description'     => __( 'Whole image (recommended for the product page): no crop, empty space around. Fill: the image covers the box (edges cut).', 'silver' ),
	'section'         => 'woocommerce_product_images',
	'priority'        => 112,
	'default'         => 'contain',
	'choices'         => array(
		'contain' => __( 'Whole image', 'silver' ),
		'cover'   => __( 'Fill', 'silver' ),
	),
	'active_callback' => array(
		array(
			'setting'  => 'product_gallery_ratio',
			'operator' => '!==',
			'value'    => 'original',
		),
	),
) );


Silver_Option::add_field( '', array(
    'type'        => 'custom',
    'settings' => 'custom_html_woocommerce_image_shortcut_category',
    'label'       => '',
    'section'         => 'woocommerce_product_catalog',
    'default'     => '<button style="margin-top: 15px; margin-bottom:15px" class="button button-primary" data-to-section="woocommerce_product_images">Thumbnail Image Settings →</button>',
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'text',
	'settings'  => 'products_pr_page',
	'transport' => silver_customizer_transport(),
	'label'     => __( 'Products per Page', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'default'   => 12,
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'slider',
	'settings'  => 'category_row_count',
	'transport' => silver_customizer_transport(),
	'label'     => __( 'Products per row - Desktop', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'default'   => 3,
	'choices'   => array(
		'min'  => 1,
		'max'  => 6,
		'step' => 1,
	),
) );

// Tablet landscape (850-1199px). 0: the Tablet portrait value, as before.
Silver_Option::add_field( 'option', array(
	'type'        => 'slider',
	'settings'    => 'category_row_count_tablet_landscape',
	'label'       => __( 'Products per row - Tablet landscape', 'silver' ),
	'description' => __( '0 = same as Tablet portrait.', 'silver' ),
	'section'     => 'woocommerce_product_catalog',
	'transport'   => silver_customizer_transport(),
	'default'     => 0,
	'choices'     => array(
		'min'  => 0,
		'max'  => 6,
		'step' => 1,
	),
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'slider',
	'settings'  => 'category_row_count_tablet',
	'label'     => __( 'Products per row - Tablet portrait', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'transport' => silver_customizer_transport(),
	'default'   => 3,
	'choices'   => array(
		'min'  => 1,
		'max'  => 4,
		'step' => 1,
	),
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'slider',
	'settings'  => 'category_row_count_mobile',
	'label'     => __( 'Products per row - Mobile', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'transport' => silver_customizer_transport(),
	'default'   => 2,
	'choices'   => array(
		'min'  => 1,
		'max'  => 3,
		'step' => 1,
	),
) );

Silver_Option::add_field( '', array(
	'type'     => 'custom',
	'settings' => 'custom_title_category_header',
	'label'    => '',
	'section'  => 'woocommerce_product_catalog',
	'default'  => '<div class="options-title-divider">Header</div>',
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'radio-image',
	'settings'  => 'category_title_style',
	'label'     => __( 'Title Style', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'transport' => silver_customizer_transport(),
	'default'   => '',
	'choices'   => array(
		''                => $image_url . 'category-title.svg',
		'featured'        => $image_url . 'category-title-featured.svg',
		'featured-center' => $image_url . 'category-title-featured-center.svg',
	),
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'checkbox',
	'settings'  => 'category_show_title',
	'transport' => silver_customizer_transport(),
	'label'     => __( 'Show title', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'default'   => '0',
) );

// Show home link in breadcrumb (breadcrumb_home): see the Breadcrumbs section
// (inc/admin/options/global/options-breadcrumbs.php).

Silver_Option::add_field( 'option', array(
	'type'      => 'checkbox',
	'settings'  => 'category_show_result_count',
	'transport' => silver_customizer_transport(),
	'label'     => esc_html__( 'Show result count', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'default'   => 1,
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'checkbox',
	'settings'  => 'category_show_catalog_ordering',
	'transport' => silver_customizer_transport(),
	'label'     => esc_html__( 'Show catalog ordering', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'default'   => 1,
) );

// Category description (inc/woocommerce/structure-wc-category-description.php).
Silver_Option::add_field( 'option', array(
	'type'     => 'radio-buttonset',
	'settings' => 'category_description_position',
	'label'    => esc_html__( 'Category description position', 'silver' ),
	'section'  => 'woocommerce_product_catalog',
	'default'  => 'bottom',
	'choices'  => array(
		'top'    => esc_html__( 'Above products', 'silver' ),
		'bottom' => esc_html__( 'Below products', 'silver' ),
	),
) );

// Printed as --sv-term-description-bg (silver_custom_css()), white when empty.
Silver_Option::add_field( 'option', array(
	'type'            => 'color',
	'settings'        => 'category_description_bg',
	'label'           => esc_html__( 'Category description background', 'silver' ),
	'description'     => esc_html__( 'Full-width section below the products.', 'silver' ),
	'section'         => 'woocommerce_product_catalog',
	'default'         => '',
	'active_callback' => array(
		array(
			'setting'  => 'category_description_position',
			'operator' => '===',
			'value'    => 'bottom',
		),
	),
) );

// Padding of that section, above and under the content: once saved, the
// --sv-section-pad of the description and FAQs sections (silver_custom_css()),
// else Layout > Section padding.
Silver_Option::add_field( 'option', array(
	'type'            => 'slider',
	'settings'        => 'category_description_padding',
	'label'           => esc_html__( 'Category description padding', 'silver' ),
	'description'     => esc_html__( 'Top and bottom of the description and FAQs sections, from 850px (px).', 'silver' ),
	'section'         => 'woocommerce_product_catalog',
	'default'         => 64,
	'choices'         => array(
		'min'  => 0,
		'max'  => 200,
		'step' => 4,
	),
	'active_callback' => array(
		array(
			'setting'  => 'category_description_position',
			'operator' => '===',
			'value'    => 'bottom',
		),
	),
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'slider',
	'settings'        => 'category_description_padding_mobile',
	'label'           => esc_html__( 'Category description padding (mobile)', 'silver' ),
	'description'     => esc_html__( 'Top and bottom of the description and FAQs sections, below 850px (px).', 'silver' ),
	'section'         => 'woocommerce_product_catalog',
	'default'         => 40,
	'choices'         => array(
		'min'  => 0,
		'max'  => 160,
		'step' => 4,
	),
	'active_callback' => array(
		array(
			'setting'  => 'category_description_position',
			'operator' => '===',
			'value'    => 'bottom',
		),
	),
) );

Silver_Option::add_field( 'option', array(
	'type'        => 'checkbox',
	'settings'    => 'category_description_toc',
	'label'       => esc_html__( 'Table of contents in the category description', 'silver' ),
	'description' => esc_html__( 'The headings (H2, H3) of the description are listed next to it; a bar on phones.', 'silver' ),
	'section'     => 'woocommerce_product_catalog',
	'default'     => 1,
) );

// [ux_readmore] around the description content (structure-wc-category-description.php).
Silver_Option::add_field( 'option', array(
	'type'        => 'checkbox',
	'settings'    => 'category_description_readmore',
	'label'       => esc_html__( 'Read more in the category description', 'silver' ),
	'description' => esc_html__( 'A long description is cut, with a button to read it all.', 'silver' ),
	'section'     => 'woocommerce_product_catalog',
	'default'     => 1,
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'slider',
	'settings'        => 'category_description_readmore_height',
	'label'           => esc_html__( 'Collapsed height', 'silver' ),
	'section'         => 'woocommerce_product_catalog',
	'default'         => 480,
	'choices'         => array(
		'min'  => 160,
		'max'  => 1200,
		'step' => 20,
	),
	'active_callback' => array(
		array(
			'setting'  => 'category_description_readmore',
			'operator' => '==',
			'value'    => true,
		),
	),
) );

// --ux-toc-width of the [ux_toc] of the description (its "width" attribute).
Silver_Option::add_field( 'option', array(
	'type'              => 'text',
	'settings'          => 'category_description_toc_width',
	'label'             => esc_html__( 'Table of contents width', 'silver' ),
	'description'       => esc_html__( 'From 850px. In px or %, e.g. 40% or 420px.', 'silver' ),
	'section'           => 'woocommerce_product_catalog',
	'default'           => '40%',
	'sanitize_callback' => 'silver_sanitize_css_length',
	'active_callback'   => array(
		array(
			'setting'  => 'category_description_toc',
			'operator' => '==',
			'value'    => true,
		),
	),
) );

// Buttons: silver_catalog_ordering_pills(); dropdown: woocommerce_catalog_ordering().
Silver_Option::add_field( 'option', array(
	'type'            => 'radio-buttonset',
	'settings'        => 'category_catalog_ordering_style',
	'label'           => esc_html__( 'Catalog ordering style', 'silver' ),
	'description'     => esc_html__( 'Buttons: default, price low to high and price high to low, on the left of the toolbar.', 'silver' ),
	'section'         => 'woocommerce_product_catalog',
	'default'         => 'pills',
	'choices'         => array(
		'pills'    => esc_html__( 'Buttons', 'silver' ),
		'dropdown' => esc_html__( 'Dropdown', 'silver' ),
	),
	'active_callback' => array(
		array(
			'setting'  => 'category_show_catalog_ordering',
			'operator' => '==',
			'value'    => true,
		),
	),
) );

Silver_Option::add_field( 'option', array(
	'type'     => 'checkbox',
	'settings' => 'category_header_transparent',
	'label'    => __( 'Transparent Header', 'silver' ),
	'section'  => 'woocommerce_product_catalog',
	'default'  => '0',
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'checkbox',
	'settings'  => 'header_shop_bg_featured',
	'transport' => silver_customizer_transport(),
	'help'      => __( 'Use Featured Images from categories and products as background. Will fallback to default Shop Title background if nothing is set.', 'silver' ),
	'label'     => __( 'Featured Image as Background', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'default'   => 1,
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'image',
	'settings'  => 'header_shop_bg_image',
	'transport' => silver_customizer_transport(),
	'label'     => __( 'Shop Title Background', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'default'   => '',
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'color-alpha',
	'alpha'     => true,
	'settings'  => 'header_shop_bg_color',
	'transport' => silver_customizer_transport(),
	'label'     => __( 'Title Background Color', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'default'   => 'rgba(0,0,0,.3)',
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'text',
	'settings'  => 'category_filter_text',
	'transport' => silver_customizer_transport(),
	'label'     => __( 'Custom Filter Text', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'default'   => '',
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'radio-image',
	'settings'  => 'category_filter_overlay_position',
	'label'     => __( 'Filter Overlay Position', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'transport' => silver_customizer_transport(),
	'default'   => 'left',
	'choices'   => array(
		'left'   => silver_customizer_images_uri() . '/overlay-left.svg',
		'right'  => silver_customizer_images_uri() . '/overlay-right.svg',
		'center' => silver_customizer_images_uri() . '/overlay-center.svg',
	),
) );

Silver_Option::add_field( '', array(
	'type'     => 'custom',
	'settings' => 'custom_title_category_breadcrumbs',
	'label'    => '',
	'section'  => 'woocommerce_product_catalog',
	'default'  => '<div class="options-title-divider">Breadcrumbs</div>'
		/* translators: Link to the Breadcrumbs section of the Customizer. */
		. '<p class="description">' . sprintf( __( 'Home link, case and divider icon: %s.', 'silver' ), '<a href="#" onclick="wp.customize.section(\'breadcrumbs\').focus();return false;">' . __( 'Breadcrumbs', 'silver' ) . '</a>' ) . '</p>',
) );

Silver_Option::add_field( 'option', array(
	'type'     => 'select',
	'settings' => 'breadcrumb_size',
	'label'    => __( 'Breadcrumb Size', 'silver' ),
	'help'     => __( 'Change size of breadcrumb on product categories. Useful if you have long breadcrumbs.', 'silver' ),
	'section'  => 'woocommerce_product_catalog',
	'default'  => 'large',
	'choices'  => $sizes,
) );


// Breadcrumbs Case (breadcrumb_case) and the divider icon: see the
// Breadcrumbs section (inc/admin/options/global/options-breadcrumbs.php).

Silver_Option::add_field( '', array(
	'type'     => 'custom',
	'settings' => 'custom_title_category_category_box',
	'label'    => '',
	'section'  => 'woocommerce_product_catalog',
	'default'  => '<div class="options-title-divider">Category Box</div>',
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'radio-image',
	'settings'  => 'cat_style',
	'label'     => __( 'Category Box Style', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'transport' => silver_customizer_transport(),
	'default'   => 'badge',
	'choices'   => array(
		'normal'  => $image_url . 'category-box.svg',
		'badge'   => $image_url . 'category-box-badge.svg',
		'overlay' => $image_url . 'category-box-overlay.svg',
		'label'   => $image_url . 'category-box-label.svg',
		'shade'   => $image_url . 'category-box-shade.svg',
		'bounce'  => $image_url . 'category-box-bounce.svg',
		'push'    => $image_url . 'category-box-push.svg',
	),
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'checkbox',
	'settings'  => 'category_show_count',
	'transport' => silver_customizer_transport(),
	'label'     => __( 'Show product count', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'default'   => 1,
) );

Silver_Option::add_field( '', array(
	'type'     => 'custom',
	'settings' => 'custom_title_category_product_box',
	'label'    => '',
	'section'  => 'woocommerce_product_catalog',
	'default'  => '<div class="options-title-divider">Product Box</div>',
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'radio-image',
	'settings'  => 'grid_style',
	'label'     => __( 'Grid Style', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'transport' => silver_customizer_transport(),
	'default'   => 'grid1',
	'choices'   => array(
		'grid1' => $image_url . 'product-box.svg',
		'grid2' => $image_url . 'product-box-center.svg',
		'grid3' => $image_url . 'product-box-wide.svg',
	),
) );

// UX Block item of the products (inc/post-types/content-item-template.php).
Silver_Option::add_field( 'option', array(
	'type'        => 'select',
	'settings'    => 'product_item_block',
	'label'       => __( 'UX Block làm item sản phẩm', 'silver' ),
	'description' => __( 'Thay item sản phẩm ở trang shop, danh mục, sản phẩm liên quan, phần tử Products và Posts (không chọn template) bằng UX Block. Dựng block bằng các phần tử Post Item / Product. Không chọn: dùng item sản phẩm theo Grid Style.', 'silver' ),
	'section'     => 'woocommerce_product_catalog',
	'default'     => '',
	'transport'   => 'refresh',
	'choices'     => silver_customizer_blocks(),
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'select',
	'settings'  => 'product_hover',
	'transport' => silver_customizer_transport(),
	'label'     => __( 'Product Image Hover style', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'default'   => 'fade_in_back',
	'choices'   => array(
		'none'         => __( 'None', 'silver' ),
		'fade_in_back' => __( 'Back Image - Fade In', 'silver' ),
		'zoom_in'      => __( 'Back Image - Zoom In', 'silver' ),
		'zoom'         => 'Zoom',
		'zoom-fade'    => 'Zoom Fade',
		'blur'         => 'Blur',
		'fade-in'      => 'Fade In',
		'fade-out'     => 'Fade Out',
		'glow'         => 'Glow',
		'color'        => 'Add Color',
		'grayscale'    => 'Grayscale',
	),
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'slider',
	'settings'  => 'category_shadow',
	'label'     => __( 'Drop Shadow', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'transport' => silver_customizer_transport(),
	'default'   => 0,
	'choices'   => array(
		'min'  => 0,
		'max'  => 5,
		'step' => 1,
	),
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'slider',
	'settings'  => 'category_shadow_hover',
	'label'     => __( 'Drop Shadow :hover', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'transport' => silver_customizer_transport(),
	'default'   => 0,
	'choices'   => array(
		'min'  => 0,
		'max'  => 5,
		'step' => 1,
	),
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'radio-image',
	'settings'  => 'add_to_cart_icon',
	'label'     => __( 'Add To Cart Button', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'transport' => silver_customizer_transport(),
	'default'   => 'disable',
	'choices'   => array(
		'disable' => $image_url . 'product-box.svg',
		'show'    => $image_url . 'product-box-add-to-cart-icon.svg',
		'button'  => $image_url . 'product-box-add-to-cart-button.svg',
	),
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'select',
	'settings'  => 'add_to_cart_style',
	'label'     => __( 'Button Style', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'transport' => silver_customizer_transport(),
	'default'   => 'outline',
	'choices'   => array(
		'flat'      => __( 'Plain', 'silver' ),
		'outline'   => __( 'Outline', 'silver' ),
		'underline' => __( 'Underline', 'silver' ),
		'shade'     => __( 'Shade', 'silver' ),
		'bevel'     => __( 'Bevel', 'silver' ),
		'gloss'     => __( 'Gloss', 'silver' ),
	),
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'checkbox',
	'settings'  => 'product_box_category',
	'transport' => silver_customizer_transport(),
	'label'     => __( 'Show Category', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'default'   => 0,
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'checkbox',
	'settings'  => 'product_box_rating',
	'transport' => silver_customizer_transport(),
	'label'     => __( 'Show Ratings', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'default'   => 1,
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'select',
	'settings'        => 'product_box_rating_style',
	'transport'       => silver_customizer_transport(),
	'label'           => __( 'Rating Style', 'silver' ),
	'section'         => 'woocommerce_product_catalog',
	'default'         => 'compact',
	'choices'         => array(
		'compact' => __( 'Compact (★ 4,6 (92 đánh giá))', 'silver' ),
		'stars'   => __( 'Stars', 'silver' ),
	),
	'active_callback' => array(
		array(
			'setting'  => 'product_box_rating',
			'operator' => '==',
			'value'    => true,
		),
	),
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'checkbox',
	'settings'        => 'product_box_empty_rating',
	'transport'       => silver_customizer_transport(),
	'label'           => esc_html__( 'Show empty ratings', 'silver' ),
	'section'         => 'woocommerce_product_catalog',
	'default'         => 0,
	'active_callback' => array(
		array(
			'setting'  => 'product_box_rating',
			'operator' => '==',
			'value'    => true,
		),
	),
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'checkbox',
	'settings'        => 'product_box_review_count',
	'transport'       => silver_customizer_transport(),
	'label'           => esc_html__( 'Show review count', 'silver' ),
	'section'         => 'woocommerce_product_catalog',
	'default'         => 1,
	'active_callback' => array(
		array(
			'setting'  => 'product_box_rating',
			'operator' => '==',
			'value'    => true,
		),
	),
) );

// Product attributes on cards (inc/woocommerce/structure-wc-card-attributes.php).
// Which attributes show is set on product categories / products; these are
// the site-wide display settings. Product shortcodes can override them.
Silver_Option::add_field( 'option', array(
	'type'        => 'checkbox',
	'settings'    => 'product_box_attrs',
	'transport'   => silver_customizer_transport(),
	'label'       => __( 'Show Attributes', 'silver' ),
	'description' => __( 'Thuộc tính chọn ở Danh mục sản phẩm / Sản phẩm (ví dụ Core i7 · 16GB · 512GB).', 'silver' ),
	'section'     => 'woocommerce_product_catalog',
	'default'     => 1,
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'select',
	'settings'        => 'product_box_attrs_style',
	'transport'       => silver_customizer_transport(),
	'label'           => __( 'Attributes Style', 'silver' ),
	'section'         => 'woocommerce_product_catalog',
	'default'         => 'pill',
	'choices'         => array(
		'pill'    => __( 'Pill', 'silver' ),
		'outline' => __( 'Outline', 'silver' ),
		'tag'     => __( 'Tag', 'silver' ),
		'plain'   => __( 'Plain text', 'silver' ),
	),
	'active_callback' => array(
		array(
			'setting'  => 'product_box_attrs',
			'operator' => '==',
			'value'    => true,
		),
	),
) );

// Colours of the attribute block; empty: the colours of the style.
foreach ( array(
	'product_box_attrs_bg'     => array( __( 'Attributes Background', 'silver' ), __( 'Pill, Tag. Để trống: màu mặc định.', 'silver' ) ),
	'product_box_attrs_color'  => array( __( 'Attributes Text Color', 'silver' ), __( 'Tên thuộc tính, dấu "/" và "+N" tự nhạt theo màu này.', 'silver' ) ),
	'product_box_attrs_border' => array( __( 'Attributes Border Color', 'silver' ), __( 'Outline; Pill và Tag có viền khi chọn màu.', 'silver' ) ),
) as $silver_attrs_setting => $silver_attrs_field ) {
	Silver_Option::add_field( 'option', array(
		'type'            => 'color',
		'settings'        => $silver_attrs_setting,
		'transport'       => silver_customizer_transport(),
		'label'           => $silver_attrs_field[0],
		'description'     => $silver_attrs_field[1],
		'section'         => 'woocommerce_product_catalog',
		'default'         => '',
		'choices'         => array( 'alpha' => true ),
		'active_callback' => array(
			array(
				'setting'  => 'product_box_attrs',
				'operator' => '==',
				'value'    => true,
			),
		),
	) );
}
unset( $silver_attrs_setting, $silver_attrs_field );

Silver_Option::add_field( 'option', array(
	'type'            => 'slider',
	'settings'        => 'product_box_attrs_max',
	'transport'       => silver_customizer_transport(),
	'label'           => __( 'Attribute Values Shown', 'silver' ),
	'description'     => __( 'Số giá trị tối đa của một thuộc tính; phần còn lại hiện "+N".', 'silver' ),
	'section'         => 'woocommerce_product_catalog',
	'default'         => 3,
	'choices'         => array(
		'min'  => 1,
		'max'  => 10,
		'step' => 1,
	),
	'active_callback' => array(
		array(
			'setting'  => 'product_box_attrs',
			'operator' => '==',
			'value'    => true,
		),
	),
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'checkbox',
	'settings'  => 'short_description_in_grid', // Same setting, saved values kept.
	'transport' => silver_customizer_transport(),
	'label'     => __( 'Show quick description', 'silver' ),
	'description' => __( 'On product cards: the "Quick description" of each product (Edit product), not the short description.', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'default'   => '0',
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'checkbox',
	'settings'  => 'disable_quick_view',
	'transport' => silver_customizer_transport(),
	'label'     => __( 'Disable Quick View', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'default'   => 1,
) );

Silver_Option::add_field( 'option', array(
	'type'        => 'checkbox',
	'settings'    => 'equalize_product_box',
	'transport'   => silver_customizer_transport(),
	'label'       => esc_attr__( 'Equalize Items', 'silver' ),
	'section'     => 'woocommerce_product_catalog',
	'default'     => '1',
) );

Silver_Option::add_field( 'option', array(
	'type'        => 'checkbox',
	'settings'    => 'product_box_card',
	'transport'   => silver_customizer_transport(),
	'label'       => esc_attr__( 'Card Frame', 'silver' ),
	'description' => __( 'Khung viền bo góc, ảnh tràn viền trên nền nhạt, nội dung có khoảng đệm.', 'silver' ),
	'section'     => 'woocommerce_product_catalog',
	'default'     => 1,
) );

Silver_Option::add_field( 'option', array(
	'type'      => 'radio-image',
	'settings'  => 'bubble_style',
	'label'     => __( 'Bubble Style', 'silver' ),
	'section'   => 'woocommerce_product_catalog',
	'transport' => silver_customizer_transport(),
	'default'   => 'pill',
	'choices'   => array(
		'pill'   => $image_url . 'badge-pill.svg',
		'style1' => $image_url . 'badge-circle.svg',
		'style2' => $image_url . 'badge-square.svg',
		'style3' => $image_url . 'badge-border.svg',
	),
) );

Silver_Option::add_field( 'option', array(
	'type'        => 'checkbox',
	'settings'    => 'sale_bubble',
	'transport'   => silver_customizer_transport(),
	'label'       => __( 'Show sale bubble', 'silver' ),
	'section'     => 'woocommerce_product_catalog',
	'default'     => 1,
) );

Silver_Option::add_field( 'option', array(
	'type'              => 'text',
	'settings'          => 'sale_bubble_text',
	'transport'         => silver_customizer_transport(),
	'label'             => __( 'Custom sale bubble text', 'silver' ),
	'section'           => 'woocommerce_product_catalog',
	'sanitize_callback' => 'wp_kses_post',
	'active_callback' => array(
		array(
			'setting'  => 'sale_bubble',
			'operator' => '!=',
			'value'    => false,
		),
	),
	'default'           => '',
) );

Silver_Option::add_field( 'option', array(
	'type'     => 'checkbox',
	'settings' => 'sale_bubble_percentage',
	'label'    => __( 'Enable % instead of "Sale!"', 'silver' ),
	'section'  => 'woocommerce_product_catalog',
	'active_callback' => array(
		array(
			'setting'  => 'sale_bubble',
			'operator' => '!=',
			'value'    => false,
		),
	),
	'default'  => '1',
) );

Silver_Option::add_field( 'option', array(
	'type'              => 'text',
	'settings'          => 'sale_bubble_percentage_formatting',
	'transport'         => silver_customizer_transport(),
	'label'             => __( 'Sale bubble % formatting', 'silver' ),
	'description'       => __( 'How the discount should be displayed. e.g. -{value}%', 'silver' ),
	'section'           => 'woocommerce_product_catalog',
	'sanitize_callback' => 'wp_kses_post',
	'active_callback'   => array(
		array(
			'setting'  => 'sale_bubble_percentage',
			'operator' => '==',
			'value'    => true,
		),
		array(
			'setting'  => 'sale_bubble',
			'operator' => '!=',
			'value'    => false,
		),
	),
	'default'           => '-{value}%',
) );

Silver_Option::add_field( 'option', array(
	'type'        => 'number',
	'settings'    => 'new_bubble_auto',
	'label'       => __( 'Auto "New" bubble', 'silver' ),
	'description' => __( 'Shown on products witch age is x and lower in days.', 'silver' ),
	'section'     => 'woocommerce_product_catalog',
	'transport'   => silver_customizer_transport(),
	'default'     => 0,
	'choices'     => array(
		'min'  => 0,
		'step' => 1,
	),
) );

if ( get_theme_mod( 'swatches' ) ) :
	Silver_Option::add_field( '', array(
		'type'     => 'custom',
		'settings' => 'custom_title_category_swatches',
		'label'    => '',
		'section'  => 'woocommerce_product_catalog',
		'default'  => '<div class="options-title-divider">Swatches</div>',
	) );

	Silver_Option::add_field( 'option', array(
		'type'     => 'select',
		'settings' => 'swatches_box_attribute',
		'label'    => __( 'Product attribute', 'silver' ),
		'tooltip'  => __( 'The product (variation) atrribute that swatches will be populated for (usually an attribute that determines colors).', 'silver' ),
		'section'  => 'woocommerce_product_catalog',
		'default'  => '',
		'choices'  => silver_get_product_attribute_taxonomies_list_by_id( array( 'option_none' => '-- None --' ) ),
	) );

	Silver_Option::add_field( 'option', array(
		'type'            => 'radio-buttonset',
		'settings'        => 'swatches_box_layout',
		'label'           => __( 'Layout', 'silver' ),
		'section'         => 'woocommerce_product_catalog',
		'active_callback' => array(
			array(
				'setting'  => 'swatches_box_attribute',
				'operator' => '!=',
				'value'    => '',
			),
		),
		'default'         => '',
		'choices'         => array(
			''      => 'Normal',
			'limit' => 'Limited',
		),
	) );

	Silver_Option::add_field( 'option', array(
		'type'            => 'slider',
		'settings'        => 'swatches_box_limit',
		'label'           => __( 'Limit', 'silver' ),
		'section'         => 'woocommerce_product_catalog',
		'active_callback' => array(
			array(
				'setting'  => 'swatches_box_attribute',
				'operator' => '!=',
				'value'    => '',
			),
			array(
				'setting'  => 'swatches_box_layout',
				'operator' => '===',
				'value'    => 'limit',
			),
		),
		'default'         => 5,
		'choices'         => array(
			'min'  => 1,
			'max'  => 30,
			'step' => 1,
		),
	) );

	Silver_Option::add_field( 'option', array(
		'type'            => 'radio-buttonset',
		'settings'        => 'swatches_box_size',
		'label'           => __( 'Size', 'silver' ),
		'section'         => 'woocommerce_product_catalog',
		'transport'       => silver_customizer_transport(),
		'active_callback' => array(
			array(
				'setting'  => 'swatches_box_attribute',
				'operator' => '!=',
				'value'    => '',
			),
		),
		'default'         => '',
		'choices'         => array(
			'x-small' => 'X Small',
			'small'   => 'Small',
			''        => 'Medium',
			'large'   => 'Large',
			'x-large' => 'X Large',
		),
	) );

	Silver_Option::add_field( 'option', array(
		'type'            => 'radio-buttonset',
		'settings'        => 'swatches_box_shape',
		'label'           => __( 'Shape', 'silver' ),
		'section'         => 'woocommerce_product_catalog',
		'transport'       => silver_customizer_transport(),
		'active_callback' => array(
			array(
				'setting'  => 'swatches_box_attribute',
				'operator' => '!=',
				'value'    => '',
			),
		),
		'default'         => '',
		'choices'         => array(
			''        => 'Square',
			'rounded' => 'Rounded',
			'circle'  => 'Circle',
		),
	) );

	Silver_Option::add_field( 'option', array(
		'type'            => 'radio-buttonset',
		'settings'        => 'swatches_box_select_event',
		'label'           => __( 'Select event - Desktop', 'silver' ),
		'section'         => 'woocommerce_product_catalog',
		'active_callback' => array(
			array(
				'setting'  => 'swatches_box_attribute',
				'operator' => '!=',
				'value'    => '',
			),
		),
		'default'         => '',
		'choices'         => array(
			''      => 'On hover',
			'click' => 'On click',
		),
	) );

	Silver_Option::add_field( 'option', array(
		'type'            => 'color',
		'settings'        => 'swatches_box_color_selected',
		'transport'       => silver_customizer_transport(),
		'label'           => __( 'Color :selected', 'silver' ),
		'description'     => __( 'Default is Secondary color', 'silver' ),
		'section'         => 'woocommerce_product_catalog',
		'active_callback' => array(
			array(
				'setting'  => 'swatches_box_attribute',
				'operator' => '!=',
				'value'    => '',
			),
		),
		'default'         => '',
	) );

	Silver_Option::add_field( 'option', array(
		'type'            => 'select',
		'settings'        => 'swatches_box_behavior_selected',
		'label'           => __( 'Behavior :selected', 'silver' ),
		'description'     => __( 'When clicking an already selected swatch.', 'silver' ),
		'section'         => 'woocommerce_product_catalog',
		'active_callback' => array(
			array(
				'setting'  => 'swatches_box_attribute',
				'operator' => '!=',
				'value'    => '',
			),
		),
		'default'         => '',
		'choices'         => array(
			''         => 'Go to product page',
			'unselect' => 'Unselect swatch',
		),
	) );

	Silver_Option::add_field( 'option', array(
		'type'        => 'checkbox',
		'settings'    => 'swatches_box_out_of_stock_inactive',
		'label'       => esc_html__( 'Inactive out of stock', 'silver' ),
		'description' => esc_html__( 'Show out of stock items as inactive.', 'silver' ),
		'section'     => 'woocommerce_product_catalog',
		'active_callback' => array(
			array(
				'setting'  => 'swatches_box_attribute',
				'operator' => '!=',
				'value'    => '',
			),
		),
		'default'     => 0,
	) );

	Silver_Option::add_field( 'option', array(
		'type'            => 'checkbox',
		'settings'        => 'swatches_box_update_urls',
		'label'           => __( 'Update links to selected variation', 'silver' ),
		'section'         => 'woocommerce_product_catalog',
		'active_callback' => array(
			array(
				'setting'  => 'swatches_box_attribute',
				'operator' => '!=',
				'value'    => '',
			),
		),
		'default'         => 1,
	) );

	Silver_Option::add_field( 'option', array(
		'type'            => 'checkbox',
		'settings'        => 'swatches_box_reset',
		'label'           => __( 'Auto reset', 'silver' ),
		'section'         => 'woocommerce_product_catalog',
		'active_callback' => array(
			array(
				'setting'  => 'swatches_box_attribute',
				'operator' => '!=',
				'value'    => '',
			),
		),
		'default'         => 0,
	) );

	Silver_Option::add_field( 'option', array(
		'type'            => 'checkbox',
		'settings'        => 'swatches_box_reset_limited',
		'label'           => __( 'Reset limited', 'silver' ),
		'section'         => 'woocommerce_product_catalog',
		'active_callback' => array(
			array(
				'setting'  => 'swatches_box_attribute',
				'operator' => '!=',
				'value'    => '',
			),
			array(
				'setting'  => 'swatches_box_layout',
				'operator' => '==',
				'value'    => 'limit',
			),
			array(
				'setting'  => 'swatches_box_reset',
				'operator' => '!=',
				'value'    => 0,
			),
		),
		'default'         => 0,
	) );

	Silver_Option::add_field( 'option', array(
		'type'            => 'radio-buttonset',
		'settings'        => 'swatches_box_reset_extent',
		'label'           => __( 'Reset extent', 'silver' ),
		'description'     => __( 'The area the pointer should leave for a reset.', 'silver' ),
		'section'         => 'woocommerce_product_catalog',
		'active_callback' => array(
			array(
				'setting'  => 'swatches_box_attribute',
				'operator' => '!=',
				'value'    => '',
			),
			array(
				'setting'  => 'swatches_box_reset',
				'operator' => '!=',
				'value'    => 0,
			),
		),
		'default'         => '',
		'choices'         => array(
			''            => __( 'Swatch', 'silver' ),
			'product-box' => __( 'Product box', 'silver' ),
		),
	) );

	Silver_Option::add_field( 'option', array(
		'type'            => 'slider',
		'settings'        => 'swatches_box_reset_time',
		'label'           => __( 'Reset time', 'silver' ),
		'description'     => __( 'In milliseconds (1000ms = 1sec).', 'silver' ),
		'section'         => 'woocommerce_product_catalog',
		'active_callback' => array(
			array(
				'setting'  => 'swatches_box_attribute',
				'operator' => '!=',
				'value'    => '',
			),
			array(
				'setting'  => 'swatches_box_reset',
				'operator' => '!=',
				'value'    => 0,
			),
		),
		'default'         => 300,
		'choices'         => array(
			'min'  => 100,
			'max'  => 10000,
			'step' => 100,
		),
	) );
endif;
