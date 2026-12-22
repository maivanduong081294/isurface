<?php

/**
 * Render các shortcode thuộc nhóm "Post Item".
 *
 * Mỗi shortcode lấy dữ liệu từ bài viết hiện tại ($post toàn cục), nên dùng
 * được trong vòng lặp bài viết hoặc trang chi tiết bài viết.
 */

/**
 * Bọc nội dung của một element Post Item trong thẻ div có id/class/visibility.
 *
 * @param string $name       Tên element, dùng làm class `post-item-{name}`.
 * @param string $html       Nội dung bên trong (đã escape).
 * @param array  $atts       Attribute đã parse (_id, class, visibility).
 * @return string
 */
function silver_post_item_wrap($name, $html, $atts, $label = '')
{
  if ($html === '') {
    // Trong UX Builder phải luôn có một phần tử DOM để chọn/kéo element,
    // nên khi không có dữ liệu (vd: đang sửa UX Block template) thì hiện placeholder.
    if (! silver_post_item_is_builder()) return '';
    $html = silver_post_item_placeholder($name, $label);
  }

  $classes = array('post-item-element', 'post-item-' . $name);
  if (! empty($atts['class'])) $classes[] = $atts['class'];
  if (! empty($atts['visibility'])) $classes[] = $atts['visibility'];

  return '<div' . (! empty($atts['_id']) ? ' id="' . esc_attr($atts['_id']) . '"' : '')
    . ' class="' . esc_attr(implode(' ', $classes)) . '">' . $html . '</div>';
}

/** Đang render trong UX Builder (iframe/editor/do_shortcode)? */
function silver_post_item_is_builder()
{
  return function_exists('ux_builder_is_active') && ux_builder_is_active();
}

/** Đang sửa chính UX Block (template), nên chưa có bài viết thật. */
function silver_post_item_is_template()
{
  return 'blocks' === get_post_type();
}

/**
 * Placeholder hiển thị trong UX Builder khi element không có dữ liệu.
 *
 * @param string $name  Tên element (title, thumbnail...).
 * @param string $label Nhãn hiển thị; để trống: "Post {Name}".
 * @return string
 */
function silver_post_item_placeholder($name, $label = '')
{
  $label = '' !== $label ? $label : 'Post ' . ucfirst($name);
  $style = 'display:flex;align-items:center;justify-content:center;padding:10px;'
    . 'border:1px dashed rgba(0,0,0,.25);background:rgba(0,0,0,.04);color:#888;font-size:13px;';

  if ('thumbnail' === $name) {
    $style .= 'aspect-ratio:16/9;';
  }

  return '<div class="post-item-placeholder" style="' . esc_attr($style) . '">' . esc_html($label) . '</div>';
}

/**
 * Bọc $html bằng thẻ <a> trỏ tới permalink bài viết hiện tại khi bật Link (yes).
 *
 * @param string $html Nội dung bên trong.
 * @param array  $atts Attribute đã parse (link = yes|no).
 * @return string
 */
function silver_post_item_link($html, $atts)
{
  if ($html === '' || 'yes' !== $atts['link']) return $html;

  $url = get_permalink();
  if (! $url) return $html;

  return '<a href="' . esc_url($url) . '">' . $html . '</a>';
}

/** Danh sách attribute chung (Advanced + tuỳ chọn Link yes/no). */
function silver_post_item_common_atts($with_link = false)
{
  $atts = array('_id' => '', 'class' => '', 'visibility' => '');
  if ($with_link) {
    $atts['link'] = 'no';
  }
  return $atts;
}

/** Nhãn + giá trị (dùng cho author, created, meta). */
function silver_post_item_label_value($label, $value)
{
  if ($value === '' || $value === null) return '';

  return ($label !== '' ? '<span class="post-item-label">' . esc_html($label) . '</span> ' : '')
    . '<span class="post-item-value">' . $value . '</span>';
}

// [post_title]
function silver_post_title_shortcode($atts, $content = null, $tag = 'post_title')
{
  $atts = ux_builder_shortcode_atts(
    // Same default as the builder option (Container): UX Builder does not
    // save an option left at its default.
    array('tag_name' => 'div') + silver_post_item_common_atts(true),
    $atts,
    $tag
  );

  $tag_name = in_array($atts['tag_name'], array('h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'p'), true) ? $atts['tag_name'] : 'div';
  $title    = get_the_title();
  if ($title === '') return silver_post_item_wrap('title', '', $atts);

  $html = '<' . $tag_name . ' class="post-item-title-text">' . silver_post_item_link(wp_kses_post($title), $atts) . '</' . $tag_name . '>';

  return silver_post_item_wrap('title', $html, $atts);
}
add_shortcode('post_title', 'silver_post_title_shortcode');

// [post_thumbnail]
function silver_post_thumbnail_shortcode($atts, $content = null, $tag = 'post_thumbnail')
{
  $atts = ux_builder_shortcode_atts(
    array(
      'size'         => 'medium',
      // Khung ảnh: tỉ lệ (original, 1-1, 4-3, 3-4, 4-5, 16-9, custom), hover.
      // Bo góc: nhóm Khung của mọi element (inc/helpers/helpers-frame.php).
      'ratio'        => '',
      'ratio_custom' => '75',
      'hover'        => '',
    ) + silver_post_item_common_atts(true),
    $atts,
    $tag
  );

  if (! has_post_thumbnail()) return silver_post_item_wrap('thumbnail', '', $atts);

  $html   = get_the_post_thumbnail(null, $atts['size'] ? $atts['size'] : 'medium');
  $height = silver_post_item_ratio_height($atts['ratio'], $atts['ratio_custom']);
  $hovers = require get_template_directory() . '/inc/builder/shortcodes/values/image-hover.php';
  $hover  = '' !== $atts['hover'] && isset($hovers[$atts['hover']]) ? $atts['hover'] : '';

  // Không chọn tỉ lệ / hover: giữ markup cũ (ảnh theo tỉ lệ gốc).
  if ('' === $height && '' === $hover) {
    return silver_post_item_wrap('thumbnail', silver_post_item_link($html, $atts), $atts);
  }

  // Khung giống ảnh của Blog posts: .box-image > .image-{hover}.image-cover (silver.css).
  $inner_classes = array();
  $inner_style   = '';
  if ($hover) $inner_classes[] = 'image-' . $hover;
  if ('' !== $height) {
    $inner_classes[] = 'image-cover';
    $inner_classes[] = 'image-cover--ratio';
    $inner_style     = '--sv-image-h:' . (float) $height;
  }
  $overlay = 0 === strpos($hover, 'overlay-') ? '<div class="overlay" style="background-color:rgba(0,0,0,.3)"></div>' : '';
  $html    = '<div class="box-image has-hover">'
    . '<div class="' . esc_attr(implode(' ', $inner_classes)) . '"' . ($inner_style ? ' style="' . esc_attr($inner_style) . '"' : '') . '>'
    . silver_post_item_link($html, $atts) . $overlay
    . '</div></div>';

  return silver_post_item_wrap('thumbnail', $html, $atts);
}

/**
 * Tỉ lệ khung ảnh thành chiều cao (% chiều rộng).
 *
 * @param string     $ratio  original, 1-1, 4-3, 3-4, 4-5, 16-9 hoặc custom.
 * @param string|int $custom Chiều cao (%) khi chọn custom.
 * @return string Số (vd "75"), '' = tỉ lệ gốc.
 */
function silver_post_item_ratio_height($ratio, $custom)
{
  $ratios = array('1-1' => 100, '4-3' => 75, '3-4' => 133.33, '4-5' => 125, '16-9' => 56.25);
  if (isset($ratios[$ratio])) return (string) $ratios[$ratio];
  if ('custom' === $ratio && (float) $custom > 0) return (string) max(20, min(250, (float) $custom));
  return '';
}
add_shortcode('post_thumbnail', 'silver_post_thumbnail_shortcode');

// [post_excerpt]
function silver_post_excerpt_shortcode($atts, $content = null, $tag = 'post_excerpt')
{
  $atts = ux_builder_shortcode_atts(
    array('max_length' => '') + silver_post_item_common_atts(),
    $atts,
    $tag
  );

  $excerpt = trim(wp_strip_all_tags(get_the_excerpt()));
  $max     = absint($atts['max_length']);
  if ($max > 0) $excerpt = wp_html_excerpt($excerpt, $max, '&hellip;');

  return silver_post_item_wrap('excerpt', $excerpt !== '' ? '<p>' . ($max > 0 ? wp_kses_post($excerpt) : esc_html($excerpt)) . '</p>' : '', $atts);
}
add_shortcode('post_excerpt', 'silver_post_excerpt_shortcode');

// [post_content]
function silver_post_content_shortcode($atts, $content = null, $tag = 'post_content')
{
  static $rendering = false;

  $atts = ux_builder_shortcode_atts(silver_post_item_common_atts(), $atts, $tag);

  // Tránh vòng lặp vô hạn khi shortcode nằm trong chính nội dung bài viết.
  // Khi đang sửa UX Block template thì "nội dung" chính là block, nên chỉ hiện placeholder.
  if ($rendering || silver_post_item_is_template()) return silver_post_item_wrap('content', '', $atts);
  $rendering = true;
  $html      = apply_filters('the_content', get_the_content());
  $rendering = false;

  return silver_post_item_wrap('content', $html, $atts);
}
add_shortcode('post_content', 'silver_post_content_shortcode');

// [post_comments]
function silver_post_comments_shortcode($atts, $content = null, $tag = 'post_comments')
{
  static $rendering = false;

  $atts = ux_builder_shortcode_atts(silver_post_item_common_atts(), $atts, $tag);

  // Bình luận chỉ có trên trang chi tiết bài viết; khi sửa UX Block template thì hiện placeholder.
  if ($rendering || silver_post_item_is_template() || silver_post_item_is_builder() || ! is_singular() || post_password_required()) {
    return silver_post_item_wrap('comments', '', $atts);
  }
  if (! comments_open() && ! get_comments_number()) return '';

  $rendering = true;
  $GLOBALS['silver_post_comments_element'] = true; // Layouts without their own comments let this one through.
  ob_start();
  comments_template();
  $html = ob_get_clean();
  $GLOBALS['silver_post_comments_element'] = false;
  $rendering = false;

  return silver_post_item_wrap('comments', $html, $atts);
}
add_shortcode('post_comments', 'silver_post_comments_shortcode');

// [post_author]
function silver_post_author_shortcode($atts, $content = null, $tag = 'post_author')
{
  $atts = ux_builder_shortcode_atts(
    array('label' => '') + silver_post_item_common_atts(),
    $atts,
    $tag
  );

  $html = silver_post_item_label_value($atts['label'], esc_html(get_the_author()));

  return silver_post_item_wrap('author', $html, $atts);
}
add_shortcode('post_author', 'silver_post_author_shortcode');

// [post_created]
function silver_post_created_shortcode($atts, $content = null, $tag = 'post_created')
{
  $atts = ux_builder_shortcode_atts(
    array('label' => '') + silver_post_item_common_atts(),
    $atts,
    $tag
  );

  $html = silver_post_item_label_value(
    $atts['label'],
    '<time datetime="' . esc_attr(get_the_date('c')) . '">' . esc_html(get_the_date()) . '</time>'
  );

  return silver_post_item_wrap('created', $html, $atts);
}
add_shortcode('post_created', 'silver_post_created_shortcode');

/**
 * Taxonomy mặc định của bài: product_cat (sản phẩm), category (bài viết),
 * nhóm danh mục chính (CPT của công cụ), nếu không thì taxonomy phân cấp
 * công khai đầu tiên của loại nội dung.
 *
 * @param string $post_type Post type.
 * @return string '' = không có.
 */
function silver_post_item_default_taxonomy($post_type)
{
  if ('product' === $post_type) return taxonomy_exists('product_cat') ? 'product_cat' : '';
  if ('post' === $post_type) return 'category';
  if (function_exists('silver_content_types_config') && function_exists('silver_content_primary_taxonomy')) {
    $type = silver_content_types_config()['post_types'][$post_type] ?? null;
    $taxonomy = is_array($type) ? silver_content_primary_taxonomy($type) : '';
    if ('' !== $taxonomy) return $taxonomy;
  }
  foreach (get_object_taxonomies($post_type, 'objects') as $name => $taxonomy) {
    if ($taxonomy->public && $taxonomy->hierarchical) return $name;
  }
  return '';
}

// [post_terms]
function silver_post_terms_shortcode($atts, $content = null, $tag = 'post_terms')
{
  $atts = ux_builder_shortcode_atts(
    array(
      'taxonomy'  => '', // '' = danh mục chính của loại nội dung.
      'style'     => 'text', // text | label
      'limit'     => '0',
      'separator' => ', ',
      'label'     => '',
      'link'      => 'yes',
    ) + silver_post_item_common_atts(),
    $atts,
    $tag
  );

  $post_id  = get_the_ID();
  $taxonomy = '' !== $atts['taxonomy'] ? sanitize_key($atts['taxonomy']) : silver_post_item_default_taxonomy((string) get_post_type());
  $terms    = $post_id && '' !== $taxonomy && taxonomy_exists($taxonomy) ? get_the_terms($post_id, $taxonomy) : false;
  if (! is_array($terms) || ! $terms) return silver_post_item_wrap('terms', '', $atts);

  // Mục chính (Rank Math Primary / công cụ Loại nội dung) đứng đầu.
  $primary = function_exists('silver_content_url_term') ? silver_content_url_term($post_id, $taxonomy) : null;
  if ($primary instanceof WP_Term) {
    usort($terms, static function ($a, $b) use ($primary) {
      return (int) ($b->term_id === $primary->term_id) - (int) ($a->term_id === $primary->term_id);
    });
  }
  $limit = absint($atts['limit']);
  if ($limit > 0) $terms = array_slice($terms, 0, $limit);

  $is_label = 'label' === $atts['style'];
  $items    = array();
  foreach ($terms as $term) {
    $name = esc_html($term->name);
    $url  = 'yes' === $atts['link'] ? get_term_link($term) : '';
    $item = $url && ! is_wp_error($url) ? '<a href="' . esc_url($url) . '"' . ($is_label ? ' class="tag-label"' : '') . '>' . $name . '</a>' : ($is_label ? '<span class="tag-label">' . $name . '</span>' : $name);
    $items[] = $item;
  }
  $html = implode($is_label ? ' ' : esc_html($atts['separator']), $items);

  return silver_post_item_wrap('terms', silver_post_item_label_value($atts['label'], $html), $atts);
}
add_shortcode('post_terms', 'silver_post_terms_shortcode');

// [post_comments_count]
function silver_post_comments_count_shortcode($atts, $content = null, $tag = 'post_comments_count')
{
  $atts = ux_builder_shortcode_atts(
    array(
      'label'     => '',
      'hide_zero' => 'yes',
      'link'      => 'no',
    ) + silver_post_item_common_atts(),
    $atts,
    $tag
  );

  $post_id = get_the_ID();
  $count   = $post_id ? (int) get_comments_number($post_id) : 0;
  if (! $post_id || ($count < 1 && 'yes' === $atts['hide_zero'])) {
    return silver_post_item_wrap('comments-count', '', $atts, 'Post Comments Count');
  }

  /* translators: %s: Comment count */
  $text = esc_html(sprintf(_n('%s Comment', '%s Comments', $count, 'silver'), number_format_i18n($count)));
  if ('yes' === $atts['link']) $text = '<a href="' . esc_url(get_comments_link($post_id)) . '">' . $text . '</a>';

  return silver_post_item_wrap('comments-count', silver_post_item_label_value($atts['label'], $text), $atts, 'Post Comments Count');
}
add_shortcode('post_comments_count', 'silver_post_comments_count_shortcode');

// [post_share]
function silver_post_share_shortcode($atts, $content = null, $tag = 'post_share')
{
  $atts = ux_builder_shortcode_atts(
    array('networks' => '') + silver_post_item_common_atts(),
    $atts,
    $tag
  );

  $networks = array_filter(array_map('trim', explode(',', (string) $atts['networks'])));

  // silver_share() đọc danh sách mạng xã hội từ theme_mod nên ghi đè tạm thời.
  $override = function () use ($networks) {
    return array_values($networks);
  };
  if ($networks) add_filter('theme_mod_social_icons', $override);
  $html = silver_share(array(
    '_id'        => $atts['_id'],
    'class'      => trim('post-item-share ' . $atts['class']),
    'visibility' => $atts['visibility'],
  ), null, 'share');
  if ($networks) remove_filter('theme_mod_social_icons', $override);

  return $html;
}
add_shortcode('post_share', 'silver_post_share_shortcode');

// [post_meta]

/**
 * Part of an array / object value by a dotted path (url, 0.title,
 * address.city).
 *
 * @param mixed  $value Meta value.
 * @param string $path  Keys joined by dots; '' for the whole value.
 * @return mixed Null when missing.
 */
function silver_post_meta_path($value, $path)
{
  $path = trim((string) $path, " .\t");
  if ($path === '') return $value;

  foreach (explode('.', $path) as $key) {
    $key = trim($key);
    if (is_array($value) && array_key_exists($key, $value)) {
      $value = $value[$key];
    } elseif (is_object($value) && isset($value->$key)) {
      $value = $value->$key;
    } else {
      return null;
    }
  }
  return $value;
}

/**
 * Scalar items of a meta value: an array gives its items (one level), an
 * ACF image / file / link array or a post object its ID / URL; deeper arrays
 * are left out (no "Array").
 *
 * @param mixed $value Meta value.
 * @param bool  $deep  Whether the items of an array are read too.
 * @return array
 */
function silver_post_meta_items($value, $deep = true)
{
  if ($value instanceof WP_Post) return array($value->ID);
  if (is_object($value)) $value = get_object_vars($value);

  if (is_array($value)) {
    // ACF image / file array (ID, url), link array (url).
    foreach (array('ID', 'id', 'url') as $field) {
      if (isset($value[$field]) && is_scalar($value[$field]) && (string) $value[$field] !== '') {
        return array($value[$field]);
      }
    }
    if (! $deep) return array();
    $items = array();
    foreach ($value as $item) {
      $items = array_merge($items, silver_post_meta_items($item, false));
    }
    return $items;
  }

  if (is_bool($value)) return $value ? array('1') : array();
  return is_scalar($value) && (string) $value !== '' ? array($value) : array();
}

/** Attachment ID of a value, 0 when not one. */
function silver_post_meta_attachment_id($value)
{
  $id = is_numeric($value) && (int) $value == $value ? (int) $value : 0;
  return $id > 0 && 'attachment' === get_post_type($id) ? $id : 0;
}

/**
 * Whether the key is an ACF media field (image, file, gallery): Auto then
 * shows its attachment IDs as media. Other numbers stay text (a price of 125
 * is not attachment 125).
 *
 * @param string $key Meta key.
 * @return bool
 */
function silver_post_meta_is_acf_media($key, $object_id = null)
{
  if (! function_exists('get_field_object')) return false;
  $field = get_field_object($key, null === $object_id ? get_the_ID() : $object_id, false, false);
  return is_array($field) && isset($field['type']) && in_array($field['type'], array('image', 'file', 'gallery'), true);
}

/** Ratios of the Embed ratio option: value => width / height. */
function silver_post_meta_embed_ratios()
{
  return array('16-9' => '16 / 9', '9-16' => '9 / 16', '4-3' => '4 / 3', '3-4' => '3 / 4', '1-1' => '1 / 1', '4-5' => '4 / 5', '21-9' => '21 / 9');
}

/** Whether a URL is a video / audio file (not a page of YouTube, TikTok...). */
function silver_post_meta_is_media_file($url)
{
  return (bool) preg_match('/\.(mp4|m4v|webm|ogv|ogg|mov|mp3|m4a|wav|flac|aac)(\?.*)?$/i', (string) wp_parse_url($url, PHP_URL_PATH) . '');
}

/**
 * Embed of a URL of a platform (YouTube, Shorts, TikTok, Vimeo...): an iframe
 * in a box of the chosen ratio ("auto": the size given by the platform,
 * Shorts / TikTok vertical, other videos 16:9). A TikTok video is the TikTok
 * player iframe (no embed.js). Other embeds (X, a TikTok profile...) are
 * printed as the platform gives them, without a ratio box.
 *
 * oEmbed answers are cached in the meta of the current post (WP_Embed).
 *
 * @param string $url  URL.
 * @param array  $atts embed_ratio, embed_width.
 * @return string '' when the URL can not be embedded.
 */
function silver_post_meta_embed($url, $atts)
{
  $ratio = '';
  if (preg_match('#^https?://(?:www\.|m\.)?tiktok\.com/@[^/]+/video/(\d+)#i', $url, $match)) {
    $html  = '<iframe src="' . esc_url('https://www.tiktok.com/player/v1/' . $match[1]) . '" allow="encrypted-media; fullscreen; picture-in-picture" allowfullscreen></iframe>';
    $ratio = '9 / 16';
  } else {
    global $wp_embed;
    $html = $wp_embed instanceof WP_Embed ? (string) $wp_embed->shortcode(array(), $url) : (string) wp_oembed_get($url);
    // No embed: WP_Embed gives back a link (or the URL).
    if (false === stripos($html, '<iframe') && false === stripos($html, '<blockquote')) return '';
  }

  $ratios = silver_post_meta_embed_ratios();
  $iframe = preg_match('#^\s*<iframe\b[^>]*>\s*</iframe>\s*$#is', $html);
  if ($iframe) {
    if (isset($ratios[$atts['embed_ratio']])) {
      $ratio = $ratios[$atts['embed_ratio']];
    } elseif ($ratio === '') {
      $w     = preg_match('/\swidth=["\']?(\d+)/i', $html, $m) ? (int) $m[1] : 0;
      $h     = preg_match('/\sheight=["\']?(\d+)/i', $html, $m) ? (int) $m[1] : 0;
      $ratio = $w > 0 && $h > 0 ? $w . ' / ' . $h : '16 / 9';
    }
    if (false === stripos($html, ' loading=')) $html = preg_replace('/<iframe\b/i', '<iframe loading="lazy"', $html, 1);
    $html = '<div class="post-item-embed-ratio" style="aspect-ratio: ' . esc_attr($ratio) . '">' . $html . '</div>';
  }

  $width = silver_builder_css_value($atts['embed_width'], 'px');
  return '<div class="post-item-embed"' . ($width !== '' ? ' style="max-width: ' . esc_attr($width) . '"' : '') . '>' . $html . '</div>';
}

/**
 * oEmbed data of a URL (thumbnail_url, width, height...), cached: a day for
 * TikTok (its thumbnail links expire), 30 days for the others.
 *
 * @param string $url URL.
 * @return array Empty when the URL has no oEmbed.
 */
function silver_post_meta_oembed_data($url)
{
  $key  = 'silver_oembed_' . md5($url);
  $data = get_transient($key);
  if (false === $data) {
    $object = function_exists('_wp_oembed_get_object') ? _wp_oembed_get_object()->get_data($url) : false;
    $data   = is_object($object) ? get_object_vars($object) : array();
    set_transient($key, $data, false !== stripos($url, 'tiktok.com') ? DAY_IN_SECONDS : 30 * DAY_IN_SECONDS);
  }
  return is_array($data) ? $data : array();
}

/**
 * Whether an image of i.ytimg.com exists: hqdefault and mqdefault always do,
 * the others are checked once (HEAD request, cached 30 days).
 *
 * @param string $id   Video ID.
 * @param string $name Image name (hq720, sddefault...).
 * @return bool
 */
function silver_post_meta_ytimg_exists($id, $name)
{
  if (in_array($name, array('mqdefault', 'hqdefault'), true)) return true;

  $url    = 'https://i.ytimg.com/vi/' . $id . '/' . $name . '.jpg';
  $key    = 'silver_ytimg_' . md5($url);
  $exists = get_transient($key);
  if (false === $exists) {
    $response = wp_remote_head($url, array('timeout' => 3, 'redirection' => 0));
    $exists   = ! is_wp_error($response) && 200 === (int) wp_remote_retrieve_response_code($response) ? 'yes' : 'no';
    set_transient($key, $exists, 30 * DAY_IN_SECONDS);
  }
  return 'yes' === $exists;
}

/**
 * Images of a YouTube video for a quality (the largest one allowed):
 * - Shorts / vertical video (any quality: a 16:9 image is cut by the
 *   vertical box and looks blurred): a vertical image alone, oardefault or
 *   the frames oar2 / oar1 / oar3 (1080x1920), else the largest 16:9 image
 *   alone (no srcset: the browser picks by the box width, not the crop);
 * - else the sizes that exist up to the quality, for srcset: mqdefault 320w,
 *   hqdefault 480w, sddefault 640w, hq720 / maxresdefault 1280w (auto prefers
 *   hq720, max maxresdefault). low: 320, medium: 480, high: 640, auto / max:
 *   1280.
 * 4:3 images (hqdefault, sddefault) have black bars, cut by the 16:9 box
 * (object-fit: cover): they look like the 16:9 ones.
 *
 * @param string $id       Video ID.
 * @param string $quality  auto, max, high, medium, low.
 * @param bool   $vertical Shorts or vertical video.
 * @return array src (largest), srcset ('' with a single image).
 */
function silver_post_meta_youtube_thumbnail($id, $quality, $vertical)
{
  $base = 'https://i.ytimg.com/vi/' . $id . '/';
  if (! in_array($quality, array('auto', 'max', 'high', 'medium', 'low'), true)) $quality = 'auto';

  if ($vertical) {
    // Vertical images: oardefault (custom thumbnail, not always there), else
    // the frames oar2 / oar1 / oar3 (1080x1920).
    foreach (array('oardefault', 'oar2', 'oar1', 'oar3') as $name) {
      if (silver_post_meta_ytimg_exists($id, $name)) {
        return array('src' => $base . $name . '.jpg', 'srcset' => '');
      }
    }
    // No vertical image: the 16:9 image is cut to about a third by the
    // vertical box, so no srcset (the browser would pick by the box width)
    // but the largest image that exists.
    foreach (array('hq720', 'maxresdefault', 'sddefault', 'hqdefault') as $name) {
      if (silver_post_meta_ytimg_exists($id, $name)) {
        return array('src' => $base . $name . '.jpg', 'srcset' => '');
      }
    }
  }

  $caps   = array('low' => 320, 'medium' => 480, 'high' => 640, 'auto' => 1280, 'max' => 1280);
  $large  = 'max' === $quality ? array('maxresdefault', 'hq720') : array('hq720', 'maxresdefault');
  $sizes  = array(320 => array('mqdefault'), 480 => array('hqdefault'), 640 => array('sddefault'), 1280 => $large);
  $images = array();
  foreach ($sizes as $width => $names) {
    if ($width > $caps[$quality]) break;
    foreach ($names as $name) {
      if (silver_post_meta_ytimg_exists($id, $name)) {
        $images[$width] = $base . $name . '.jpg';
        break;
      }
    }
  }

  $srcset = array();
  foreach ($images as $width => $src) {
    $srcset[] = $src . ' ' . $width . 'w';
  }
  return array('src' => end($images), 'srcset' => count($images) > 1 ? implode(', ', $srcset) : '');
}

/**
 * Thumbnail of a video URL (YouTube, Shorts, TikTok, Vimeo...), linked to
 * the video, in a box of the Embed ratio ("auto": the ratio of the video;
 * the image covers it, the black bars of a Shorts thumbnail are cut).
 *
 * @param string $url  URL.
 * @param array  $atts embed_ratio, embed_width.
 * @return string '' without a thumbnail.
 */
function silver_post_meta_video_thumbnail($url, $atts)
{
  $data     = silver_post_meta_oembed_data($url);
  $thumb    = isset($data['thumbnail_url']) ? (string) $data['thumbnail_url'] : '';
  $w        = isset($data['width']) ? (int) $data['width'] : 0;
  $h        = isset($data['height']) ? (int) $data['height'] : 0;
  $vertical = preg_match('#tiktok\.com|youtube\.com/shorts/#i', $url) || ($w > 0 && $h > $w);

  // YouTube: the images of the chosen quality (vertical one for a Shorts).
  $srcset = '';
  if (preg_match('#(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|live/|embed/)|youtu\.be/)([\w-]{11})#i', $url, $match)) {
    $images = silver_post_meta_youtube_thumbnail($match[1], $atts['thumb_quality'], $vertical);
    $thumb  = $images['src'];
    $srcset = $images['srcset'];
  }
  if ($thumb === '') return '';

  $ratios = silver_post_meta_embed_ratios();
  if (isset($ratios[$atts['embed_ratio']])) {
    $ratio = $ratios[$atts['embed_ratio']];
  } elseif ($vertical) {
    $ratio = '9 / 16';
  } else {
    $ratio = $w > 0 && $h > 0 ? $w . ' / ' . $h : '16 / 9';
  }

  $title = isset($data['title']) ? (string) $data['title'] : '';
  $width = silver_builder_css_value($atts['embed_width'], 'px');

  // sizes: "auto" (lazy image, the browser measures the box: Chrome 126+),
  // else the max width in px or about a column.
  $sizes = '';
  if ($srcset !== '') {
    $sizes = preg_match('/^\d+(\.\d+)?px$/', $width) ? '(max-width: ' . $width . ') 100vw, ' . $width : '(max-width: 549px) 100vw, 50vw';
    $sizes = 'auto, ' . $sizes;
  }

  return '<a class="post-item-embed post-item-video-thumbnail" href="' . esc_url($url) . '" target="_blank" rel="noopener"'
    . ($width !== '' ? ' style="max-width: ' . esc_attr($width) . '"' : '')
    . ($title !== '' ? ' title="' . esc_attr($title) . '"' : '') . '>'
    . '<span class="post-item-embed-ratio" style="aspect-ratio: ' . esc_attr($ratio) . '">'
    . '<img src="' . esc_url($thumb) . '"'
    . ($srcset !== '' ? ' srcset="' . esc_attr($srcset) . '" sizes="' . esc_attr($sizes) . '"' : '')
    . ' alt="' . esc_attr($title) . '" loading="lazy" decoding="async">'
    . '</span></a>';
}

/**
 * HTML of one item of a meta value.
 *
 * @param mixed $value Scalar item.
 * @param array $atts  Shortcode attributes (display, image_size, _media: Auto
 *                     reads attachment IDs).
 * @param bool  $media Set to whether the item is a media (image, video...).
 * @return string
 */
function silver_post_meta_render_item($value, $atts, &$media = false)
{
  $value   = (string) $value;
  $display = $atts['display'];
  if ('auto' === $display && ! empty($atts['_media'])) $display = 'media';
  $id      = in_array($display, array('text', 'auto'), true) ? 0 : silver_post_meta_attachment_id($value);
  $url     = $id ? (string) wp_get_attachment_url($id) : (wp_http_validate_url($value) ? $value : '');

  if ('media' === $display) {
    $mime    = $id ? (string) get_post_mime_type($id) : '';
    $display = ! $id ? ($url !== '' ? 'link' : 'text')
      : (0 === strpos($mime, 'image/') ? 'image' : (0 === strpos($mime, 'video/') ? 'video' : (0 === strpos($mime, 'audio/') ? 'audio' : 'file')));
  } elseif ('auto' === $display) {
    $display = $url !== '' ? 'link' : 'text';
  }
  $media = in_array($display, array('image', 'video', 'audio', 'embed', 'thumbnail'), true);

  switch ($display) {
    case 'image':
      if ($id) {
        $size = $atts['image_size'] !== '' ? $atts['image_size'] : 'large';
        return wp_get_attachment_image($id, $size, false, array('class' => 'post-item-media'));
      }
      return $url !== '' ? '<img class="post-item-media" src="' . esc_url($url) . '" alt="" loading="lazy" decoding="async">' : '';

    case 'video':
      if ($url === '') return '';
      // A page of YouTube, TikTok, Vimeo...: their player (embed).
      if (! $id && ! silver_post_meta_is_media_file($url)) {
        $embed = silver_post_meta_embed($url, $atts);
        if ($embed !== '') return $embed;
      }
      return (string) wp_video_shortcode(array('src' => $url));

    case 'thumbnail':
      $thumb = $url !== '' && ! $id ? silver_post_meta_video_thumbnail($url, $atts) : '';
      if ($thumb !== '') return $thumb;
      $display = 'link';
      $media   = false;
      break;

    case 'embed':
      $embed = $url !== '' ? silver_post_meta_embed($url, $atts) : '';
      if ($embed !== '') return $embed;
      $display = 'link';
      $media   = false;
      break;

    case 'audio':
      return $url !== '' ? (string) wp_audio_shortcode(array('src' => $url)) : '';

    default:
      break;
  }

  // Link: file / link display, or an URL that can not be embedded.
  if (in_array($display, array('file', 'link'), true)) {
      if ($url === '') return wp_kses_post($value);
      $text = $id ? get_the_title($id) : '';
      if ($text === '') $text = $id ? wp_basename($url) : $url;
      return '<a class="post-item-' . $display . '" href="' . esc_url($url) . '"'
        . ('file' === $display ? ' download' : '') . '>' . esc_html($text) . '</a>';
  }

  return wp_kses_post($value);
}

/** Attributes of Post Meta and Term Meta (inc/shortcodes/term_item.php). */
function silver_post_meta_default_atts()
{
  return array(
    'label'         => '',
    'meta_key'      => '',
    'sub_key'       => '',
    'display'       => 'auto',
    'image_size'    => 'large',
    'separator'     => 'auto',
    'all_values'    => 'false',
    'embed_ratio'   => 'auto',
    'embed_width'   => '',
    'thumb_quality' => 'auto',
  ) + silver_post_item_common_atts();
}

/**
 * HTML of the rows of a meta key (label, items, separator), shared by Post
 * Meta and Term Meta.
 *
 * @param array $rows Meta rows (one row unless All values).
 * @param array $atts Parsed attributes; _media: Auto reads attachment IDs.
 * @return string '' without a value.
 */
function silver_post_meta_render_rows($rows, $atts)
{
  $items    = array();
  $has_text = false;
  foreach ((array) $rows as $row) {
    foreach (silver_post_meta_items(silver_post_meta_path($row, $atts['sub_key'])) as $item) {
      $media = false;
      $html  = silver_post_meta_render_item($item, $atts, $media);
      if ($html === '') continue;
      $items[] = $html;
      if (! $media) $has_text = true;
    }
  }
  if (! $items) return '';

  // Auto: a comma between texts, media side by side.
  $separator = $atts['separator'];
  if ('auto' === $separator) $separator = $has_text ? 'comma' : 'none';

  switch ($separator) {
    case 'list':
      $html = '<ul class="post-item-list"><li>' . implode('</li><li>', $items) . '</li></ul>';
      break;
    case 'br':
      $html = implode('<br>', $items);
      break;
    case 'space':
      $html = implode(' ', $items);
      break;
    case 'none':
      $html = implode('', $items);
      break;
    default:
      $html = implode(', ', $items);
  }

  return silver_post_item_label_value($atts['label'], $html);
}

function silver_post_meta_shortcode($atts, $content = null, $tag = 'post_meta')
{
  $atts = ux_builder_shortcode_atts(silver_post_meta_default_atts(), $atts, $tag);
  if (! in_array($atts['display'], array('auto', 'text', 'media', 'image', 'video', 'audio', 'embed', 'thumbnail', 'file', 'link'), true)) $atts['display'] = 'auto';

  $key = trim($atts['meta_key']);
  if ($key === '') return silver_post_item_wrap('meta', '', $atts);
  $atts['_media'] = 'auto' === $atts['display'] && silver_post_meta_is_acf_media($key);

  $rows = 'true' === $atts['all_values'] ? get_post_meta(get_the_ID(), $key, false) : array(get_post_meta(get_the_ID(), $key, true));

  return silver_post_item_wrap('meta', silver_post_meta_render_rows($rows, $atts), $atts);
}
add_shortcode('post_meta', 'silver_post_meta_shortcode');
