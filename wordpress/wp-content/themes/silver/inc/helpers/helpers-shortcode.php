<?php

/** Accept CSS lengths without allowing a value to escape its declaration. */
function silver_builder_css_value( $value, $unit = 'rem' ) {
  $value = trim( (string) $value );
  if ( preg_match( '/^(?:\d+(?:\.\d*)?|\.\d+)$/D', $value ) ) return $value . $unit;
  if ( preg_match( '/^(?:\d+(?:\.\d*)?|\.\d+)(?:px|rem|em|%|vw|vh|vmin|vmax|svw|svh|lvw|lvh|dvw|dvh|ch|ex|lh|rlh|cqw|cqh|cqi|cqb|cqmin|cqmax)$/iD', $value ) ) return $value;
  if ( in_array( $value, array( 'inherit', 'initial', 'unset', 'revert', 'normal' ), true ) ) return $value;
  if ( ! preg_match( '/^(?:var|calc|min|max|clamp)\(/', $value ) || preg_match( '/[^a-zA-Z0-9_.,%()+*\s\/-]/', $value ) ) return '';
  if ( strpos( $value, '/*' ) !== false ) return '';
  preg_match_all( '/([a-zA-Z][a-zA-Z0-9_-]*)\s*\(/', $value, $functions );
  foreach ( $functions[1] as $function ) {
    if ( ! in_array( $function, array( 'var', 'calc', 'min', 'max', 'clamp' ), true ) ) return '';
  }
  $depth = 0;
  foreach ( str_split( $value ) as $char ) {
    if ( $char === '(' ) $depth++;
    if ( $char === ')' && --$depth < 0 ) return '';
  }
  return $depth === 0 ? $value : '';
}

/**
 * Inline style of an image overlay (.overlay): its colour. An empty colour, or
 * "1" / "true" (the Overlay box layout without a colour), prints nothing, so
 * the default overlay colour of silver.css applies.
 *
 * @param string $color Overlay colour.
 *
 * @return string
 */
function silver_overlay_style( $color ) {
  $color = trim( (string) $color );
  if ( $color === '' || $color === '1' || $color === 'true' ) return '';

  // A gradient goes to background-image (silver_css_is_gradient()).
  if ( function_exists( 'silver_css_is_gradient' ) && silver_css_is_gradient( $color ) ) return 'background-image:' . $color . ';';
  return 'background-color:' . $color . ';';
}

