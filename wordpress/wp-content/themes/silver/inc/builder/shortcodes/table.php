<?php
/**
 * Table element: Table > Section (thead / tbody / tfoot) > Row > Cell.
 * Rendered by inc/shortcodes/table.php.
 *
 * Panel: the loose layout options go to Bố cục (tab Nội dung) by the map
 * below; the groups with "silver_tab" keep that tab (silver_builder_option_tabs()).
 *
 * Editor templates (templates/table*.html) use divs with table display: the
 * builder compiles them from a string, and the HTML parser moves a content
 * tag out of table / tbody / tr. Never write the content tag in an HTML
 * comment of a template: the builder binds the first one it finds, before
 * comments are stripped.
 */

add_filter( 'silver_builder_option_layout_map', static function ( $map ) {
	$map['ux_table'] = array(
		'layout' => array( 'margin', 'min_width', 'table_layout', 'cell_padding', 'text_align', 'vertical_align' ),
	);
	return $map;
} );

// Định vị / Biến đổi mean nothing on thead, tr, td: not added to the parts.
add_filter( 'silver_builder_default_groups', static function ( $groups ) {
	if ( isset( $groups['position']['build'] ) ) {
		$build = $groups['position']['build'];
		$groups['position']['build'] = static function ( $tag ) use ( $build ) {
			return in_array( $tag, array( 'ux_table_section', 'ux_table_row', 'ux_table_cell' ), true ) ? array() : call_user_func( $build, $tag );
		};
	}
	return $groups;
} );

