<?php

// [title]

function title_shortcode($atts, $content = null)

{

  extract(ux_builder_shortcode_atts(array(

    '_id' => 'title-' . rand(),

    'text' => 'Lorem ipsum dolor sit amet...',

    'highlight_text' => '',
    'highlight_color' => '',

    'text_source' => 'custom',

    'tag_name' => 'h2',

    'style' => 'simple',

    'size' => '100',

    'margin_top' => '',

    'margin_bottom' => '',

    'color' => '',

    'width' => '',

    'icon' => '',

    'icon_pos' => '',

    'link_text' => '',

    'link' => '',

    'link_label' => '',

    'target' => '',

    'rel' => '',

    'class' => '',

    'visibility' => '',

    // Deprecated.

    'letter_case' => '',

    'sub_text' => '',

  ), $atts));



  // Tiêu đề động: lấy tên của bài viết / term / archive đã chọn ở nhóm Link.

  // Link type là custom, hoặc đối tượng không còn tồn tại, thì dùng text đã nhập.

  if ($text_source === 'link') {

    $link_title = silver_get_link_title($atts);

    if ($link_title !== '') $text = $link_title;
  }



  // Cho phép cả div và p (h5, h6 giữ lại để tương thích dữ liệu cũ).

  $allowed_tags = array('h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'p');

  $tag_name     = trim($tag_name);

  if (! in_array($tag_name, $allowed_tags, true)) $tag_name = 'h3';



  $classes = array('section-title-container');

  if ($class) $classes[] = $class;

  if ($visibility) $classes[] = $visibility;

  if ($link_text) $classes[] = 'section-title-has-link';

  $classes = implode(' ', $classes);



  $link_atts   = array(

    'class'  => 'section-title-link',

    'href'   => esc_url($link),

    'target' => esc_attr($target),

    'rel'    => array(esc_attr($rel)),

    'aria-label' => esc_attr(trim(wp_strip_all_tags($link_label))),

  );

  $link_output = '';

  if ($link_text) {

    $link_output = sprintf(

      '<a %s>%s%s</a>',

      silver_html_atts($link_atts),

      wp_kses_post($link_text),

      get_silver_icon('icon-angle-right')

    );
  }



  $small_text = '';

  if ($sub_text) $small_text = '<small class="sub-title">' . wp_kses_post($atts['sub_text']) . '</small>';



  if ($icon) $icon = get_silver_icon($icon);



  // fix old

  if ($style == 'bold_center') $style = 'bold-center';



  $css_args = array(

    array('attribute' => 'margin-top', 'value' => $margin_top),

    array('attribute' => 'margin-bottom', 'value' => $margin_bottom),

  );



  if ($width) {

    $css_args[] = array('attribute' => 'max-width', 'value' => $width);
  }



  $css_args_title = array();



  // The old size in % gives way to Font size tiêu đề (title_font_size, per
  // screen): its inline style would override the new rules.
  $has_title_font_size = is_array($atts) && preg_grep('/^title_font_size(__(sm|md|ml|lg))?$/', array_keys(array_filter($atts, 'strlen')));

  if ($size !== '100' && ! $has_title_font_size) {

    $css_args_title[] = array('attribute' => 'font-size', 'value' => $size, 'unit' => '%');
  }

  if ($color) {

    $css_args_title[] = array('attribute' => 'color', 'value' => $color);
  }



  // Phần tử 1: tiêu đề

  $title_text = wp_kses_post($text);

  $highlight_text = trim($highlight_text);

  if ($highlight_text !== '') {

    $highlight_style = '';

    $highlight_color = trim($highlight_color);

    if ($highlight_color !== '' && strpos($highlight_color, ';') === false) {

      $declaration = 'color:' . $highlight_color;

      // The picker also emits numeric RGB(A), which some WordPress versions filter out.
      if (! preg_match('/\Argba?\([0-9.,%\s]+\)\z/i', $highlight_color)) {
        $declaration = safecss_filter_attr($declaration);
      }

      if ($declaration !== '') {
        $highlight_style = ' style="' . esc_attr($declaration) . '"';
      }
    }

    $title_text .= ($title_text !== '' ? ' ' : '') . '<span class="primary-color"' . $highlight_style . '>'
      . esc_html($highlight_text) . '</span>';
  }

  // Icon left (default) or right of the title text (before the small text).
  $icon_right = $icon && $icon_pos === 'right';

  $title_output = '<' . $tag_name . ' class="section-title section-title-' . esc_attr($style) . ($icon_right ? ' has-icon-right' : '') . '">'

    . '<b aria-hidden="true"></b>'

    . '<span class="section-title-main" ' . get_shortcode_inline_css($css_args_title) . '>'

    . ($icon_right ? $title_text . $icon : $icon . $title_text) . $small_text

    . '</span>'

    . '<b aria-hidden="true"></b>'

    . '</' . $tag_name . '>';



  // Text align (Simple only), per screen. Inherit is the default: no CSS
  // until a screen sets one, then a larger screen can go back to inherit.
  $align_values = array();
  if ($style === 'simple' && is_array($atts)) {
    $previous_align = 'inherit';
    foreach (silver_responsive_filled($atts, 'text_align', 'inherit') as $index => $align) {
      if (! in_array($align, array('inherit', 'left', 'center', 'right'), true)) $align = 'inherit';
      if ($align !== $previous_align) {
        $align_values[$index] = $align;
        $previous_align = $align;
      }
    }
  }

  // Responsive color / width (larger screens).

  $responsive_style = silver_responsive_style_tag($_id, $atts, array(

    'color' => array('selector' => '.section-title-main', 'property' => 'color', 'only_overrides' => true),

    'width' => array('selector' => '', 'property' => 'max-width', 'only_overrides' => true),

    'text_align' => array(
      'selector'  => '> .section-title',
      'values'    => $align_values,
      'important' => false,
      'map'       => array(
        'inherit' => 'text-align: inherit',
        'left'    => 'text-align: left',
        'center'  => 'text-align: center',
        'right'   => 'text-align: right',
      ),
    ),

  ));

  // Icon size and gap, per screen (only when an icon and a value are set).
  if ($icon && is_array($atts)) {
    $filled = array_keys(array_filter($atts, 'strlen'));
    $icon_rules = array();
    if (preg_grep('/^icon_size(__(?:sm|md|ml|lg))?$/', $filled)) {
      $atts += array('icon_size' => '');
      $icon_rules['icon_size'] = array(
        'selector'  => '.section-title-main > i',
        'important' => false,
        'callback'  => static function ($value) {
          $css = silver_builder_css_value($value, 'px');
          return $css !== '' ? 'font-size: ' . $css : '';
        },
      );
    }
    if (preg_grep('/^icon_gap(__(?:sm|md|ml|lg))?$/', $filled)) {
      $atts += array('icon_gap' => '');
      $icon_rules['icon_gap'] = array(
        'selector'  => '&',
        'important' => false,
        'callback'  => static function ($value) {
          $css = silver_builder_css_value($value, 'px');
          return $css !== '' ? '--title-icon-gap: ' . $css : '';
        },
      );
    }
    if ($icon_rules) {
      $responsive_style .= silver_responsive_style_tag($_id, $atts, $icon_rules);
    }
  }



  // Phần tử 2: link ($link_output) nằm ngoài tiêu đề

  return '<div' . ($_id ? ' id="' . esc_attr($_id) . '"' : '') . ' class="' . esc_attr($classes) . '" ' . get_shortcode_inline_css($css_args) . '>'

    . $title_output

    . $link_output

    . $responsive_style

    . '</div>';
}

add_shortcode('title', 'title_shortcode');





// [divider]

function divider_shortcode($atts, $content = null)

{

  extract(ux_builder_shortcode_atts(array(

    'width' => '',

    'height' => '',

    'margin' => '',

    'align' => '',

    'color' => '',

  ), $atts));



  $align_end = '';

  $align_start = '';





  // Fallback

  if ($width == 'full') $width = '100%';



  $css_args = array(

    array('attribute' => 'margin-top', 'value' => $margin),

    array('attribute' => 'margin-bottom', 'value' => $margin),

    array('attribute' => 'max-width', 'value' => $width),

    array('attribute' => 'height', 'value' => $height),

    array('attribute' => 'background-color', 'value' => $color),

  );



  if ($align === 'center') {

    $align_start = '<div class="text-center">';

    $align_end = '</div>';
  }

  if ($align === 'right') {

    $align_start = '<div class="text-right">';

    $align_end = '</div>';
  }



  // Responsive align / width / height / color (larger screens).

  $id_attr          = '';

  $responsive_style = '';

  if (silver_responsive_any_overrides((array) $atts, array('align', 'width', 'height', 'color'))) {

    $id               = 'divider-' . wp_rand();

    $id_attr          = ' id="' . esc_attr($id) . '"';

    $responsive_style = silver_responsive_style_tag($id, (array) $atts, array(

      'align'  => array(

        'selector'       => '',

        'only_overrides' => true,

        'map'            => array(

          'left'   => 'margin-left: 0; margin-right: auto',

          'center' => 'margin-left: auto; margin-right: auto',

          'right'  => 'margin-left: auto; margin-right: 0',

        ),

      ),

      'width'  => array('selector' => '', 'property' => 'max-width', 'only_overrides' => true, 'default' => '30px'),

      'height' => array('selector' => '', 'property' => 'height', 'only_overrides' => true, 'default' => '3px'),

      'color'  => array('selector' => '', 'property' => 'background-color', 'only_overrides' => true),

    ));
  }



  return $align_start . '<div' . $id_attr . ' class="is-divider divider clearfix" ' . get_shortcode_inline_css($css_args) . '></div>' . $align_end . $responsive_style;
}

add_shortcode('divider', 'divider_shortcode');
