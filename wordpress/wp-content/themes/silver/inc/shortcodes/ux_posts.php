<?php
/**
 * [ux_posts] — Hiển thị danh sách bài viết của một post type bất kỳ
 * (page, post, CPT; trừ blocks), mỗi item render bằng một UX Block làm template.
 *
 * Trong block template dùng các element nhóm "Post Item" (Post Title,
 * Post Thumbnail...) để lấy dữ liệu của item hiện tại.
 */

/**
 * Các post type được phép chọn: public, trừ attachment và blocks.
 *
 * @return array name => label
 */
function silver_ux_posts_post_types()
{
  $types = array();
  foreach (get_post_types(array('public' => true), 'objects') as $type) {
    if (in_array($type->name, array('attachment', 'blocks'), true)) continue;
    $types[$type->name] = $type->labels->name;
  }
  return $types;
}

/**
 * Các taxonomy public gắn với post type được phép (trừ post_format).
 *
 * @return WP_Taxonomy[]
 */
function silver_ux_posts_taxonomies()
{
  $post_types = array_keys(silver_ux_posts_post_types());
  $taxonomies = array();
  foreach (get_taxonomies(array('public' => true), 'objects') as $tax) {
    if ('post_format' === $tax->name) continue;
    if (! array_intersect((array) $tax->object_type, $post_types)) continue;
    $taxonomies[$tax->name] = $tax;
  }
  return $taxonomies;
}

/**
 * ID tác giả từ option "Tác giả": một ID, hoặc "current" = tác giả đang xem
 * (trang tác giả, hoặc tác giả của bài đang mở).
 *
 * @param string|int $value Giá trị option.
 * @return int 0: không lọc / không xác định được.
 */
function silver_ux_author_id($value)
{
  if ('current' !== $value) return absint($value);

  // Trang danh sách dựng bằng Page: main query đang giữ page.
  $query = $GLOBALS['silver_content_archive_query'] ?? $GLOBALS['wp_query'] ?? null;
  if (! $query instanceof WP_Query) return 0;
  if ($query->is_author()) return (int) $query->get_queried_object_id();
  if ($query->is_singular()) return (int) get_post_field('post_author', $query->get_queried_object_id());
  return 0;
}

/**
 * Danh sách chọn tác giả trong UX Builder: tài khoản viết được bài.
 *
 * @param string $empty Nhãn của lựa chọn trống.
 * @return array
 */
function silver_ux_author_options($empty)
{
  static $users = null;
  if (null === $users) {
    $users = get_users(array(
      'capability' => 'edit_posts',
      'fields'     => array('ID', 'display_name'),
      'orderby'    => 'display_name',
      'number'     => 200,
    ));
  }
  $options = array('' => $empty, 'current' => __('Tác giả đang xem', 'silver'));
  foreach ($users as $user) {
    $options[$user->ID] = $user->display_name;
  }
  return $options;
}

/** Tách chuỗi "1, 2,3" thành mảng ID. */
function silver_ux_posts_ids($value)
{
  return array_values(array_filter(array_map('absint', explode(',', (string) $value))));
}

/**
 * Dựng tham số WP_Query từ attribute của shortcode.
 *
 * @param array $atts     Attribute đã parse.
 * @param array $raw_atts Attribute gốc (chứa các field động tax_terms_{taxonomy}).
 * @return array
 */
function silver_ux_posts_query_args($atts, $raw_atts)
{
  $allowed_types = silver_ux_posts_post_types();
  $post_type     = isset($allowed_types[$atts['post_type']]) ? $atts['post_type'] : 'post';
  $posts         = (int) $atts['posts'];
  if ($posts === 0) $posts = 8;
  $page_number   = max(1, (int) $atts['page_number']);
  $offset        = absint($atts['offset']);

  $orderby = in_array($atts['orderby'], array('ID', 'title', 'name', 'date', 'modified', 'rand', 'comment_count', 'menu_order', 'post__in'), true) ? $atts['orderby'] : 'date';
  $order   = 'ASC' === strtoupper($atts['order']) ? 'ASC' : 'DESC';

  $args = array(
    'post_type'           => $post_type,
    'post_status'         => 'publish',
    'posts_per_page'      => $posts,
    'paged'               => $page_number,
    'ignore_sticky_posts' => true,
    'orderby'             => $orderby,
    'order'               => $order,
  );

  if ($offset || $page_number > 1) {
    $args['offset'] = $posts > 0 ? $offset + ($page_number - 1) * $posts : $offset;
  }

  // post__in / post__not_in.
  $post_in     = silver_ux_posts_ids($atts['post_in']);
  $post_not_in = silver_ux_posts_ids($atts['post_not_in']);
  if ($post_in) $args['post__in'] = $post_in;
  if ($post_not_in) $args['post__not_in'] = $post_not_in;
  if ('post__in' === $orderby && ! $post_in) $args['orderby'] = 'date';

  $author = silver_ux_author_id($atts['author']);
  if ($author) $args['author'] = $author;

  // tax_query: one clause per condition with a taxonomy (and its terms),
  // joined by the relation.
  $tax_clauses = array();
  for ($i = 1; $i <= silver_ux_posts_tax_count(); $i++) {
    $clause = silver_ux_posts_tax_clause($atts, $raw_atts, silver_ux_posts_meta_suffix($i));
    if ($clause) $tax_clauses[] = $clause;
  }
  if (count($tax_clauses) > 1) {
    $relation = isset($atts['tax_relation']) && 'OR' === strtoupper((string) $atts['tax_relation']) ? 'OR' : 'AND';
    $args['tax_query'] = array_merge(array('relation' => $relation), $tax_clauses);
  } elseif ($tax_clauses) {
    $args['tax_query'] = $tax_clauses;
  }

  // meta_query: one clause per condition with a key, joined by the relation.
  $meta_clauses = array();
  for ($i = 1; $i <= silver_ux_posts_meta_count(); $i++) {
    $clause = silver_ux_posts_meta_clause($atts, $raw_atts, silver_ux_posts_meta_suffix($i));
    if ($clause) $meta_clauses[] = $clause;
  }
  if (count($meta_clauses) > 1) {
    $relation = isset($atts['meta_relation']) && 'OR' === strtoupper((string) $atts['meta_relation']) ? 'OR' : 'AND';
    $args['meta_query'] = array_merge(array('relation' => $relation), $meta_clauses);
  } elseif ($meta_clauses) {
    $args['meta_query'] = $meta_clauses;
  }

  /**
   * Cho phép tuỳ biến query (thêm nhiều mệnh đề tax_query/meta_query...).
   *
   * @param array $args     Tham số WP_Query.
   * @param array $atts     Attribute đã parse.
   * @param array $raw_atts Attribute gốc.
   */
  return apply_filters('silver_ux_posts_query_args', $args, $atts, $raw_atts);
}

/**
 * Number of Meta Query conditions of [ux_posts] (builder fields and query).
 *
 * @return int
 */
function silver_ux_posts_meta_count()
{
  return max(1, min(10, (int) apply_filters('silver_ux_posts_meta_count', 3)));
}

/**
 * Number of Tax Query conditions of [ux_posts] (builder fields and query).
 *
 * @return int
 */
function silver_ux_posts_tax_count()
{
  return max(1, min(10, (int) apply_filters('silver_ux_posts_tax_count', 3)));
}

/**
 * tax_query clause of one condition: tax_taxonomy{suffix}, tax_operator{suffix},
 * tax_terms_{taxonomy}{suffix}, tax_include_children{suffix}.
 *
 * @param array  $atts     Parsed attributes.
 * @param array  $raw_atts Raw attributes (term fields, conditions above the defaults).
 * @param string $suffix   silver_ux_posts_meta_suffix().
 * @return array|null Null without a taxonomy, or without terms (IN / NOT IN / AND).
 */
function silver_ux_posts_tax_clause($atts, $raw_atts, $suffix)
{
  $get = function ($name, $default) use ($atts, $raw_atts, $suffix) {
    $key = $name . $suffix;
    if (isset($atts[$key])) return (string) $atts[$key];
    return isset($raw_atts[$key]) ? (string) $raw_atts[$key] : $default;
  };

  $taxonomies = silver_ux_posts_taxonomies();
  $taxonomy   = trim($get('tax_taxonomy', ''));
  if ($taxonomy === '' || ! isset($taxonomies[$taxonomy])) return null;

  $operator = strtoupper($get('tax_operator', 'IN'));
  $operator = in_array($operator, array('IN', 'NOT IN', 'AND', 'EXISTS', 'NOT EXISTS'), true) ? $operator : 'IN';
  $clause   = array('taxonomy' => $taxonomy, 'operator' => $operator);
  if (in_array($operator, array('EXISTS', 'NOT EXISTS'), true)) return $clause;

  $terms = silver_ux_posts_ids($raw_atts['tax_terms_' . $taxonomy . $suffix] ?? '');
  if (! $terms) return null;

  $clause['field']            = 'term_id';
  $clause['terms']            = $terms;
  $clause['include_children'] = 'false' !== $get('tax_include_children', 'true');
  return $clause;
}

/** Attribute suffix of a Meta / Tax Query condition: '' (1st), '_2', '_3'... */
function silver_ux_posts_meta_suffix($index)
{
  return $index > 1 ? '_' . (int) $index : '';
}

/**
 * meta_query clause of one condition (meta_key{suffix}, meta_compare{suffix}...).
 *
 * @param array  $atts     Parsed attributes.
 * @param array  $raw_atts Raw attributes (conditions above the defaults).
 * @param string $suffix   silver_ux_posts_meta_suffix().
 * @return array|null Null without a key.
 */
function silver_ux_posts_meta_clause($atts, $raw_atts, $suffix)
{
  $get = function ($name, $default) use ($atts, $raw_atts, $suffix) {
    $key = $name . $suffix;
    if (isset($atts[$key])) return (string) $atts[$key];
    return isset($raw_atts[$key]) ? (string) $raw_atts[$key] : $default;
  };

  $meta_key = trim($get('meta_key', ''));
  // Qua AJAX (phân trang), không cho lọc theo meta ẩn (bắt đầu bằng "_")
  // để tránh dò giá trị meta nội bộ từ request công khai.
  if ($meta_key === '' || (wp_doing_ajax() && is_protected_meta($meta_key, 'post'))) {
    return null;
  }

  $compares = array('=', '!=', '>', '>=', '<', '<=', 'LIKE', 'NOT LIKE', 'IN', 'NOT IN', 'BETWEEN', 'NOT BETWEEN', 'EXISTS', 'NOT EXISTS');
  $types    = array('CHAR', 'NUMERIC', 'DECIMAL', 'DATE', 'DATETIME', 'TIME', 'SIGNED', 'UNSIGNED', 'BINARY');
  $compare  = strtoupper($get('meta_compare', '='));
  $compare  = in_array($compare, $compares, true) ? $compare : '=';
  $type     = strtoupper($get('meta_type', 'CHAR'));
  $clause   = array(
    'key'     => $meta_key,
    'compare' => $compare,
    'type'    => in_array($type, $types, true) ? $type : 'CHAR',
  );

  if (! in_array($compare, array('EXISTS', 'NOT EXISTS'), true)) {
    $value = $get('meta_value', '');
    if (in_array($compare, array('IN', 'NOT IN', 'BETWEEN', 'NOT BETWEEN'), true)) {
      $value = array_values(array_filter(array_map('trim', explode(',', $value)), 'strlen'));
      // IN needs a value, BETWEEN exactly two: else the clause is left out.
      if (! $value || (in_array($compare, array('BETWEEN', 'NOT BETWEEN'), true) && count($value) !== 2)) return null;
    }
    $clause['value'] = $value;
  }

  return $clause;
}

/** Thuộc tính query mặc định của [ux_posts]. */
function silver_ux_posts_query_defaults()
{
  return array(
    'query'                => '',
    'post_type'            => 'post',
    'posts'                => '8',
    'offset'               => '',
    'orderby'              => 'date',
    'order'                => 'DESC',
    'page_number'          => '1',
    'post_in'              => '',
    'post_not_in'          => '',
    'author'               => '',
    'tax_taxonomy'         => '',
    'tax_operator'         => 'IN',
    'tax_include_children' => 'true',
    'meta_key'             => '',
    'meta_compare'         => '=',
    'meta_value'           => '',
    'meta_type'            => 'CHAR',
  ) + silver_ux_posts_meta_defaults() + silver_ux_posts_tax_defaults();
}

/** Defaults of the Tax Query conditions after the first one, and the relation. */
function silver_ux_posts_tax_defaults()
{
  $defaults = array('tax_relation' => 'AND');
  for ($i = 2; $i <= silver_ux_posts_tax_count(); $i++) {
    $suffix = silver_ux_posts_meta_suffix($i);
    $defaults['tax_taxonomy' . $suffix]         = '';
    $defaults['tax_operator' . $suffix]         = 'IN';
    $defaults['tax_include_children' . $suffix] = 'true';
  }
  return $defaults;
}

