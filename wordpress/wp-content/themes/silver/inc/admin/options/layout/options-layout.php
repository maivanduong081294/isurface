<?php

/*************
 * Layout Panel
 *************/

Silver_Option::add_section( 'layout', array(
	'title'       => __( 'Layout', 'silver' ),
	//'description' => __( 'Change the Layout', 'silver' ),
) );

Silver_Option::add_field( 'option', array(
	'type'        => 'radio-buttonset',
	'settings'     => 'body_layout',
	'label'       => __( 'Layout Mode', 'silver' ),
	'description' => __( 'Select Full width, boxed or framed layout', 'silver' ),
	'section'     => 'layout',
	'default'     => 'full-width',
	'transport' => silver_customizer_transport(),
	'choices'     => array(
		'full-width' => __( 'Full Width', 'silver' ),
		'boxed' => __( 'Boxed', 'silver' ),
		'framed' => __( 'Framed', 'silver' ),
	),
));


Silver_Option::add_field( 'option',  array(
	'type'        => 'checkbox',
	'settings'     => 'box_shadow',
	'label'       => __( 'Add Drop Shadow to Content box', 'silver' ),
	'section'     => 'layout',
	'transport' => silver_customizer_transport(),
	'active_callback' => array(
		array(
			'setting'  => 'body_layout',
			'operator' => '!==',
			'value'    => 'full-width',
		),
	),
));

Silver_Option::add_field( 'option', array(
	'type'        => 'number',
	'settings'    => 'site_width_boxed',
	'label'       => __( 'Site width (px)', 'silver' ),
	'section'     => 'layout',
	'transport'   => silver_customizer_transport(),
	'default'     => '1170',
	'active_callback' => array(
		array(
			'setting'  => 'body_layout',
			'operator' => '!==',
			'value'    => 'full-width',
		),
	),
	'choices'     => [
		'min'  => 560,
		'max'  => 4000,
		'step' => 10,
	],
));

Silver_Option::add_field( 'option',  array(
 	'type'        => 'color',
  'settings'     => 'body_bg',
  'label'       => __( 'Background Color', 'silver' ),
  'section'     => 'layout',
	'default'     => "",
	'transport' => silver_customizer_transport(),
	'active_callback' => array(
		array(
			'setting'  => 'body_layout',
			'operator' => '!==',
			'value'    => 'full-width',
		),
	),
));


Silver_Option::add_field( 'option',  array(
    'type'        => 'image',
    'settings'     => 'body_bg_image',
    'label'       => __( 'Background Image', 'silver' ),
    'section'     => 'layout',
	'default'     => "",
	'transport' => silver_customizer_transport(),
	'active_callback' => array(
		array(
			'setting'  => 'body_layout',
			'operator' => '!==',
			'value'    => 'full-width',
		),
	),
));


Silver_Option::add_field( 'option', array(
	'type'        => 'radio-buttonset',
	'settings'     => 'body_bg_type',
	'label'       => __( 'Background Repeat', 'silver' ),
	'section'     => 'layout',
	'default'     => 'bg-full-size',
	'transport' => silver_customizer_transport(),
	'choices'     => array(
		'bg-full-size' => __( 'Full Size', 'silver' ),
		'bg-tiled' => __( 'Tiled', 'silver' ),
	),
	'active_callback' => array(
		array(
			'setting'  => 'body_layout',
			'operator' => '!==',
			'value'    => 'full-width',
		),
		array(
			'setting'  => 'body_bg_image',
			'operator' => '!==',
			'value'    => '',
		),
	),
));

Silver_Option::add_field( 'option', array(
	'type'        => 'number',
	'settings'    => 'site_width',
	'label'       => __( 'Container width (px)', 'silver' ),
	'description' => __( 'Set the default width of content containers. (Header, Rows etc.)', 'silver' ),
	'section'     => 'layout',
	'transport'   => silver_customizer_transport(),
	'default'     => '1080',
	'choices'     => [
		'min'  => 560,
		'max'  => 4000,
		'step' => 10,
	],
) );

Silver_Option::add_field( 'option', array(
	'type'        => 'radio-image',
	'settings'     => 'content_color',
	'label'       => __( 'Content Color', 'silver' ),
	'description' => __( 'Light or Dark content text color', 'silver' ),
	'section'     => 'layout',
	'default'     => 'light',
	'transport' => silver_customizer_transport(),
	'choices'     => array(
		'light' => $image_url . 'text-dark.svg',
		'dark' => $image_url . 'text-light.svg'
	),
));


