<?php
/**
 * Nhóm option "Link" dùng chung cho các shortcode trong UX Builder.
 *
 * File này được require ở nhiều shortcode, nên phần dựng option được đưa vào
 * một hàm có cache để chỉ truy vấn post type / taxonomy đúng một lần mỗi request.
 * Giá trị lưu ra shortcode được đổi thành URL bởi silver_get_link_data().
 */

if (! function_exists('silver_ux_builder_link_options')) {
  function silver_ux_builder_link_options()
  {
    static $group = null;

    if ($group !== null) return $group;

    // UX Builder dựng option ở init (priority 10), trước khi CPT / taxonomy
    // của Công cụ → Loại nội dung đăng ký (priority 20): lấy thêm từ cấu hình.
    $config = function_exists('silver_content_types_config') ? silver_content_types_config() : array('post_types' => array(), 'taxonomies' => array());

    // Post type public (trừ attachment, UX Blocks): page, post, product, CPT...
    $type_labels   = array();
    $archive_types = array();
    foreach (get_post_types(array('public' => true), 'objects') as $pt) {
      if (in_array($pt->name, array('attachment', 'blocks'), true)) continue;
      $type_labels[$pt->name] = $pt->labels->name;
      if ($pt->has_archive) $archive_types[$pt->name] = $pt->labels->name;
    }
    foreach ($config['post_types'] as $key => $type) {
      $type_labels += array($key => $type['label']);
      if (! empty($type['archive'])) $archive_types += array($key => $type['label']);
    }
    // Trang kết hợp (silver_combo_page, đăng ký ở init 21 khi có taxonomy dùng
    // URL kết hợp): link tới URL kết hợp của nó (post_type_link,
    // inc/post-types/content-taxonomy-combo.php).
    // The taxonomies of the config are not registered yet either: read the
    // config (as silver_content_combo_taxonomies(), without taxonomy_exists()).
    if (defined('SILVER_COMBO_PAGE_TYPE')) {
      foreach ($config['taxonomies'] as $key => $tax) {
        $prefix = $tax['url_prefix_taxonomy'] ?? '';
        if ('' !== $prefix && $prefix !== $key && ! empty($tax['public'])) {
          $type_labels += array(SILVER_COMBO_PAGE_TYPE => __('Trang kết hợp', 'silver'));
          break;
        }
      }
    }

    // CPT có trang archive.
    $archive_options = array('' => __('Select...')) + $archive_types;

    // Taxonomy public + 1 field chọn term cho mỗi taxonomy.
    $tax_labels = array();
    foreach (get_taxonomies(array('public' => true), 'objects') as $tax) {
      if ('post_format' === $tax->name) continue;
      $tax_labels[$tax->name] = array($tax->labels->name, $tax->labels->singular_name);
    }
    foreach ($config['taxonomies'] as $key => $tax) {
      if (! empty($tax['public'])) $tax_labels += array($key => array($tax['label'], $tax['singular']));
    }

    $tax_options = array();
    $term_fields = array();
    foreach ($tax_labels as $name => $labels) {
      $tax_options[$name] = $labels[0];

      $term_fields['link_term_' . $name] = array(
        'type'       => 'select',
        'heading'    => $labels[1],
        'conditions' => 'link_type === "term" && link_taxonomy === "' . $name . '"',
        'config'     => array(
          'placeholder' => __('Select...'),
          'termSelect'  => array(
            'taxonomies' => $name,
          ),
        ),
      );
    }

    // Chọn bài: lọc theo loại nội dung trước, rồi tìm theo tiêu đề / ID / URL
    // (25 kết quả mỗi lần tìm), nên không phải tải hết bài khi site có nhiều bài.
    // "Tất cả loại" giữ field link_post cũ; mỗi loại có field link_post_{loại}.
    $post_fields = array(
      'link_post_type' => array(
        'type'       => 'select',
        'heading'    => __('Post type'),
        'default'    => '',
        'conditions' => 'link_type === "post"',
        'options'    => array('' => __('Tất cả loại', 'silver')) + $type_labels,
      ),
      'link_post' => array(
        'type'        => 'select',
        'heading'     => __('Post'),
        'description' => __('Tìm theo tiêu đề, ID hoặc URL.', 'silver'),
        'conditions'  => 'link_type === "post" && ! link_post_type',
        'config'      => array(
          'placeholder' => __('Select...'),
          'postSelect'  => array(
            'post_type' => array_keys($type_labels),
          ),
        ),
      ),
    );
    foreach ($type_labels as $name => $label) {
      $post_fields['link_post_' . $name] = array(
        'type'        => 'select',
        'heading'     => $label,
        'description' => __('Tìm theo tiêu đề, ID hoặc URL.', 'silver'),
        'conditions'  => 'link_type === "post" && link_post_type === "' . $name . '"',
        'config'      => array(
          'placeholder' => __('Select...'),
          'postSelect'  => array(
            'post_type' => array($name),
          ),
        ),
      );
    }

    $group = array(
      'type'    => 'group',
      'heading' => __('Link'),
      'options' => array_merge(
        array(
          'link_type' => array(
            'type'    => 'select',
            'heading' => __('Link Type'),
            'default' => 'custom',
            'options' => array(
              'custom'  => __('Custom link'),
              'post'    => __('Post'),
              'term'    => __('Taxonomy'),
              'archive' => __('Archive'),
              'author'  => __('Tác giả', 'silver'),
              'home'    => __('Trang chủ', 'silver'),
              'current' => __('Link hiện tại', 'silver'),
            ),
          ),
          'link' => array(
            'type'       => 'textfield',
            'heading'    => __('Link'),
            'conditions' => 'link_type === "custom"',
          ),
        ),
        $post_fields,
        array(
          'link_taxonomy' => array(
            'type'       => 'select',
            'heading'    => __('Taxonomy'),
            // Giá trị mặc định không được lưu ra shortcode, nên phải khớp với
            // taxonomy mặc định trong silver_get_link_data().
            'default'    => 'category',
            'conditions' => 'link_type === "term"',
            'options'    => $tax_options,
          ),
        ),
        $term_fields,
        array(
          'link_archive' => array(
            'type'       => 'select',
            'heading'    => __('Post type'),
            'default'    => '',
            'conditions' => 'link_type === "archive"',
            'options'    => $archive_options,
          ),
          // Đổi đường dẫn hay slug của tác giả thì link tự đổi theo.
          'link_author' => array(
            'type'       => 'select',
            'heading'    => __('Tác giả', 'silver'),
            'default'    => '',
            'conditions' => 'link_type === "author"',
            'options'    => function_exists('silver_ux_author_options') ? silver_ux_author_options(__('Select...')) : array('' => __('Select...')),
          ),
          'link_label' => array(
            'type'        => 'textfield',
            'heading'     => __('Label', 'silver'),
            'description' => __('aria-label của link. Vd. Xem bài ABC.', 'silver'),
            'default'     => '',
          ),
          'target' => array(
            'type'    => 'select',
            'heading' => __('Target'),
            'default' => '',
            'options' => array(
              ''       => __('Same window'),
              '_blank' => __('New window'),
            ),
          ),
          'rel' => array(
            'type'    => 'textfield',
            'heading' => __('Rel'),
          ),
        )
      ),
    );

    return $group;
  }
}

return silver_ux_builder_link_options();
