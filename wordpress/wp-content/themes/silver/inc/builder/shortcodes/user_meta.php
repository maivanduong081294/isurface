<?php
/**
 * Element "User Meta": tên, chức danh hoặc tiểu sử trong hồ sơ người dùng.
 * Render: inc/shortcodes/user_meta.php.
 */

add_ux_builder_shortcode('user_meta', array(
	'name'      => __('User Meta', 'silver'),
	'category'  => __('Content'),
	'thumbnail' => silver_ux_builder_thumbnail('text'),
	'info'      => '{{ field }}',
	'wrap'      => false,
	'options'   => array(
		'author'   => array(
			'type'        => 'select',
			'heading'     => __('Tác giả', 'silver'),
			'description' => __('"Tác giả đang xem": trang tác giả lấy chính người đó, bài viết lấy người viết bài.', 'silver'),
			'default'     => 'current',
			'options'     => array_diff_key(silver_ux_author_options(''), array('' => 0)),
		),
		'field'    => array(
			'type'        => 'select',
			'heading'     => __('Trường', 'silver'),
			'description' => __('Sửa nội dung ở Người dùng > Hồ sơ. Trường để trống thì không hiện gì.', 'silver'),
			'default'     => 'name',
			'options'     => silver_user_meta_fields(),
		),
		'tag_name' => array(
			'type'    => 'select',
			'heading' => __('Thẻ HTML', 'silver'),
			'default' => 'div',
			'options' => array(
				'div'  => 'div',
				'p'    => 'p',
				'span' => 'span',
				'h1'   => 'h1',
				'h2'   => 'h2',
				'h3'   => 'h3',
				'h4'   => 'h4',
				'h5'   => 'h5',
				'h6'   => 'h6',
			),
		),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
));
