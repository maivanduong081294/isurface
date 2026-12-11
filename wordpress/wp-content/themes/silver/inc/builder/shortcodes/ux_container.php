<?php

/** Registers the Container element in UX Builder. */

// Link group (includes the Label used as the link's aria-label).
$container_link_options = require __DIR__ . '/commons/links.php';

add_ux_builder_shortcode('ux_container', array(
	'type'      => 'container',
	'name'      => __('Container', 'silver'),
	'category'  => __('Layout', 'silver'),
	'thumbnail' => silver_ux_builder_thumbnail('ux_container'),
	// Admin label shown next to the name in the builder tree.
	'info'      => '{{ label }}',
	// Use server rendering so preview and frontend share responsive inheritance.
	'wrap'      => false,
	'nested'    => true,
	'presets'   => array(
		array(
			'name' => __('Default', 'silver'),
			'content' => '[ux_container][/ux_container]',
		),
	),
	'options'   => array(
		'label' => array(
			'full_width'  => true,
			'type'        => 'textfield',
			'heading'     => 'Label',
			'placeholder' => 'Enter admin label here..',
		),
		'width' => array(
			'type' => 'select',
			'heading' => __('Width', 'silver'),
			'responsive' => true,
			'default' => 'full-width',
			'options' => array('container' => 'Container', 'full-width' => 'Full width', 'custom' => 'Custom'),
		),
		// A bare number is interpreted as pixels.
		'custom_width' => array(
			'type' => 'textfield',
			'heading' => __('Custom width', 'silver'),
			'conditions' => 'width === "custom"',
			'responsive' => true,
			'default' => '',
			'placeholder' => 'min(55%, 600px)',
		),
		'custom_min_width' => array(
			'type' => 'textfield',
			'heading' => __('Min width', 'silver'),
			'description' => __('Use "none" to clear an inherited limit.', 'silver'),
			'conditions' => 'width === "custom"',
			'responsive' => true,
			'default' => '',
			'placeholder' => '320px',
		),
		'custom_max_width' => array(
			'type' => 'textfield',
			'heading' => __('Max width', 'silver'),
			'description' => __('Use "none" to clear an inherited limit.', 'silver'),
			'conditions' => 'width === "custom"',
			'responsive' => true,
			'default' => '',
			'placeholder' => '1200px',
		),
		'custom_width_align' => array(
			'type' => 'select',
			'heading' => __('Container alignment', 'silver'),
			'conditions' => 'width === "custom"',
			'responsive' => true,
			'default' => 'center',
			'options' => array(
				'left' => __('Left', 'silver'),
				'center' => __('Center', 'silver'),
				'right' => __('Right', 'silver'),
			),
		),
		// Layout of the content (the direct children of the container):
		// shortcodes/ux_container.php → silver_ux_container_layout_style().
		'layout_options' => array(
			'type' => 'group',
			'heading' => __('Layout', 'silver'),
			'options' => array(
				'layout' => array(
					'type' => 'radio-buttons',
					'heading' => __('Display', 'silver'),
					'full_width' => true,
					'responsive' => true,
					'default' => 'block',
					'options' => array(
						'block' => array('title' => 'Block'),
						'flex' => array('title' => 'Flex'),
						'grid' => array('title' => 'Grid'),
					),
				),
				'grid_columns' => array(
					'type' => 'textfield',
					'heading' => __('Columns', 'silver'),
					'placeholder' => '3 hoặc 1fr 2fr',
					'responsive' => true,
					'conditions' => 'layout === "grid"',
					'default' => '',
				),
				'grid_rows' => array(
					'type' => 'textfield',
					'heading' => __('Rows', 'silver'),
					'placeholder' => 'Trống = tự động',
					'responsive' => true,
					'conditions' => 'layout === "grid"',
					'default' => '',
				),
				// Spans of the direct children in order (any element), see
				// silver_ux_container_child_span_rules().
				'item_spans_mode' => array(
					'type' => 'radio-buttons',
					'heading' => __('Item spans', 'silver'),
					'conditions' => 'layout === "grid"',
					'default' => 'loop',
					'options' => array(
						'loop' => array('title' => 'Loop'),
						'number' => array('title' => 'Number'),
					),
				),
				'item_col_spans' => array(
					'type' => 'textfield',
					'heading' => __('Item column spans', 'silver'),
					'placeholder' => '1, 2, full',
					'responsive' => true,
					'conditions' => 'layout === "grid"',
					'default' => '',
				),
				'item_row_spans' => array(
					'type' => 'textfield',
					'heading' => __('Item row spans', 'silver'),
					'placeholder' => '2, 1',
					'responsive' => true,
					'conditions' => 'layout === "grid"',
					'default' => '',
				),
				'direction' => array(
					'type' => 'select',
					'heading' => __('Direction', 'silver'),
					'responsive' => true,
					'conditions' => 'layout === "flex"',
					'default' => 'row',
					'options' => array(
						'row' => 'Row',
						'column' => 'Column',
						'row-reverse' => 'Row reverse',
						'column-reverse' => 'Column reverse',
					),
				),
				'wrap' => array(
					'type' => 'radio-buttons',
					'heading' => __('Wrap', 'silver'),
					'responsive' => true,
					'conditions' => 'layout === "flex"',
					'default' => 'wrap',
					'options' => array(
						'wrap' => array('title' => 'Wrap'),
						'nowrap' => array('title' => 'No wrap'),
					),
				),
				// Items per line of a Flex row (silver_ux_container_layout_style()).
				'flex_columns' => array(
					'type' => 'select',
					'heading' => __('Columns', 'silver'),
					'description' => __('Auto: các item chia đều một hàng.', 'silver'),
					'responsive' => true,
					'conditions' => 'layout === "flex" && (direction === "row" || direction === "row-reverse")',
					'default' => '',
					// '' inherits the smaller screen; "auto" turns the columns off again.
					'options' => array('' => __('Mặc định', 'silver'), 'auto' => 'Auto') + array_combine(range(1, 12), range(1, 12)),
				),
				'justify' => array(
					'type' => 'select',
					'heading' => __('Justify', 'silver'),
					'responsive' => true,
					'default' => 'stretch',
					'options' => array(
						'stretch' => 'Stretch',
						'start' => 'Start',
						'center' => 'Center',
						'end' => 'End',
						'between' => 'Space between',
						'around' => 'Space around',
						'evenly' => 'Space evenly',
					),
				),
				'align' => array(
					'type' => 'select',
					'heading' => __('Align items', 'silver'),
					'responsive' => true,
					'default' => 'stretch',
					'options' => array(
						'stretch' => 'Stretch',
						'start' => 'Start',
						'center' => 'Center',
						'end' => 'End',
						'baseline' => 'Baseline',
					),
				),
				'gap_row' => array(
					'type' => 'css-value',
					'heading' => __('Row gap', 'silver'),
					'css_property' => 'row-gap',
					'placeholder' => 'px, rem...',
					// Click to use the theme gap (Theme Options).
					'presets' => array( array( 'value' => 'var(--fs-row-gap)', 'label' => __( 'Mặc định theme', 'silver' ) ) ),
					'responsive' => true,
					'conditions' => 'layout === "flex" || layout === "grid"',
					'default' => '',
				),
				'gap_column' => array(
					'type' => 'css-value',
					'heading' => __('Column gap', 'silver'),
					'css_property' => 'column-gap',
					'placeholder' => 'px, rem...',
					// Click to use the theme gap (Theme Options).
					'presets' => array( array( 'value' => 'var(--fs-column-gap)', 'label' => __( 'Mặc định theme', 'silver' ) ) ),
					'responsive' => true,
					'conditions' => 'layout === "flex" || layout === "grid"',
					'default' => '',
				),
				'column_divided' => array(
					'type' => 'radio-buttons',
					'heading' => __('Column Divided', 'silver'),
					'responsive' => true,
					'conditions' => 'layout === "flex" || layout === "grid"',
					'default' => 'false',
					'options' => array(
						'false' => array('title' => __('Off', 'silver')),
						'true' => array('title' => __('On', 'silver')),
					),
				),
				'row_divided' => array(
					'type' => 'radio-buttons',
					'heading' => __('Row Divided', 'silver'),
					'responsive' => true,
					'conditions' => 'layout === "flex" || layout === "grid"',
					'default' => 'false',
					'options' => array(
						'false' => array('title' => __('Off', 'silver')),
						'true' => array('title' => __('On', 'silver')),
					),
				),
			),
		),
		// This container as an item of a parent container set to Flex / Grid
		// (shortcodes/ux_container.php → silver_ux_container_responsive_style()).
		// Empty = nothing printed.
		'item_options' => array(
			'type' => 'group',
			'heading' => __('Item (trong Flex/Grid)', 'silver'),
			'options' => array(
				'item_col_span' => array(
					'type' => 'textfield',
					'heading' => __('Column span', 'silver'),
					'placeholder' => 'Grid: 2 hoặc full',
					'responsive' => true,
					'default' => '',
				),
				'item_row_span' => array(
					'type' => 'textfield',
					'heading' => __('Row span', 'silver'),
					'placeholder' => 'Grid: 2',
					'responsive' => true,
					'default' => '',
				),
				'item_width' => array(
					'type' => 'textfield',
					'heading' => __('Width', 'silver'),
					'placeholder' => 'Flex: 33.33, 300px, calc(50% - 10px)',
					'responsive' => true,
					'default' => '',
				),
				'item_order' => array(
					'type' => 'textfield',
					'heading' => __('Order', 'silver'),
					'placeholder' => '-1, 1, 2...',
					'responsive' => true,
					'default' => '',
				),
				'item_align' => array(
					'type' => 'select',
					'heading' => __('Align self', 'silver'),
					'responsive' => true,
					'default' => '',
					'options' => array(
						'' => 'Theo container cha',
						'stretch' => 'Stretch',
						'start' => 'Start',
						'center' => 'Center',
						'end' => 'End',
					),
				),
			),
		),
		'padding' => array(
			'type' => 'margins',
			'heading' => __('Padding', 'silver'),
			'full_width' => true,
			'responsive' => true,
			'min' => 0,
			'max' => 200,
			'step' => 1,
		),
		'margin' => array(
			'type' => 'margins',
			'heading' => __('Margin', 'silver'),
			'full_width' => true,
			'responsive' => true,
			'min' => -500,
			'max' => 500,
			'step' => 1,
		),
		// Border and rounded corners of the container, per screen. Empty
		// fields print no CSS; a border without a color takes the theme
		// control border (silver.css). The background follows the corners.
		'border_options' => array(
			'type' => 'group',
			'heading' => __('Border', 'silver'),
			'options' => array(
				'border' => array(
					'type' => 'margins',
					'heading' => __('Border width', 'silver'),
					'full_width' => true,
					'responsive' => true,
					'min' => 0,
					'max' => 50,
					'step' => 1,
				),
				'border_style' => array(
					'type' => 'radio-buttons',
					'heading' => __('Border style', 'silver'),
					'full_width' => true,
					'responsive' => true,
					'conditions' => 'border',
					'default' => 'solid',
					'options' => array(
						'solid' => array('title' => 'Solid'),
						'dashed' => array('title' => 'Dashed'),
						'dotted' => array('title' => 'Dotted'),
						'double' => array('title' => 'Double'),
					),
				),
				'border_color' => array(
					'type' => 'colorpicker',
					'heading' => __('Border color', 'silver'),
					'conditions' => 'border',
					'responsive' => true,
					'alpha' => true,
					'format' => 'rgb',
					'position' => 'bottom right',
					'helpers' => require __DIR__ . '/helpers/colors.php',
				),
				// Like the Icon Box: px, 999 for a pill.
				'radius' => array(
					'type' => 'slider',
					'heading' => __('Border radius', 'silver'),
					'responsive' => true,
					'unit' => 'px',
					'default' => 0,
					'min' => 0,
					'max' => 999,
					'step' => 1,
				),
				// Content cut at the corners (images, cards...). Off: a part
				// meant to stick out (badge, dropdown) stays visible.
				'radius_clip' => array(
					'type' => 'checkbox',
					'heading' => __('Clip content to the corners', 'silver'),
					'default' => 'false',
					'conditions' => 'radius',
				),
			),
		),
		// Shadow of the container (commons/box-shadow.php); it follows the Border radius.
		'shadow_options' => require __DIR__ . '/commons/box-shadow.php',
		'background_options' => array(
			'type' => 'group',
			'heading' => __('Background', 'silver'),
			'options' => array(
				'bg' => array(
					'type' => 'image',
					'heading' => __('Image', 'silver'),
					'responsive' => true,
					'thumb_size' => 'bg_size',
					'bg_position' => 'bg_pos',
				),
				// Hide the image on a screen: an empty image there means "inherit".
				'bg_visible' => array(
					'type' => 'radio-buttons',
					'heading' => __( 'Image visibility' ),
					'responsive' => true,
					'default' => 'show',
					'conditions' => 'bg',
					'options' => array(
						'show' => array( 'title' => 'Show' ),
						'hide' => array( 'title' => 'Hide' ),
					),
				),
				'bg_size' => array(
					'type' => 'select',
					'heading' => __('Size', 'silver'),
					'responsive' => true,
					'default' => 'large',
					'conditions' => 'bg',
					'options' => silver_ux_builder_image_sizes(),
				),
				'bg_pos' => array(
					'conditions' => 'bg',
					'type' => 'textfield',
					'heading' => __('Position', 'silver'),
					'responsive' => true,
				),
				'bg_color' => array(
					'type' => 'colorpicker',
					'gradient' => true,
					'heading' => __('Color', 'silver'),
					'responsive' => true,
					'format' => 'rgb',
					'position' => 'bottom right',
					'helpers' => require __DIR__ . '/helpers/colors.php',
				),
				'bg_overlay' => array(
					'type' => 'colorpicker',
					'gradient' => true,
					'heading' => __('Overlay', 'silver'),
					'responsive' => true,
					'alpha' => true,
					'format' => 'rgb',
					'position' => 'bottom right',
					'helpers' => require __DIR__ . '/helpers/colors-overlay.php',
				),
				'effect' => array(
					'type' => 'select',
					'heading' => __('Background effect', 'silver'),
					'default' => '',
					'options' => array(
						'' => 'None',
						'rain' => 'Rain',
						'sparkle' => 'Sparkle',
						'sliding-glass' => 'Sliding glass',
						'confetti' => 'Confetti',
						'snow' => 'Snow',
					),
				),
			),
		),
		'link_options' => $container_link_options,
		'font_options' => silver_ux_builder_font_size_group( 'ux_container' ),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
));
