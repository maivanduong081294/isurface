<?php

/**
 * Nhóm element "Term Item" trong UX Builder.
 *
 * Dùng trong UX Block làm bố cục trang danh sách của taxonomy: mỗi element
 * lấy dữ liệu từ mục đang xem (trang kết hợp: từ trang kết hợp nếu có). Phần
 * render nằm ở inc/shortcodes/term_item.php.
 */

$term_item_category = __('Term Item', 'silver');
$term_item_advanced = require __DIR__ . '/commons/advanced.php';
$term_item_link     = array(
	'type'    => 'radio-buttons',
	'heading' => __('Link to term', 'silver'),
	'default' => 'no',
	'options' => array(
		'no'  => array('title' => __('No', 'silver')),
		'yes' => array('title' => __('Yes', 'silver')),
	),
);

// Term Title ------------------------------------------------------------------
add_ux_builder_shortcode('term_title', array(
	'name'      => __('Term Title', 'silver'),
	'category'  => $term_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('title'),
	'info'      => __('Term Title', 'silver'),
	'wrap'      => false,
	'options'   => array(
		'tag_name'         => array(
			'type'    => 'select',
			'heading' => esc_html__('Tag', 'silver'),
			'default' => 'h1',
			'options' => array(
				'h1'  => esc_html__('Heading 1', 'silver'),
				'h2'  => esc_html__('Heading 2', 'silver'),
				'h3'  => esc_html__('Heading 3', 'silver'),
				'h4'  => esc_html__('Heading 4', 'silver'),
				'div' => esc_html__('Container', 'silver'),
				'p'   => esc_html__('Paragraph', 'silver'),
			),
		),
		'link'             => $term_item_link,
		'advanced_options' => $term_item_advanced,
	),
));

// Term Description ------------------------------------------------------------
add_ux_builder_shortcode('term_description', array(
	'name'      => __('Term Description', 'silver'),
	'category'  => $term_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('text'),
	'info'      => __('Term Description', 'silver'),
	'wrap'      => false,
	'options'   => array(
		'advanced_options' => $term_item_advanced,
	),
));

// Term Thumbnail --------------------------------------------------------------
add_ux_builder_shortcode('term_thumbnail', array(
	'name'      => __('Term Thumbnail', 'silver'),
	'category'  => $term_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('ux_image'),
	'info'      => __('Term Thumbnail', 'silver'),
	'wrap'      => false,
	'options'   => array(
		'size'             => array(
			'type'    => 'select',
			'heading' => __('Size', 'silver'),
			'default' => 'medium',
			'options' => silver_ux_builder_image_sizes(),
		),
		'link'             => $term_item_link,
		'advanced_options' => $term_item_advanced,
	),
));

// Term Count ------------------------------------------------------------------
add_ux_builder_shortcode('term_count', array(
	'name'      => __('Term Count', 'silver'),
	'category'  => $term_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('woo_meta'),
	'info'      => '{{ label }}',
	'wrap'      => false,
	'options'   => array(
		'label'            => array(
			'type'        => 'textfield',
			'heading'     => __('Text', 'silver'),
			'description' => __('Nhãn hiển thị trước số bài, ví dụ: Số bài viết:', 'silver'),
			'default'     => '',
		),
		'advanced_options' => $term_item_advanced,
	),
));

// Term Meta -------------------------------------------------------------------
// Options of Post Meta (inc/builder/shortcodes/post_item.php, loaded first).
$term_meta_options = isset($GLOBALS['silver_post_meta_builder_options']) ? $GLOBALS['silver_post_meta_builder_options'] : array();
$term_meta_options['label']['description'] = __('Nhãn hiển thị trước giá trị term meta.', 'silver');
$term_meta_options['meta_key']['description'] = __('Key của term meta, hoặc tên field ACF của taxonomy.', 'silver');
$term_meta_options['all_values']['description'] = __('Lấy mọi dòng term meta cùng key (mặc định chỉ dòng đầu).', 'silver');
$term_meta_options['advanced_options'] = $term_item_advanced;

add_ux_builder_shortcode('term_meta', array(
	'name'      => __('Term Meta', 'silver'),
	'category'  => $term_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('woo_meta'),
	'info'      => '{{ meta_key }}',
	'wrap'      => false,
	'options'   => $term_meta_options,
));

unset($term_item_category, $term_item_advanced, $term_item_link, $term_meta_options);
