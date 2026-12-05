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
		// Bar: the look of the bar under the header (.breadcrumbs-bar).
		'style'            => array(
			'type'        => 'radio-buttons',
			'heading'     => __( 'Style', 'silver' ),
			'description' => __( 'Bar: giống thanh breadcrumb dưới header.', 'silver' ),
			'default'     => '',
			'options'     => array(
				''    => array( 'title' => __( 'Mặc định', 'silver' ) ),
				'bar' => array( 'title' => 'Bar' ),
			),
		),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );
