<?php

/**
 * Render styles for an element.
 *
 * @param  string $id
 * @param  array  $rules
 * @return string
 */
function ux_builder_element_style_tag( $id, $rules, $atts ) {
  $breakpoints = get_ux_builder_breakpoints();

  // Just return here if no attributes are set.
  if ( empty( $atts ) ) return '';

  // Prepare breakpoints.
  $styles = array_reduce( $breakpoints, function ( $styles, $breakpoint ) {
    $breakpoint['rules'] = array();
    array_push( $styles, $breakpoint );
    return $styles;
  }, array() );

  $svg_gradients = array();
  foreach ( $rules as $param_name => $rule ) {
    if ( ! array_key_exists( $param_name, $atts ) ) continue;

    // Collect all responsive values for this option.
    $values = ux_builder_get_responsive_values( $param_name, $atts );

    // Non-responsive properties (for example a background color) apply at all sizes.
    $responsive = false;
    foreach ( array_keys( $breakpoints ) as $breakpoint_name ) {
      if ( array_key_exists( $param_name . '__' . $breakpoint_name, $atts ) ) {
        $responsive = true;
        break;
      }
    }
    if ( ! $responsive ) $values = array( 0 => $atts[$param_name] );

    // Keep explicit values at their own breakpoint; CSS inherits upwards.
    $breakpoint_values = ux_builder_process_breakpoint_values( $values );

    // A color option holding a gradient (silver_css_is_gradient()): printed
    // as background-image; its plain colors on other screens remove it.
    $has_gradient = function_exists( 'silver_css_is_gradient' )
      && count( array_filter( $breakpoint_values, 'silver_css_is_gradient' ) ) > 0;

    foreach ( $breakpoint_values as $breakpoint => $value ) {
      if ( strval( $value ) == '' ) continue;

      $unit = array_key_exists( 'unit', $rule ) ? $rule['unit'] : '';
      $selectors = array_map( 'trim', explode( ',', isset( $rule['selector'] ) ? $rule['selector'] : '' ) );
      $properties = array_map( 'trim', explode( ',', isset( $rule['property'] ) ? $rule['property'] : '' ) );
      $size = isset( $rule['size'] ) ? $rule['size'] : '';

      foreach ( $selectors as $selector ) {
        $selector_str = trim( "#{$id} {$selector}" );
        foreach ( $properties as $property ) {
          if ( empty( $property ) ) continue;
          // Radius fields: 1 to 4 corners (silver_css_radius_corners()).
          if ( $property === 'border-radius' && function_exists( 'silver_css_radius_declarations' ) ) {
            foreach ( silver_css_radius_declarations( $breakpoint_values[ $breakpoint ], $unit !== '' ? $unit : 'px' ) as $corner ) {
              list( $corner_property, $corner_value ) = array_map( 'trim', explode( ':', $corner, 2 ) );
              if ( isset( $rule['important'] ) && $rule['important'] === true ) $corner_value .= '!important';
              $styles[$breakpoint]['rules'][$selector_str][] = "{$corner_property}: {$corner_value};";
            }
            continue;
          }
          if ( ! empty( $rule['css_value'] ) ) {
            $value = silver_builder_css_value( $value, $unit );
            if ( $value === '' ) continue;
          } elseif ( isset( $rule['unit'] ) ) $value = floatval( $value ) . $unit;
          $pairs = array( array( $property, $value ) );
          // SVG fill (Shape divider) holding a gradient: an SVG gradient.
          if ( $property === 'fill' && function_exists( 'silver_css_gradient_to_svg' ) && silver_css_is_gradient( $value ) ) {
            $gradient_id = 'sv-grad-' . substr( md5( $id . '|' . $param_name . '|' . $value ), 0, 10 );
            $gradient    = silver_css_gradient_to_svg( $value, $gradient_id );
            if ( $gradient === '' ) continue;
            $svg_gradients[ $gradient_id ] = $gradient;
            $pairs = array( array( 'fill', 'url(#' . $gradient_id . ')' ) );
          }
          if ( $property === 'background-color' && $has_gradient ) {
            $pairs = silver_css_is_gradient( $value )
              ? array( array( 'background-image', trim( $value ) ) )
              : array( array( $property, $value ), array( 'background-image', 'none' ) );
          }
          foreach ( $pairs as $pair ) {
            $declaration = array( 'property' => $pair[0], 'value' => $pair[1], 'size' => $size);
            $declaration = apply_filters( 'ux_builder_css_declaration', $declaration );
            if (!empty($declaration['value']) || $declaration['value'] === '0') {
              if ( isset( $rule['important'] ) && $rule['important'] === true ) $declaration['value'] = $declaration['value'] . '!important';
              $declaration_str = trim( "{$declaration['property']}: {$declaration['value']};" );
              $styles[$breakpoint]['rules'][$selector_str][] = $declaration_str;
            }
          }
        }
      }
    }
  }

  // Generates the style tag.
  $output = '';

  foreach ( $styles as $index => $media ) {
    if ( count( $media['rules'] ) ) {
      if ( $index > 0 ) $output .= "@media (min-width:{$styles[$index - 1]['width']}px) {\n";
      foreach ( $media['rules'] as $selector => $declarations ) {
        $indent = str_repeat( ' ',  $index > 0 ? 2 : 0 );
        $output .= $indent . $selector . " {\n{$indent}  " . implode( "\n{$indent}  " , $declarations ) . "\n{$indent}}\n";
      }
      if ( $index > 0 ) $output .= "}\n";
    }
  }

  $trimmed_output = trim( $output );

  // SVG gradients of the fills, in the page (fill: url(#id) finds them).
  $defs = $svg_gradients
    ? '<svg class="sv-svg-gradients" width="0" height="0" aria-hidden="true" focusable="false" style="position:absolute;width:0;height:0;overflow:hidden"><defs>' . implode( '', $svg_gradients ) . '</defs></svg>'
    : '';

  if ( ! empty( $trimmed_output ) ) {
    $css = strip_tags( $trimmed_output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags

    // Merged into one <style> tag per shortcode tree on the front end.
    if ( function_exists( 'silver_inline_style_tag' ) ) {
      return $defs . silver_inline_style_tag( $css );
    }

    return $defs . "\n<style>\n" . $css . "\n</style>\n";
  }

  return $defs;
}
