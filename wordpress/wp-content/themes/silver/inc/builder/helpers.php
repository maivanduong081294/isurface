<?php

function silver_ux_builder_template( $path ) {
  ob_start();
  include get_template_directory() . '/inc/builder/shortcodes/templates/' . $path;
  return ob_get_clean();
}

function silver_ux_builder_thumbnail( $name ) {
  return get_template_directory_uri() . '/inc/builder/shortcodes/thumbnails/' . $name . '.svg';
}

function silver_ux_builder_template_thumb( $name ) {
  return get_template_directory_uri() . '/inc/builder/templates/thumbs/' . $name . '.jpg';
}

function silver_ux_builder_image_sizes( $sizes = array() ) {
  $image_sizes      = get_intermediate_image_sizes();
  $additional_sizes = wp_get_additional_image_sizes();

  $sizes['original'] = __( 'Original', 'silver' );

  foreach ( $image_sizes as $key ) {
    if ( isset( $additional_sizes[ $key ] ) ) {
      $width  = $additional_sizes[ $key ]['width'];
      $height = $additional_sizes[ $key ]['height'];
    } else {
      $width  = get_option( $key . '_size_w' );
      $height = get_option( $key . '_size_h' );
    }

    $name = ucfirst( str_replace( '_', ' ', $key ) );
    $size = join( 'x', array_filter( array( $width, $height ) ) );

    if ( $size != $key ) {
      $name .= " ($size)";
    }

    $sizes[ $key ] = $name;
  }

  if ( is_woocommerce_activated() ) {
    foreach ( array( 'shop_catalog', 'shop_single', 'shop_thumbnail' ) as $key ) {
      if ( array_key_exists( $key, $sizes ) ) {
        unset( $sizes[ $key ] );
      }
    }
  }

  return $sizes;
}

/**
 * Inserts a new element into an array immediately after a specified key.
 *
 * This function takes an array, a key in the array, and a new element as parameters.
 * It finds the position of the provided key in the array and inserts the new element
 * immediately after it. If the key is not found in the array, the new element is
 * appended at the end of the array.
 *
 * @param array $array The original array.
 * @param mixed $key   The key after which the new element should be inserted.
 * @param mixed $new   The new element to be inserted.
 *
 * @return array The updated array with the new element inserted.
 */
function silver_ux_builder_array_insert_after( $array, $key, $new ) {
	$keys  = array_keys( $array );
	$index = array_search( $key, $keys, true );
	$pos   = false === $index ? count( $array ) : $index + 1;

	return array_merge( array_slice( $array, 0, $pos ), $new, array_slice( $array, $pos ) );
}

/**
 * "Font" group of an element: the common font (base_*, root element), plus
 * the own font of each text part (silver_font_size_parts()). Each one has a
 * size (per screen, clamp() / calc() / min() / max() / var()), a weight and
 * a style. Empty fields print no CSS (silver_shortcode_base_font_size()).
 *
 * @param string $tag Shortcode tag.
 * @return array
 */