/** Apply Advanced > Order to the rendered root without adding a layout wrapper. */
function silver_shortcode_order( $output, $tag, $atts ) {
  if ( ! is_array( $atts ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) return $output;
  $values = array();
  // Lists whose "order" is the query order (ASC / DESC) save the flex order
  // as "flex_order" (inc/builder/option-normalize.php).
  $name = isset( $atts['flex_order'] ) || isset( $atts['flex_order__md'] ) || isset( $atts['flex_order__ml'] ) || isset( $atts['flex_order__lg'] ) ? 'flex_order' : 'order';
  foreach ( array( '', '__sm', '__md', '__ml', '__lg' ) as $suffix ) {
    $key = $name . $suffix;
    if ( isset( $atts[$key] ) && preg_match( '/^[+-]?\d+$/D', trim( (string) $atts[$key] ) ) ) {
      $values[ 'order' . $suffix ] = (string) intval( $atts[$key] );
    }
  }
  if ( ! $values ) return $output;
  $html = new WP_HTML_Tag_Processor( $output );
  while ( $html->next_tag() ) {
    if ( in_array( $html->get_tag(), array( 'STYLE', 'SCRIPT', 'LINK' ), true ) ) continue;
    $id = $html->get_attribute( 'id' );
    if ( ! $id ) {
      $id = wp_unique_id( 'silver-order-' );
      $html->set_attribute( 'id', $id );
    }
    return $html->get_updated_html() . silver_responsive_style_tag( $id, $values, array(
      'order' => array( 'property' => 'order', 'default' => '0' ),
    ) );
  }
  return $output;
}
add_filter( 'do_shortcode_tag', 'silver_shortcode_order', 20, 3 );

/**
 * Elements with the "Font size" option (builder/shortcodes/commons/font-size.php),
 * without their _inner / _inner_N suffix.
 *
 * @return string[]
 */
function silver_base_font_size_tags() {
  return apply_filters( 'silver_base_font_size_tags', array(
    // Layouts: the text of every child scales with it.
    'section', 'row', 'col', 'col_grid', 'ux_container', 'ux_stack', 'text_box', 'ux_banner',
    // Elements with a title or content.
    'title', 'ux_text', 'button', 'featured_box', 'ux_image_box', 'team_member', 'testimonial', 'accordion-item', 'tabgroup', 'ux_menu_link', 'ux_menu_title',
  ) );
}

/**
 * Text parts of an element with their own fonts in the "Font" group, next to
 * the common one (base_*): part => array( selector inside the element, label ).
 * Attributes: {part}_font_size, {part}_font_weight, {part}_font_style.
 *
 * @param string $tag Shortcode tag without its _inner suffix.
 * @return array
 */
function silver_font_size_parts( $tag ) {
  $parts = array(
    'title'          => array(
      'title'    => array( '.section-title-main', __( 'Tiêu đề', 'silver' ) ),
      'sub_text' => array( '.sub-title', __( 'Phụ đề', 'silver' ) ),
    ),
    'team_member'    => array(
      'name'  => array( '.person-name', __( 'Tên', 'silver' ) ),
      'title' => array( '.person-title', __( 'Chức danh', 'silver' ) ),
    ),
    'testimonial'    => array(
      'text'    => array( '.testimonial-text', __( 'Nội dung', 'silver' ) ),
      // Labels like Title: the name and its line (job, company...).
      'name'    => array( '.testimonial-name', __( 'Tiêu đề', 'silver' ) ),
      'company' => array( '.testimonial-company', __( 'Phụ đề', 'silver' ) ),
    ),
    'featured_box'   => array(
      'title'       => array( '.icon-box-title', __( 'Tiêu đề', 'silver' ) ),
      'title_small' => array( '.icon-box-title-small', __( 'Tiêu đề nhỏ', 'silver' ) ),
    ),
    'accordion-item' => array(
      'title'   => array( '.accordion-title', __( 'Tiêu đề', 'silver' ) ),
      'content' => array( '.accordion-inner', __( 'Nội dung', 'silver' ) ),
    ),
    'tabgroup'       => array(
      'title'   => array( '.nav > li > a', __( 'Tiêu đề tab', 'silver' ) ),
      'content' => array( '.tab-panels', __( 'Nội dung', 'silver' ) ),
    ),
  );
  return apply_filters( 'silver_font_size_parts', $parts[ $tag ] ?? array(), $tag );
}

/**
 * Where the common font (base_*) of an element goes, relative to its root
 * element ('' = the root itself, comma separated for several). Most elements
 * pass it down by inheritance; an element whose text is a heading also needs
 * it on the heading, which has its own font-weight / font-style (Customizer)
 * and line-height (h1, h2) and would not inherit them from the wrapper.
 *
 * @param string $tag Shortcode tag without its _inner suffix.
 * @return string
 */
function silver_font_base_selector( $tag ) {
  $selectors = array(
    // Wrapper (the link beside the heading follows it) + the heading. The
    // size goes on both so the heading takes it as is, not its h1-h6 em.
    'title' => ', > .section-title',
  );
  return apply_filters( 'silver_font_base_selector', $selectors[ $tag ] ?? '', $tag );
}

/**
 * CSS of options set per screen, each screen from its own breakpoint up
 * (min-width media queries).
 *
 * Unlike ux_builder_element_style_tag(), a value set only for a larger
 * screen does not become the value of the smaller ones: screens below it
 * keep the element's own style (a default color, the theme font size...).
 *
 * @param string $id     Element ID.
 * @param array  $rules  Attribute => array( 'selector' => '', 'property' => '', 'important' => bool ).
 * @param array  $values Attributes with their checked values (base and __sm/__md/__ml/__lg).
 * @return string <style> tag, or ''.
 */
function silver_screen_style_tag( $id, $rules, $values ) {
  $breakpoints = array_values( get_ux_builder_breakpoints() );
  $media       = array();
  foreach ( $rules as $name => $rule ) {
    if ( ! array_key_exists( $name, $values ) ) {
      $values[ $name ] = '';
    }
    foreach ( ux_builder_get_responsive_values( $name, $values ) as $index => $value ) {
      if ( null === $value || '' === (string) $value ) {
        continue;
      }
      $declaration = $rule['property'] . ':' . $value . ( ! empty( $rule['important'] ) ? ' !important' : '' );
      foreach ( array_map( 'trim', explode( ',', $rule['selector'] ?? '' ) ) as $selector ) {
        // "&:hover", "&.is-active": the element itself, like in Sass.
        $full = 0 === strpos( $selector, '&' ) ? '#' . $id . substr( $selector, 1 ) : trim( '#' . $id . ' ' . $selector );
        $media[ $index ][ $full ][] = $declaration;
      }
    }
  }
  ksort( $media );
  $css = '';
  foreach ( $media as $index => $selectors ) {
    $block = '';
    foreach ( $selectors as $selector => $declarations ) {
      $block .= $selector . '{' . implode( ';', $declarations ) . '}';
    }
    $css .= $index > 0 && isset( $breakpoints[ $index - 1 ]['width'] )
      ? '@media (min-width:' . (int) $breakpoints[ $index - 1 ]['width'] . 'px){' . $block . '}'
      : $block;
  }
  if ( '' === $css ) {
    return '';
  }
  return function_exists( 'silver_inline_style_tag' ) ? silver_inline_style_tag( $css ) : '<style>' . $css . '</style>';
}

/**
 * Font properties of the "Font" group: attribute suffix => array( CSS
 * property, value check ). Size is per screen and accepts CSS functions;
 * weight and style take a fixed list of values.
 *
 * @return array
 */
function silver_font_properties() {
  return array(
    'font_size'   => array( 'font-size', static function ( $value ) {
      return silver_builder_css_value( $value );
    } ),
    'font_weight' => array( 'font-weight', static function ( $value ) {
      return preg_match( '/^(?:[1-9]00|normal|bold|bolder|lighter)$/D', (string) $value ) ? (string) $value : '';
    } ),
    'font_style'  => array( 'font-style', static function ( $value ) {
      return in_array( $value, array( 'normal', 'italic', 'oblique' ), true ) ? $value : '';
    } ),
    // A bare number stays unitless (a multiple of the font size).
    'line_height' => array( 'line-height', static function ( $value ) {
      return silver_builder_css_value( $value, '' );
    } ),
  );
}

/**
 * Prints the "Font" group (common: base_font_size / base_font_weight /
 * base_font_style on the root element, see silver_font_base_selector(); parts: {part}_font_* on their
 * selector). Nothing is printed for empty fields.
 *
 * @param string       $output Shortcode output.
 * @param string       $tag    Shortcode tag.
 * @param array|string $atts   Attributes.
 * @return string
 */
function silver_shortcode_base_font_size( $output, $tag, $atts ) {
  $tag = preg_replace( '/_inner(?:_\d+)?$/', '', $tag );
  if ( ! is_array( $atts ) || ! class_exists( 'WP_HTML_Tag_Processor' ) || ! in_array( $tag, silver_base_font_size_tags(), true ) ) {
    return $output;
  }
  $selectors = array( 'base' => silver_font_base_selector( $tag ) );
  foreach ( silver_font_size_parts( $tag ) as $part => $data ) {
    $selectors[ $part ] = $data[0];
  }
  $rules  = array();
  $checks = array();
  foreach ( $selectors as $part => $selector ) {
    foreach ( silver_font_properties() as $suffix => list( $property, $check ) ) {
      // Values are checked (and given their unit) below.
      $rule = array( 'selector' => $selector, 'property' => $property );
      $rules[ $part . '_' . $suffix ]  = $rule;
      $checks[ $part . '_' . $suffix ] = $check;
    }
  }
  $values = array();
  foreach ( $atts as $key => $value ) {
    $name = preg_replace( '/__(?:sm|md|ml|lg)$/', '', (string) $key );
    if ( isset( $rules[ $name ] ) && '' !== $checks[ $name ]( $value ) ) {
      $values[ $key ] = $checks[ $name ]( $value );
      // The style helper reads the screens from the base key (empty = no rule).
      $values += array( $name => '' );
    }
  }
  // Nothing set: no CSS, the markup stays as it is.
  if ( ! $values ) {
    return $output;
  }
  $rules = array_intersect_key( $rules, $values );
  $html  = new WP_HTML_Tag_Processor( $output );
  while ( $html->next_tag() ) {
    if ( in_array( $html->get_tag(), array( 'STYLE', 'SCRIPT', 'LINK' ), true ) ) {
      continue;
    }
    $id = $html->get_attribute( 'id' );
    if ( ! $id ) {
      $id = wp_unique_id( 'silver-fs-' );
      $html->set_attribute( 'id', $id );
    }
    return $html->get_updated_html() . silver_screen_style_tag( $id, $rules, $values );
  }
  return $output;
}

add_filter( 'do_shortcode_tag', 'silver_shortcode_base_font_size', 20, 3 );

/**
 * Color options printed per screen (4 screens): tag => attribute =>
 * array( selector inside the element, CSS property ). The element prints the
 * base value itself (often inline); silver_shortcode_responsive_colors()
 * prints every screen, !important so the screens win over the inline style.
 * Text colors also go to headings and paragraphs (the theme colors headings).
 *
 * @param string $tag Shortcode tag without its _inner suffix.
 * @return array
 */
function silver_responsive_color_map( $tag ) {
  $text    = ', h1, h2, h3, h4, h5, h6, p, li, label, blockquote';
  $overlay = array( 'image_overlay' => array( '.overlay', 'background-color' ) );
  $map     = array(
    // Colors the element only prints for one screen.
    'col'                   => array( 'border_color' => array( '> .col-inner > .is-border', 'border-color' ) ),
    'section'               => array( 'border_color' => array( '> .section-bg > .is-border', 'border-color' ) ),
    'text_box'              => array( 'border_color' => array( '> .text-box-content > .is-border', 'border-color' ) ),
    // Third item: the option default, which UX Builder does not save; used as
    // the base when only larger screens are saved (else the smallest saved
    // screen would become the base, mobile included).
    'title'                 => array(
      'highlight_color' => array( '.section-title-main > .primary-color', 'color', 'var(--fs-color-primary)' ),
      'icon_color'      => array( '.section-title-main > i', 'color' ),
    ),
    // Icon colors (Icon > Icon color, hover / active).
    'button'                => array(
      'icon_color'       => array( '> .button > i', 'color' ),
      'icon_color_hover' => array( '> .button:hover > i, > .button:focus-visible > i', 'color' ),
    ),
    'ux_menu_link'          => array(
      'icon_color'       => array( '.ux-menu-link__icon', 'color' ),
      'icon_color_hover' => array( '> .ux-menu-link__link:hover > .ux-menu-link__icon, &.ux-menu-link--active .ux-menu-link__icon', 'color' ),
    ),
    'ux_mega_menu_item'     => array(
      'icon_color'        => array( '.ux-mega-menu-tab-media > i, .ux-mega-menu-heading-media > i', 'color' ),
      'icon_color_active' => array( '> .ux-mega-menu-tab:hover .ux-mega-menu-tab-media > i, &.is-active > .ux-mega-menu-tab .ux-mega-menu-tab-media > i', 'color' ),
    ),
    'featured_box'          => array(
      'title_color'       => array( '.icon-box-title', 'color' ),
      'title_small_color' => array( '.icon-box-title-small', 'color' ),
      'icon_color'        => array( '.icon-inner', 'color' ),
      'icon_bg'           => array( '.icon-box-img', 'background-color' ),
    ),
    'search'                => array(
      'bg_color'     => array( ', .ux-search-box', '--ux-search-bg' ),
      'border_color' => array( ', .ux-search-box', '--ux-search-border' ),
      'text_color'   => array( 'input, input::placeholder', 'color' ),
    ),
    'testimonial'           => array(
      'initials_bg'    => array( '.testimonial-initials', 'background-color' ),
      'initials_color' => array( '.testimonial-initials', 'color' ),
      'border_color'   => array( '> .is-border', 'border-color' ),
    ),
    'ux_image'              => $overlay,
    'blog_posts'            => $overlay,
    'ux_posts'              => $overlay,
    'team_member'           => $overlay,
    'ux_image_box'          => $overlay,
    'ux_product_categories' => $overlay,
    // Text colors added next to a background color (silver_builder_added_text_colors()).
    'ux_container'          => array( 'text_color' => array( $text, 'color' ) ),
    'ux_banner'             => array(
      'text_color'   => array( $text, 'color' ),
      'border_color' => array( '> .banner-inner > .banner-bg > .is-border', 'border-color' ),
    ),
    'ux_hotspot'            => array( 'text_color' => array( ', .hotspot', 'color' ) ),
    'map'                   => array( 'content_color' => array( '.map-inner' . str_replace( ', ', ', .map-inner ', $text ), 'color' ) ),
    'row'                   => array( 'col_color' => array( '> .col > .col-inner' . str_replace( ', ', ', > .col > .col-inner ', $text ), 'color' ) ),
  );
  // Màu chữ (font_color) in place of the Light / Dark option: the color of the
  // element (of the item text in the grids); class has-silver-text makes
  // headings, paragraphs, lists... inherit it (assets/css/src/silver.css), so
  // an inner element with its own color wins whatever the order of the CSS.
  // Also on the inner part that gets the old class "dark" (its own color).
  if ( function_exists( 'silver_builder_legacy_text_schemes' ) ) {
    $inner = array(
      'col'         => ', > .col-inner, > .is-sticky-column > .is-sticky-column__inner > .col-inner',
      'text_box'    => ', .text-box-content',
      'page_header' => ', .page-title',
    );
    foreach ( silver_builder_legacy_text_schemes() as $name => $legacy ) {
      $box = 'text_color' === $legacy[0] && 'light' === $legacy[1] && ! isset( $inner[ $name ] );
      $map[ $name ] = ( $map[ $name ] ?? array() ) + array(
        'font_color' => array( $box ? '.box-text' : ( $inner[ $name ] ?? '' ), 'color', '', $box ? 'box' : 'text' ),
      );
    }
  }
  return apply_filters( 'silver_responsive_color_map', $map[ $tag ] ?? array(), $tag );
}

/**
 * A color option value safe in a declaration, or ''.
 *
 * @param string $value Value.
 * @return string
 */
function silver_css_color_value( $value ) {
  $value = trim( (string) $value );
  if ( preg_match( '/^(?:#[0-9a-f]{3,8}|(?:rgb|rgba|hsl|hsla)\([0-9.,%\s\/]+\)|var\(--[a-z0-9_-]+\)|transparent|currentcolor|inherit|[a-z]{3,20})$/iD', $value ) ) {
    return $value;
  }
  return '';
}

/**
 * Prints the color options of silver_responsive_color_map() for each screen.
 * Nothing is printed when the options are empty.
 *
 * @param string       $output Shortcode output.
 * @param string       $tag    Shortcode tag.
 * @param array|string $atts   Attributes.
 * @return string
 */
function silver_shortcode_responsive_colors( $output, $tag, $atts ) {
  $map = is_array( $atts ) ? silver_responsive_color_map( preg_replace( '/_inner(?:_\d+)?$/', '', $tag ) ) : array();
  if ( ! $map || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
    return $output;
  }
  $rules   = array();
  $values  = array();
  $classes = array();
  foreach ( $atts as $key => $value ) {
    $name = preg_replace( '/__(?:sm|md|ml|lg)$/', '', (string) $key );
    if ( isset( $map[ $name ] ) && '' !== silver_css_color_value( $value ) ) {
      $values[ $key ] = silver_css_color_value( $value );
      $values += array( $name => '' );
      $rules[ $name ] = array( 'selector' => $map[ $name ][0], 'property' => $map[ $name ][1], 'important' => true );
      // Text colors that headings, paragraphs... inherit (see silver_responsive_color_map()).
      if ( ! empty( $map[ $name ][3] ) ) {
        $classes[] = 'box' === $map[ $name ][3] ? 'has-silver-box-text' : 'has-silver-text';
      }
    }
  }
  if ( ! $values ) {
    return $output;
  }
  // Base left out because it is the option default: put the default back.
  foreach ( array_keys( $rules ) as $name ) {
    if ( '' === $values[ $name ] && ! empty( $map[ $name ][2] ) ) {
      $values[ $name ] = $map[ $name ][2];
    }
  }
  $html = new WP_HTML_Tag_Processor( $output );
  while ( $html->next_tag() ) {
    if ( in_array( $html->get_tag(), array( 'STYLE', 'SCRIPT', 'LINK' ), true ) ) {
      continue;
    }
    $id = $html->get_attribute( 'id' );
    if ( ! $id ) {
      $id = wp_unique_id( 'silver-color-' );
      $html->set_attribute( 'id', $id );
    }
    foreach ( array_unique( $classes ) as $class ) {
      $html->add_class( $class );
    }
    return $html->get_updated_html() . silver_screen_style_tag( $id, $rules, $values );
  }
  return $output;
}
add_filter( 'do_shortcode_tag', 'silver_shortcode_responsive_colors', 20, 3 );

/**
 * Generate position classes for banner content.
 *
 * @param  string $axis
 * @param  string $default
 * @param  string $sm
 * @param  string $md
 * @return string
 */
function silver_position_classes ( $axis, $default, $md = '', $ml = '', $lg = '' ) {
  $classes = array();

  // Mobile-first: the unsuffixed value is the base, larger tiers override.
  if ( strlen( (string) $default ) ) $classes[] = $axis . $default;
  if ( strlen( (string) $md ) ) $classes[] = 'md-' . $axis . $md;
  if ( strlen( (string) $ml ) ) $classes[] = 'lg-' . $axis . $ml;
  if ( strlen( (string) $lg ) ) $classes[] = 'xl-' . $axis . $lg;

  return implode( ' ', $classes );
}

function get_silver_repeater_start( $atts ) {
    $atts = wp_parse_args( $atts, array(
      'class' => '',
      'visibility' => '',
      'title' => '',
      'style' => '',
      'columns' => '',
      'columns__sm' => '',
      'columns__md' => '',
      'columns__ml' => '',
      'columns__lg' => '',
      'id' => '',
      'slider_nav_position' => '',
      'slider_bullets' => 'false',
      'slider_nav_color' => '',
      'auto_slide' => 'false',
	  'infinitive' => 'true',
      'thumb_role' => '',
      'thumb_key' => '',
      'format' => '',
	  'attrs' => '',
    ) );

	$row_classes      = array();
	$row_classes_full = array();

	if ( $atts['class'] ) {
		$row_classes[]      = $atts['class'];
		$row_classes_full[] = $atts['class'];
	}

	if ( $atts['visibility'] ) {
		$row_classes[]      = $atts['visibility'];
		$row_classes_full[] = $atts['visibility'];
	}

    if($atts['type'] == 'slider-full'){
      $atts['columns'] = false;
      $atts['columns__sm'] = false;
      $atts['columns__md'] = false;
      $atts['columns__ml'] = false;
      $atts['columns__lg'] = false;
    }

    if(empty($atts)) return;

    if(!empty($atts['filter'])){
      $row_classes[] = 'row-isotope';
    }

    // Slider options shared by the "slider" and "slider-full" types.
    $slider_options = array(
      'cellAlign'     => 'left',
      'wrapAround'    => 'false' !== $atts['infinitive'],
      'pageDots'      => 'true' === $atts['slider_bullets'],
      'autoPlay'      => $atts['auto_slide'],
      'dragThreshold' => 5,
    );

    // Add column classes
    if(!empty($atts['columns']) && $atts['type'] !== 'grid'){
      if($atts['columns'])  $row_classes[] = 'small-columns-'.$atts['columns'];

      if ( ! empty( $atts['columns__md'] ) ) $row_classes[] = 'medium-columns-' . $atts['columns__md'];

      if ( ! empty( $atts['columns__ml'] ) ) $row_classes[] = 'large-columns-' . $atts['columns__ml'];

      if ( ! empty( $atts['columns__lg'] ) ) $row_classes[] = 'xlarge-columns-' . $atts['columns__lg'];
    }

    // Add Row spacing
    if(!empty($atts['row_spacing'])){
      $row_classes[] = 'row-'.$atts['row_spacing'];
    }

    // Add row width
    if(!empty($atts['row_width'])){
      if($atts['row_width'] == 'full-width') $row_classes[] = 'row-full-width';
    }

    // Add Shadows
    if(!empty($atts['depth'])){
       $row_classes[] = 'has-shadow';
          $row_classes_full[] = 'box-shadow-'.$atts['depth'];
          $row_classes[] = 'row-box-shadow-'.$atts['depth'];
    }
    if(!empty($atts['depth_hover'])){
       $row_classes[] = 'has-shadow';
          $row_classes_full[] = 'box-shadow-'.$atts['depth_hover'].'-hover';
          $row_classes[] = 'row-box-shadow-'.$atts['depth_hover'].'-hover';
    }

    if($atts['type'] == 'masonry'){
      wp_enqueue_script('silver-masonry-js');
      $row_classes[] = 'row-masonry';
    }

    // Grid: a CSS grid (.row-grid in silver.css), no Packery script.
    if($atts['type'] == 'grid'){
      $row_classes[] = 'row-grid';
    }

    // Main slider + thumbnail slider pair ("Thumbnail Slider" options).
    $thumbnail_class = silver_slider_thumbnail_class( $atts['thumb_role'], $atts['thumb_key'] );

    if($atts['type'] == 'slider'){
      $row_classes[] = 'slider row-slider';

      if($thumbnail_class) $row_classes[] = $thumbnail_class;

      if($atts['slider_style']) $row_classes[] = 'slider-nav-'.$atts['slider_style'];

      if($atts['slider_nav_position']) $row_classes[] = 'slider-nav-'.$atts['slider_nav_position'];

      if($atts['slider_nav_color']) $row_classes[] = 'slider-nav-'.$atts['slider_nav_color'];

      // Add slider push class to normal text boxes
      if(!$atts['style'] || $atts['style'] == 'default' || $atts['style'] == 'normal' || $atts['style'] == 'bounce') $row_classes[] = 'slider-nav-push';

      // Move a full view of columns at a time.
      $slider_options['groupCells'] = '100%';

    } else if($atts['type'] == 'slider-full'){
      $row_classes_full[] = 'slider slider-auto-height row-collapse';

      if($thumbnail_class) $row_classes_full[] = $thumbnail_class;

      if($atts['slider_nav_position']) $row_classes_full[] = 'slider-nav-'.$atts['slider_nav_position'];

      if($atts['slider_style']) $row_classes_full[] = 'slider-nav-'.$atts['slider_style'];
    }

	$row_classes_full = array_unique( $row_classes_full );
	$row_classes      = array_unique( $row_classes );

	$row_classes_full = implode( ' ', $row_classes_full );
	$row_classes      = implode( ' ', $row_classes );
	$id_attr          = $atts['id'] ? ' id="' . esc_attr( $atts['id'] ) . '"' : '';

	// Responsive Layout width / alignment / Box styles of the shortcode
	// (values for larger screens), scoped to the row ID. Printed before the
	// row so sliders never turn the <style> tag into a slide.
	if ( ! empty( $atts['responsive_atts'] ) && $atts['id'] ) {
		echo silver_responsive_repeater_style( $atts['id'], $atts['responsive_atts'] ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	// Box Shadow group of the shortcode ("shadow_atts"): each item (.col-inner),
	// hover on the item hovered, like the Depth options.
	if ( ! empty( $atts['shadow_atts'] ) && $atts['id'] && silver_builder_has_box_shadow( $atts['shadow_atts'] ) ) {
		echo silver_builder_box_shadow_style( $atts['id'], (array) $atts['shadow_atts'], '.col > .col-inner', '.col > .col-inner:hover' ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
  ?>

  <?php if($atts['title']){?>
  <?php /* The title row is outside the items row: it needs the visibility too. */ ?>
  <div class="<?php echo esc_attr( trim( 'row ' . $atts['visibility'] ) ); ?>">
    <div class="xlarge-12 col">
      <h3 class="section-title"><span><?php echo wp_kses_post( $atts['title'] ); ?></span></h3>
    </div>
  </div>
  <?php } ?>

  <?php if($atts['type'] == 'slider') { // Slider grid ?>
  <div<?php echo $id_attr; ?> class="row <?php echo esc_attr( $row_classes ); ?>"<?php echo silver_slider_options_attr( $slider_options ); ?> <?php echo $atts['attrs'] ?>>

  <?php } else if($atts['type'] == 'slider-full') { // Full slider ?>
  <div<?php echo $id_attr; ?> class="<?php echo esc_attr( $row_classes_full ); ?>"<?php echo silver_slider_options_attr( $slider_options ); ?>>

  <?php } else if($atts['type'] == 'masonry') { // Masonry grid ?>
  <div<?php echo $id_attr; ?> class="row <?php echo esc_attr( $row_classes ); ?>" data-packery-options='{"itemSelector": ".col", "gutter": 0, "presentageWidth" : true}'>

  <?php } else if($atts['type'] == 'grid') { ?>
  <div<?php echo $id_attr; ?> class="row <?php echo esc_attr( $row_classes ); ?>">

  <?php } else if($atts['type'] == 'blank') { //Blank type ?>
  <div<?php echo $id_attr; ?> class="container">

  <?php } else { // Normal Rows ?>
  <div<?php echo $id_attr; ?> class="row <?php echo esc_attr( $row_classes ); ?>" <?php echo $atts['attrs'] ?>>
  <?php }
}

function get_silver_repeater_end($type){
  echo '</div>';
}

/**
 * Builds the options of a slider. Every slider in the theme declares its
 * options through this function, so the defaults live in one place.
 *
 * The options are read by assets/js/src/silver-swiper.js, which maps them to
 * Swiper parameters (wrapAround -> loop, pageDots -> pagination, ...).
 *
 * Shortcode attributes can be passed as they are: 'true', 'false' and numeric
 * strings are converted, so the result is always valid JSON.
 *
 * @param array $options Options that differ from the defaults:
 *                       cellAlign (center|left|right), wrapAround, autoPlay
 *                       (false or delay in ms), pauseAutoPlayOnHover,
 *                       prevNextButtons, pageDots, adaptiveHeight, contain,
 *                       groupCells, freeScroll, draggable, dragThreshold,
 *                       asNavFor (selector), parallax, rightToLeft.
 *
 * @return array
 */
function silver_slider_options( $options = array() ) {
	$options = array_merge(
		array(
			'cellAlign'       => 'center',
			'wrapAround'      => false,
			'autoPlay'        => false,
			'prevNextButtons' => true,
			'pageDots'        => true,
			'rightToLeft'     => is_rtl(),
		),
		(array) $options
	);

	foreach ( $options as $key => $value ) {
		if ( 'true' === $value ) {
			$options[ $key ] = true;
		} elseif ( 'false' === $value || '' === $value || null === $value ) {
			$options[ $key ] = false;
		} elseif ( is_string( $value ) && is_numeric( $value ) ) {
			$options[ $key ] = $value + 0;
		}
	}

	// The UX Builder preview sizes its slides before the images are loaded.
	if ( function_exists( 'ux_builder_is_active' ) && ux_builder_is_active() ) {
		$options['imagesLoaded'] = true;
	}

	return apply_filters( 'silver_slider_options', $options );
}

/**
 * Returns the class that pairs a main slider with its thumbnail slider
 * ("Thumbnail Slider" options). Two sliders with the same pair name are linked
 * by assets/js/src/silver-swiper.js.
 *
 * @param string $role 'main', 'thumbnail' or empty for a normal slider.
 * @param string $key  Pair name. Empty pairs the unnamed sliders of the page.
 *
 * @return string Empty when the slider is not part of a pair.
 */
function silver_slider_thumbnail_class( $role, $key = '' ) {
	if ( 'main' !== $role && 'thumbnail' !== $role ) {
		return '';
	}

	$key = sanitize_html_class( sanitize_title( (string) $key ), 'default' );

	return ( 'main' === $role ? 'slider-bullet-' : 'slider-thumbnail-' ) . $key;
}

/**
 * Returns the slider options as an HTML attribute, with a leading space.
 *
 * @param array $options See silver_slider_options().
 *
 * @return string
 */
function silver_slider_options_attr( $options = array() ) {
	return " data-swiper-options='" . esc_attr( wp_json_encode( silver_slider_options( $options ) ) ) . "'";
}

/* Fix Normal Shortcodes */
function silver_contentfix($content){
    if ( ! is_string( $content ) ) {
      return $content;
    }

    $fix = array (
            '<p>_____</p>' => '<div class="is-divider large"></div>',
            '<p>____</p>' => '<div class="is-divider medium"></div>',
            '<p>___</p>' => '<div class="is-divider small"></div>',
            '</div></p>' => '</div>',
            '<p><div' => '<div',
            ']<br />' => ']',
            '<br />[' => '[',
            '<p>[' => '[',
            ']</p>' => ']',

            // For Gutenberg blocks that is encoded by UX Builder.
            '&lt;!&#8211;' => '<!--',
            '&#8211;&gt;' => '-->',
    );

    return strtr( $content, $fix );
}

add_filter( 'the_content', 'silver_contentfix' );
add_filter( 'widget_text', 'silver_contentfix' );
add_filter( 'widget_text', 'do_shortcode' );
add_filter( 'the_excerpt', 'silver_contentfix' );
add_filter( 'the_excerpt', 'do_shortcode' );

/**
 * Remove whitespace characters \r\n\t\f\v from HTML between > and <
 * (Prevents wpautop from adding <p> or <br>)
 *
 * @param $html
 *
 * @return mixed
 */
function silver_sanitize_whitespace_chars( $html ) {
	$html = preg_replace( '/(?<=>)\s+(?=<)/', '', $html );
	return trim( $html );
}

/**
 * CSS of a "Height" option of a media frame drawn with aspect-ratio
 * (.video-fit, .image-cover--ratio, .mfp-iframe-scaler in silver.css).
 * A % of the width (56.25%, or a bare number) goes to the frame's custom
 * property, which the stylesheet turns into an aspect-ratio (padding-top in
 * browsers without it). Any other length (400px, 50vh, calc()) is a fixed
 * height: the property set to "initial" drops the ratio.
 *
 * @param string $value    Option value.
 * @param string $property Custom property of the frame (--sv-image-h...).
 * @return string Declarations ("a: b; c: d"), '' when empty or invalid.
 */
function silver_ratio_height_css( $value, $property ) {
	$value = trim( str_replace( array( '{', '}', '<', '>', ';', '"' ), '', (string) $value ) );
	if ( '' === $value ) return '';

	if ( preg_match( '/^(\d*\.?\d+)\s*%?$/', $value, $match ) ) {
		$height = (float) $match[1];
		if ( $height <= 0 ) return '';
		return $property . ': ' . $height . '; height: auto';
	}

	return $property . ': initial; height: ' . $value;
}

// Get Shortcode Inline CSS
function get_shortcode_inline_css($args){
    $style = '';
      foreach ($args as $key => $value) {
        $unit = array_key_exists( 'unit', $value ) ? $value['unit'] : null;
        if ( ! $value['value'] ) continue;
        // A gradient of a color option: background-image (see silver_css_is_gradient()).
        if ( $value['attribute'] === 'background-color' && function_exists( 'silver_css_is_gradient' ) && silver_css_is_gradient( $value['value'] ) ) {
          $style .= 'background-image:' . trim( $value['value'] ) . ';';
          continue;
        }
        // Radius fields: 1 to 4 corners (silver_css_radius_corners()).
        if ( $value['attribute'] === 'border-radius' && function_exists( 'silver_css_radius_declarations' ) ) {
          $corners = silver_css_radius_declarations( $value['value'], $unit !== null ? $unit : 'px' );
          if ( $corners ) $style .= implode( ';', $corners ) . ';';
          continue;
        }
        // A typed value with its own unit (300px, 20rem, calc(...)) is kept;
        // a number gets the default unit, as before. Invalid values are dropped.
        if ( $unit !== null && ! is_numeric( trim( (string) $value['value'] ) ) ) {
          $css = silver_builder_css_value( $value['value'], $unit );
          if ( $css !== '' ) $style .= $value['attribute'] . ':' . $css . ';';
          continue;
        }
        $style .=  $value['attribute'].':'.$value['value'].$unit.';';
       }
    if($style) return 'style="'.esc_attr($style).'"';
}


// Get Parallax Options
function get_parallax_option($strength){
    return 'data-velocity="0.'.$strength.'"';
}

function silver_get_image_url($id, $size = 'large'){

    if(!$id) return get_template_directory_uri().'/assets/img/missing.jpg';

    if (!is_numeric($id)) {
        return $id;
    } else {
        $image = wp_get_attachment_image_src($id, $size);
        $image = $image ? $image[0] : '';
        return $image;
    }
}

/**
 * An SVG file made safe to print inline: no scripts, no event handlers
 * (onload...), no javascript: links, no embedded HTML (foreignObject).
 *
 * @param string $svg SVG markup.
 * @return string
 */
function silver_sanitize_inline_svg( $svg ) {
	$svg = (string) $svg;
	if ( '' === trim( $svg ) ) {
		return '';
	}

	$remove_tags = array( 'script', 'foreignobject', 'iframe', 'embed', 'object', 'handler', 'listener' );
	$dom         = null;
	$loaded      = false;

	if ( class_exists( 'DOMDocument' ) ) {
		$previous = libxml_use_internal_errors( true );
		$dom      = new DOMDocument();
		// No DTD, no entities, no network (XXE).
		$loaded = $dom->loadXML( $svg, LIBXML_NONET | LIBXML_NOBLANKS );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( $loaded && ( ! $dom->documentElement || 'svg' !== strtolower( $dom->documentElement->localName ) ) ) {
			return ''; // Not an SVG.
		}
	}

	if ( $loaded && $dom instanceof DOMDocument ) {
		$xpath = new DOMXPath( $dom );
		foreach ( iterator_to_array( $xpath->query( '//*' ) ) as $node ) {
			if ( ! $node instanceof DOMElement ) {
				continue;
			}
			if ( in_array( strtolower( $node->localName ), $remove_tags, true ) ) {
				$node->parentNode->removeChild( $node );
				continue;
			}
			/** @var DOMAttr $attr */
			foreach ( iterator_to_array( $node->attributes ) as $attr ) {
				$name  = strtolower( $attr->localName );
				$value = strtolower( preg_replace( '/[\s\x00-\x1f]+/', '', (string) $attr->value ) );
				if (
					0 === strpos( $name, 'on' )
					|| ( in_array( $name, array( 'href', 'src', 'action', 'formaction' ), true ) && preg_match( '/^(javascript|vbscript|data:(?!image\/(png|jpe?g|gif|webp)))/', $value ) )
					|| ( in_array( $name, array( 'values', 'to', 'from', 'by' ), true ) && false !== strpos( $value, 'javascript' ) )
				) {
					$node->removeAttributeNode( $attr );
				}
			}
		}

		return (string) $dom->saveXML( $dom->documentElement );
	}

	// No DOM extension, or not well-formed XML: strip what can run code.
	$svg = preg_replace( '#<(script|foreignObject|iframe|embed|object)\b.*?</\1\s*>#is', '', $svg );
	$svg = preg_replace( '#<(script|foreignObject|iframe|embed|object)\b[^>]*/?>#is', '', $svg );
	$svg = preg_replace( '#\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $svg );
	$svg = preg_replace( '#(href|src)\s*=\s*(["\'])\s*(javascript|vbscript):[^"\']*\2#i', '$1=$2#$2', $svg );

	return $svg;
}

function silver_get_image( $id, $size = 'large', $alt = 'bg_image', $inline = false, $image_title = false ) {

	if ( ! $id ) {
		return '<img src="' . get_template_directory_uri() . '/assets/img/missing.jpg" />';
	}

	$url           = is_numeric( $id ) ? '' : $id;
	$attachment_id = $url ? attachment_url_to_postid( $url ) : (int) $id;
	$attr          = $url ? array( 'alt' => $alt ) : array();
	$title_html    = '';
	if ( $image_title ) {
		$attr['title'] = get_the_title( $attachment_id ?: $id );
		$title_html    = ' title="' . esc_attr( $attr['title'] ) . '"';
	}

	if ( $attachment_id ) {
		if ( ! $url && $inline && 'image/svg+xml' === get_post_mime_type( $attachment_id ) ) {
			$file = get_attached_file( $attachment_id );
			if ( $file && file_exists( $file ) ) {
				return silver_sanitize_inline_svg( file_get_contents( $file ) );
			}
		}

		$limit_width = static function ( $maximum, $dimensions ) {
			return $maximum ? min( $maximum, $dimensions[0] ) : $dimensions[0];
		};
		add_filter( 'max_srcset_image_width', $limit_width, PHP_INT_MAX, 2 );
		try {
			$image = wp_get_attachment_image( $attachment_id, $size ?: 'full', false, $attr );
		} finally {
			remove_filter( 'max_srcset_image_width', $limit_width, PHP_INT_MAX );
		}
		if ( $image || ! $url ) {
			return $image;
		}
	}

	return '<img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '"' . $title_html . '/>';
}

function silver_string_limit_words($string, $word_limit) {
  $words = explode(' ', $string, ($word_limit + 1));
  if(count($words) > $word_limit)
  array_pop($words);
  return implode(' ', $words);
}

/**
 * Retrieves a custom trimmed excerpt from either the post excerpt or the post content.
 *
 * @param int $num_words Optional. Number of words to trim the excerpt to. Default 15.
 *
 * @return string The trimmed excerpt or password protection message.
 */
function silver_get_the_excerpt( $num_words = 15 ) {
	if ( has_excerpt() ) {
		global $post;

		if ( post_password_required( $post ) ) {
			return esc_html__( 'There is no excerpt because this is a protected post.', 'default' );
		}

		return wp_trim_words( $post->post_excerpt, $num_words, apply_filters( 'excerpt_more', ' [&hellip;]' ) );
	} else {
		$excerpt_length_callback = function () use ( $num_words ) {
			return $num_words;
		};
		add_filter( 'excerpt_length', $excerpt_length_callback, PHP_INT_MAX );
		$trimmed_excerpt = get_the_excerpt();
		remove_filter( 'excerpt_length', $excerpt_length_callback, PHP_INT_MAX );

		return $trimmed_excerpt;
	}
}

/* Create RGBA color of a #HEX color */
function silver_hex2rgba($color, $opacity = false) {
  $default = 'rgb(0,0,0)';
  //Return default if no color provided
  if(empty($color))
          return $default;

  //Sanitize $color if "#" is provided
        if ($color[0] == '#' ) {
          $color = substr( $color, 1 );
        }

        //Check if color has 6 or 3 characters and get values
        if (strlen($color) == 6) {
                $hex = array( $color[0] . $color[1], $color[2] . $color[3], $color[4] . $color[5] );
        } elseif ( strlen( $color ) == 3 ) {
                $hex = array( $color[0] . $color[0], $color[1] . $color[1], $color[2] . $color[2] );
        } else {
                return $default;
        }

        //Convert hexadec to rgb
        $rgb =  array_map('hexdec', $hex);

        //Check if opacity is set(rgba or rgb)
        if($opacity){
          if(abs($opacity) > 1)
            $opacity = 1.0;
          $output = 'rgba('.implode(",",$rgb).','.$opacity.')';
        } else {
          $output = 'rgb('.implode(",",$rgb).')';
        }
        //Return rgb(a) color string
        return $output;
}

function silver_fix_span($span){
  switch ($span) {
    case "1/1":
        $span = '12'; break;
    case "1/4":
        $span = '3'; break;
    case "2/4":
         $span ='6'; break;
    case "3/4":
        $span = '9'; break;
    case "1/3":
        $span = '4'; break;
    case "2/3":
         $span = '8'; break;
    case "1/2":
        $span = '6'; break;
    case "1/6":
        $span = '2'; break;
    case "2/6":
         $span = '4'; break;
    case "3/6":
        $span = '6'; break;
    case "4/6":
        $span = '8'; break;
    case "5/6":
        $span = '10'; break;
    case "1/12":
        $span = '1'; break;
    case "2/12":
        $span = '2'; break;
    case "3/12":
        $span = '3'; break;
    case "4/12":
        $span = '4'; break;
    case "5/12":
        $span = '5'; break;
    case "6/12":
        $span = '6'; break;
    case "7/12":
        $span = '7'; break;
    case "8/12":
        $span = '8'; break;
    case "9/12":
        $span = '9'; break;
    case "10/12":
        $span = '10'; break;
     case "11/12":
        $span = '11'; break;
  }
  return $span;
}


function silver_smart_links($link){
    if($link == 'shop' && is_woocommerce_activated()){
      $link = get_permalink( wc_get_page_id( 'shop' ) );
    }
    else if($link == 'cart' && is_woocommerce_activated()) {
      $link = wc_get_cart_url();
    }
    else if($link == 'checkout' && is_woocommerce_activated()) {
      $link = wc_get_checkout_url();
    }
    else if($link == 'account' && is_woocommerce_activated()){
      $link = get_permalink( get_option('woocommerce_myaccount_page_id') );
    }

    else if($link == 'home'){
      $link = get_home_url();
    }

    else if($link == 'blog'){
      $link = get_permalink( get_option( 'page_for_posts' ) );
    }

    else if($link == 'wishlist' && class_exists('YITH_WCWL')){
      $link =  YITH_WCWL()->get_wishlist_url();
    }
    // Get link by page title
    else if(strpos($link, '/') === false && !is_numeric($link)){
      $get_page = silver_get_page_by_title($link);
      if( $get_page ) $link = get_permalink($get_page->ID);
    }

	return esc_url( $link );
}

/**
 * Resolves the "Link" options (builder/shortcodes/commons/links.php) of a
 * shortcode into a URL and the object it points to.
 *
 * Called from ux_builder_shortcode_atts(), so every shortcode that declares a
 * `link` attribute receives the resolved URL without any extra code.
 *
 * @param array $atts Raw shortcode attributes.
 *
 * @return array {
 *     @type string $type        Link type: custom, post, term, archive, author, home or current.
 *     @type string $url         Resolved URL, empty when nothing is selected or the target is gone.
 *     @type string $object_type post_type, taxonomy, post_type_archive, author, home or empty string.
 *     @type int    $object_id   Post, term or user ID, 0 for custom links and archives.
 *     @type string $object_name Post type or taxonomy name.
 * }
 */
function silver_get_link_data( $atts ) {
	$atts = (array) $atts;
	$type = ! empty( $atts['link_type'] ) ? $atts['link_type'] : 'custom';
	$data = array(
		'type'        => $type,
		'url'         => '',
		'object_type' => '',
		'object_id'   => 0,
		'object_name' => '',
	);

	switch ( $type ) {
		case 'post':
			// Post type chosen first (link_post_{type}), else the "all types"
			// field (link_post, also used by older shortcodes).
			$post_type = ! empty( $atts['link_post_type'] ) ? sanitize_key( $atts['link_post_type'] ) : '';
			$typed     = $post_type && ! empty( $atts[ 'link_post_' . $post_type ] );
			$post_id   = $typed ? $atts[ 'link_post_' . $post_type ] : ( $atts['link_post'] ?? 0 );
			$post      = $post_id ? get_post( absint( $post_id ) ) : null;
			if ( $post && $typed && $post->post_type !== $post_type ) {
				$post = null;
			}

			if ( $post && 'publish' === $post->post_status ) {
				$data['url']         = (string) get_permalink( $post );
				$data['object_type'] = 'post_type';
				$data['object_id']   = (int) $post->ID;
				$data['object_name'] = $post->post_type;
			}
			break;

		case 'term':
			// UX Builder does not save default values, so a missing taxonomy
			// means the default one of the `link_taxonomy` option.
			$taxonomy = ! empty( $atts['link_taxonomy'] ) ? $atts['link_taxonomy'] : 'category';
			$term_key = 'link_term_' . $taxonomy;
			$term     = ! empty( $atts[ $term_key ] ) ? get_term( absint( $atts[ $term_key ] ), $taxonomy ) : null;

			if ( $term && ! is_wp_error( $term ) ) {
				$url = get_term_link( $term );

				if ( ! is_wp_error( $url ) ) {
					$data['url']         = $url;
					$data['object_type'] = 'taxonomy';
					$data['object_id']   = (int) $term->term_id;
					$data['object_name'] = $term->taxonomy;
				}
			}
			break;

		case 'archive':
			$post_type = ! empty( $atts['link_archive'] ) ? $atts['link_archive'] : '';
			$url       = $post_type ? get_post_type_archive_link( $post_type ) : false;

			if ( $url ) {
				$data['url']         = $url;
				$data['object_type'] = 'post_type_archive';
				$data['object_name'] = $post_type;
			}
			break;

		case 'author':
			// Author page: a chosen user, or "current" (the author being viewed).
			$author = function_exists( 'silver_ux_author_id' ) ? silver_ux_author_id( $atts['link_author'] ?? '' ) : 0;
			if ( $author && get_userdata( $author ) ) {
				$data['url']         = get_author_posts_url( $author );
				$data['object_type'] = 'author';
				$data['object_id']   = $author;
			}
			break;

		case 'home':
			$data['url']         = home_url( '/' );
			$data['object_type'] = 'home';
			break;

		case 'current':
			$data = array_merge( $data, silver_get_current_link_data() );
			break;

		default:
			$data['type'] = 'custom';
			$data['url']  = isset( $atts['link'] ) ? trim( (string) $atts['link'] ) : '';
	}

	return $data;
}

/**
 * Link of what is being shown: the post of a Posts item or of the loop/single
 * page, else the term, post type archive or blog page that is open.
 *
 * @return array url, object_type, object_id and object_name (see silver_get_link_data()).
 */
function silver_get_current_link_data() {
	$post = get_post();

	// On an archive rendered with a layout page, the loop holds the page:
	// outside a Posts item the current link is the archive's.
	$page_layout = ! empty( $GLOBALS['silver_content_archive_query'] );

	if ( $post && ( ! empty( $GLOBALS['silver_ux_posts_item'] ) || ( ! $page_layout && ( in_the_loop() || is_singular() ) ) ) ) {
		return array(
			'url'         => (string) get_permalink( $post ),
			'object_type' => 'post_type',
			'object_id'   => (int) $post->ID,
			'object_name' => $post->post_type,
		);
	}

	$object = get_queried_object();

	if ( $object instanceof WP_Term ) {
		$url = get_term_link( $object );
		if ( ! is_wp_error( $url ) ) {
			return array(
				'url'         => $url,
				'object_type' => 'taxonomy',
				'object_id'   => (int) $object->term_id,
				'object_name' => $object->taxonomy,
			);
		}
	}

	if ( is_post_type_archive() ) {
		$post_type = get_query_var( 'post_type' );
		$post_type = is_array( $post_type ) ? reset( $post_type ) : $post_type;
		$url       = $post_type ? get_post_type_archive_link( $post_type ) : false;
		if ( $url ) {
			return array(
				'url'         => $url,
				'object_type' => 'post_type_archive',
				'object_id'   => 0,
				'object_name' => $post_type,
			);
		}
	}

	if ( is_home() && get_option( 'page_for_posts' ) ) {
		$page_id = (int) get_option( 'page_for_posts' );
		return array(
			'url'         => (string) get_permalink( $page_id ),
			'object_type' => 'post_type',
			'object_id'   => $page_id,
			'object_name' => 'page',
		);
	}

	// Builder previews and other pages fall back to the global post.
	return $post ? array(
		'url'         => (string) get_permalink( $post ),
		'object_type' => 'post_type',
		'object_id'   => (int) $post->ID,
		'object_name' => $post->post_type,
	) : array();
}

/**
 * Returns the name of the object the "Link" options point to: the post title,
 * the term name or the label of the post type archive.
 *
 * @param array $atts Raw shortcode attributes.
 *
 * @return string Empty for custom links, or when nothing is selected or the target is gone.
 */
function silver_get_link_title( $atts ) {
	$data = silver_get_link_data( $atts );

	switch ( $data['object_type'] ) {
		case 'post_type':
			return (string) get_the_title( $data['object_id'] );

		case 'taxonomy':
			$term = get_term( $data['object_id'], $data['object_name'] );

			return ( $term && ! is_wp_error( $term ) ) ? (string) $term->name : '';

		case 'post_type_archive':
			$post_type = get_post_type_object( $data['object_name'] );

			return $post_type ? esc_html( $post_type->labels->name ) : '';

		case 'author':
			return esc_html( (string) get_the_author_meta( 'display_name', $data['object_id'] ) );

		case 'home':
			return (string) get_bloginfo( 'name' );
	}

	return '';
}

/**
 * Accessible name (aria-label) of a link from the "Link" options.
 *
 * @param array $atts   Raw shortcode attributes (link_label, link_type...).
 * @param bool  $derive For links without text of their own (stretched links):
 *                      fall back to the name of the linked post, term,
 *                      archive or site when the Label option is empty.
 *
 * @return string Plain text, empty when there is no label.
 */
function silver_get_link_label( $atts, $derive = false ) {
	$atts  = (array) $atts;
	$label = isset( $atts['link_label'] ) ? (string) $atts['link_label'] : '';

	if ( '' === trim( $label ) && $derive ) {
		$label = html_entity_decode( silver_get_link_title( $atts ), ENT_QUOTES, 'UTF-8' );
	}

	return trim( wp_strip_all_tags( $label ) );
}

/**
 * ` aria-label="..."` for the Label option of the "Link" options, or ''.
 *
 * @param string $label Value of the link_label attribute.
 *
 * @return string
 */
function silver_link_label_attr( $label ) {
	$label = silver_get_link_label( array( 'link_label' => $label ) );

	return '' !== $label ? ' aria-label="' . esc_attr( $label ) . '"' : '';
}

function silver_to_dashed($className) {
   return strtolower(preg_replace('/([\S\s])\s/', '$1-', $className));
}

function silver_to_underscore( $className ) {
	return strtolower( preg_replace( '/([\S\s])\s/', '$1_', $className ) );
}

/*
function silver_get_gradient($primary){ ?>
  <style>
    .target{
      background: <?php echo $primary; ?>
      background: -moz-linear-gradient(<?php echo $direction; ?>, <?php echo $primary; ?> 0%, <?php echo $secondary; ?> 100%);
      background: -webkit-linear-gradient(<?php echo $direction; ?>, <?php echo $primary; ?> 0%, <?php echo $secondary; ?> 100%);
      background: linear-gradient(<?php echo $direction; ?>, <?php echo $primary; ?> 0%, <?php echo $secondary; ?> 100%);
    }
  </style>
  <?php
} */

/**
 * Parse rel attribute values based on target value.
 * Adds 'noopener' to rel when target is _blank.
 *
 * @deprecated 3.18 In favor of silver_html_atts()
 *
 * @param array $link_atts Link attributes 'target' and 'rel'.
 * @param bool  $trim      Trim start and end whitespaces?
 *
 * @return string Parsed target/rel string.
 */
function silver_parse_target_rel( array $link_atts, $trim = false ) {
	$attrs = array();

	if ( $link_atts['target'] == '_blank' ) {
		$attrs[]            = sprintf( 'target="%s"', esc_attr( $link_atts['target'] ) );
		$link_atts['rel'][] = 'noopener';
	}

	if ( isset( $link_atts['rel'] ) && is_array( $link_atts['rel'] ) && ! empty( array_filter( $link_atts['rel'] ) ) ) {
		$relations = array_unique( array_filter( $link_atts['rel'] ) );
		$rel       = implode( ' ', $relations );
		$attrs[]   = sprintf( 'rel="%s"', esc_attr( $rel ) );
	}

	$attrs = ! empty( $attrs ) ? ' ' . implode( ' ', $attrs ) . ' ' : ' ';

	return $trim ? trim( $attrs ) : $attrs;
}

/**
 * Returns the collection of ux_products shortcode box item hooks.
 *
 * @return array
 */
function silver_ux_product_box_items() {

	return array(
		'cat'              => array(
			'tag'      => 'woocommerce_shop_loop_item_title',
			'function' => 'silver_woocommerce_shop_loop_category',
		),
		'title'            => array(
			'tag'      => 'woocommerce_shop_loop_item_title',
			'function' => 'woocommerce_template_loop_product_title',
		),
		'rating'           => array(
			'tag'      => 'woocommerce_after_shop_loop_item_title',
			'function' => 'woocommerce_template_loop_rating',
		),
		'price'            => array(
			'tag'      => 'woocommerce_after_shop_loop_item_title',
			'function' => 'woocommerce_template_loop_price',
		),
		'add_to_cart'      => array(
			'tag'      => 'silver_product_box_after',
			'function' => 'silver_woocommerce_shop_loop_button',
		),
		'add_to_cart_icon' => array(
			'tag'      => 'silver_product_box_actions',
			'function' => 'silver_product_box_actions_add_to_cart',
		),
		'quick_view'       => array(
			'tag'      => 'silver_product_box_actions',
			'function' => 'silver_lightbox_button',
		),
	);
}

/**
 * Starts the toggle of box item hooks.
 *
 * @param array $items A collection of box items of a specific element.
 *
 * @return array $items Box items with additional data.
 */
function silver_box_item_toggle_start( $items ) {

	foreach ( $items as $key => $data ) {
		if ( isset( $data['show'] ) && ! $data['show'] ) {
			$priority = has_action( $data['tag'], $data['function'] );
			if ( $priority !== false ) {
				remove_action( $data['tag'], $data['function'], $priority );
				$items[ $key ]['priority'] = $priority;
				$items[ $key ]['re_hook']  = true;
			}
		}
	}

	return $items;
}

/**
 * Ends the toggle of box item hooks.
 *
 * @param array $items A collection of box items of a specific element.
 */
function silver_box_item_toggle_end( $items ) {
	foreach ( $items as $item ) {
		if ( isset( $item['re_hook'] ) && $item['re_hook'] == true ) {
			add_action( $item['tag'], $item['function'], $item['priority'] );
		}
	}
}

/**
 * Inserts items at offset in an associative array.
 *
 * @param array $array
 * @param array $values
 * @param int $offset
 * @return array
 */
function silver_array_insert( array $array, array $values, $offset ) {
  return array_slice( $array, 0, $offset, true ) + $values + array_slice( $array, $offset, null, true );
}

/**
 * Checks if a specific multi-gallery option is enabled.
 *
 * Determines whether a specific gallery type has been enabled for separate lightbox display.
 *
 * @since 3.20.0
 *
 * @param string $gallery_type The gallery type to check ('gallery' or 'banner-grid').
 * @return bool True if the specified gallery type is enabled, false otherwise
 */
function silver_is_multi_gallery( $gallery_type ) {
	return in_array( $gallery_type, get_theme_mod( 'flatsome_separate_lightbox_galleries', [] ), true );
}

/**
 * Attributes of the Box Shadow group (inc/builder/shortcodes/commons/box-shadow.php),
 * to add to the defaults of a shortcode.
 *
 * @return array
 */
function silver_builder_box_shadow_atts() {
  return array(
    'shadow'        => '',
    'shadow_x'      => '0',
    'shadow_y'      => '8',
    'shadow_blur'   => '24',
    'shadow_spread' => '0',
    'shadow_color'  => 'rgba(0,0,0,0.15)',
    'shadow_inset'  => 'false',
    'shadow_hover'  => '',
    'shadow_hover_x'      => '0',
    'shadow_hover_y'      => '14',
    'shadow_hover_blur'   => '28',
    'shadow_hover_spread' => '0',
    'shadow_hover_color'  => 'rgba(0,0,0,0.2)',
    'shadow_hover_inset'  => 'false',
    'box_overflow'  => '',
    'box_overflow__md' => '',
    'box_overflow__ml' => '',
    'box_overflow__lg' => '',
  );
}

/**
 * Overflow of the Box Shadow group per screen, mobile-first (index 0 =
 * box_overflow, then __md, __ml, __lg); only valid values ('' = the
 * stylesheet's, or the smaller screen's).
 *
 * @param array $atts Shortcode attributes.
 * @return array Breakpoint index => value.
 */
function silver_builder_box_overflow( $atts ) {
  $atts   = (array) $atts;
  $values = array();
  foreach ( array( '', '__md', '__ml', '__lg' ) as $index => $suffix ) {
    $value = isset( $atts[ 'box_overflow' . $suffix ] ) ? (string) $atts[ 'box_overflow' . $suffix ] : '';
    if ( in_array( $value, array( 'visible', 'hidden', 'clip', 'auto' ), true ) ) $values[ $index ] = $value;
  }
  return $values;
}

/**
 * CSS of the responsive Overflow of the Box Shadow group.
 *
 * @param string $target Full selector of the part.
 * @param array  $atts   Shortcode attributes.
 * @return string
 */
function silver_builder_box_overflow_css( $target, $atts ) {
  $values = silver_builder_box_overflow( $atts );
  if ( ! $values ) return '';
  $breakpoints = array_values( get_ux_builder_breakpoints() );
  $css      = '';
  $previous = '';
  foreach ( $values as $index => $value ) {
    if ( $value === $previous ) continue;
    $previous = $value;
    $rule = $target . '{overflow:' . $value . '}';
    $css .= $index > 0 && isset( $breakpoints[ $index - 1 ] )
      ? '@media (min-width:' . (int) $breakpoints[ $index - 1 ]['width'] . 'px){' . $rule . '}'
      : $rule;
  }
  return $css;
}

/**
 * box-shadow value of a Box Shadow level: 1-5 (the Depth shadows,
 * .box-shadow-N in silver.css), "none", or "custom" from the custom fields.
 *
 * @param string $level  Level.
 * @param array  $atts   Shortcode attributes (custom fields).
 * @param string $prefix Prefix of the custom fields: "shadow_" or "shadow_hover_".
 * @return string '' when unknown.
 */
function silver_builder_box_shadow_value( $level, $atts = array(), $prefix = 'shadow_' ) {
  $levels = array(
    '1'    => '0 1px 3px -2px rgba(0,0,0,.12), 0 1px 2px rgba(0,0,0,.24)',
    '2'    => '0 3px 6px -4px rgba(0,0,0,.16), 0 3px 6px rgba(0,0,0,.23)',
    '3'    => '0 10px 20px rgba(0,0,0,.19), 0 6px 6px rgba(0,0,0,.22)',
    '4'    => '0 14px 28px rgba(0,0,0,.25), 0 10px 10px rgba(0,0,0,.1)',
    '5'    => '0 30px 40px 0 rgba(0,0,0,.2)',
    'none' => 'none',
    // Theme shadows (silver-modern.css, silver-vivid.css): their values when off.
    'sm'   => 'var(--sv-shadow-sm, 0 1px 2px rgba(15, 23, 42, 0.05))',
    'md'   => 'var(--sv-shadow, 0 4px 12px -2px rgba(15, 23, 42, 0.08), 0 2px 4px -2px rgba(15, 23, 42, 0.04))',
    'lg'   => 'var(--sv-shadow-lg, 0 12px 32px -8px rgba(15, 23, 42, 0.16), 0 0 0 1px rgba(15, 23, 42, 0.04))',
    'glow' => 'var(--sv-shadow, 0 4px 12px -2px rgba(15, 23, 42, 0.08), 0 2px 4px -2px rgba(15, 23, 42, 0.04)), var(--sv-glow, 0 0 #0000)',
  );
  $level = (string) $level;
  if ( isset( $levels[ $level ] ) ) return $levels[ $level ];
  if ( 'custom' !== $level ) return '';

  $px = static function ( $key, $default ) use ( $atts ) {
    $value = isset( $atts[ $key ] ) && is_numeric( $atts[ $key ] ) ? (float) $atts[ $key ] : $default;
    return ( 0.0 === (float) $value ? '0' : rtrim( rtrim( number_format( $value, 2, '.', '' ), '0' ), '.' ) . 'px' );
  };
  // Defaults of the builder fields (the builder does not save a default value).
  $hover = 'shadow_hover_' === $prefix;
  $d     = $hover
    ? array( 'x' => 0, 'y' => 14, 'blur' => 28, 'spread' => 0, 'color' => 'rgba(0,0,0,0.2)' )
    : array( 'x' => 0, 'y' => 8, 'blur' => 24, 'spread' => 0, 'color' => 'rgba(0,0,0,0.15)' );
  $prefix = $hover ? 'shadow_hover_' : 'shadow_';
  $color = isset( $atts[ $prefix . 'color' ] ) ? trim( (string) $atts[ $prefix . 'color' ] ) : '';
  // A color of the picker: rgb()/rgba()/hsl()/hex/var(), nothing else.
  if ( ! preg_match( '/^(#[0-9a-f]{3,8}|(rgba?|hsla?)\([\d\s.,%\/]+\)|var\(--[\w-]+\))$/i', $color ) ) {
    $color = $d['color'];
  }
  $inset = isset( $atts[ $prefix . 'inset' ] ) && 'true' === $atts[ $prefix . 'inset' ] ? 'inset ' : '';

  return $inset . $px( $prefix . 'x', $d['x'] ) . ' ' . $px( $prefix . 'y', $d['y'] ) . ' ' . $px( $prefix . 'blur', $d['blur'] ) . ' ' . $px( $prefix . 'spread', $d['spread'] ) . ' ' . $color;
}

/**
 * Style tag of the Box Shadow group of an element: its shadow, the hover
 * shadow, the responsive Overflow.
 *
 * @param string      $id             Element ID (without #).
 * @param array       $atts           Shortcode attributes.
 * @param string      $selector       Part that gets the shadow, after #id ('' = the element).
 * @param string|null $hover_selector Part hovered, after #id (e.g. "> .col > .col-inner:hover"
 *                                    for each column of a row); null = #id:hover {$selector}.
 * @return string '' without a shadow.
 */
function silver_builder_box_shadow_style( $id, $atts, $selector = '', $hover_selector = null ) {
  $shadow = silver_builder_box_shadow_value( isset( $atts['shadow'] ) ? $atts['shadow'] : '', $atts );
  $hover  = silver_builder_box_shadow_value( isset( $atts['shadow_hover'] ) ? $atts['shadow_hover'] : '', $atts, 'shadow_hover_' );
  $target   = '#' . $id . ( '' !== $selector ? ' ' . $selector : '' );
  $overflow = silver_builder_box_overflow_css( $target, $atts );
  if ( '' === $shadow && '' === $hover ) {
    // Overflow alone (on the same part as the shadow).
    return '' === $overflow ? '' : '<style>' . $overflow . '</style>';
  }

  $hovered = null !== $hover_selector
    ? '#' . $id . ' ' . $hover_selector
    : '#' . $id . ':hover' . ( '' !== $selector ? ' ' . $selector : '' );
  $css    = $target . '{' . ( '' !== $shadow ? 'box-shadow:' . $shadow . ';' : '' ) . 'transition:box-shadow .3s}' . $overflow;
  if ( '' !== $hover ) $css .= $hovered . '{box-shadow:' . $hover . '}';
  // Moving is a choice of the visitor's system: none with reduced motion.

  return '<style>' . $css . '</style>';
}

/**
 * Whether the Box Shadow group of an element prints CSS (to give it an ID).
 *
 * @param array $atts Shortcode attributes.
 * @return bool
 */
function silver_builder_has_box_shadow( $atts ) {
  $atts = (array) $atts;
  return ! empty( $atts['shadow'] ) || ! empty( $atts['shadow_hover'] )
    || array() !== silver_builder_box_overflow( $atts );
}

/**
 * Elements whose Box Shadow group is printed after their render
 * (silver_builder_box_shadow_tag()), without code in the shortcode itself:
 * tag => array( part with the shadow after #id, class of the element that
 * gets the ID ('' = the first element), part hovered after #id or null ).
 * The other elements print it themselves (Container, Row, Col, Section,
 * Stack, Image, Image Box, Icon Box, Testimonial, Button) or through
 * get_silver_repeater_start() (Posts, Blog posts, Products, Product
 * categories, Terms, Gallery: each item).
 *
 * @return array
 */
function silver_builder_box_shadow_tags() {
  return array(
    'ux_banner'      => array( '', '', null ),
    'col_grid'       => array( '> .col-inner', '', null ),
    'text_box'       => array( '.text-box-content', '', null ),
    'ux_price_table' => array( '> div:first-child', '', null ),
    'team_member'    => array( '', '', null ),
    'ux_video'       => array( '', '', null ),
    'map'            => array( '', '', null ),
    'message_box'    => array( '', '', null ),
    'accordion'      => array( '', 'accordion', null ),
    'tabgroup'       => array( '> .tab-panels', '', null ),
    'ux_menu'        => array( '', '', null ),
    'ux_wp_menu'     => array( '', '', null ),
    'ux_hotspot'     => array( 'a', '', null ),
    // Added by inc/builder/option-normalize.php.
    // Each banner, like the old Depth option (row-box-shadow-N).
    'ux_banner_grid' => array( '.col > .col-inner', '', '.col > .col-inner:hover' ),
    'ux_slider'      => array( '', '', null ),
    'title'          => array( '', '', null ),
    'ux_text'        => array( '', '', null ),
    'search'         => array( '', '', null ),
    'ux_counter'     => array( '', '', null ),
  );
}

/**
 * Box Shadow of the elements of silver_builder_box_shadow_tags(): the ID of
 * the element (its own, else a new one) and the style tag after the output.
 *
 * @param string       $output Shortcode output.
 * @param string       $tag    Shortcode tag.
 * @param array|string $attr   Shortcode attributes.
 * @return string
 */
function silver_builder_box_shadow_tag( $output, $tag, $attr ) {
  $tags = silver_builder_box_shadow_tags();
  if ( ! isset( $tags[ $tag ] ) || ! is_array( $attr ) || ! silver_builder_has_box_shadow( $attr ) || '' === trim( (string) $output ) ) {
    return $output;
  }
  list( $selector, $root_class, $hover_selector ) = $tags[ $tag ];

  // The element: the first tag (style / script tags left out), or the first
  // one with the class.
  $pattern = '' === $root_class
    ? '/<(?!\/|style\b|script\b|!--)([a-z][a-z0-9]*)\b[^>]*>/i'
    : '/<([a-z][a-z0-9]*)\b[^>]*\bclass="(?:[^"]*\s)?' . preg_quote( $root_class, '/' ) . '(?:\s[^"]*)?"[^>]*>/i';
  // Skip the leading style / script blocks for the first-tag case.
  $offset = 0;
  if ( '' === $root_class && preg_match( '/^\s*(?:<(style|script)\b.*?<\/\1>\s*)+/is', $output, $lead ) ) {
    $offset = strlen( $lead[0] );
  }
  if ( ! preg_match( $pattern, $output, $match, PREG_OFFSET_CAPTURE, $offset ) ) {
    return $output;
  }
  $open = $match[0][0];
  if ( preg_match( '/\sid="([^"]+)"/', $open, $id ) ) {
    $id = $id[1];
  } else {
    $id     = sanitize_html_class( $tag ) . '-' . wp_rand();
    $tag_at = $match[0][1] + 1 + strlen( $match[1][0] );
    $output = substr_replace( $output, ' id="' . esc_attr( $id ) . '"', $tag_at, 0 );
  }

  return $output . silver_builder_box_shadow_style( $id, $attr, $selector, $hover_selector );
}
add_filter( 'do_shortcode_tag', 'silver_builder_box_shadow_tag', 10, 3 );

/**
 * Style tag of the Box group (box_bg, box_padding, box_border,
 * box_border_style, box_border_color, box_radius) of Icon Box and Image Box,
 * per screen, on the element itself. Only the options set print CSS; border
 * style and color only with a width.
 *
 * @param string $id                   Element ID.
 * @param array  $box_atts             Shortcode attributes, empty values left out.
 * @param string $default_border_color Border color without Box border color
 *                                     ('' = the stylesheet's).
 * @param bool   $clip                 Clip the content to the rounded corners.
 * @return string '' when nothing is set.
 */
function silver_builder_box_style( $id, $box_atts, $default_border_color = '', $clip = false ) {
  $box_set = static function ( $name ) use ( &$box_atts ) {
    return (bool) preg_grep( '/^' . $name . '(__(?:sm|md|ml|lg))?$/', array_keys( $box_atts ) );
  };
  // The slider default (0) prints nothing.
  if ( isset( $box_atts['box_radius'] ) && '0' === (string) $box_atts['box_radius'] ) unset( $box_atts['box_radius'] );
  if ( ! ( $box_set( 'box_bg' ) || $box_set( 'box_padding' ) || $box_set( 'box_border' ) || $box_set( 'box_radius' ) ) ) {
    return '';
  }

  $box_rules = array(
    'box_bg'      => array( 'selector' => '', 'property' => 'background-color' ),
    'box_padding' => array( 'selector' => '', 'property' => 'padding' ),
    'box_radius'  => array( 'selector' => '', 'property' => 'border-radius', 'unit' => 'px', 'css_value' => true ),
  );
  if ( $box_set( 'box_border' ) ) {
    $box_rules += array(
      'box_border'       => array( 'selector' => '', 'property' => 'border-width' ),
      'box_border_style' => array( 'selector' => '', 'property' => 'border-style' ),
      'box_border_color' => array( 'selector' => '', 'property' => 'border-color' ),
    );
    // Solid is the option default, which UX Builder does not save.
    if ( empty( $box_atts['box_border_style'] ) ) $box_atts['box_border_style'] = 'solid';
    foreach ( preg_grep( '/^box_border_style(__(?:sm|md|ml|lg))?$/', array_keys( $box_atts ) ) as $key ) {
      if ( ! in_array( $box_atts[ $key ], array( 'solid', 'dashed', 'dotted', 'double' ), true ) ) unset( $box_atts[ $key ] );
    }
    if ( '' !== $default_border_color && empty( $box_atts['box_border_color'] ) ) $box_atts['box_border_color'] = $default_border_color;
    // A border set only for a larger screen: width 0 below it, else the
    // solid style would draw a medium (3px) border there.
    if ( ! isset( $box_atts['box_border'] ) ) $box_atts['box_border'] = '0';
  }
  $has_radius = $box_set( 'box_radius' );
  $box_atts  += array_fill_keys( array_keys( $box_rules ), '' );
  $style      = ux_builder_element_style_tag( $id, $box_rules, $box_atts );
  if ( $clip && $has_radius ) {
    $style .= '<style>#' . $id . '{overflow:hidden}</style>';
  }
  return $style;
}
