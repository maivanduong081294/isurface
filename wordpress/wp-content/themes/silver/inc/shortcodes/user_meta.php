<?php

/**
 * [user_meta] — một thông tin trong hồ sơ người dùng: đổi ở hồ sơ thì mọi chỗ
 * dùng element này đổi theo.
 *
 * Chỉ in các trường có trong silver_user_meta_fields(). Không nhận tên trường
 * tùy ý: bảng user meta có cả phiên đăng nhập, quyền và email.
 */

/**
 * Các trường được phép hiện ra trang: khóa => nhãn trong UX Builder.
 *
 * @return array
 */
function silver_user_meta_fields()
{
  return array(
    'name' => __('Tên hiển thị', 'silver'),
    'job'  => __('Chức danh', 'silver'),
    'bio'  => __('Tiểu sử', 'silver'),
  );
}

/**
 * Giá trị một trường, đã escape.
 *
 * @param int    $user_id User ID.
 * @param string $field   Khóa trong silver_user_meta_fields().
 * @return string HTML, '' khi trường trống hoặc không được phép.
 */
function silver_user_meta_value($user_id, $field)
{
  $user = $user_id ? get_userdata($user_id) : false;
  if (! $user) return '';

  switch ($field) {
    case 'name':
      return esc_html(trim($user->display_name));
    case 'job':
      return esc_html(trim((string) get_user_meta($user->ID, SILVER_AUTHOR_JOB, true)));
    case 'bio':
      // Thẻ inline của ô Tiểu sử (a, strong, em...); xuống dòng thành <br>.
      return nl2br(wp_kses(trim((string) $user->description), 'user_description'));
  }
  return '';
}

/** User Meta dùng chung nhóm Khoảng cách, Màu nền, Màu chữ và Căn chữ. */
function silver_user_meta_option_groups($map)
{
  foreach (array('tags', 'color', 'align') as $list) {
    if (isset($map[$list])) $map[$list][] = 'user_meta';
  }
  return $map;
}
add_filter('silver_spacing_map', 'silver_user_meta_option_groups');
add_filter('silver_background_map', 'silver_user_meta_option_groups');
add_filter('silver_text_map', 'silver_user_meta_option_groups');

// [user_meta]
function silver_user_meta_shortcode($atts, $content = null, $tag = 'user_meta')
{
  $atts = ux_builder_shortcode_atts(array(
    '_id'        => '',
    'class'      => '',
    'visibility' => '',
    'author'     => 'current',
    'field'      => 'name',
    'tag_name'   => 'div',
  ), $atts, $tag);

  if ('hidden' === $atts['visibility']) return '';

  $fields = silver_user_meta_fields();
  $field  = isset($fields[$atts['field']]) ? $atts['field'] : 'name';
  $html   = silver_user_meta_value(silver_ux_author_id($atts['author']), $field);

  if ('' === $html) {
    // Trong UX Builder phải có một phần tử để chọn element.
    if (! silver_post_item_is_builder()) return '';
    $html = silver_post_item_placeholder('user-meta', $fields[$field]);
  }

  $tag_name = in_array($atts['tag_name'], array('h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'p', 'span'), true) ? $atts['tag_name'] : 'div';
  $classes  = array('user-meta', 'user-meta--' . $field);
  if ($atts['class']) $classes[] = $atts['class'];
  if ($atts['visibility']) $classes[] = $atts['visibility'];

  return '<' . $tag_name . ($atts['_id'] ? ' id="' . esc_attr($atts['_id']) . '"' : '')
    . ' class="' . esc_attr(implode(' ', $classes)) . '">' . $html . '</' . $tag_name . '>';
}
add_shortcode('user_meta', 'silver_user_meta_shortcode');
