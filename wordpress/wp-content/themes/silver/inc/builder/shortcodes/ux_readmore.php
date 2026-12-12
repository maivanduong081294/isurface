<?php
/**
 * Element "Read More": long content cut to a height, expand / collapse.
 * Render: inc/shortcodes/ux_readmore.php.
 */

/**
 * A color field of the button (Màu nút group), with the theme colors.
 *
 * @param string $heading  Label.
 * @param bool   $gradient Allows a gradient (backgrounds).
 * @return array
 */
$silver_readmore_color = static function ( $heading, $gradient = false ) {
	return array(
		'type'       => 'colorpicker',
		'heading'    => $heading,
		'gradient'   => $gradient,
		'responsive' => true,
		'alpha'      => true,
		'format'     => 'rgb',
		'position'   => 'bottom right',
		'helpers'    => require __DIR__ . '/helpers/colors.php',
	);
};

// Bố cục: the cut height, its faded end and the button align.
add_filter( 'silver_builder_option_layout_map', static function ( $map ) {
	$map['ux_readmore'] = array(
		'layout' => array( 'height', 'fade', 'align' ),
	);
	return $map;
} );

add_ux_builder_shortcode( 'ux_readmore', array(
	'type'      => 'container',
	'name'      => __( 'Read More', 'silver' ),
	'category'  => __( 'Content' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'text' ),
	'template'  => silver_ux_builder_template( 'ux_readmore.html' ),
	'info'      => '{{ height }}px',
	'wrap'      => false,
	'presets'   => array(
		array(
			'name'    => __( 'Default' ),
			'content' => '[ux_readmore height="200"][ux_text]<h2>Heading</h2><p>Lorem ipsum dolor sit amet, consectetuer adipiscing elit, sed diam nonummy nibh euismod tincidunt ut laoreet dolore magna aliquam erat volutpat.</p><p>Ut wisi enim ad minim veniam, quis nostrud exerci tation ullamcorper suscipit lobortis nisl ut aliquip ex ea commodo consequat.</p><p>Duis autem vel eum iriure dolor in hendrerit in vulputate velit esse molestie consequat.</p>[/ux_text][/ux_readmore]',
		),
	),
	'options'   => array(
		'height'    => array(
			'type'        => 'slider',
			'heading'     => __( 'Collapsed height', 'silver' ),
			'description' => __( 'Content taller than this (plus 80px) is cut, with a button to read it all.', 'silver' ),
			'unit'        => 'px',
			'default'     => 400,
			'min'         => 80,
			'max'         => 1200,
			'step'        => 20,
		),
		'more_text' => array(
			'type'    => 'textfield',
			'heading' => __( 'Read more text', 'silver' ),
			'default' => __( 'Read more', 'silver' ),
		),
		'less_text' => array(
			'type'    => 'textfield',
			'heading' => __( 'Read less text', 'silver' ),
			'default' => __( 'Read less', 'silver' ),
		),
		'align'     => array(
			'type'    => 'radio-buttons',
			'heading' => __( 'Button align', 'silver' ),
			'default' => 'center',
			'options' => require __DIR__ . '/values/align-radios.php',
		),
		'fade'      => array(
			'type'        => 'textfield',
			'heading'     => __( 'Độ dài vùng mờ', 'silver' ),
			'description' => __( 'Phần cuối nội dung bị cắt mờ dần. 0: không mờ. Trống: 120px.', 'silver' ),
			'default'     => '',
			'placeholder' => '120px',
		),
		// The "Read more" / "Read less" button (render: silver_readmore_button_style()).
		'button_options'       => array(
			'type'    => 'group',
			'heading' => __( 'Nút Xem thêm', 'silver' ),
			'options' => array(
				'button_style'       => array(
					'type'    => 'radio-buttons',
					'heading' => __( 'Kiểu nút', 'silver' ),
					'default' => '',
					'options' => array(
						''      => array( 'title' => __( 'Viền', 'silver' ) ),
						'solid' => array( 'title' => __( 'Nền đặc', 'silver' ) ),
						'link'  => array( 'title' => __( 'Chữ', 'silver' ) ),
					),
				),
				'button_full'        => array(
					'type'    => 'checkbox',
					'heading' => __( 'Rộng hết khung', 'silver' ),
					'default' => 'false',
				),
				'button_icon'        => array(
					'type'        => 'icon',
					'heading'     => __( 'Icon mở rộng (expand)', 'silver' ),
					'description' => __( 'Hiện khi nội dung đang bị cắt. Trống: mũi tên xuống.', 'silver' ),
				),
				'button_icon_less'   => array(
					'type'        => 'icon',
					'heading'     => __( 'Icon thu gọn (collapse)', 'silver' ),
					'description' => __( 'Hiện khi đã mở hết. Trống: xoay icon mở rộng.', 'silver' ),
				),
				'button_icon_pos'    => array(
					'type'    => 'radio-buttons',
					'heading' => __( 'Vị trí icon', 'silver' ),
					'default' => '',
					'options' => array(
						''      => array( 'title' => __( 'Phải', 'silver' ) ),
						'left'  => array( 'title' => __( 'Trái', 'silver' ) ),
						'none'  => array( 'title' => __( 'Ẩn', 'silver' ) ),
					),
				),
				'button_icon_size'   => array(
					'type'        => 'textfield',
					'heading'     => __( 'Cỡ icon', 'silver' ),
					'responsive'  => true,
					'default'     => '',
					'placeholder' => '16px',
					'conditions'  => 'button_icon_pos !== "none"',
				),
				'button_gap'         => array(
					'type'        => 'textfield',
					'heading'     => __( 'Khoảng cách với nội dung', 'silver' ),
					'responsive'  => true,
					'default'     => '',
					'placeholder' => '16px',
				),
				'button_font_size'   => array(
					'type'        => 'textfield',
					'heading'     => __( 'Cỡ chữ', 'silver' ),
					'responsive'  => true,
					'default'     => '',
					'placeholder' => '14px',
				),
				'button_font_weight' => array(
					'type'    => 'select',
					'heading' => __( 'Độ đậm', 'silver' ),
					'default' => '',
					'options' => array(
						''    => __( 'Mặc định', 'silver' ),
						'400' => '400 — Normal',
						'500' => '500 — Medium',
						'600' => '600 — Semi bold',
						'700' => '700 — Bold',
					),
				),
				'button_height'      => array(
					'type'        => 'textfield',
					'heading'     => __( 'Chiều cao tối thiểu', 'silver' ),
					'responsive'  => true,
					'default'     => '',
					'placeholder' => '44px',
				),
				'button_padding'     => array(
					'type'        => 'margins',
					'heading'     => __( 'Lề trong (padding)', 'silver' ),
					'full_width'  => true,
					'responsive'  => true,
					'default'     => '',
					'unit'        => 'px',
					'min'         => 0,
					'max'         => 100,
					'step'        => 1,
					'allow_empty' => true,
					'description' => __( 'Trên · Phải · Dưới · Trái. Ô trống: theo theme.', 'silver' ),
				),
				'button_border'      => array(
					'type'        => 'textfield',
					'heading'     => __( 'Độ dày viền', 'silver' ),
					'responsive'  => true,
					'default'     => '',
					'placeholder' => '1px',
				),
				'button_radius'      => array(
					'type'        => 'margins',
					'heading'     => __( 'Bo góc', 'silver' ),
					'full_width'  => true,
					'responsive'  => true,
					'default'     => '',
					'unit'        => 'px',
					'min'         => 0,
					'max'         => 100,
					'step'        => 1,
					'allow_empty' => true,
					'description' => __( 'Trên trái · Trên phải · Dưới phải · Dưới trái. Trống: tròn.', 'silver' ),
				),
			),
		),
		'button_color_options' => array(
			'type'       => 'group',
			'heading'    => __( 'Màu nút', 'silver' ),
			'silver_tab' => 'style',
			'options'    => array(
				'button_color'              => $silver_readmore_color( __( 'Chữ', 'silver' ) ),
				'button_bg'                 => $silver_readmore_color( __( 'Nền', 'silver' ), true ),
				'button_border_color'       => $silver_readmore_color( __( 'Viền', 'silver' ) ),
				'button_color_hover'        => $silver_readmore_color( __( 'Chữ khi rê chuột', 'silver' ) ),
				'button_bg_hover'           => $silver_readmore_color( __( 'Nền khi rê chuột', 'silver' ), true ),
				'button_border_color_hover' => $silver_readmore_color( __( 'Viền khi rê chuột', 'silver' ) ),
				'button_shadow'             => array(
					'type'    => 'select',
					'heading' => __( 'Bóng đổ', 'silver' ),
					'default' => '',
					'options' => array(
						''     => '—',
						'sm'   => __( 'Theme nhỏ', 'silver' ),
						'md'   => __( 'Theme vừa', 'silver' ),
						'lg'   => __( 'Theme lớn', 'silver' ),
						'glow' => __( 'Theme vừa + glow', 'silver' ),
						'1'    => __( 'Level 1', 'silver' ),
						'2'    => __( 'Level 2', 'silver' ),
						'3'    => __( 'Level 3', 'silver' ),
					),
				),
			),
		),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );
