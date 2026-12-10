<?php
/**
 * Box group (Icon Box, Image Box): background, padding, border and rounded
 * corners of the element's box, per screen. Printed by
 * silver_builder_box_style() (inc/helpers/helpers-shortcode.php).
 */
return array(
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
			'helpers'    => require __DIR__ . '/../helpers/colors.php',
		),
		// Space between the edge of the box and its content.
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
			'helpers'    => require __DIR__ . '/../helpers/colors.php',
		),
		// px, 999 for a pill.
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
);
