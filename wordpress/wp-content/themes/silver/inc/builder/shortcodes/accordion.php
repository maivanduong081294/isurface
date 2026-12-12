<?php

add_ux_builder_shortcode( 'accordion', array(
	'type'      => 'container',
	'name'      => __( 'Accordion' ),
	'image'     => '',
	'category'  => __( 'Content' ),
	'template'  => silver_ux_builder_template( 'accordion.html' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'accordion' ),
	'info'      => '{{ title }}',
	'allow'     => array( 'accordion-item' ),
	'presets' => array(
		array(
			'name'    => __( 'Default' ),
			'content' => '
                [accordion]
                    [accordion-item title="Accordion Item 1 Title"][/accordion-item]
                    [accordion-item title="Accordion Item 2 Title"][/accordion-item]
                    [accordion-item title="Accordion Item 3 Title"][/accordion-item]
                [/accordion]
            ',
		),
	),
	'options' => array(
		'title'           => array(
			'type'       => 'textfield',
			'heading'    => __( 'Title' ),
			'default'    =>  '',
			'auto_focus' => true,
		),
		'auto_open'       => array(
			'type'    => 'radio-buttons',
			'heading' => __( 'Auto Open' ),
			'default' => '',
			'options' => array(
				''     => array( 'title' => 'Off' ),
				'true' => array( 'title' => 'On' ),
			),
		),
		'open_mode'       => array(
			'type'        => 'radio-buttons',
			'heading'     => __( 'Chế độ mở', 'silver' ),
			'description' => __( 'Một item: mở item này thì đóng item khác. Nhiều item: các item mở / đóng riêng.', 'silver' ),
			'default'     => '',
			'options'     => array(
				''         => array( 'title' => __( 'Một item', 'silver' ) ),
				'multiple' => array( 'title' => __( 'Nhiều item', 'silver' ) ),
			),
		),
	) + ( require __DIR__ . '/commons/accordion-panel.php' )( false ) + array(
		// Fonts of every panel; one panel can still set its own.
		'font_options'   => silver_ux_builder_font_size_group( 'accordion' ),
		'shadow_options' => require __DIR__ . '/commons/box-shadow.php',
		'class'           => array(
			'type'        => 'textfield',
			'heading'     => 'Custom Class',
			'full_width'  => true,
			'placeholder' => 'class-name',
			'default'     => '',
		),
		'structured_data' => array(
			'type'    => 'group',
			'heading' => __( 'Structured data' ),
			'options' => array(
				'faq_schema' => array(
					'type'    => 'radio-buttons',
					'heading' => __( 'FAQ Schema' ),
					'default' => '',
					'options' => array(
						''     => array( 'title' => 'Off' ),
						'true' => array( 'title' => 'On' ),
					),
				),
			),
		),
	),
) );