Silver_Option::add_field( 'option',  array(
    'type'        => 'color',
    'settings'     => 'content_bg',
    'label'       => __( 'Content Background', 'silver' ),
    'section'     => 'layout',
	'default'     => "",
	'transport' => silver_customizer_transport(),
));

$spacing_screen_labels = array(
	0    => __( 'Mobile (below 550px)', 'silver' ),
	550  => __( 'Tablet portrait (550–849px)', 'silver' ),
	850  => __( 'Tablet landscape (850–1199px)', 'silver' ),
	1200 => __( 'Desktop (1200px and wider)', 'silver' ),
);

$spacing_slider_choices = array( 'min' => -1, 'max' => 200, 'step' => 1, 'suffix' => 'px' );
$spacing_inherit_note   = esc_html__( 'Reset or set the slider to −1 to inherit from a smaller screen or use the theme default. Set it to 0 for no spacing.', 'silver' );

Silver_Option::add_field( '', array(
	'type'     => 'custom',
	'settings' => 'custom_title_section_padding',
	'section'  => 'layout',
	'default'  => '<div class="options-title-divider">' . esc_html__( 'Section padding', 'silver' ) . '</div><p>' . $spacing_inherit_note . '</p>',
) );

foreach ( silver_section_padding_settings() as $width => $setting ) {
	Silver_Option::add_field( 'option', array(
		'type'      => 'slider',
		'settings'  => $setting,
		'label'     => $spacing_screen_labels[ $width ],
		'section'   => 'layout',
		'default'   => -1,
		'transport' => 'refresh',
		'choices'   => $spacing_slider_choices,
	) );
}

Silver_Option::add_field( '', array(
	'type'     => 'custom',
	'settings' => 'custom_title_layout_spacing',
	'section'  => 'layout',
	'default'  => '<div class="options-title-divider">' . esc_html__( 'Layout spacing', 'silver' ) . '</div><p>' . $spacing_inherit_note . '</p>',
) );

$spacing_labels = array(
	'column-gap'        => __( 'Column gap', 'silver' ),
	'row-gap'           => __( 'Row gap', 'silver' ),
	'column-gap-small'  => __( 'Small column gap', 'silver' ),
	'row-gap-small'     => __( 'Small row gap', 'silver' ),
	'column-gap-xsmall' => __( 'Extra small column gap', 'silver' ),
	'row-gap-xsmall'    => __( 'Extra small row gap', 'silver' ),
	'column-gap-large'  => __( 'Large column gap', 'silver' ),
	'row-gap-large'     => __( 'Large row gap', 'silver' ),
	'container-padding' => __( 'Container side padding', 'silver' ),
	'margin'            => __( 'Margin', 'silver' ),
	'padding'           => __( 'Padding', 'silver' ),
	'gap'               => __( 'Gap', 'silver' ),
);

foreach ( $spacing_labels as $name => $label ) {
	Silver_Option::add_field( '', array(
		'type'     => 'custom',
		'settings' => 'custom_title_' . silver_layout_spacing_setting( $name ),
		'section'  => 'layout',
		'default'  => '<div class="options-title-divider">' . esc_html( $label ) . '</div>',
	) );

	foreach ( silver_layout_spacing_screens() as $width => $suffix ) {
		$setting = silver_layout_spacing_setting( $name, $suffix );
		// Show pixel values stored by the former text controls as slider numbers.
		add_filter( 'theme_mod_' . $setting, static function ( $value ) {
			return is_string( $value ) ? preg_replace( '/^(\d+(?:\.\d+)?)px$/i', '$1', $value ) : $value;
		} );
		Silver_Option::add_field( 'option', array(
			'type'        => 'slider',
			'settings'    => $setting,
			'label'       => $spacing_screen_labels[ $width ],
			'description' => 0 === $width && 'container-padding' === $name ? __( 'Uses the column gap when reset.', 'silver' ) : '',
			'section'     => 'layout',
			'default'     => -1,
			'transport'   => 'refresh',
			'choices'     => $spacing_slider_choices,
		) );
	}
}