/** Defaults of the Meta Query conditions after the first one, and the relation. */
function silver_ux_posts_meta_defaults()
{
  $defaults = array('meta_relation' => 'AND');
  for ($i = 2; $i <= silver_ux_posts_meta_count(); $i++) {
    $suffix = silver_ux_posts_meta_suffix($i);
    $defaults['meta_key' . $suffix]     = '';
    $defaults['meta_compare' . $suffix] = '=';
    $defaults['meta_value' . $suffix]   = '';
    $defaults['meta_type' . $suffix]    = 'CHAR';
  }
  return $defaults;
}

/**
 * Áp tùy chọn của Posts "Query hiện tại" vào main query của trang danh sách:
 * số bài, sắp xếp, Posts In/Not In, Tax Query, Meta Query.
 * Post type, Offset và trang lấy theo trang đang mở để giữ phân trang URL.
 *
 * @param WP_Query $query    Main query.
 * @param array    $raw_atts Thuộc tính của [ux_posts].
 */
function silver_ux_posts_apply_to_query($query, $raw_atts)
{
  $atts = shortcode_atts(silver_ux_posts_query_defaults(), $raw_atts, 'ux_posts');
  $args = silver_ux_posts_query_args($atts, $raw_atts);

  $query->set('posts_per_page', $args['posts_per_page']);
  $query->set('orderby', $args['orderby']);
  $query->set('order', $args['order']);
  $query->set('ignore_sticky_posts', true);
  foreach (array('post__in', 'post__not_in', 'meta_query') as $key) {
    if (! empty($args[$key])) $query->set($key, $args[$key]);
  }
  // Trang tác giả đã lọc theo tác giả của nó.
  if (! empty($args['author']) && ! $query->is_author()) $query->set('author', $args['author']);
  // WordPress gộp tax_query này với taxonomy của trang đang mở (AND). Nhiều
  // điều kiện có Relation riêng: lồng thành một nhóm để OR không áp lên
  // taxonomy của trang.
  if (! empty($args['tax_query'])) {
    $own = isset($args['tax_query']['relation']) ? array($args['tax_query']) : $args['tax_query'];
    $query->set('tax_query', array_merge((array) $query->get('tax_query'), $own));
  }
}

/**
 * Thuộc tính của Posts "Query hiện tại" đầu tiên trong nội dung block.
 *
 * @return array|null
 */
function silver_ux_posts_find_current($content)
{
  if (false === strpos($content, '[ux_posts') || ! preg_match_all('/' . get_shortcode_regex(array('ux_posts')) . '/', $content, $matches)) {
    return null;
  }
  foreach ($matches[3] as $atts) {
    $atts = (array) shortcode_parse_atts($atts);
    if ('current' === ($atts['query'] ?? '')) return $atts;
  }
  return null;
}

/**
 * Trang đang mở là trang danh sách (archive, taxonomy, blog, tìm kiếm) hay không.
 * Khi xem trước block trong UX Builder, main query là block nên trả về false.
 */
function silver_ux_posts_is_listing()
{
  return ! is_admin() && ! wp_doing_ajax() && (is_archive() || is_home() || is_search());
}

