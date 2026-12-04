<?php
/**
 * Registers the Breadcrumbs element (inc/shortcodes/ux_breadcrumbs.php).
 *
 * @package Silver
 */

add_ux_builder_shortcode( 'ux_breadcrumbs', array(
	'name'      => __( 'Breadcrumbs', 'silver' ),
	'category'  => __( 'Content', 'silver' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'woo_breadcrumbs' ),
	'wrap'      => false,
	'info'      => '{{ align }}',
	'options'   => array(
		'align'            => array(
			'type'        => 'radio-buttons',
			'heading'     => __( 'Align', 'silver' ),
			'description' => __( 'Theo trang đang mở.', 'silver' ),
			'default'     => '',
			'options'     => array(
				''       => array( 'title' => 'Left', 'icon' => 'dashicons-editor-alignleft' ),
				'center' => array( 'title' => 'Center', 'icon' => 'dashicons-editor-aligncenter' ),
				'right'  => array( 'title' => 'Right', 'icon' => 'dashicons-editor-alignright' ),
			),
		),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );
