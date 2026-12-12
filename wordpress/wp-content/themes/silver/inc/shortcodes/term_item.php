<?php

/**
 * Render các shortcode thuộc nhóm "Term Item".
 *
 * Lấy dữ liệu từ mục taxonomy đang xem (trang danh mục, taxonomy), nên dùng
 * trong UX Block làm bố cục trang danh sách (UX Block riêng từng mục...).
 * Trang kết hợp (/men/t-shirts/may-lanh/): tiêu đề, mô tả và ảnh lấy từ trang
 * kết hợp nếu có, không thì từ mục (qua single_term_title và
 * get_the_archive_description mà content-taxonomy-combo.php đã lọc).
 * Element dùng chung phần bọc/placeholder với Post Item (post_item.php).
 */

/**
 * Term của item đang render trong vòng lặp của Terms (template UX Block,
 * silver_terms_shortcode()), null ngoài vòng lặp.
 */
function silver_term_item_loop()
{
  $term = $GLOBALS['silver_term_item_loop'] ?? null;
  return $term instanceof WP_Term ? $term : null;
}

/** Mục taxonomy đang xem (hoặc term của item trong Terms), null khi không có. */
function silver_term_item_current()
{
  $loop = silver_term_item_loop();
  if ($loop) return $loop;
  if (! (is_category() || is_tag() || is_tax())) return null;
  $term = get_queried_object();
  return $term instanceof WP_Term ? $term : null;
}

/** Trang kết hợp của URL kết hợp đang xem. */
function silver_term_item_combo_page()
{
  if (silver_term_item_loop()) return null;
  return function_exists('silver_content_combo_current_page') ? silver_content_combo_current_page() : null;
}

/** Bọc như Post Item, placeholder ghi "Term ...". */
function silver_term_item_wrap($name, $html, $atts)
{
  if ($html === '' && silver_post_item_is_builder()) {
    $html = str_replace('>Post ', '>Term ', silver_post_item_placeholder($name));
  }
  return silver_post_item_wrap('term-' . $name, $html, $atts);
}

/** Link tới trang mục (hoặc URL kết hợp) khi bật Link (yes). */
function silver_term_item_link($html, $atts, $term)
{
  if ($html === '' || 'yes' !== $atts['link']) return $html;

  $url = ! silver_term_item_loop() && function_exists('silver_content_combo_current') && silver_content_combo_current() && function_exists('silver_content_combo_current_url')
    ? silver_content_combo_current_url()
    : get_term_link($term);
  if (! $url || is_wp_error($url)) return $html;

  return '<a href="' . esc_url($url) . '">' . $html . '</a>';
}

// [term_title]
function silver_term_title_shortcode($atts, $content = null, $tag = 'term_title')
{
  $atts = ux_builder_shortcode_atts(
    array('tag_name' => 'h1') + silver_post_item_common_atts(true),
    $atts,
    $tag
  );

  $term = silver_term_item_current();
  if (! $term) return silver_term_item_wrap('title', '', $atts);

  $tag_name = in_array($atts['tag_name'], array('h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'p'), true) ? $atts['tag_name'] : 'h1';
  $title    = silver_term_item_loop() ? $term->name : single_term_title('', false);
  if ($title === '' || null === $title) return silver_term_item_wrap('title', '', $atts);

  $html = '<' . $tag_name . ' class="term-item-title-text">' . silver_term_item_link(esc_html($title), $atts, $term) . '</' . $tag_name . '>';

  return silver_term_item_wrap('title', $html, $atts);
}
add_shortcode('term_title', 'silver_term_title_shortcode');

// [term_description]
function silver_term_description_shortcode($atts, $content = null, $tag = 'term_description')
{
  $atts = ux_builder_shortcode_atts(silver_post_item_common_atts(), $atts, $tag);

  $term = silver_term_item_current();
  if (! $term) return silver_term_item_wrap('description', '', $atts);

  $description = silver_term_item_loop()
    ? trim((string) wpautop($term->description))
    : trim((string) get_the_archive_description());

  return silver_term_item_wrap('description', $description !== '' ? wp_kses_post($description) : '', $atts);
}
add_shortcode('term_description', 'silver_term_description_shortcode');

// [term_thumbnail]
function silver_term_thumbnail_shortcode($atts, $content = null, $tag = 'term_thumbnail')
{
  $atts = ux_builder_shortcode_atts(
    array('size' => 'medium') + silver_post_item_common_atts(true),
    $atts,
    $tag
  );

  $term = silver_term_item_current();
  if (! $term) return silver_term_item_wrap('thumbnail', '', $atts);

  $page     = silver_term_item_combo_page();
  $image_id = $page ? (int) get_post_thumbnail_id($page) : 0;
  if (! $image_id) $image_id = (int) get_term_meta($term->term_id, 'thumbnail_id', true);

  $html = $image_id ? wp_get_attachment_image($image_id, $atts['size'] ? $atts['size'] : 'medium', false, array('alt' => $term->name)) : '';

  return silver_term_item_wrap('thumbnail', silver_term_item_link($html, $atts, $term), $atts);
}
add_shortcode('term_thumbnail', 'silver_term_thumbnail_shortcode');

// [term_count]
function silver_term_count_shortcode($atts, $content = null, $tag = 'term_count')
{
  global $wp_query;

  $atts = ux_builder_shortcode_atts(array('label' => '') + silver_post_item_common_atts(), $atts, $tag);

  $term = silver_term_item_current();
  if (! $term) return silver_term_item_wrap('count', '', $atts);

  // URL kết hợp: số bài thuộc cả hai mục (kết quả truy vấn), không phải của mục.
  $combo = ! silver_term_item_loop() && function_exists('silver_content_combo_current') && silver_content_combo_current();
  $count = $combo && $wp_query instanceof WP_Query ? (int) $wp_query->found_posts : (int) $term->count;

  return silver_term_item_wrap('count', silver_post_item_label_value($atts['label'], esc_html(number_format_i18n($count))), $atts);
}
add_shortcode('term_count', 'silver_term_count_shortcode');

// [term_meta]: như Post Meta, đọc term meta của mục đang xem (field ACF của
// taxonomy cũng được: Auto hiện field ảnh/file/gallery thành media).
function silver_term_meta_shortcode($atts, $content = null, $tag = 'term_meta')
{
  $atts = ux_builder_shortcode_atts(silver_post_meta_default_atts(), $atts, $tag);
  if (! in_array($atts['display'], array('auto', 'text', 'media', 'image', 'video', 'audio', 'embed', 'thumbnail', 'file', 'link'), true)) $atts['display'] = 'auto';

  $term = silver_term_item_current();
  $key  = trim($atts['meta_key']);
  if (! $term || $key === '') return silver_term_item_wrap('meta', '', $atts);
  $atts['_media'] = 'auto' === $atts['display'] && silver_post_meta_is_acf_media($key, 'term_' . $term->term_id);

  $rows = 'true' === $atts['all_values'] ? get_term_meta($term->term_id, $key, false) : array(get_term_meta($term->term_id, $key, true));

  return silver_term_item_wrap('meta', silver_post_meta_render_rows($rows, $atts), $atts);
}
add_shortcode('term_meta', 'silver_term_meta_shortcode');