add_ux_builder_shortcode( 'ux_table', array(
	'type'      => 'container',
	'name'      => __( 'Table', 'silver' ),
	'category'  => __( 'Content', 'silver' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'text' ),
	'template'  => silver_ux_builder_template( 'table.html' ),
	'allow'     => array( 'ux_table_section' ),
	'wrap'      => false,
	'presets'   => array(
		array(
			'name'    => __( 'Body only', 'silver' ),
			'content' => '[ux_table][ux_table_section type="tbody"][ux_table_row][ux_table_cell][text]Cell 1[/text][/ux_table_cell][ux_table_cell][text]Cell 2[/text][/ux_table_cell][/ux_table_row][/ux_table_section][/ux_table]',
		),
		array(
			'name'    => __( 'Header and body', 'silver' ),
			'content' => '[ux_table][ux_table_section type="thead"][ux_table_row][ux_table_cell tag="th"][text]Heading 1[/text][/ux_table_cell][ux_table_cell tag="th"][text]Heading 2[/text][/ux_table_cell][/ux_table_row][/ux_table_section][ux_table_section type="tbody"][ux_table_row][ux_table_cell][text]Cell 1[/text][/ux_table_cell][ux_table_cell][text]Cell 2[/text][/ux_table_cell][/ux_table_row][/ux_table_section][/ux_table]',
		),
		array(
			'name'    => __( 'Header, body and footer', 'silver' ),
			'content' => '[ux_table][ux_table_section type="thead"][ux_table_row][ux_table_cell tag="th"][text]Heading 1[/text][/ux_table_cell][ux_table_cell tag="th"][text]Heading 2[/text][/ux_table_cell][/ux_table_row][/ux_table_section][ux_table_section type="tbody"][ux_table_row][ux_table_cell][text]Cell 1[/text][/ux_table_cell][ux_table_cell][text]Cell 2[/text][/ux_table_cell][/ux_table_row][/ux_table_section][ux_table_section type="tfoot"][ux_table_row][ux_table_cell][text]Footer 1[/text][/ux_table_cell][ux_table_cell][text]Footer 2[/text][/ux_table_cell][/ux_table_row][/ux_table_section][/ux_table]',
		),
	),
	'options' => array(
		// Bố cục (silver_builder_option_layout_map(), filter below).
		'margin' => array(
			'type'       => 'margins',
			'heading'    => __( 'Margin', 'silver' ),
			'full_width' => true,
			'responsive' => true,
			'min'        => -500,
			'max'        => 500,
			'step'       => 1,
		),
		'min_width' => array(
			'type'        => 'slider',
			'heading'     => __( 'Min width', 'silver' ),
			'description' => __( 'Bảng hẹp hơn giá trị này sẽ cuộn ngang thay vì bóp cột. 0: tắt.', 'silver' ),
			'responsive'  => true,
			'unit'        => 'px',
			'min'         => 0,
			'max'         => 1600,
			'step'        => 10,
			'default'     => 0,
		),
		'table_layout' => array(
			'type'        => 'radio-buttons',
			'heading'     => __( 'Column width', 'silver' ),
			'description' => __( 'Fixed: các cột chia đều, trừ ô đã đặt Width.', 'silver' ),
			'default'     => '',
			'options'     => array(
				''      => array( 'title' => 'Auto' ),
				'fixed' => array( 'title' => 'Fixed' ),
			),
		),
		'cell_padding' => array(
			'type'        => 'margins',
			'heading'     => __( 'Padding', 'silver' ),
			'description' => __( 'Trống: theo theme (0.5em, ô đầu/cuối hàng không có padding ngang).', 'silver' ),
			'full_width'  => true,
			'responsive'  => true,
			'min'         => 0,
			'max'         => 100,
			'step'        => 1,
		),
		'text_align' => array(
			'type'       => 'radio-buttons',
			'heading'    => __( 'Text align', 'silver' ),
			'responsive' => true,
			'default'    => '',
			'options'    => array(
				''       => array( 'title' => 'None', 'icon' => 'dashicons-no-alt' ),
				'left'   => array( 'title' => 'Left', 'icon' => 'dashicons-editor-alignleft' ),
				'center' => array( 'title' => 'Center', 'icon' => 'dashicons-editor-aligncenter' ),
				'right'  => array( 'title' => 'Right', 'icon' => 'dashicons-editor-alignright' ),
			),
		),
		'vertical_align' => array(
			'type'    => 'radio-buttons',
			'heading' => __( 'Vertical align', 'silver' ),
			'default' => '',
			'options' => array(
				''       => array( 'title' => 'None' ),
				'top'    => array( 'title' => 'Top' ),
				'middle' => array( 'title' => 'Middle' ),
				'bottom' => array( 'title' => 'Bottom' ),
			),
		),
		'table_color_options' => array(
			'type'       => 'group',
			'heading'    => __( 'Màu nền & chữ', 'silver' ),
			'silver_tab' => 'style',
			'options'    => array(
				'background' => array(
					'type'       => 'colorpicker',
					'gradient' => true,
					'heading'    => __( 'Background', 'silver' ),
					'responsive' => true,
					'alpha'      => true,
					'format'     => 'rgb',
					'helpers'    => require __DIR__ . '/helpers/colors.php',
				),
				'text_color' => array(
					'type'     => 'colorpicker',
					'heading'  => __( 'Text color', 'silver' ),
					'format'   => 'rgb',
					'position' => 'bottom right',
					'helpers'  => require __DIR__ . '/helpers/colors-text.php',
				),
			),
		),
		'table_header_options' => array(
			'type'       => 'group',
			'heading'    => __( 'Hàng tiêu đề', 'silver' ),
			'silver_tab' => 'style',
			'options' => array(
				'header_background' => array(
					'type'     => 'colorpicker',
					'gradient' => true,
					'heading'  => __( 'Background', 'silver' ),
					'alpha'    => true,
					'format'   => 'rgb',
					'position' => 'bottom right',
					'helpers'  => require __DIR__ . '/helpers/colors.php',
				),
				'header_color' => array(
					'type'     => 'colorpicker',
					'heading'  => __( 'Text color', 'silver' ),
					'format'   => 'rgb',
					'position' => 'bottom right',
					'helpers'  => require __DIR__ . '/helpers/colors-text.php',
				),
			),
		),
		'table_row_options' => array(
			'type'       => 'group',
			'heading'    => __( 'Hàng', 'silver' ),
			'silver_tab' => 'style',
			'options' => array(
				'striped' => array(
					'type'    => 'checkbox',
					'heading' => __( 'Striped', 'silver' ),
					'default' => 'false',
				),
				'stripe_color' => array(
					'type'       => 'colorpicker',
					'heading'    => __( 'Stripe color', 'silver' ),
					'conditions' => 'striped === "true"',
					'alpha'      => true,
					'format'     => 'rgb',
					'position'   => 'bottom right',
					'default'    => 'rgba(0,0,0,0.03)',
					'helpers'  => require __DIR__ . '/helpers/colors.php',
				),
				'hover_color' => array(
					'type'        => 'colorpicker',
					'heading'     => __( 'Hover color', 'silver' ),
					'description' => __( 'Nền hàng khi rê chuột (thân bảng). Trống: tắt.', 'silver' ),
					'alpha'       => true,
					'format'      => 'rgb',
					'position'    => 'bottom right',
					'helpers'  => require __DIR__ . '/helpers/colors.php',
				),
			),
		),
		'table_border_options' => array(
			'type'       => 'group',
			'heading'    => __( 'Viền & đường kẻ', 'silver' ),
			'silver_tab' => 'style',
			'options' => array(
				'border_width' => array(
					'type'       => 'slider',
					'heading'    => __( 'Outer width', 'silver' ),
					'responsive' => true,
					'unit'       => 'px',
					'min'        => 0,
					'max'        => 12,
					'step'       => 1,
					'default'    => 0,
				),
				'border_style' => array(
					'type'       => 'select',
					'heading'    => __( 'Outer style', 'silver' ),
					'conditions' => 'border_width && border_width != "0"',
					'default'    => 'solid',
					'options'    => array( 'solid' => 'Solid', 'dashed' => 'Dashed', 'dotted' => 'Dotted', 'double' => 'Double' ),
				),
				'border_color' => array(
					'type'       => 'colorpicker',
					'heading'    => __( 'Outer color', 'silver' ),
					'conditions' => 'border_width && border_width != "0"',
					'alpha'      => true,
					'format'     => 'rgb',
					'position'   => 'bottom right',
					'helpers'  => require __DIR__ . '/helpers/colors.php',
				),
				'radius' => array(
					'type'       => 'slider',
					'heading'    => __( 'Radius', 'silver' ),
					'responsive' => true,
					'unit'       => 'px',
					'min'        => 0,
					'max'        => 100,
					'step'       => 1,
					'default'    => 0,
				),
				'grid_lines' => array(
					'type'    => 'select',
					'heading' => __( 'Cell lines', 'silver' ),
					'default' => '',
					'options' => array(
						''           => __( 'Theme (dòng ngang)', 'silver' ),
						'horizontal' => __( 'Horizontal', 'silver' ),
						'all'        => __( 'All (lưới)', 'silver' ),
						'none'       => __( 'None', 'silver' ),
					),
				),
				'line_color' => array(
					'type'        => 'colorpicker',
					'heading'     => __( 'Line color', 'silver' ),
					'description' => __( 'Trống: dùng Outer color.', 'silver' ),
					'conditions'  => 'grid_lines !== "none"',
					'alpha'       => true,
					'format'      => 'rgb',
					'position'    => 'bottom right',
					'helpers'  => require __DIR__ . '/helpers/colors.php',
				),
			),
		),
		'shadow_options'   => require __DIR__ . '/commons/box-shadow.php',
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );

add_ux_builder_shortcode( 'ux_table_section', array(
	'type'     => 'container',
	'name'     => __( 'Table Section', 'silver' ),
	'template' => silver_ux_builder_template( 'table_section.html' ),
	'require'  => array( 'ux_table' ),
	'allow'    => array( 'ux_table_row' ),
	'hidden'   => true,
	'wrap'     => false,
	'options'  => array(
		'type' => array(
			'type'    => 'select',
			'heading' => __( 'Section', 'silver' ),
			'default' => 'tbody',
			'options' => array( 'thead' => 'thead', 'tbody' => 'tbody', 'tfoot' => 'tfoot' ),
		),
	),
) );

$silver_table_class = array(
	'type'    => 'group',
	'heading' => __( 'Advanced', 'silver' ),
	'options' => array(
		'class' => array(
			'type'    => 'textfield',
			'heading' => __( 'Class', 'silver' ),
			'default' => '',
		),
	),
);

$silver_table_colors = array(
	'background' => array(
		'type'     => 'colorpicker',
		'gradient' => true,
		'heading'  => __( 'Background', 'silver' ),
		'alpha'    => true,
		'format'   => 'rgb',
		'position' => 'bottom right',
		'default'  => '',
		'helpers'  => require __DIR__ . '/helpers/colors.php',
	),
	'text_color' => array(
		'type'     => 'colorpicker',
		'heading'  => __( 'Text color', 'silver' ),
		'format'   => 'rgb',
		'position' => 'bottom right',
		'default'  => '',
		'helpers'  => require __DIR__ . '/helpers/colors-text.php',
	),
);

add_ux_builder_shortcode( 'ux_table_row', array(
	'type'     => 'container',
	'name'     => __( 'Table Row', 'silver' ),
	'template' => silver_ux_builder_template( 'table_row.html' ),
	'require'  => array( 'ux_table_section' ),
	'allow'    => array( 'ux_table_cell' ),
	'hidden'   => true,
	'wrap'     => false,
	'options'  => array(
		'table_color_options' => array(
			'type'       => 'group',
			'heading'    => __( 'Màu nền & chữ', 'silver' ),
			'silver_tab' => 'style',
			'options'    => $silver_table_colors,
		),
		'advanced_options' => $silver_table_class,
	),
) );

add_ux_builder_shortcode( 'ux_table_cell', array(
	'type'     => 'container',
	'name'     => __( 'Table Cell', 'silver' ),
	'template' => silver_ux_builder_template( 'table_cell.html' ),
	'require'  => array( 'ux_table_row' ),
	'allow'    => array( 'text' ),
	'hidden'   => true,
	'wrap'     => false,
	'options'  => array(
		'table_cell_options' => array(
			'type'       => 'group',
			'heading'    => __( 'Ô', 'silver' ),
			'silver_tab' => 'content',
			'options' => array(
				'tag' => array(
					'type'    => 'select',
					'heading' => __( 'Cell type', 'silver' ),
					'default' => 'td',
					'options' => array( 'td' => 'td', 'th' => 'th' ),
				),
				'scope' => array(
					'type'       => 'select',
					'heading'    => __( 'Header scope', 'silver' ),
					'default'    => 'col',
					'conditions' => 'tag == "th"',
					'options'    => array( 'col' => 'Column', 'row' => 'Row' ),
				),
				'colspan' => array(
					'type'        => 'slider',
					'heading'     => __( 'Column span', 'silver' ),
					'description' => __( 'Chỉ hiển thị ngoài trang thật, editor không xem trước được.', 'silver' ),
					'min'         => 1,
					'max'         => 12,
					'step'        => 1,
					'default'     => 1,
				),
				'rowspan' => array(
					'type'    => 'slider',
					'heading' => __( 'Row span', 'silver' ),
					'min'     => 1,
					'max'     => 20,
					'step'    => 1,
					'default' => 1,
				),
				'width' => array(
					'type'        => 'textfield',
					'heading'     => __( 'Width', 'silver' ),
					'description' => __( 'Ví dụ: 30%, 200px. Trống: tự động.', 'silver' ),
					'placeholder' => 'auto',
					'default'     => '',
				),
			),
		),
		'table_color_options' => array(
			'type'       => 'group',
			'heading'    => __( 'Căn lề & màu', 'silver' ),
			'silver_tab' => 'style',
			'options'    => array(
				'text_align' => array(
					'type'    => 'radio-buttons',
					'heading' => __( 'Text align', 'silver' ),
					'default' => '',
					'options' => array(
						''       => array( 'title' => 'None', 'icon' => 'dashicons-no-alt' ),
						'left'   => array( 'title' => 'Left', 'icon' => 'dashicons-editor-alignleft' ),
						'center' => array( 'title' => 'Center', 'icon' => 'dashicons-editor-aligncenter' ),
						'right'  => array( 'title' => 'Right', 'icon' => 'dashicons-editor-alignright' ),
					),
				),
				'vertical_align' => array(
					'type'    => 'radio-buttons',
					'heading' => __( 'Vertical align', 'silver' ),
					'default' => '',
					'options' => array(
						''       => array( 'title' => 'None' ),
						'top'    => array( 'title' => 'Top' ),
						'middle' => array( 'title' => 'Middle' ),
						'bottom' => array( 'title' => 'Bottom' ),
					),
				),
			) + $silver_table_colors,
		),
		'advanced_options' => $silver_table_class,
	),
) );

unset( $silver_table_class, $silver_table_colors );