// [ux_posts]
function silver_ux_posts_shortcode($atts, $content = null, $tag = 'ux_posts')
{
  static $depth = 0;

  $raw_atts = (array) $atts;
  // Relay AJAX gọi lại element ngoài trang đang mở: lưu sẵn ID tác giả.
  if ('current' === ($raw_atts['author'] ?? '')) $raw_atts['author'] = (string) (silver_ux_author_id('current') ?: '');
  $atts     = ux_builder_shortcode_atts(silver_builder_box_shadow_atts() + silver_ux_posts_query_defaults() + array(
    '_id'        => 'ux-posts-' . wp_rand(),
    'class'      => '',
    'visibility' => '',

    // Template.
    'template' => '',

    // Layout.
    'type'        => 'row',
    'grid'        => '1',
    'grid_height' => '600px',
    'width'       => '',
    'col_spacing' => 'normal',
    'v_align'     => '',
    'h_align'     => '',
    'columns'     => '2',
    'columns__md' => null,
    'columns__ml' => null,
    'columns__lg' => '4',
    'depth'       => '',
    'depth_hover' => '',
    'animate'     => '',

    // Slider.
    'slider_nav_style'    => 'reveal',
    'slider_nav_position' => '',
    'slider_nav_color'    => '',
    'slider_bullets'      => 'false',
    'auto_slide'          => 'false',
    'infinitive'          => 'true',

    // Relay (pagination).
    'relay'                      => '',
    'relay_control_result_count' => 'true',
    'relay_control_position'     => 'bottom',
    'relay_control_align'        => 'center',
    'relay_id'                   => '',
    'relay_class'                => '',
  ), $raw_atts, $tag);

  if ('hidden' === $atts['visibility']) return '';

  // Template: UX Block đã publish. Để trống: item theo layout style của
  // Blog posts (shortcode_latest_from_blog()).
  $blog_layout = '' === trim((string) $atts['template']);
  $template    = null;
  if (! $blog_layout) {
    $template_id = silver_get_block_id($atts['template']);
    $template    = $template_id ? get_post($template_id) : null;
    if (! $template || 'blocks' !== $template->post_type || 'publish' !== $template->post_status) {
      return current_user_can('edit_pages') ? '<p class="text-center"><mark>' . esc_html__('Posts: template (UX Block) không tồn tại hoặc chưa publish.', 'silver') . '</mark></p>' : '';
    }
  }

  // Tránh lặp vô hạn khi template lại chứa [ux_posts].
  if ($depth >= 3) return '';

  // Query hiện tại: dùng bài và phân trang của trang danh sách đang mở.
  // Chỉ áp dụng ở cấp ngoài cùng để không làm lệch vòng lặp main query.
  $use_current = 'current' === $atts['query'] && 0 === $depth && silver_ux_posts_is_listing();
  $depth++;

  if ($use_current) {
    // Trang danh sách dựng bằng Page: main query đang giữ page, bài nằm ở query lưu riêng.
    $query = $GLOBALS['silver_content_archive_query'] ?? $GLOBALS['wp_query'];
    $query->rewind_posts();
  } else {
    $args  = silver_ux_posts_query_args($atts, $raw_atts);
    $query = new WP_Query($args);

    // Trừ offset khỏi tổng số bài để phân trang đúng (giống blog_posts).
    if (! empty($args['offset']) && absint($atts['offset'])) {
      $query->found_posts   = max(0, $query->found_posts - absint($atts['offset']));
      $query->max_num_pages = $args['posts_per_page'] > 0 ? (int) ceil($query->found_posts / $args['posts_per_page']) : 1;
    }
  }

  // Phân trang theo URL (/page/2/) thay cho Relay AJAX khi dùng query hiện tại.
  $url_pagination = $use_current && $atts['relay'] && ! in_array($atts['type'], array('slider', 'slider-full'), true);

  // Khung của danh sách bài như trang danh sách mặc định: nút "Tải thêm"
  // (silver-infinite-scroll) và khoảng cách phân trang chỉ nhận #post-list.
  // Một id mỗi trang: chỉ danh sách đầu tiên.
  static $post_list_done = false;
  $post_list = $url_pagination && ! $post_list_done && function_exists('silver_is_blog_archive') && silver_is_blog_archive();
  if ($post_list) $post_list_done = true;

  $grid = array();
  if ('grid' === $atts['type']) {
    $grid = silver_get_grid($atts['grid']);
  }

  // Căn chỉnh cột giống Row: align-{top|equal|middle|bottom|center|right}.
  $row_class = array('ux-posts');
  if (in_array($atts['v_align'], array('equal', 'middle', 'bottom'), true)) $row_class[] = 'align-' . $atts['v_align'];
  if (in_array($atts['h_align'], array('center', 'right', 'between', 'around'), true)) $row_class[] = 'align-' . $atts['h_align'];
  if ($atts['class']) $row_class[] = $atts['class'];

  if ($blog_layout) {
    // Style, tiêu đề, meta, ảnh, text... lấy từ attribute của Posts; layout và
    // phân trang theo Posts. Relay AJAX gọi lại [ux_posts] với attribute gốc.
    $blog_atts = array_merge($raw_atts, array(
      '_id'         => $atts['_id'],
      'class'       => implode(' ', $row_class),
      'type'        => $atts['type'],
      'columns'     => $atts['columns'],
      'columns__lg' => $atts['columns__lg'],
      'col_spacing' => $atts['col_spacing'],
      'relay'       => $use_current ? '' : $atts['relay'],
      'page_number' => $atts['page_number'],
      'query'       => $query,
      '_relay_atts' => $raw_atts,
    ));

    ob_start();
    if ($post_list) echo '<div class="blog-section"><div id="post-list">';
    if ($url_pagination && in_array($atts['relay_control_position'], array('top', 'top-bottom'), true)) silver_posts_pagination();
    echo shortcode_latest_from_blog($blog_atts, null, $tag); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    if ($use_current) $query->rewind_posts();
    if ($url_pagination && 'top' !== $atts['relay_control_position']) silver_posts_pagination();
    if ($post_list) echo '</div></div>';

    $depth--;
    return ob_get_clean();
  }

  $repeater = array(
    'id'                  => $atts['_id'],
    'tag'                 => $tag,
    'type'                => $atts['type'],
    'class'               => implode(' ', $row_class),
    'visibility'          => $atts['visibility'],
    'style'               => '',
    'slider_style'        => $atts['slider_nav_style'],
    'slider_nav_position' => $atts['slider_nav_position'],
    'slider_nav_color'    => $atts['slider_nav_color'],
    'slider_bullets'      => $atts['slider_bullets'],
    'auto_slide'          => $atts['auto_slide'],
    'infinitive'          => $atts['infinitive'],
    'row_spacing'         => $atts['col_spacing'],
    'row_width'           => $atts['width'],
    'columns'             => 'grid' === $atts['type'] ? 0 : $atts['columns'],
    'columns__md'         => $atts['columns__md'],
    'columns__ml'         => $atts['columns__ml'],
    'columns__lg'         => $atts['columns__lg'],
    'depth'               => $atts['depth'],
    'depth_hover'         => $atts['depth_hover'],
    // Responsive width / alignment (see get_silver_repeater_start()).
    'responsive_atts'     => $atts,
  );

  $template_html = $template->post_content;
  $animate       = $atts['animate'] ? ' data-animate="' . esc_attr($atts['animate']) . '"' : '';

  ob_start();

  if ($post_list) echo '<div class="blog-section"><div id="post-list">';
  if ($url_pagination) {
    if (in_array($atts['relay_control_position'], array('top', 'top-bottom'), true)) silver_posts_pagination();
  } elseif (! $use_current) {
    Silver_Relay::render_container_open($query, $tag, $raw_atts, $atts);
  }

  if ('grid' === $atts['type']) {
    silver_get_grid_height(silver_grid_height_screens($atts), $atts['_id']);
  }

  // Box Shadow of each item (get_silver_repeater_start()).
  $repeater['shadow_atts'] = $atts;
  get_silver_repeater_start($repeater);

  $index = 0;
  while ($query->have_posts()) {
    $query->the_post();

    $col_class = array('col', 'post-item', 'ux-posts-item', 'ux-posts-item-' . get_post_type());

    if ($grid) {
      $current     = min($index, count($grid) - 1);
      $col_class[] = 'grid-col';
      if ($grid[$current]['height']) $col_class[] = 'grid-col-' . $grid[$current]['height'];
      if ($grid[$current]['span']) $col_class[] = 'xlarge-' . $grid[$current]['span'];
      if ($grid[$current]['md']) $col_class[] = 'medium-' . $grid[$current]['md'];
    }

    echo '<div class="' . esc_attr(implode(' ', $col_class)) . '"' . $animate . '><div class="col-inner">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    // Link type "Link hiện tại" trong template trỏ về bài của item này.
    $GLOBALS['silver_ux_posts_item'] = ($GLOBALS['silver_ux_posts_item'] ?? 0) + 1;
    echo do_shortcode($template_html); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    $GLOBALS['silver_ux_posts_item']--;
    echo '</div></div>';

    $index++;
  }
  if ($use_current) {
    $query->rewind_posts();
  }
  wp_reset_postdata();

  get_silver_repeater_end($atts);

  if ($url_pagination) {
    if ('top' !== $atts['relay_control_position']) silver_posts_pagination();
  } elseif (! $use_current) {
    Silver_Relay::render_container_close();
  }
  if ($post_list) echo '</div></div>';

  $depth--;

  return ob_get_clean();
}
add_shortcode('ux_posts', 'silver_ux_posts_shortcode');
