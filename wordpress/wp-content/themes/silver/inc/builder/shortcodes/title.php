<?php



$title_text_colors              = require __DIR__ . '/helpers/colors-text.php';

$title_link_options            = require __DIR__ . '/commons/links.php';

$title_link_options['options'] = array_merge(

	array(

		'link_text' => array(

			'type'    => 'textfield',

			'heading' => 'Text',

			'default' => '',

		),

	),

	$title_link_options['options']

);



add_ux_builder_shortcode('title', array(

	'name'      => __('Title', 'ux-builder'),

	'category'  => __('Content'),

	'thumbnail' => silver_ux_builder_thumbnail('title'),

	// No client template: the preview is rendered by the shortcode itself, so

	// the dynamic title, the tag and the link always match the front end.

	'info'      => '{{ text }}',

	'wrap'      => false,

	'options' => array(

		'style'            => array(

			'type'    => 'select',

			'heading' => 'Style',

			// Not saved to the shortcode: must match the default in title_shortcode().

			'default' => 'simple',

			'options' => array(

				'simple'      => 'Simple',

				'normal'      => 'Normal',

				'center'      => 'Center',

				'bold'        => 'Left Bold',

				'bold-center' => 'Center Bold',

			),

		),

		// Simple only (the other styles lay the title out themselves). Inherit:
		// the text-align of the parent (Column > Text align, .text-center...).
		'text_align'       => array(
			'type'       => 'radio-buttons',
			'heading'    => __('Text align', 'silver'),
			'responsive' => true,
			'default'    => 'inherit',
			'conditions' => 'style === "simple"',
			'options'    => array(
				'inherit' => array(
					'title' => 'Inherit',
					'icon'  => 'dashicons-editor-justify',
				),
				'left'    => array(
					'title' => 'Left',
					'icon'  => 'dashicons-editor-alignleft',
				),
				'center'  => array(
					'title' => 'Center',
					'icon'  => 'dashicons-editor-aligncenter',
				),
				'right'   => array(
					'title' => 'Right',
					'icon'  => 'dashicons-editor-alignright',
				),
			),
		),

		// Only offered when the Link options point to a post, a term or an archive.

		'text_source'      => array(

			'type'       => 'select',

			'heading'    => 'Title source',

			'default'    => 'custom',

			'conditions' => 'link_type && link_type !== "custom"',

			'options'    => array(

				'custom' => 'Custom text',

				'link'   => 'Name of the linked item',

			),

		),

		'text'             => array(

			'type'       => 'textfield',

			'heading'    => 'Title',

			'default'    => 'Lorem ipsum dolor sit amet...',

			'auto_focus' => true,

			'conditions' => 'link_type === "custom" || text_source === "custom"',

		),

		'color'            => array(

			'type'       => 'colorpicker',

			'helpers'    => $title_text_colors,

			'heading'    => __('Text color', 'silver'),

			'responsive' => true,

			'alpha'      => true,

			'format'     => 'rgb',

			'position'   => 'bottom right',

		),

		'highlight_text'   => array(

			'type'    => 'textfield',

			'heading' => __('Highlighted text', 'silver'),

			'default' => '',

		),

		'highlight_color'  => array(

			'type'       => 'colorpicker',

			'helpers'    => $title_text_colors,

			'heading'    => __('Highlight color', 'silver'),

			'default'    => 'var(--fs-color-primary)',

			'conditions' => 'highlight_text != ""',

			'alpha'      => true,

			'format'     => 'rgb',

			'position'   => 'bottom right',

		),

		'tag_name'         => array(

			'type'    => 'select',

			'heading' => esc_html__('Tag', 'silver'),

			'default' => 'h2',

			'options' => array(

				'h1'  => esc_html__('Heading 1', 'silver'),

				'h2'  => esc_html__('Heading 2', 'silver'),

				'h3'  => esc_html__('Heading 3', 'silver'),

				'h4'  => esc_html__('Heading 4', 'silver'),

				'div' => esc_html__('Container', 'silver'),

				'p'   => esc_html__('Paragraph', 'silver'),

			),

		),

		'icon_options'     => array(
			'type'    => 'group',
			'heading' => __('Icon', 'silver'),
			'options' => array(
				'icon'      => array(
					'type'    => 'icon',
					'heading' => 'Icon',
				),
				'icon_pos'  => array(
					'type'       => 'select',
					'heading'    => __('Position', 'silver'),
					'default'    => '',
					'conditions' => 'icon',
					'options'    => array(
						''      => 'Left',
						'right' => 'Right',
					),
				),
				// Per screen: a number is px, or a unit / CSS value (1.2em, clamp()...).
				'icon_color' => silver_ux_builder_icon_color_option(),
				'icon_size' => array(
					'type'        => 'textfield',
					'heading'     => __('Size', 'silver'),
					'responsive'  => true,
					'default'     => '',
					'placeholder' => '1em, 20px',
					'conditions'  => 'icon',
				),
				// Space between the icon and the title text, per screen.
				'icon_gap'  => array(
					'type'        => 'textfield',
					'heading'     => __('Gap', 'silver'),
					'responsive'  => true,
					'default'     => '',
					'placeholder' => '0.5em',
					'conditions'  => 'icon',
				),
			),
		),

		'width'            => array(

			'type'    => 'scrubfield',

			'heading' => __('Width'),

			'responsive' => true,

			'default' => '',

			'min'     => 0,

			'max'     => 1200,

			'step'    => 5,

		),

		'margin_top'       => array(

			'type'        => 'scrubfield',

			'heading'     => __('Margin Top'),

			'default'     => '',

			'placeholder' => __('0px'),

			'min'         => -100,

			'max'         => 300,

			'step'        => 1,

		),

		'margin_bottom'    => array(

			'type'        => 'scrubfield',

			'heading'     => __('Margin Bottom'),

			'default'     => '',

			'placeholder' => __('0px'),

			'min'         => -100,

			'max'         => 300,

			'step'        => 1,

		),

		// Old size in % (one screen): only shown while a title still uses it.
		// Replaced by Font size → Font size tiêu đề (4 screens, clamp()...).
		'size'             => array(

			'type'    => 'slider',

			'heading' => __('Size (%) — cũ, dùng Font tiêu đề › Cỡ chữ', 'silver'),

			// Quoted: the condition parser prefixes bare numbers like option names.
			'conditions' => 'size != "100"',

			'default' => 100,

			'unit'    => '%',

			'min'     => 20,

			'max'     => 300,

			'step'    => 1,

		),

		'link_options'     => $title_link_options,

		'font_options' => silver_ux_builder_font_size_group( 'title' ),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',

	),

));
