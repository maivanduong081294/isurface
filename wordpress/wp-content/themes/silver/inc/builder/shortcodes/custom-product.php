<?php

$sizes = array(
	'xxsmall' => 'XX-Small',
	'xsmall'  => 'X-Small',
	'smaller' => 'Smaller',
	'small'   => 'Small',
	''        => 'Normal',
	'large'   => 'Large',
	'larger'  => 'Larger',
	'xlarge'  => 'X-Large',
	'xxlarge' => 'XX-Large',
);

add_ux_builder_shortcode( 'ux_product_gallery', array(
	'name'      => __( 'Product Gallery' ),
	'category'  => __( 'Product Page' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_gallery' ),
	'overlay'   => true,
	'wrap'      => true,
	'priority'  => 9999,
	'options'   => array(
		'style'                 => array(
			'type'    => 'select',
			'heading' => 'Style',
			'default' => 'normal',
			'options' => array(
				'normal'     => __( 'Normal', 'silver' ),
				'vertical'   => __( 'Vertical', 'silver' ),
				'full-width' => __( 'Full Width', 'silver' ),
				'stacked'    => __( 'Stacked', 'silver' ),
			),
		),
		'grid_layout' => array(
			'type'       => 'select',
			'heading'    => 'Grid layout',
			'full_width' => true,
			'conditions' => 'style == "stacked"',
			'default'    => '',
			'options' => array(
				''      => __( '1 column', 'silver' ),
				'2'     => __( '2 columns', 'silver' ),
				'1-2'   => __( 'Featured - 2 columns', 'silver' ),
				'3-1-2' => __( '3 columns - featured - 2 columns', 'silver' ),
			),
		),
		'slider_type' => array(
			'type'       => 'radio-buttons',
			'heading'    => 'Slider type',
			'full_width' => true,
			'conditions' => 'style == "normal" || style == "vertical" || style == "stacked"',
			'default'    => '',
			'options'    => array(
				''     => array( 'title' => esc_html__( 'Slide', 'silver' ) ),
				'fade' => array( 'title' => esc_html__( 'Fade', 'silver' ) ),
			),
		),
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_gallery' ),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );

add_ux_builder_shortcode( 'ux_product_title', array(
	'name'      => __( 'Product Title' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_title' ),
	'category'  => __( 'Product Page' ),
	'options'   => array(
		'size'      => array(
			'type'    => 'select',
			'heading' => 'Size',
			'default' => '',
			'options' => $sizes,
		),
		'divider'   => array(
			'type'    => 'select',
			'heading' => 'Divider',
			'default' => '',
			'options' => array(
				''      => __( 'Theo layout mặc định', 'silver' ),
				'true'  => __( 'Hiện', 'silver' ),
				'false' => __( 'Ẩn', 'silver' ),
			),
		),
		'uppercase' => array(
			'type'    => 'checkbox',
			'heading' => 'Uppercase',
			'default' => 'false',
		),
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_title' ),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );

add_ux_builder_shortcode( 'ux_product_rating', array(
	'name'      => __( 'Product Rating' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_rating' ),
	'wrap'      => true,
	'category'  => __( 'Product Page' ),
	'options'   => array(
		'count'      => array(
			'type'    => 'checkbox',
			'heading' => 'Review Count',
			'default' => 'false',
		),
		'style'      => array(
			'type'    => 'select',
			'heading' => 'Review Count Style',
			'default' => 'inline',
			'options' => array(
				'tooltip' => __( 'Tooltip', 'silver' ),
				'stacked' => __( 'Stacked', 'silver' ),
				'inline'  => __( 'Inline', 'silver' ),
			),
		),
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_rating' ),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );

add_ux_builder_shortcode( 'ux_product_price', array(
	'name'      => __( 'Product Price' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_price' ),
	'wrap'      => false,
	'category'  => __( 'Product Page' ),
	'options'   => array(
		'size' => array(
			'type'    => 'select',
			'heading' => 'Size',
			'default' => '',
			'options' => $sizes,
		),
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_price' ),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );

add_ux_builder_shortcode( 'ux_product_excerpt', array(
	'name'      => __( 'Product Short Description' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_short_desc' ),
	'wrap'      => false,
	'category'  => __( 'Product Page' ),
	'options'   => array(
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_excerpt' ),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );

add_ux_builder_shortcode( 'ux_product_add_to_cart', array(
	'name'      => __( 'Product Add To Cart' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_add_to_cart' ),
	'category'  => __( 'Product Page' ),
	'options'   => array(
		'style' => array(
			'type'    => 'select',
			'heading' => 'Form Style',
			'default' => 'normal',
			'options' => array(
				'normal' => __( 'Normal', 'silver' ),
				'flat'   => __( 'Flat', 'silver' ),
				'minimal'   => __( 'Minimal', 'silver' ),
			),
		),
		'size'  => array(
			'type'    => 'select',
			'heading' => 'Size',
			'default' => '',
			'options' => $sizes,
		),
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_add_to_cart' ),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );

add_ux_builder_shortcode( 'ux_product_meta', array(
	'name'      => __( 'Product Meta' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_meta' ),
	'category'  => __( 'Product Page' ),
	'options'   => array(
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_meta' ),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );

add_ux_builder_shortcode( 'ux_product_upsell', array(
	'name'      => __( 'Product Up-sells' ),
	'category'  => __( 'Product Page' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_upsells' ),
	'options'   => array(
		'style'            => array(
			'type'    => 'select',
			'heading' => 'Style',
			'default' => 'sidebar',
			'options' => array(
				'sidebar' => __( 'List', 'silver' ),
				'grid'    => __( 'Grid', 'silver' ),
			),
		),
		'type'             => array(
			'type'       => 'select',
			'heading'    => __( 'Kiểu lưới', 'silver' ),
			'default'    => '',
			'options'    => array(
				''       => __( 'Theo Customizer (như Sản phẩm tương tự)', 'silver' ),
				'slider' => __( 'Slider', 'silver' ),
				'grid'   => __( 'Grid', 'silver' ),
			),
			'conditions' => 'style === "grid"',
		),
		'show_title'       => array(
			'type'    => 'select',
			'heading' => __( 'Tiêu đề', 'silver' ),
			'default' => '',
			'options' => array(
				''      => __( 'Hiện', 'silver' ),
				'false' => __( 'Ẩn', 'silver' ),
			),
		),
		'title'            => array(
			'type'        => 'textfield',
			'heading'     => __( 'Nội dung tiêu đề', 'silver' ),
			'description' => __( 'Để trống: "Có thể bạn thích…".', 'silver' ),
			'default'     => '',
			'conditions'  => 'show_title !== "false"',
		),
		'count'            => array(
			'type'        => 'textfield',
			'heading'     => __( 'Số sản phẩm', 'silver' ),
			'description' => __( 'Để trống: tất cả sản phẩm bán kèm.', 'silver' ),
			'default'     => '',
		),
		'columns'          => array(
			'type'        => 'textfield',
			'heading'     => __( 'Số cột - Desktop', 'silver' ),
			'description' => __( '1–8. Để trống: theo Customizer (Sản phẩm tương tự).', 'silver' ),
			'default'     => '',
			'conditions'  => 'style === "grid"',
		),
		'columns_ml'       => array(
			'type'       => 'textfield',
			'heading'    => __( 'Số cột - Tablet ngang', 'silver' ),
			'default'    => '',
			'conditions' => 'style === "grid"',
		),
		'columns_md'       => array(
			'type'       => 'textfield',
			'heading'    => __( 'Số cột - Tablet dọc', 'silver' ),
			'default'    => '',
			'conditions' => 'style === "grid"',
		),
		'columns_sm'       => array(
			'type'       => 'textfield',
			'heading'    => __( 'Số cột - Mobile', 'silver' ),
			'default'    => '',
			'conditions' => 'style === "grid"',
		),
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_upsell' ),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );

add_ux_builder_shortcode( 'ux_product_tabs', array(
	'name'      => __( 'Product Tabs' ),
	'category'  => __( 'Product Page' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_tabs' ),
	'options'   => array(
		'style' => array(
			'type'    => 'select',
			'heading' => 'Style',
			'default' => 'tabs',
			'options' => array(
				'tabs'          => __( 'Line Tabs', 'silver' ),
				'tabs_normal'         => __( 'Tabs Normal', 'silver' ),
				'line-grow'           => __( 'Line Tabs - Grow', 'silver' ),
				'tabs_vertical'       => __( 'Tabs vertical', 'silver' ),
				'tabs_pills'          => __( 'Pills', 'silver' ),
				'tabs_outline'        => __( 'Outline', 'silver' ),
				'sections'            => __( 'Sections', 'silver' ),
				'accordian'           => __( 'Accordion', 'silver' ),
				'accordian-collapsed' => __( 'Accordion - Collapsed', 'silver' ),
			),
		),
		'align' => array(
			'responsive' => true,
			'type'    => 'select',
			'heading' => 'Align',
			'default' => 'left',
			'options' => array(
				'left'   => __( 'Left', 'silver' ),
				'center' => __( 'Center', 'silver' ),
				'right'  => __( 'Right', 'silver' ),
			),
		),
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_tabs' ),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );

add_ux_builder_shortcode( 'ux_product_description', array(
	'name'      => __( 'Product Description', 'silver' ),
	'category'  => __( 'Product Page' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_short_desc' ),
	'info'      => __( 'Mô tả chi tiết của sản phẩm', 'silver' ),
	'options'   => array(
		'title'            => array(
			'type'        => 'textfield',
			'heading'     => __( 'Title', 'silver' ),
			'description' => __( 'Để trống: không có tiêu đề.', 'silver' ),
			'default'     => '',
		),
		'toc_options'      => array(
			'type'    => 'group',
			'heading' => __( 'Mục lục (ToC)', 'silver' ),
			'options' => array(
				'toc'          => array(
					'type'        => 'select',
					'heading'     => __( 'Mục lục', 'silver' ),
					'description' => __( 'Như tab Mô tả của layout mặc định: sau đoạn mở đầu, khi mô tả có từ 3 tiêu đề.', 'silver' ),
					'default'     => '',
					'options'     => array(
						''      => __( 'Hiện (như mặc định)', 'silver' ),
						'false' => __( 'Ẩn', 'silver' ),
					),
				),
				'toc_title'    => array(
					'type'        => 'textfield',
					'heading'     => __( 'Tiêu đề mục lục', 'silver' ),
					'description' => __( 'Để trống: "Mục lục".', 'silver' ),
					'default'     => '',
					'conditions'  => 'toc !== "false"',
				),
				'toc_levels'   => array(
					'type'       => 'select',
					'heading'    => __( 'Cấp tiêu đề', 'silver' ),
					'default'    => '',
					'options'    => array(
						''         => __( 'Tự động (h2, h3; không có h2 thì h3, h4)', 'silver' ),
						'h2'       => 'H2',
						'h2,h3'    => 'H2, H3',
						'h2,h3,h4' => 'H2, H3, H4',
						'h3'       => 'H3',
						'h3,h4'    => 'H3, H4',
					),
					'conditions' => 'toc !== "false"',
				),
				'toc_min'      => array(
					'type'        => 'textfield',
					'heading'     => __( 'Số tiêu đề tối thiểu', 'silver' ),
					'description' => __( 'Ít hơn thì không hiện mục lục. Để trống: 3.', 'silver' ),
					'default'     => '',
					'conditions'  => 'toc !== "false"',
				),
				'toc_collapse' => array(
					'type'       => 'select',
					'heading'    => __( 'Đóng / mở', 'silver' ),
					'default'    => '',
					'options'    => array(
						''       => __( 'Như mặc định (mở sẵn)', 'silver' ),
						'closed' => __( 'Đóng sẵn', 'silver' ),
						'none'   => __( 'Luôn hiện (không đóng mở)', 'silver' ),
					),
					'conditions' => 'toc !== "false"',
				),
				'toc_numbered' => array(
					'type'       => 'select',
					'heading'    => __( 'Đánh số', 'silver' ),
					'default'    => '',
					'options'    => array(
						''      => __( 'Có', 'silver' ),
						'false' => __( 'Không', 'silver' ),
					),
					'conditions' => 'toc !== "false"',
				),
			),
		),
		'readmore_options' => array(
			'type'    => 'group',
			'heading' => __( 'Xem thêm', 'silver' ),
			'options' => array(
				'readmore'        => array(
					'type'        => 'select',
					'heading'     => __( 'Xem thêm', 'silver' ),
					'description' => __( 'Mô tả dài hơn chiều cao được thu gọn, kèm nút "Xem thêm".', 'silver' ),
					'default'     => '',
					'options'     => array(
						''      => __( 'Theo Customizer', 'silver' ),
						'true'  => __( 'Bật', 'silver' ),
						'false' => __( 'Tắt', 'silver' ),
					),
				),
				'readmore_height' => array(
					'type'        => 'textfield',
					'heading'     => __( 'Chiều cao khi thu gọn (px)', 'silver' ),
					'description' => __( 'Để trống: theo Customizer (600).', 'silver' ),
					'default'     => '',
					'conditions'  => 'readmore !== "false"',
				),
				'more_text'       => array(
					'type'        => 'textfield',
					'heading'     => __( 'Chữ nút mở', 'silver' ),
					'description' => __( 'Để trống: "Xem thêm".', 'silver' ),
					'default'     => '',
					'conditions'  => 'readmore !== "false"',
				),
				'less_text'       => array(
					'type'        => 'textfield',
					'heading'     => __( 'Chữ nút thu gọn', 'silver' ),
					'description' => __( 'Để trống: "Thu gọn".', 'silver' ),
					'default'     => '',
					'conditions'  => 'readmore !== "false"',
				),
			),
		),
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_description' ),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );

add_ux_builder_shortcode( 'ux_product_related', array(
	'name'      => __( 'Product Related' ),
	'category'  => __( 'Product Page' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_related' ),
	'options'   => array(
		'style'            => array(
			'type'    => 'select',
			'heading' => 'Style',
			'default' => 'slider',
			'options' => array(
				'slider' => __( 'Slider', 'silver' ),
				'grid'   => __( 'Grid', 'silver' ),
			),
		),
		'show_title'       => array(
			'type'    => 'select',
			'heading' => __( 'Tiêu đề', 'silver' ),
			'default' => '',
			'options' => array(
				''      => __( 'Hiện', 'silver' ),
				'false' => __( 'Ẩn', 'silver' ),
			),
		),
		'title'            => array(
			'type'        => 'textfield',
			'heading'     => __( 'Nội dung tiêu đề', 'silver' ),
			'description' => __( 'Để trống: "Sản phẩm tương tự".', 'silver' ),
			'default'     => '',
			'conditions'  => 'show_title !== "false"',
		),
		'count'            => array(
			'type'        => 'textfield',
			'heading'     => __( 'Số sản phẩm', 'silver' ),
			'description' => __( 'Để trống: theo Customizer.', 'silver' ),
			'default'     => '',
		),
		'columns'          => array(
			'type'        => 'textfield',
			'heading'     => __( 'Số cột - Desktop', 'silver' ),
			'description' => __( '1–8. Để trống: theo Customizer.', 'silver' ),
			'default'     => '',
		),
		'columns_ml'       => array(
			'type'    => 'textfield',
			'heading' => __( 'Số cột - Tablet ngang', 'silver' ),
			'default' => '',
		),
		'columns_md'       => array(
			'type'    => 'textfield',
			'heading' => __( 'Số cột - Tablet dọc', 'silver' ),
			'default' => '',
		),
		'columns_sm'       => array(
			'type'    => 'textfield',
			'heading' => __( 'Số cột - Mobile', 'silver' ),
			'default' => '',
		),
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_related' ),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );

add_ux_builder_shortcode( 'ux_product_hook', array(
	'name'      => __( 'Product Hooks' ),
	'category'  => __( 'Product Page' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_hooks' ),
	'options'   => array(
		'hook' => array(
			'type'    => 'select',
			'heading' => 'Hook',
			'default' => 'woocommerce_single_product_summary',
			'options' => apply_filters( 'silver_custom_product_single_product_hooks', array(
				'woocommerce_before_single_product_summary' => 'woocommerce_before_single_product_summary',
				'woocommerce_single_product_summary'        => 'woocommerce_single_product_summary',
				'woocommerce_after_single_product_summary'  => 'woocommerce_after_single_product_summary',
				'silver_custom_single_product_1'          => 'silver_custom_single_product_1',
				'silver_custom_single_product_2'          => 'silver_custom_single_product_2',
				'silver_custom_single_product_3'          => 'silver_custom_single_product_3',
			) ),
		),
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_hook' ),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );

add_ux_builder_shortcode( 'ux_product_breadcrumbs', array(
	'name'      => __( 'Product Breadcrumbs' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_breadcrumbs' ),
	'category'  => __( 'Product Page' ),
	'options'   => array(
		'size' => array(
			'type'    => 'select',
			'heading' => 'Size',
			'default' => '',
			'options' => $sizes,
		),
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_breadcrumbs' ),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );

add_ux_builder_shortcode( 'ux_product_next_prev_nav', array(
	'name'      => __( 'Product Next/Prev' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_next_prev' ),
	'category'  => __( 'Product Page' ),
	'options'   => array(
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_next_prev_nav' ),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );

// Elements of the default summary. "Theo Customizer" = Shop > Product Page.
$silver_toggle = array(
	''      => __( 'Theo Customizer', 'silver' ),
	'true'  => __( 'Hiện', 'silver' ),
	'false' => __( 'Ẩn', 'silver' ),
);
$silver_advanced = require __DIR__ . '/commons/advanced.php';

add_ux_builder_shortcode( 'ux_product_specs', array(
	'name'      => __( 'Product Specifications', 'silver' ),
	'category'  => __( 'Product Page' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_meta' ),
	'info'      => __( 'Thông số kỹ thuật (nhóm thông số của danh mục)', 'silver' ),
	'options'   => array(
		'title'            => array(
			'type'    => 'textfield',
			'heading' => __( 'Title', 'silver' ),
			'default' => '',
		),
		'fallback'         => array(
			'type'    => 'select',
			'heading' => __( 'Không có nhóm thông số', 'silver' ),
			'default' => 'attributes',
			'options' => array(
				'attributes' => __( 'Hiện bảng thuộc tính của WooCommerce', 'silver' ),
				'none'       => __( 'Không hiện gì', 'silver' ),
			),
		),
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_specs' ),
		'advanced_options' => $silver_advanced,
	),
) );

add_ux_builder_shortcode( 'ux_product_buy_box', array(
	'name'      => __( 'Product Buy Box', 'silver' ),
	'category'  => __( 'Product Page' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_add_to_cart' ),
	'info'      => __( 'Giá + chọn biến thể + nút mua + nút gọi (giá đổi theo biến thể)', 'silver' ),
	'options'   => array(
		'quantity'         => array(
			'type'    => 'select',
			'heading' => __( 'Ô số lượng', 'silver' ),
			'default' => '',
			'options' => $silver_toggle,
		),
		'call'             => array(
			'type'    => 'select',
			'heading' => __( 'Nút "Gọi ngay"', 'silver' ),
			'default' => '',
			'options' => array(
				''     => __( 'Theo Customizer', 'silver' ),
				'hide' => __( 'Ẩn', 'silver' ),
			),
		),
		'phone'            => array(
			'type'        => 'textfield',
			'heading'     => __( 'Số điện thoại riêng', 'silver' ),
			'description' => __( 'Để trống: số trong Customizer.', 'silver' ),
			'default'     => '',
			'conditions'  => 'call !== "hide"',
		),
		'buy_now'          => array(
			'type'        => 'select',
			'heading'     => __( 'Nút "Mua ngay"', 'silver' ),
			'description' => __( 'Nút chỉ có khi đã bật trong Customizer.', 'silver' ),
			'default'     => '',
			'options'     => array(
				''     => __( 'Theo Customizer', 'silver' ),
				'hide' => __( 'Ẩn', 'silver' ),
			),
		),
		'form'             => array(
			'type'    => 'select',
			'heading' => __( 'Form Style', 'silver' ),
			'default' => '',
			'options' => array(
				''        => __( 'Theo Customizer', 'silver' ),
				'default' => __( 'Default', 'silver' ),
				'flat'    => __( 'Flat', 'silver' ),
				'minimal' => __( 'Minimal', 'silver' ),
			),
		),
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_buy_box' ),
		'advanced_options' => $silver_advanced,
	),
) );

add_ux_builder_shortcode( 'ux_product_summary', array(
	'name'      => __( 'Product Summary', 'silver' ),
	'category'  => __( 'Product Page' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_hooks' ),
	'info'      => __( 'Cả cột thông tin như layout mặc định (thứ tự theo Customizer › Product info elements)', 'silver' ),
	'options'   => array(
		'align'            => array(
			'type'    => 'select',
			'heading' => __( 'Text Align', 'silver' ),
			'default' => '',
			'options' => array(
				''       => __( 'Theo Customizer', 'silver' ),
				'left'   => __( 'Left', 'silver' ),
				'center' => __( 'Center', 'silver' ),
				'right'  => __( 'Right', 'silver' ),
			),
		),
		'form'             => array(
			'type'    => 'select',
			'heading' => __( 'Form Style', 'silver' ),
			'default' => '',
			'options' => array(
				''        => __( 'Theo Customizer', 'silver' ),
				'default' => __( 'Default', 'silver' ),
				'flat'    => __( 'Flat', 'silver' ),
				'minimal' => __( 'Minimal', 'silver' ),
			),
		),
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_summary' ),
		'advanced_options' => $silver_advanced,
	),
) );

add_ux_builder_shortcode( 'ux_product_siblings', array(
	'name'      => __( 'Product Siblings', 'silver' ),
	'category'  => __( 'Product Page' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'products-list' ),
	'info'      => __( 'Sản phẩm cùng nhóm', 'silver' ),
	'options'   => array(
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_siblings' ),
		'advanced_options' => $silver_advanced,
	),
) );

add_ux_builder_shortcode( 'ux_product_brands', array(
	'name'      => __( 'Product Brands', 'silver' ),
	'category'  => __( 'Product Page' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_meta' ),
	'info'      => __( 'Thương hiệu', 'silver' ),
	'options'   => array(
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_brands' ),
		'advanced_options' => $silver_advanced,
	),
) );

add_ux_builder_shortcode( 'ux_product_share', array(
	'name'      => __( 'Product Share', 'silver' ),
	'category'  => __( 'Product Page' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'share' ),
	'info'      => __( 'Chia sẻ', 'silver' ),
	'options'   => array(
		'style'            => array(
			'type'    => 'select',
			'heading' => __( 'Style', 'silver' ),
			'default' => '',
			'options' => array(
				''              => __( 'Theo Customizer', 'silver' ),
				'small'         => __( 'Plain', 'silver' ),
				'outline'       => __( 'Outline', 'silver' ),
				'fill'          => __( 'Fill', 'silver' ),
				'fill-round'    => __( 'Fill Round', 'silver' ),
				'outline-round' => __( 'Outline Round', 'silver' ),
			),
		),
		'tooltip'          => array(
			'type'    => 'select',
			'heading' => __( 'Tooltip', 'silver' ),
			'default' => '',
			'options' => $silver_toggle,
		),
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_share' ),
		'advanced_options' => $silver_advanced,
	),
) );

add_ux_builder_shortcode( 'ux_product_reviews', array(
	'name'      => __( 'Product Reviews', 'silver' ),
	'category'  => __( 'Product Page' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_rating' ),
	'info'      => __( 'Danh sách đánh giá + form viết đánh giá (tab Đánh giá bị bỏ khỏi Product Tabs)', 'silver' ),
	'options'   => array(
		'font_options'     => silver_ux_builder_font_size_group( 'ux_product_reviews' ),
		'advanced_options' => $silver_advanced,
	),
) );
