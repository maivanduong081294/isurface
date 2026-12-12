<?php
/**
 * Groups shared by the Accordion (every panel) and the Accordion Panel (this
 * panel only): Biểu tượng, Item, Màu khi đóng, Màu khi mở. Printed by
 * silver_accordion_style() (inc/shortcodes/accordion.php).
 *
 * @return callable( bool $item ): array Groups by key. $item: the fields of
 *                  one panel (empty = the Accordion's value; the frame of the
 *                  panel is its own Viền & bo góc / Màu nền group).
 */
return static function ( $item = false ) {
	$groups = array(
			// Icons of every panel (inc/shortcodes/accordion.php): the toggle icon
			// of a closed panel (expand) and of an open one (collapse), and one
			// icon before the heading of each panel. Their colors: groups below.
			'icon_options'   => array(
				'type'    => 'group',
				'heading' => __( 'Biểu tượng', 'silver' ),
				'options' => array(
					'toggle_icon'        => array(
						'type'        => 'icon',
						'heading'     => __( 'Icon mở rộng (expand)', 'silver' ),
						'description' => __( 'Hiện khi panel đang đóng. Trống: mũi tên của theme.', 'silver' ),
					),
					'toggle_icon_active' => array(
						'type'        => 'icon',
						'heading'     => __( 'Icon thu gọn (collapse)', 'silver' ),
						'description' => __( 'Hiện khi panel đang mở. Trống: xoay icon mở rộng.', 'silver' ),
					),
					'toggle_position'    => array(
						'type'        => 'radio-buttons',
						'heading'     => __( 'Vị trí icon mở rộng / thu gọn', 'silver' ),
						'description' => __( 'Trống: theo theme.', 'silver' ),
						'default'     => '',
						'options'     => array(
							''      => array( 'title' => __( 'Mặc định', 'silver' ) ),
							'left'  => array( 'title' => __( 'Trái', 'silver' ) ),
							'right' => array( 'title' => __( 'Phải', 'silver' ) ),
						),
					),
					'toggle_size'        => array(
						'type'        => 'textfield',
						'heading'     => __( 'Cỡ icon mở rộng / thu gọn', 'silver' ),
						'responsive'  => true,
						'default'     => '',
						'placeholder' => '16px, 1.2em',
					),
					'toggle_box'         => array(
						'type'        => 'textfield',
						'heading'     => __( 'Kích thước nền icon', 'silver' ),
						'description' => __( 'Ô tròn sau icon (màu: Nền icon ở Màu khi đóng / mở). Trống: theo theme.', 'silver' ),
						'responsive'  => true,
						'default'     => '',
						'placeholder' => '32px',
					),
					'toggle_radius' => array(
						'type'        => 'margins',
						'heading'     => __( 'Bo góc nền icon', 'silver' ),
						'full_width'  => true,
						'responsive'  => true,
						'default'     => '',
						'unit'        => 'px',
						'min'         => 0,
						'max'         => 100,
						'step'        => 1,
						'allow_empty' => true,
						'description' => __( 'Trên trái · Trên phải · Dưới phải · Dưới trái. Trống: tròn (khi có nền icon).', 'silver' ),
					),
					'title_icon'         => array(
						'type'        => 'icon',
						'heading'     => __( 'Icon tiêu đề', 'silver' ),
						'description' => __( 'Icon chung, đặt trước tiêu đề của mọi panel.', 'silver' ),
					),
					'title_icon_gap'     => array(
						'type'        => 'textfield',
						'heading'     => __( 'Khoảng cách icon & tiêu đề', 'silver' ),
						'responsive'  => true,
						'default'     => '',
						'placeholder' => '0.5em',
						'conditions'  => 'title_icon',
					),
					'title_icon_size'    => array(
						'type'        => 'textfield',
						'heading'     => __( 'Cỡ icon tiêu đề', 'silver' ),
						'description' => __( 'Trống: theo cỡ chữ tiêu đề.', 'silver' ),
						'responsive'  => true,
						'default'     => '',
						'placeholder' => '16px, 1.2em',
						'conditions'  => 'title_icon',
					),
					'title_icon_box'     => array(
						'type'        => 'textfield',
						'heading'     => __( 'Kích thước nền icon tiêu đề', 'silver' ),
						'description' => __( 'Ô tròn sau icon (màu: Nền icon tiêu đề ở Màu khi đóng / mở). Trống: không có.', 'silver' ),
						'responsive'  => true,
						'default'     => '',
						'placeholder' => '32px',
						'conditions'  => 'title_icon',
					),
					'title_icon_radius' => array(
						'type'        => 'margins',
						'heading'     => __( 'Bo góc nền icon tiêu đề', 'silver' ),
						'full_width'  => true,
						'responsive'  => true,
						'default'     => '',
						'unit'        => 'px',
						'min'         => 0,
						'max'         => 100,
						'step'        => 1,
						'allow_empty' => true,
						'description' => __( 'Trên trái · Trên phải · Dưới phải · Dưới trái. Trống: tròn (khi có nền icon).', 'silver' ),
						'conditions'  => 'title_icon',
					),
				),
			),
			// Every panel at once (a panel can still set its own Viền & bo góc / Màu nền).
			'item_options'   => array(
				'type'       => 'group',
				'heading'    => __( 'Item', 'silver' ),
				'silver_tab' => 'style',
				'options'    => array(
					'item_gap'          => array(
						'type'        => 'textfield',
						'heading'     => __( 'Khoảng cách giữa item', 'silver' ),
						'responsive'  => true,
						'default'     => '',
						'placeholder' => '12px',
					),
					'item_border'       => array(
						'type'        => 'margins',
						'heading'     => __( 'Độ dày viền', 'silver' ),
						'full_width'  => true,
						'responsive'  => true,
						'default'     => '',
						'unit'        => 'px',
						'min'         => 0,
						'max'         => 50,
						'step'        => 1,
						'allow_empty' => true,
						'description' => __( 'Trên · Phải · Dưới · Trái. Ô trống: theo theme.', 'silver' ),
					),
					'item_border_style' => array(
						'type'       => 'select',
						'heading'    => __( 'Kiểu viền', 'silver' ),
						'responsive' => true,
						'default'    => '',
						'options'    => array(
							''       => __( 'Mặc định (liền)', 'silver' ),
							'solid'  => __( 'Liền', 'silver' ),
							'dashed' => __( 'Gạch', 'silver' ),
							'dotted' => __( 'Chấm', 'silver' ),
							'double' => __( 'Đôi', 'silver' ),
							'none'   => __( 'Không viền', 'silver' ),
						),
					),
					'item_radius'       => array(
						'type'        => 'margins',
						'heading'     => __( 'Bo góc', 'silver' ),
						'full_width'  => true,
						'responsive'  => true,
						'default'     => '',
						'unit'        => 'px',
						'min'         => 0,
						'max'         => 500,
						'step'        => 1,
						'allow_empty' => true,
						'description' => __( 'Trên trái · Trên phải · Dưới phải · Dưới trái. Ô trống: theo theme.', 'silver' ),
					),
					'title_padding' => array(
						'type'        => 'margins',
						'heading'     => __( 'Lề trong tiêu đề (padding)', 'silver' ),
						'full_width'  => true,
						'responsive'  => true,
						'default'     => '',
						'unit'        => 'px',
						'min'         => 0,
						'max'         => 200,
						'step'        => 1,
						'allow_empty' => true,
						'description' => __( 'Trên · Phải · Dưới · Trái. Ô trống: theo theme.', 'silver' ),
					),
					'content_padding' => array(
						'type'        => 'margins',
						'heading'     => __( 'Lề trong nội dung (padding)', 'silver' ),
						'full_width'  => true,
						'responsive'  => true,
						'default'     => '',
						'unit'        => 'px',
						'min'         => 0,
						'max'         => 200,
						'step'        => 1,
						'allow_empty' => true,
						'description' => __( 'Trên · Phải · Dưới · Trái. Ô trống: theo theme.', 'silver' ),
					),
					'item_divider'       => array(
						'type'        => 'checkbox',
						'heading'     => __( 'Đường phân cách khi mở', 'silver' ),
						'description' => __( 'Kẻ một đường giữa tiêu đề và nội dung của item đang mở.', 'silver' ),
						'default'     => 'false',
					),
					'item_divider_color' => array(
						'type'       => 'colorpicker',
						'heading'    => __( 'Màu đường phân cách', 'silver' ),
						'conditions' => 'item_divider === "true"',
						'responsive' => true,
						'alpha'      => true,
						'format'     => 'rgb',
						'position'   => 'bottom right',
						'helpers'    => require dirname( __DIR__ ) . '/helpers/colors.php',
					),
				),
			),
			// Colors of a closed / open panel, side by side (tab Kiểu).
			'closed_options' => array(
				'type'       => 'group',
				'heading'    => __( 'Màu khi đóng', 'silver' ),
				'silver_tab' => 'style',
				'options'    => array(
					'title_color'      => silver_ux_builder_icon_color_option( __( 'Tiêu đề', 'silver' ), '' ),
					'toggle_color'     => silver_ux_builder_icon_color_option( __( 'Icon mở rộng', 'silver' ), '' ),
					'toggle_bg' => array(
						'type'       => 'colorpicker',
						'heading'    => __( 'Nền icon', 'silver' ),
						'responsive' => true,
						'alpha'      => true,
						'format'     => 'rgb',
						'position'   => 'bottom right',
						'helpers'    => require dirname( __DIR__ ) . '/helpers/colors.php',
					),
					'title_icon_color' => silver_ux_builder_icon_color_option( __( 'Icon tiêu đề', 'silver' ), 'title_icon' ),
					'title_icon_bg' => array(
						'type'       => 'colorpicker',
						'heading'    => __( 'Nền icon tiêu đề', 'silver' ),
						'conditions' => 'title_icon',
						'responsive' => true,
						'alpha'      => true,
						'format'     => 'rgb',
						'position'   => 'bottom right',
						'helpers'    => require dirname( __DIR__ ) . '/helpers/colors.php',
					),
					'item_bg'           => array(
						'type'       => 'colorpicker',
						'heading'    => __( 'Nền item', 'silver' ),
						'gradient'   => true,
						'responsive' => true,
						'alpha'      => true,
						'format'     => 'rgb',
						'position'   => 'bottom right',
						'helpers'    => require dirname( __DIR__ ) . '/helpers/colors.php',
					),
					'item_shadow' => array(
						'type'        => 'select',
						'heading'     => __( 'Bóng đổ item', 'silver' ),
						'description' => __( '—: theo theme.', 'silver' ),
						'default'     => '',
						'options'     => array(
							''     => '—',
							'none' => __( 'None', 'silver' ),
							'sm'   => __( 'Theme nhỏ', 'silver' ),
							'md'   => __( 'Theme vừa', 'silver' ),
							'lg'   => __( 'Theme lớn', 'silver' ),
							'glow' => __( 'Theme vừa + glow', 'silver' ),
							'1'    => __( 'Level 1', 'silver' ),
							'2'    => __( 'Level 2', 'silver' ),
							'3'    => __( 'Level 3', 'silver' ),
							'4'    => __( 'Level 4', 'silver' ),
							'5'    => __( 'Level 5', 'silver' ),
						),
					),
					'item_border_color' => array(
						'type'       => 'colorpicker',
						'heading'    => __( 'Viền item', 'silver' ),
						'responsive' => true,
						'alpha'      => true,
						'format'     => 'rgb',
						'position'   => 'bottom right',
						'helpers'    => require dirname( __DIR__ ) . '/helpers/colors.php',
					),
				),
			),
			'open_options'   => array(
				'type'       => 'group',
				'heading'    => __( 'Màu khi mở', 'silver' ),
				'silver_tab' => 'style',
				'options'    => array(
					'title_color_active'      => silver_ux_builder_icon_color_option( __( 'Tiêu đề', 'silver' ), '' ),
					'toggle_color_active'     => silver_ux_builder_icon_color_option( __( 'Icon thu gọn', 'silver' ), '' ),
					'toggle_bg_active' => array(
						'type'       => 'colorpicker',
						'heading'    => __( 'Nền icon', 'silver' ),
						'responsive' => true,
						'alpha'      => true,
						'format'     => 'rgb',
						'position'   => 'bottom right',
						'helpers'    => require dirname( __DIR__ ) . '/helpers/colors.php',
					),
					'title_icon_color_active' => silver_ux_builder_icon_color_option( __( 'Icon tiêu đề', 'silver' ), 'title_icon' ),
					'title_icon_bg_active' => array(
						'type'       => 'colorpicker',
						'heading'    => __( 'Nền icon tiêu đề', 'silver' ),
						'conditions' => 'title_icon',
						'responsive' => true,
						'alpha'      => true,
						'format'     => 'rgb',
						'position'   => 'bottom right',
						'helpers'    => require dirname( __DIR__ ) . '/helpers/colors.php',
					),
					'item_bg_active'           => array(
						'type'       => 'colorpicker',
						'heading'    => __( 'Nền item', 'silver' ),
						'gradient'   => true,
						'responsive' => true,
						'alpha'      => true,
						'format'     => 'rgb',
						'position'   => 'bottom right',
						'helpers'    => require dirname( __DIR__ ) . '/helpers/colors.php',
					),
					'item_shadow_active' => array(
						'type'        => 'select',
						'heading'     => __( 'Bóng đổ item', 'silver' ),
						'description' => __( '—: theo theme (bóng nhẹ khi mở).', 'silver' ),
						'default'     => '',
						'options'     => array(
							''     => '—',
							'none' => __( 'None', 'silver' ),
							'sm'   => __( 'Theme nhỏ', 'silver' ),
							'md'   => __( 'Theme vừa', 'silver' ),
							'lg'   => __( 'Theme lớn', 'silver' ),
							'glow' => __( 'Theme vừa + glow', 'silver' ),
							'1'    => __( 'Level 1', 'silver' ),
							'2'    => __( 'Level 2', 'silver' ),
							'3'    => __( 'Level 3', 'silver' ),
							'4'    => __( 'Level 4', 'silver' ),
							'5'    => __( 'Level 5', 'silver' ),
						),
					),
					'item_border_color_active' => array(
						'type'       => 'colorpicker',
						'heading'    => __( 'Viền item', 'silver' ),
						'responsive' => true,
						'alpha'      => true,
						'format'     => 'rgb',
						'position'   => 'bottom right',
						'helpers'    => require dirname( __DIR__ ) . '/helpers/colors.php',
					),
				),
			),
	);
	if ( ! $item ) {
		return $groups;
	}

	// One panel: the frame of every panel stays on the Accordion (the panel
	// has its own Viền & bo góc and Màu nền groups).
	unset(
		$groups['item_options']['options']['item_gap'],
		$groups['item_options']['options']['item_border'],
		$groups['item_options']['options']['item_border_style'],
		$groups['item_options']['options']['item_radius'],
		$groups['closed_options']['options']['item_bg'],
		$groups['closed_options']['options']['item_border_color']
	);
	// Line of this panel: as the Accordion, on or off.
	$groups['item_options']['options']['item_divider'] = array(
		'type'    => 'select',
		'heading' => __( 'Đường phân cách khi mở', 'silver' ),
		'default' => '',
		'options' => array(
			''      => __( 'Theo Accordion', 'silver' ),
			'true'  => __( 'Bật', 'silver' ),
			'false' => __( 'Tắt', 'silver' ),
		),
	);
	$groups['item_options']['options']['item_divider_color']['conditions'] = 'item_divider !== "false"';
	$groups['icon_options']['options']['title_icon']['description'] = __( 'Icon trước tiêu đề của item này.', 'silver' );
	foreach ( $groups as $key => $group ) {
		foreach ( $group['options'] as $name => $field ) {
			// The title icon may come from the Accordion: its fields always show.
			if ( isset( $field['conditions'] ) && 'title_icon' === $field['conditions'] ) {
				unset( $groups[ $key ]['options'][ $name ]['conditions'] );
			}
			if ( 'item_divider' !== $name ) {
				$groups[ $key ]['options'][ $name ]['description'] = __( 'Trống: theo Accordion.', 'silver' );
			}
		}
	}
	return $groups;
};
