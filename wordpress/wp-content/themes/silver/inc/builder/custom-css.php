<?php
/**
 * Custom CSS field of every UX Builder element, in its Advanced group (a new
 * Advanced group for an element without one). Rendering, encoding and the
 * save rule: inc/helpers/helpers-custom-css.php.
 */

/**
 * The Custom CSS option.
 *
 * @return array
 */
function silver_builder_custom_css_option() {
	return array(
		'type'        => 'textarea',
		'heading'     => __( 'Custom CSS', 'silver' ),
		'full_width'  => true,
		'default'     => '',
		// Saved as "b64:..." (ArrayToString): quotes and brackets stay intact.
		'encode'      => 'base64',
		'placeholder' => "selector {\n  \n}\nselector:hover .child {\n  \n}",
		'description' => __( '"selector" là chính element này. Viết thẳng thuộc tính (không có { }) sẽ áp cho element. Dùng được @media. Chỉ tài khoản có quyền unfiltered_html (admin/editor) mới lưu được.', 'silver' ),
	);
}

/**
 * Adds the Custom CSS option to the Advanced group of every element.
 *
 * @param array  $data Element data.
 * @param string $tag  Shortcode tag.
 * @return array
 */
function silver_builder_custom_css_field( $data, $tag ) {
	if ( ! isset( $data['options'] ) || ! is_array( $data['options'] ) ) {
		return $data;
	}
	if ( isset( $data['options']['advanced_options']['options'] ) && is_array( $data['options']['advanced_options']['options'] ) ) {
		// Right after Class (else at the end).
		$group = array();
		foreach ( $data['options']['advanced_options']['options'] as $key => $option ) {
			$group[ $key ] = $option;
			if ( 'class' === $key ) {
				$group[ SILVER_CUSTOM_CSS_ATTR ] = silver_builder_custom_css_option();
			}
		}
		$group += array( SILVER_CUSTOM_CSS_ATTR => silver_builder_custom_css_option() );
		$data['options']['advanced_options']['options'] = $group;
	} else {
		$data['options']['advanced_options'] = array(
			'type'    => 'group',
			'heading' => 'Advanced',
			'options' => array( SILVER_CUSTOM_CSS_ATTR => silver_builder_custom_css_option() ),
		);
	}
	return $data;
}
// Before the option layout (10), which places the Advanced group.
add_filter( 'ux_builder_shortcode_data', 'silver_builder_custom_css_field', 9, 2 );

/**
 * Decodes the saved value when the builder opens the content.
 *
 * @param array  $options Shortcode attributes.
 * @param string $tag     Shortcode tag.
 * @return array
 */
function silver_builder_custom_css_decode_options( $options, $tag ) {
	if ( is_array( $options ) && isset( $options[ SILVER_CUSTOM_CSS_ATTR ] ) ) {
		$options[ SILVER_CUSTOM_CSS_ATTR ] = silver_custom_css_decode( $options[ SILVER_CUSTOM_CSS_ATTR ] );
	}
	return $options;
}
add_filter( 'ux_builder_preprocess_array_options', 'silver_builder_custom_css_decode_options', 10, 2 );