function silver_ux_builder_font_size_group( $tag ) {
  $size   = require __DIR__ . '/shortcodes/commons/font-size.php';
  $weight = array(
    'type'       => 'select',
    'responsive' => true,
    'default' => '',
    'options' => array(
      ''    => __( 'Mặc định', 'silver' ),
      '300' => '300 — Light',
      '400' => '400 — Normal',
      '500' => '500 — Medium',
      '600' => '600 — Semi bold',
      '700' => '700 — Bold',
      '800' => '800 — Extra bold',
      '900' => '900 — Black',
    ),
  );
  $style = array(
    'type'       => 'radio-buttons',
    'responsive' => true,
    'default' => '',
    'options' => array(
      ''       => array( 'title' => __( 'Mặc định', 'silver' ) ),
      'normal' => array( 'title' => __( 'Thường', 'silver' ) ),
      'italic' => array( 'title' => __( 'Nghiêng', 'silver' ) ),
    ),
  );

  $parts = function_exists( 'silver_font_size_parts' ) ? silver_font_size_parts( $tag ) : array();
  $groups = array( 'base' => $parts ? __( 'Chung', 'silver' ) : '' );
  foreach ( $parts as $part => $data ) {
    $groups[ $part ] = $data[1];
  }

  $line_height = array_merge( $size, array(
    'css_property' => 'line-height',
    'description'  => '',
    'placeholder'  => '1.5, 24px, clamp(1.4, 1.2 + 0.5vw, 1.8)',
  ) );

  // Text keeps its own attributes for the common size and line height
  // (font_size / line_height, printed by the element), so saved texts keep them.
  $own = array( 'text' => array( 'font_size' => 'font_size', 'line_height' => 'line_height' ) )[ $tag ] ?? array();

  $options = array();
  foreach ( $groups as $part => $label ) {
    // "Tiêu đề: Font size"; the common font of an element without parts has no prefix.
    $prefix = '' === $label ? '' : $label . ': ';
    $key    = static function ( $suffix ) use ( $part, $own ) {
      return 'base' === $part && isset( $own[ $suffix ] ) ? $own[ $suffix ] : $part . '_' . $suffix;
    };
    $options[ $key( 'font_size' ) ]   = array_merge( $size, array(
      'heading'     => $prefix . __( 'Font size', 'silver' ),
      'description' => 'base' === $part ? $size['description'] : '',
    ) );
    $options[ $key( 'line_height' ) ] = $line_height + array();
    $options[ $key( 'line_height' ) ]['heading'] = $prefix . __( 'Line height', 'silver' );
    $options[ $key( 'font_weight' ) ] = $weight + array( 'heading' => $prefix . __( 'Font weight', 'silver' ) );
    $options[ $key( 'font_style' ) ]  = $style + array( 'heading' => $prefix . __( 'Font style', 'silver' ) );
  }

  return array(
    'type'    => 'group',
    'heading' => __( 'Font', 'silver' ),
    'options' => $options,
  );
}

/**
 * Icon color option (colorpicker, per screen): printed by
 * silver_shortcode_responsive_colors() (silver_responsive_color_map()) or by
 * the element itself (Tab panel).
 *
 * @param string $heading    Heading.
 * @param string $conditions Condition to show it (the icon is set).
 * @return array
 */
function silver_ux_builder_icon_color_option( $heading = '', $conditions = 'icon' ) {
  return array(
    'type'       => 'colorpicker',
    'heading'    => $heading ? $heading : __( 'Icon color', 'silver' ),
    'responsive' => true,
    'alpha'      => true,
    'format'     => 'rgb',
    'position'   => 'bottom right',
    'conditions' => $conditions,
    'helpers'    => require __DIR__ . '/shortcodes/helpers/colors-text.php',
  );
}

/**
 * Icon size option (per screen): a number is px, or a unit / CSS function
 * (1.2em, 20px, clamp(...)). Empty: the size of the element.
 *
 * @param string $conditions Condition to show it (the icon is set).
 * @return array
 */
/**
 * Show a whole option group only when $conditions is true.
 *
 * UX Builder joins a group's conditions to each child as "child && group",
 * so a child condition with "||" is bracketed first.
 *
 * @param array  $group      Group option (type group).
 * @param string $conditions Condition, e.g. '!template'.
 * @return array
 */
function silver_ux_builder_group_conditions( $group, $conditions ) {
	if ( ! empty( $group['options'] ) && is_array( $group['options'] ) ) {
		foreach ( $group['options'] as $key => $option ) {
			if ( ! empty( $option['conditions'] ) && false !== strpos( $option['conditions'], '||' ) ) {
				$group['options'][ $key ]['conditions'] = '(' . $option['conditions'] . ')';
			}
		}
	}

	$group['conditions'] = empty( $group['conditions'] )
		? $conditions
		: '(' . $group['conditions'] . ') && ' . $conditions;

	return $group;
}

function silver_ux_builder_icon_size_option( $conditions = 'icon' ) {
  return array(
    'type'        => 'textfield',
    'heading'     => __( 'Icon size', 'silver' ),
    'responsive'  => true,
    'default'     => '',
    'placeholder' => '16px, 1.2em',
    'conditions'  => $conditions,
  );
}
