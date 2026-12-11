<?php

/**
 * Nhóm element "Product Item" trong UX Builder.
 *
 * Dùng trong UX Block làm item sản phẩm (Customizer › WooCommerce › Product
 * card › UX Block làm item sản phẩm): mỗi element lấy dữ liệu từ sản phẩm
 * của item. Tên, ảnh, danh mục: Post Title, Post Thumbnail, Post Terms (nhóm
 * Post Item). Phần render nằm ở inc/shortcodes/product_item.php.
 */

$product_item_category = __('Product Item', 'silver');
$product_item_advanced = require __DIR__ . '/commons/advanced.php';
$product_item_yes_no   = array(
	'no'  => array('title' => __('No', 'silver')),
	'yes' => array('title' => __('Yes', 'silver')),
);

// Product Card Attrs ----------------------------------------------------------
add_ux_builder_shortcode('product_item_attrs', array(
	'name'      => __('Product Card Attrs', 'silver'),
	'category'  => $product_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('categories'),
	'info'      => __('Thuộc tính sản phẩm theo cấu hình Product Card.', 'silver'),
	'wrap'      => false,
	'options'   => array(
		'advanced_options' => $product_item_advanced,
	),
));

// Product Price ---------------------------------------------------------------
add_ux_builder_shortcode('product_item_price', array(
	'name'      => __('Product Price', 'silver'),
	'category'  => $product_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('woo_price'),
	'info'      => __('Giá sản phẩm (giá gạch khi giảm giá, khoảng giá của sản phẩm biến thể)', 'silver'),
	'wrap'      => false,
	'options'   => array(
		'size'             => array(
			'type'    => 'select',
			'heading' => __('Size', 'silver'),
			'default' => '',
			'options' => array(
				''       => __('Normal', 'silver'),
				'small'  => __('Small', 'silver'),
				'large'  => __('Large', 'silver'),
				'larger' => __('Larger', 'silver'),
				'xlarge' => __('X-Large', 'silver'),
			),
		),
		'advanced_options' => $product_item_advanced,
	),
));

// Product Add to Cart ---------------------------------------------------------
add_ux_builder_shortcode('product_item_add_to_cart', array(
	'name'      => __('Product Add to Cart', 'silver'),
	'category'  => $product_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('woo_add_to_cart'),
	'info'      => __('Nút thêm vào giỏ (AJAX). Sản phẩm biến thể: Chọn tuỳ chọn.', 'silver'),
	'wrap'      => false,
	'options'   => array(
		'style'            => array(
			'type'    => 'select',
			'heading' => __('Style', 'silver'),
			'default' => 'outline',
			'options' => array(
				''          => __('Default', 'silver'),
				'outline'   => __('Outline', 'silver'),
				'link'      => __('Simple', 'silver'),
				'underline' => __('Underline', 'silver'),
				'shade'     => __('Shade', 'silver'),
				'bevel'     => __('Bevel', 'silver'),
				'gloss'     => __('Gloss', 'silver'),
			),
		),
		'color'            => array(
			'type'    => 'select',
			'heading' => __('Color', 'silver'),
			'default' => 'primary',
			'options' => array(
				'primary'   => __('Primary', 'silver'),
				'secondary' => __('Secondary', 'silver'),
				'success'   => __('Success', 'silver'),
				'alert'     => __('Alert', 'silver'),
				'white'     => __('White', 'silver'),
			),
		),
		'size'             => array(
			'type'    => 'select',
			'heading' => __('Size', 'silver'),
			'default' => 'small',
			'options' => array(
				'xxsmall' => __('XX-Small', 'silver'),
				'xsmall'  => __('X-Small', 'silver'),
				'smaller' => __('Smaller', 'silver'),
				'small'   => __('Small', 'silver'),
				'medium'  => __('Normal', 'silver'),
				'large'   => __('Large', 'silver'),
				'larger'  => __('Larger', 'silver'),
				'xlarge'  => __('X-Large', 'silver'),
			),
		),
		'expand'           => array(
			'type'    => 'checkbox',
			'heading' => __('Expand', 'silver'),
			'default' => '',
		),
		'advanced_options' => $product_item_advanced,
	),
));

// Product Rating --------------------------------------------------------------
add_ux_builder_shortcode('product_item_rating', array(
	'name'      => __('Product Rating', 'silver'),
	'category'  => $product_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('woo_rating'),
	'info'      => __('Sao đánh giá', 'silver'),
	'wrap'      => false,
	'options'   => array(
		'advanced_options' => $product_item_advanced,
	),
));

// Product Badge ---------------------------------------------------------------
add_ux_builder_shortcode('product_item_badge', array(
	'name'      => __('Product Badge', 'silver'),
	'category'  => $product_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('woo_meta'),
	'info'      => __('Nhãn Sale, New, Hết hàng (kiểu theo Customizer › Sale & new badges)', 'silver'),
	'wrap'      => false,
	'options'   => array(
		'position'         => array(
			'type'    => 'radio-buttons',
			'heading' => __('Position', 'silver'),
			'default' => 'overlay',
			'options' => array(
				'overlay' => array('title' => __('Góc trên trái', 'silver')),
				'inline'  => array('title' => __('Inline', 'silver')),
			),
		),
		'stock'            => array(
			'type'    => 'radio-buttons',
			'heading' => __('Nhãn Hết hàng', 'silver'),
			'default' => 'yes',
			'options' => $product_item_yes_no,
		),
		'advanced_options' => $product_item_advanced,
	),
));

unset($product_item_category, $product_item_advanced, $product_item_yes_no);
