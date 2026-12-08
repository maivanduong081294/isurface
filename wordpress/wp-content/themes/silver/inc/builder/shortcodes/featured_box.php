<?php

add_ux_builder_shortcode( 'featured_box',
	array(
		'type'      => 'container',
		'name'      => __( 'Icon Box' ),
		'category'  => __( 'Content' ),
		'thumbnail' => silver_ux_builder_thumbnail( 'icon_box' ),
		'wrap'      => false,
		'presets'   => array(
			array(
				'name'    => __( 'Default' ),
				'content' => '[featured_box]<h3>Lorem ipsum dolor sit amet</h3><p>Lorem ipsum dolor sit amet, consectetuer adipiscing elit, sed diam nonummy nibh euismod tincidunt ut laoreet dolore magna aliquam erat volutpat....</p>[/featured_box]',
			),
		),
		'options'   => array(
			'icon_type'   => array(
				'type'    => 'radio-buttons',
				'heading' => 'Icon Type',
				'default' => 'image',
				'options' => array(
					'image' => array( 'title' => 'Image', 'icon' => 'dashicons-format-image' ),
					'icon'  => array( 'title' => 'Icon', 'icon' => 'dashicons-star-filled' ),
				),
			),
			'img'         => array(
				'type'       => 'image',
				'heading'    => 'Icon',
				'value'      => '',
				'conditions' => 'icon_type !== "icon"',
			),
			'inline_svg'  => array(
				'type'       => 'checkbox',
				'heading'    => 'Inline SVG',
				'default'    => 'true',
				'conditions' => 'icon_type !== "icon"',
			),
			'icon'        => array(
				'type'       => 'icon',
				'heading'    => 'Icon',
				'default'    => '',
				'conditions' => 'icon_type === "icon"',
			),
			'img_width'   => array(
				'type'      => 'slider',
				'heading'   => 'Icon Width',
				'unit'      => 'px',
				'default'   => 60,
				'max'       => 600,
				'min'       => 0,
				'on_change' => array(
					'selector' => '.icon-box-img',
					'style'    => 'width: {{ value }}px',
				),
			),
			'pos'         => array(
				'type'      => 'select',
				'heading'   => 'Icon Position',
				'default'   => 'top',
				'options'   => array(
					'top'    => 'Top',
					'center' => 'Center',
					'left'   => 'Left',
					'left-center'  => 'Left Center',
					'right'  => 'Right',
					'right-center' => 'Right Center',
				),
			),
			'box_align' => array(
				'type'        => 'select',
				'heading'     => __( 'Box Alignment', 'silver' ),
				'description' => __( 'Center the whole icon and text group inside its column.', 'silver' ),
				'default'     => '',
				'options'     => array(
					''       => __( 'Default', 'silver' ),
					'center' => __( 'Center', 'silver' ),
				),
			),
			'icon_gap' => array(
				'type'        => 'textfield',
				'heading'     => __( 'Icon Gap', 'silver' ),
				'description' => __( 'Space between the icon and the text box. A number is in pixels.', 'silver' ),
				'default'     => '',
				'placeholder' => '1em',
			),
			'title'       => array(
				'type'      => 'textfield',
				'heading'   => 'Title',
				'value'     => '',
				'on_change' => array(
					'selector' => '.icon-box-title',
					'content'  => '{{ value }}',
				),
			),
			'title_color' => array(
				'type'      => 'colorpicker',
				'heading'   => __( 'Title Color', 'silver' ),
				'format'    => 'rgb',
				'position'  => 'bottom right',
				'helpers'   => require( __DIR__ . '/helpers/colors-text.php' ),
				'on_change' => array(
					'selector' => '.icon-box-title',
					'style'    => 'color: {{ value }}',
				),
			),
			// HTML tag of the title / small title: only the meaning changes
			// (SEO, screen readers), they keep the look of a h5 / h6.
			'title_tag'   => array(
				'type'    => 'select',
				'heading' => 'Title Tag',
				'default' => 'div',
				'options' => array(
					'div'  => 'div',
					'p'    => 'p',
					'span' => 'span',
					'h1'   => 'H1',
					'h2'   => 'H2',
					'h3'   => 'H3',
					'h4'   => 'H4',
					'h5'   => 'H5',
					'h6'   => 'H6',
				),
			),
			'title_small' => array(
				'type'      => 'textfield',
				'heading'   => 'Title Small',
				'value'     => '',
				'on_change' => array(
					'selector' => '.icon-box-title-small',
					'content'  => '{{ value }}',
				),
			),
			'title_small_color' => array(
				'type'      => 'colorpicker',
				'heading'   => __( 'Title Small Color', 'silver' ),
				'format'    => 'rgb',
				'position'  => 'bottom right',
				'helpers'   => require( __DIR__ . '/helpers/colors-text.php' ),
				'on_change' => array(
					'selector' => '.icon-box-title-small',
					'style'    => 'color: {{ value }}',
				),
			),
			'title_small_tag' => array(
				'type'    => 'select',
				'heading' => 'Title Small Tag',
				'default' => 'div',
				'options' => array(
					'div'  => 'div',
					'p'    => 'p',
					'span' => 'span',
					'h1'   => 'H1',
					'h2'   => 'H2',
					'h3'   => 'H3',
					'h4'   => 'H4',
					'h5'   => 'H5',
					'h6'   => 'H6',
				),
			),
			'tooltip'     => array(
				'type'    => 'textfield',
				'heading' => 'Tooltip',
				'value'   => '',
			),
			'font_size'   => array(
				'type'      => 'radio-buttons',
				'heading'   => __( 'Text Size' ),
				'default'   => 'medium',
				'options'   => require( __DIR__ . '/values/text-sizes.php' ),
				'on_change' => array(
					'recompile' => false,
					'class'     => 'is-{{ value }}',
				),
			),
			// Space between the elements of the text (title, paragraphs...):
			// their own bottom margins are removed (silver.css .icon-box-text).
			'text_gap'    => array(
				'type'    => 'slider',
				'heading' => __( 'Text Gap' ),
				'unit'    => 'px',
				'default' => 4,
				'max'     => 60,
				'min'     => 0,
			),
			'margin'      => array(
				'type'      => 'margins',
				'heading'   => __( 'Margin' ),
				'value'     => '',
				'default'   => '',
				'min'       => -100,
				'max'       => 100,
				'step'      => 1,
				'on_change' => array(
					'selector' => '.icon-box',
					'style'    => 'margin: {{ value }}',
				),
			),
			'icon_border' => array(
				'type'      => 'slider',
				'heading'   => 'Icon Border',
				'unit'      => 'px',
				'default'   => 0,
				'max'       => 10,
				'min'       => 0,
				'on_change' => array(
					'selector' => '.has-icon-bg .icon-inner',
					'style'    => 'border-width: {{ value }}px',
				),
			),
			// Rounded corners of the icon box (.icon-box-img): its background
			// and the image inside. 999 for a circle (a pill when not square).
			'icon_radius' => array(
				'type'      => 'slider',
				'heading'   => 'Icon Border Radius',
				'unit'      => 'px',
				'default'   => 0,
				'max'       => 999,
				'min'       => 0,
				'on_change' => array(
					'selector' => '.icon-box-img',
					'style'    => 'border-radius: {{ value }}px',
				),
			),
			'icon_color'  => array(
				'type'        => 'colorpicker',
				'heading'     => __( 'Icon Color' ),
				'description' => __( 'Works for font icons and simple SVG icons' ),
				'format'      => 'rgb',
				'position'    => 'bottom right',
				'helpers'     => require( __DIR__ . '/helpers/colors.php' ),
				'on_change'   => array(
					'selector' => '.icon-inner',
					'style'    => 'color: {{ value }}',
				),
			),
			// Background of the icon box (.icon-box-img), behind the icon.
			'icon_bg'     => array(
				'type'      => 'colorpicker',
				'heading'   => __( 'Icon Background' ),
				'format'    => 'rgb',
				'alpha'     => true,
				'position'  => 'bottom right',
				'helpers'   => require( __DIR__ . '/helpers/colors.php' ),
				'on_change' => array(
					'selector' => '.icon-box-img',
					'style'    => 'background-color: {{ value }}',
				),
			),
			// Space between the icon and the edge of its box: Icon Width stays
			// the size of the box, the icon shrinks.
			'icon_padding' => array(
				'type'    => 'slider',
				'heading' => __( 'Icon Padding' ),
				'unit'    => 'px',
				'default' => 0,
				'max'     => 100,
				'min'     => 0,
			),
			// Shape of the icon box. Original: the height of the image (or of
			// the font icon); a ratio: the image is fitted inside it, whole.
			'icon_ratio'  => array(
				'type'    => 'select',
				'heading' => __( 'Icon Ratio' ),
				'default' => '',
				'options' => array(
					''     => 'Original',
					'1-1'  => '1:1 (Square)',
					'4-3'  => '4:3',
					'3-2'  => '3:2',
					'16-9' => '16:9',
					'3-4'  => '3:4',
					'2-3'  => '2:3',
				),
			),
			// The whole box (.icon-box): background, padding, border and
			// rounded corners, per screen. Empty fields print no CSS; a border without
			// a color takes the theme control border (stylesheet).
			'box_options' => array(
				'type'    => 'group',
				'heading' => __( 'Box', 'silver' ),
				'options' => array(
					'box_bg'           => array(
						'type'       => 'colorpicker',
						'heading'    => __( 'Box background', 'silver' ),
						'responsive' => true,
						'alpha'      => true,
						'format'     => 'rgb',
						'position'   => 'bottom right',
						'helpers'    => require( __DIR__ . '/helpers/colors.php' ),
					),
					// Space between the edge of the box and its icon / text.
					'box_padding'      => array(
						'type'       => 'margins',
						'heading'    => __( 'Box padding', 'silver' ),
						'full_width' => true,
						'responsive' => true,
						'min'        => 0,
						'max'        => 200,
						'step'       => 1,
					),
					'box_border'       => array(
						'type'       => 'margins',
						'heading'    => __( 'Box border width', 'silver' ),
						'full_width' => true,
						'responsive' => true,
						'min'        => 0,
						'max'        => 50,
						'step'       => 1,
					),
					'box_border_style' => array(
						'type'       => 'radio-buttons',
						'heading'    => __( 'Box border style', 'silver' ),
						'full_width' => true,
						'responsive' => true,
						'conditions' => 'box_border',
						'default'    => 'solid',
						'options'    => array(
							'solid'  => array( 'title' => 'Solid' ),
							'dashed' => array( 'title' => 'Dashed' ),
							'dotted' => array( 'title' => 'Dotted' ),
							'double' => array( 'title' => 'Double' ),
						),
					),
					'box_border_color' => array(
						'type'       => 'colorpicker',
						'heading'    => __( 'Box border color', 'silver' ),
						'conditions' => 'box_border',
						'responsive' => true,
						'alpha'      => true,
						'format'     => 'rgb',
						'position'   => 'bottom right',
						'helpers'    => require( __DIR__ . '/helpers/colors.php' ),
					),
					// Like Icon Border Radius: px, 999 for a pill.
					'box_radius'       => array(
						'type'       => 'slider',
						'heading'    => __( 'Box border radius', 'silver' ),
						'responsive' => true,
						'unit'       => 'px',
						'default'    => 0,
						'min'        => 0,
						'max'        => 999,
						'step'       => 1,
					),
				),
			),
			'link_group'  => require( __DIR__ . '/commons/links.php' ),
			'font_options' => silver_ux_builder_font_size_group( 'featured_box' ),
			'advanced_options' => require( __DIR__ . '/commons/advanced.php'),
		),
	)
);
