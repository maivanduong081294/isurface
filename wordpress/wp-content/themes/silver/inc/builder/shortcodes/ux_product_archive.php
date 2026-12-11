<?php
/**
 * Registers the Product Archive element (inc/shortcodes/ux_product_archive.php).
 *
 * @package Silver
 */

$silver_archive_toggle = array(
	'true'  => __( 'Hiện', 'silver' ),
	'false' => __( 'Ẩn', 'silver' ),
);

add_ux_builder_shortcode( 'ux_product_archive', array(
	'name'      => __( 'Product Archive', 'silver' ),
	'category'  => __( 'Shop' ),
	'thumbnail' => silver_ux_builder_thumbnail( 'products' ),
	'wrap'      => false,
	'info'      => __( 'Sản phẩm của trang đang mở', 'silver' ),
	'options'   => array(
		'header'           => array(
			'type'        => 'select',
			'heading'     => __( 'Thanh tiêu đề danh mục', 'silver' ),
			'description' => __( 'Tiêu đề, breadcrumbs, số kết quả, sắp xếp. Tự động: header đã có thì không in lại, UX Block toàn trang thì in.', 'silver' ),
			'default'     => '',
			'options'     => array( '' => __( 'Tự động', 'silver' ) ) + $silver_archive_toggle,
		),
		'description'      => array(
			'type'        => 'select',
			'heading'     => __( 'Mô tả, FAQs, UX Block sau nội dung', 'silver' ),
			'description' => __( 'Của trang cửa hàng / danh mục, ở vị trí chọn trong Theme Options.', 'silver' ),
			'default'     => 'true',
			'options'     => $silver_archive_toggle,
		),
		'content'          => array(
			'type'    => 'select',
			'heading' => __( 'Nội dung dưới cùng của danh mục', 'silver' ),
			'default' => 'true',
			'options' => $silver_archive_toggle,
		),
		'pagination'       => array(
			'type'    => 'select',
			'heading' => __( 'Phân trang', 'silver' ),
			'default' => 'true',
			'options' => $silver_archive_toggle,
		),
		'advanced_options' => require __DIR__ . '/commons/advanced.php',
	),
) );
