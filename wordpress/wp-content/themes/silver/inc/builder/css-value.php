<?php
/** CSS length and order controls shared by Builder elements. */
add_action( 'ux_builder_setup', function () {
	add_ux_builder_option_type( 'css-value' );
} );

add_action( 'ux_builder_enqueue_scripts', function ( $context ) {
	$file = '/assets/js/builder/custom/css-value.js';
	wp_enqueue_script( 'silver-builder-css-value', get_template_directory_uri() . $file,
		array( 'ux-builder-core' ), filemtime( get_template_directory() . $file ), true );
	// Khoảng cách in the preview (silver_spacing_map()).
	if ( function_exists( 'silver_spacing_map' ) ) {
		wp_add_inline_script( 'silver-builder-css-value', 'window.silverSpacingMap = ' . wp_json_encode( silver_spacing_map() ) . ';', 'before' );
	}
	if ( function_exists( 'silver_background_map' ) ) {
		wp_add_inline_script( 'silver-builder-css-value', 'window.silverBackgroundMap = ' . wp_json_encode( silver_background_map() ) . ';', 'before' );
	}
	if ( function_exists( 'silver_text_map' ) ) {
		wp_add_inline_script( 'silver-builder-css-value', 'window.silverTextMap = ' . wp_json_encode( silver_text_map() ) . ';', 'before' );
	}
	if ( function_exists( 'silver_frame_map' ) ) {
		wp_add_inline_script( 'silver-builder-css-value', 'window.silverFrameMap = ' . wp_json_encode( silver_frame_map() ) . ';', 'before' );
	}
}, 20 );
