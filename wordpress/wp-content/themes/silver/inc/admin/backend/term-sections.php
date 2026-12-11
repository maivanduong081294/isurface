<?php
/**
 * Add / Edit term screens (every taxonomy): the fields in tabs by topic,
 * "Thông tin chung", "Trang danh mục", "Nội dung thêm", "Trang chi tiết"
 * (assets/js/src/admin/silver-term-sections.js). Only the layout changes:
 * each field keeps its name and is saved by its own code.
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads the tabs on the term screens.
 *
 * @param string $hook Admin page.
 */
function silver_term_sections_enqueue( $hook ) {
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) || ! $screen->taxonomy ) {
		return;
	}

	$dir = get_template_directory();
	$uri = get_template_directory_uri();
	$css = '/assets/css/admin/silver-term-sections.css';
	$js  = '/assets/js/admin/silver-term-sections.js';

	wp_enqueue_style( 'silver-term-sections', $uri . $css, array( 'dashicons' ), filemtime( $dir . $css ) );
	wp_enqueue_script( 'silver-term-sections', $uri . $js, array(), filemtime( $dir . $js ), true );

	$taxonomy    = get_taxonomy( $screen->taxonomy );
	$is_product  = $taxonomy && 'product_cat' === $taxonomy->name;
	$items       = $is_product ? __( 'các sản phẩm', 'silver' ) : __( 'các bài viết', 'silver' );
	$single_icon = $is_product ? 'dashicons-products' : 'dashicons-media-document';

	wp_localize_script( 'silver-term-sections', 'silverTermSections', array(
		'taxonomy' => $screen->taxonomy,
		'label'    => __( 'Nhóm thiết lập', 'silver' ),
		'sections' => array(
			'general' => array(
				'icon'        => 'dashicons-info-outline',
				'title'       => __( 'Thông tin chung', 'silver' ),
				'description' => __( 'Tên, đường dẫn, mô tả và hình ảnh của danh mục.', 'silver' ),
			),
			'archive' => array(
				'icon'        => 'dashicons-grid-view',
				'title'       => __( 'Trang danh mục', 'silver' ),
				'description' => __( 'Bố cục và cách hiển thị danh sách trên trang của danh mục này (các mục con chưa chọn sẽ theo).', 'silver' ),
			),
			'content' => array(
				'icon'        => 'dashicons-welcome-add-page',
				'title'       => __( 'Nội dung thêm', 'silver' ),
				'description' => __( 'Nội dung, UX Block và câu hỏi thường gặp hiển thị thêm trên trang danh mục.', 'silver' ),
			),
			'single'  => array(
				'icon'        => $single_icon,
				'title'       => __( 'Trang chi tiết', 'silver' ),
				/* translators: %s: "các sản phẩm" or "các bài viết". */
				'description' => sprintf( __( 'Áp dụng cho %s thuộc danh mục này, trừ khi đã có thiết lập riêng.', 'silver' ), $items ),
			),
			'other'   => array(
				'icon'        => 'dashicons-admin-generic',
				'title'       => __( 'Khác', 'silver' ),
				'description' => '',
			),
		),
	) );
}
add_action( 'admin_enqueue_scripts', 'silver_term_sections_enqueue' );
