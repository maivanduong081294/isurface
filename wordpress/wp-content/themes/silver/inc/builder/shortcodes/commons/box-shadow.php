<?php
/**
 * Box shadow group, shared by Builder elements. The element prints it with
 * silver_builder_box_shadow_style() (inc/helpers/helpers-shortcode.php) and
 * adds silver_builder_box_shadow_atts() to its shortcode attributes.
 *
 * Theme nhỏ / vừa / lớn / glow: the shadow variables of the theme (with the
 * Modern UI values when it is off). Levels 1-5: the shadows of the old Depth
 * option (.box-shadow-N).
 */
return ( static function () {
// Shadows of the theme (--sv-shadow-sm / --sv-shadow / --sv-shadow-lg of
// silver-modern.css, --sv-glow of silver-vivid.css): first, the old levels after.
$theme  = array(
	'sm'   => __( 'Theme nhỏ', 'silver' ),
	'md'   => __( 'Theme vừa', 'silver' ),
	'lg'   => __( 'Theme lớn', 'silver' ),
	'glow' => __( 'Theme vừa + glow', 'silver' ),
);
$levels = array(
	'1' => __( 'Level 1', 'silver' ),
	'2' => __( 'Level 2', 'silver' ),
	'3' => __( 'Level 3', 'silver' ),
	'4' => __( 'Level 4', 'silver' ),
	'5' => __( 'Level 5', 'silver' ),
);

return array(
	'type'    => 'group',
	'heading' => __( 'Box Shadow', 'silver' ),
	'options' => array(
		'shadow'        => array(
			'type'       => 'select',
			'heading'    => __( 'Shadow', 'silver' ),
			'default'    => '',
			'description' => __( '—: theo theme (Depth, CSS sẵn có). None: bỏ bóng (box-shadow: none).', 'silver' ),
			'options'    => array( '' => '—', 'none' => __( 'None', 'silver' ) ) + $theme + $levels + array( 'custom' => __( 'Custom', 'silver' ) ),
		),
		'shadow_x'      => array(
			'type'       => 'slider',
			'heading'    => __( 'Horizontal', 'silver' ),
			'conditions' => 'shadow === "custom"',
			'unit'       => 'px',
			'default'    => 0,
			'min'        => -100,
			'max'        => 100,
			'step'       => 1,
		),
		'shadow_y'      => array(
			'type'       => 'slider',
			'heading'    => __( 'Vertical', 'silver' ),
			'conditions' => 'shadow === "custom"',
			'unit'       => 'px',
			'default'    => 8,
			'min'        => -100,
			'max'        => 100,
			'step'       => 1,
		),
		'shadow_blur'   => array(
			'type'       => 'slider',
			'heading'    => __( 'Blur', 'silver' ),
			'conditions' => 'shadow === "custom"',
			'unit'       => 'px',
			'default'    => 24,
			'min'        => 0,
			'max'        => 200,
			'step'       => 1,
		),
		'shadow_spread' => array(
			'type'       => 'slider',
			'heading'    => __( 'Spread', 'silver' ),
			'conditions' => 'shadow === "custom"',
			'unit'       => 'px',
			'default'    => 0,
			'min'        => -100,
			'max'        => 100,
			'step'       => 1,
		),
		'shadow_color'  => array(
			'type'       => 'colorpicker',
			'heading'    => __( 'Color', 'silver' ),
			'conditions' => 'shadow === "custom"',
			'alpha'      => true,
			'format'     => 'rgb',
			'position'   => 'bottom right',
			'default'    => 'rgba(0,0,0,0.15)',
		),
		'shadow_inset'  => array(
			'type'       => 'checkbox',
			'heading'    => __( 'Inset', 'silver' ),
			'conditions' => 'shadow === "custom"',
			'default'    => 'false',
		),
		'shadow_hover'  => array(
			'type'        => 'select',
			'heading'     => __( 'Hover', 'silver' ),
			'description' => __( 'Bóng khi rê chuột. —: giữ như trên.', 'silver' ),
			'default'     => '',
			'options'     => array( '' => '—', 'none' => __( 'None', 'silver' ) ) + $theme + $levels + array( 'custom' => __( 'Custom', 'silver' ) ),
		),
		'shadow_hover_x'      => array(
			'type'       => 'slider',
			'heading'    => __( 'Hover horizontal', 'silver' ),
			'conditions' => 'shadow_hover === "custom"',
			'unit'       => 'px',
			'default'    => 0,
			'min'        => -100,
			'max'        => 100,
			'step'       => 1,
		),
		'shadow_hover_y'      => array(
			'type'       => 'slider',
			'heading'    => __( 'Hover vertical', 'silver' ),
			'conditions' => 'shadow_hover === "custom"',
			'unit'       => 'px',
			'default'    => 14,
			'min'        => -100,
			'max'        => 100,
			'step'       => 1,
		),
		'shadow_hover_blur'   => array(
			'type'       => 'slider',
			'heading'    => __( 'Hover blur', 'silver' ),
			'conditions' => 'shadow_hover === "custom"',
			'unit'       => 'px',
			'default'    => 28,
			'min'        => 0,
			'max'        => 200,
			'step'       => 1,
		),
		'shadow_hover_spread' => array(
			'type'       => 'slider',
			'heading'    => __( 'Hover spread', 'silver' ),
			'conditions' => 'shadow_hover === "custom"',
			'unit'       => 'px',
			'default'    => 0,
			'min'        => -100,
			'max'        => 100,
			'step'       => 1,
		),
		'shadow_hover_color'  => array(
			'type'       => 'colorpicker',
			'heading'    => __( 'Hover color', 'silver' ),
			'conditions' => 'shadow_hover === "custom"',
			'alpha'      => true,
			'format'     => 'rgb',
			'position'   => 'bottom right',
			'default'    => 'rgba(0,0,0,0.2)',
		),
		'shadow_hover_inset'  => array(
			'type'       => 'checkbox',
			'heading'    => __( 'Hover inset', 'silver' ),
			'conditions' => 'shadow_hover === "custom"',
			'default'    => 'false',
		),
		// Content past the edges of the same part (cut by rounded corners with
		// Hidden / Clip). The element's own shadow is never cut. Per screen
		// (mobile-first: box_overflow, __md, __ml, __lg).
		'box_overflow'  => array(
			'type'        => 'radio-buttons',
			'heading'     => __( 'Overflow', 'silver' ),
			'responsive'  => true,
			'description' => __( 'Phần nội dung tràn ra ngoài. Hidden / Clip: cắt theo khung và góc bo (bóng của chính phần tử không bị cắt). Trống: theo theme.', 'silver' ),
			'full_width'  => true,
			'default'     => '',
			'options'     => array(
				''        => array( 'title' => '—' ),
				'visible' => array( 'title' => 'Visible' ),
				'hidden'  => array( 'title' => 'Hidden' ),
				'clip'    => array( 'title' => 'Clip' ),
				'auto'    => array( 'title' => 'Auto' ),
			),
		),
	),
);
} )();
