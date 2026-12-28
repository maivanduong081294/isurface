<?php

/**
 * Element "Posts": danh sách bài viết của một post type bất kỳ (page, post,
 * CPT; trừ blocks), mỗi item render bằng một UX Block làm template.
 * Phần render nằm ở inc/shortcodes/ux_posts.php.
 */

$ux_posts_types = silver_ux_posts_post_types();

// Tax Query: up to silver_ux_posts_tax_count() conditions (tax_taxonomy,
// tax_taxonomy_2...), like the Meta Query. A condition shows once the
// previous one has a taxonomy; "Relation" once two have one. Each condition
// has a term field per taxonomy (tax_terms_{taxonomy}{suffix}), shown for the
// chosen taxonomy.
$ux_posts_tax_options = array('' => __('None', 'silver'));
foreach (silver_ux_posts_taxonomies() as $ux_posts_tax) {
	$ux_posts_tax_options[$ux_posts_tax->name] = $ux_posts_tax->labels->name . ' (' . $ux_posts_tax->name . ')';
}
$ux_posts_tax_fields = array();
for ($ux_posts_i = 1; $ux_posts_i <= silver_ux_posts_tax_count(); $ux_posts_i++) {
	$ux_posts_sfx   = silver_ux_posts_meta_suffix($ux_posts_i);
	$ux_posts_num   = $ux_posts_i > 1 ? ' ' . $ux_posts_i : '';
	$ux_posts_key   = 'tax_taxonomy' . $ux_posts_sfx;
	$ux_posts_terms = $ux_posts_key . ' && tax_operator' . $ux_posts_sfx . ' !== "EXISTS" && tax_operator' . $ux_posts_sfx . ' !== "NOT EXISTS"';

	if (2 === $ux_posts_i) {
		$ux_posts_tax_fields['tax_relation'] = array(
			'type'        => 'radio-buttons',
			'heading'     => __('Relation', 'silver'),
			'description' => __('AND: bài phải khớp mọi điều kiện. OR: khớp một điều kiện là đủ.', 'silver'),
			'default'     => 'AND',
			'conditions'  => 'tax_taxonomy && tax_taxonomy_2',
			'options'     => array(
				'AND' => array('title' => 'AND'),
				'OR'  => array('title' => 'OR'),
			),
		);
	}

	$ux_posts_tax_fields[$ux_posts_key] = array(
		'type'        => 'select',
		'heading'     => __('Taxonomy', 'silver') . $ux_posts_num,
		'description' => 1 === $ux_posts_i ? __('Chọn taxonomy để thêm điều kiện tiếp theo.', 'silver') : '',
		'default'     => '',
		'options'     => $ux_posts_tax_options,
	);
	if ($ux_posts_i > 1) {
		$ux_posts_tax_fields[$ux_posts_key]['conditions'] = 'tax_taxonomy' . silver_ux_posts_meta_suffix($ux_posts_i - 1);
	}
	$ux_posts_tax_fields['tax_operator' . $ux_posts_sfx] = array(
		'type'       => 'select',
		'heading'    => __('Operator', 'silver') . $ux_posts_num,
		'default'    => 'IN',
		'conditions' => $ux_posts_key,
		'options'    => array(
			'IN'         => 'IN',
			'NOT IN'     => 'NOT IN',
			'AND'        => 'AND',
			'EXISTS'     => 'EXISTS',
			'NOT EXISTS' => 'NOT EXISTS',
		),
	);
	foreach (silver_ux_posts_taxonomies() as $ux_posts_tax) {
		$ux_posts_tax_fields['tax_terms_' . $ux_posts_tax->name . $ux_posts_sfx] = array(
			'type'       => 'select',
			'heading'    => $ux_posts_tax->labels->name . $ux_posts_num,
			'full_width' => true,
			'conditions' => $ux_posts_key . ' === "' . $ux_posts_tax->name . '" && tax_operator' . $ux_posts_sfx . ' !== "EXISTS" && tax_operator' . $ux_posts_sfx . ' !== "NOT EXISTS"',
			'config'     => array(
				'multiple'    => true,
				'placeholder' => __('Select...', 'silver'),
				'termSelect'  => array(
					'taxonomies' => $ux_posts_tax->name,
				),
			),
		);
	}
	$ux_posts_tax_fields['tax_include_children' . $ux_posts_sfx] = array(
		'type'       => 'checkbox',
		'heading'    => __('Include children', 'silver') . $ux_posts_num,
		'default'    => 'true',
		'conditions' => $ux_posts_terms,
	);
}

// Meta Query: up to silver_ux_posts_meta_count() conditions (meta_key,
// meta_key_2, meta_key_3...). A condition shows once the previous one has a
// key; "Relation" once two have one.
$ux_posts_meta_compares = array(
	'='           => '=',
	'!='          => '!=',
	'>'           => '>',
	'>='          => '>=',
	'<'           => '<',
	'<='          => '<=',
	'LIKE'        => 'LIKE',
	'NOT LIKE'    => 'NOT LIKE',
	'IN'          => 'IN',
	'NOT IN'      => 'NOT IN',
	'BETWEEN'     => 'BETWEEN',
	'NOT BETWEEN' => 'NOT BETWEEN',
	'EXISTS'      => 'EXISTS',
	'NOT EXISTS'  => 'NOT EXISTS',
);
$ux_posts_meta_types = array(
	'CHAR'     => 'CHAR',
	'NUMERIC'  => 'NUMERIC',
	'DECIMAL'  => 'DECIMAL',
	'DATE'     => 'DATE',
	'DATETIME' => 'DATETIME',
	'TIME'     => 'TIME',
	'SIGNED'   => 'SIGNED',
	'UNSIGNED' => 'UNSIGNED',
	'BINARY'   => 'BINARY',
);
$ux_posts_meta_fields = array();
for ($ux_posts_i = 1; $ux_posts_i <= silver_ux_posts_meta_count(); $ux_posts_i++) {
	$ux_posts_sfx   = silver_ux_posts_meta_suffix($ux_posts_i);
	$ux_posts_num   = $ux_posts_i > 1 ? ' ' . $ux_posts_i : '';
	$ux_posts_key   = 'meta_key' . $ux_posts_sfx;
	$ux_posts_shown = $ux_posts_i > 1 ? 'meta_key' . silver_ux_posts_meta_suffix($ux_posts_i - 1) . ' && ' : '';
	$ux_posts_value = $ux_posts_key . ' && meta_compare' . $ux_posts_sfx . ' !== "EXISTS" && meta_compare' . $ux_posts_sfx . ' !== "NOT EXISTS"';

	if (2 === $ux_posts_i) {
		$ux_posts_meta_fields['meta_relation'] = array(
			'type'        => 'radio-buttons',
			'heading'     => __('Relation', 'silver'),
			'description' => __('AND: bài phải khớp mọi điều kiện. OR: khớp một điều kiện là đủ.', 'silver'),
			'default'     => 'AND',
			'conditions'  => 'meta_key && meta_key_2',
			'options'     => array(
				'AND' => array('title' => 'AND'),
				'OR'  => array('title' => 'OR'),
			),
		);
	}

	$ux_posts_meta_fields[$ux_posts_key] = array(
		'type'        => 'textfield',
		'heading'     => __('Meta key', 'silver') . $ux_posts_num,
		'description' => $ux_posts_i === 1 ? __('Nhập key để thêm điều kiện tiếp theo.', 'silver') : '',
		'default'     => '',
		'placeholder' => 'price, _featured...',
	);
	if ($ux_posts_shown !== '') {
		$ux_posts_meta_fields[$ux_posts_key]['conditions'] = rtrim($ux_posts_shown, ' &');
	}
	$ux_posts_meta_fields['meta_compare' . $ux_posts_sfx] = array(
		'type'       => 'select',
		'heading'    => __('Compare', 'silver') . $ux_posts_num,
		'default'    => '=',
		'conditions' => $ux_posts_key,
		'options'    => $ux_posts_meta_compares,
	);
	$ux_posts_meta_fields['meta_value' . $ux_posts_sfx] = array(
		'type'        => 'textfield',
		'heading'     => __('Meta value', 'silver') . $ux_posts_num,
		'description' => __('IN / NOT IN / BETWEEN: các giá trị cách nhau bởi dấu phẩy.', 'silver'),
		'default'     => '',
		'conditions'  => $ux_posts_value,
	);
	$ux_posts_meta_fields['meta_type' . $ux_posts_sfx] = array(
		'type'       => 'select',
		'heading'    => __('Type', 'silver') . $ux_posts_num,
		'default'    => 'CHAR',
		'conditions' => $ux_posts_value,
		'options'    => $ux_posts_meta_types,
	);
}

// Biến mặc định cho commons/repeater-options.php.
$repeater_columns     = '4';
$repeater_type        = 'row';
$repeater_col_spacing = 'normal';

// Layout chung + căn chỉnh cột (giống Row), chèn sau "Column Spacing".
$ux_posts_layout = require __DIR__ . '/commons/repeater-options.php';
$ux_posts_layout['options'] = silver_ux_builder_array_insert_after($ux_posts_layout['options'], 'col_spacing', array(
	'v_align' => array(
		'type'       => 'radio-buttons',
		'heading'    => 'Align Vertical',
		'full_width' => true,
		'conditions' => 'type !== "slider-full"',
		'responsive' => true,
		'default'    => 'top',
		'options'    => array(
			'top'    => array('title' => 'Top'),
			'equal'  => array('title' => 'Equal'),
			'middle' => array('title' => 'Middle'),
			'bottom' => array('title' => 'Bottom'),
		),
	),
	'h_align' => array(
		'type'       => 'radio-buttons',
		'heading'    => 'Align Horizontal',
		'full_width' => true,
		'conditions' => 'type !== "slider-full"',
		'responsive' => true,
		'default'    => 'left',
		'options'    => array(
			'left'   => array('title' => 'Left'),
			'center' => array('title' => 'Center'),
			'right'  => array('title' => 'Right'),
			'between' => array('title' => 'Between'),
			'around' => array('title' => 'Around'),
		),
	),
));

// Query hiện tại dùng phân trang URL của trang danh sách, không có Relay AJAX:
// mọi kiểu Pagination đều hiển thị dạng số trang, không cần Result count/ID/Class.
$ux_posts_relay = require __DIR__ . '/commons/relay.php';
$ux_posts_relay['options']['relay']['description'] = __('Query hiện tại: luôn dùng phân trang /page/2/.', 'silver');
foreach (array('relay_control_result_count', 'relay_id', 'relay_class') as $ux_posts_relay_field) {
	$ux_posts_relay['options'][$ux_posts_relay_field]['conditions'] = '(' . $ux_posts_relay['options'][$ux_posts_relay_field]['conditions'] . ') && query !== "current"';
}
unset($ux_posts_relay_field);

// Không chọn template: item hiển thị theo layout style của Blog posts.
// Các nhóm style chỉ hiện khi ô UX Block trống.
$default_text_align = 'left';
$ux_posts_styles    = require __DIR__ . '/commons/post-styles.php';
$ux_posts_box       = require __DIR__ . '/commons/box-styles.php';
$ux_posts_style_groups = array();
foreach (array_merge($ux_posts_styles, $ux_posts_box) as $ux_posts_group_key => $ux_posts_group) {
	$ux_posts_style_groups[$ux_posts_group_key] = silver_ux_builder_group_conditions($ux_posts_group, '!template');
}
unset($ux_posts_group_key, $ux_posts_group, $ux_posts_styles, $ux_posts_box);

add_ux_builder_shortcode('ux_posts', array(
	'name'      => __('Posts', 'silver'),
	'category'  => __('Content'),
	'thumbnail' => silver_ux_builder_thumbnail('blog_posts'),
	'info'      => '{{ post_type }}',
	'wrap'      => false,
	'scripts'   => array(
		'silver-masonry-js' => get_template_directory_uri() . '/assets/libs/packery.pkgd.min.js',
	),
	'options'   => array_merge(array(
		'template_options' => array(
			'type'    => 'group',
			'heading' => __('Template', 'silver'),
			'options' => array(
				'template' => array(
					'type'        => 'select',
					'heading'     => __('UX Block', 'silver'),
					'description' => __('Block dùng làm template cho mỗi item. Dùng các element nhóm "Post Item" trong block. Để trống: dùng layout style như Blog posts.', 'silver'),
					'full_width'  => true,
					'config'      => array(
						'placeholder' => __('Select...', 'silver'),
						'postSelect'  => array(
							'post_type' => array('blocks'),
						),
					),
				),
			),
		),
		), array('style_options' => $ux_posts_style_groups['style_options']), array(

		'query_options' => array(
			'type'    => 'group',
			'heading' => __('Query', 'silver'),
			'options' => array(
				'query'     => array(
					'type'        => 'select',
					'heading'     => __('Nguồn bài', 'silver'),
					'description' => __('Query hiện tại: bài và phân trang của trang danh sách đang mở.', 'silver'),
					'default'     => '',
					'options'     => array(
						''        => __('Tùy chỉnh', 'silver'),
						'current' => __('Query hiện tại', 'silver'),
					),
				),
				'post_type' => array(
					'type'        => 'select',
					'heading'     => __('Post type', 'silver'),
					'description' => __('Với Query hiện tại: chỉ dùng để xem trước trong UX Builder.', 'silver'),
					'default'     => 'post',
					'options'     => $ux_posts_types,
				),
				'posts'     => array(
					'type'        => 'textfield',
					'heading'     => __('Total Posts', 'silver'),
					'description' => __('-1 để lấy tất cả.', 'silver'),
					'default'     => '8',
				),
				'author'    => array(
					'type'        => 'select',
					'heading'     => __('Tác giả', 'silver'),
					'description' => __('Chỉ lấy bài của một tác giả. "Tác giả đang xem": trang tác giả hoặc bài đang mở.', 'silver'),
					'default'     => '',
					'options'     => silver_ux_author_options(__('Tất cả', 'silver')),
				),
				'offset'    => array(
					'type'       => 'textfield',
					'heading'    => __('Offset', 'silver'),
					'conditions' => 'query !== "current"',
					'default'    => '',
				),
				'orderby'   => array(
					'type'    => 'select',
					'heading' => __('Order by', 'silver'),
					'default' => 'date',
					'options' => array(
						'ID'            => 'ID',
						'title'         => 'Title',
						'name'          => 'Name',
						'date'          => 'Published Date',
						'modified'      => 'Modified Date',
						'rand'          => 'Random',
						'comment_count' => 'Comment Count',
						'menu_order'    => 'Menu Order',
						'post__in'      => 'Posts In order',
					),
				),
				'order'     => array(
					'type'    => 'select',
					'heading' => __('Order', 'silver'),
					'default' => 'DESC',
					'options' => array(
						'ASC'  => 'ASC',
						'DESC' => 'DESC',
					),
				),
			),
		),

		'include_options' => array(
			'type'    => 'group',
			'heading' => __('Include / Exclude', 'silver'),
			'options' => array(
				'post_in'     => array(
					'type'       => 'select',
					'heading'    => __('Posts In', 'silver'),
					'full_width' => true,
					'config'     => array(
						'multiple'    => true,
						'sortable'    => true,
						'placeholder' => __('Select...', 'silver'),
						'postSelect'  => array(
							'post_type' => array_keys($ux_posts_types),
						),
					),
				),
				'post_not_in' => array(
					'type'       => 'select',
					'heading'    => __('Posts Not In', 'silver'),
					'full_width' => true,
					'config'     => array(
						'multiple'    => true,
						'placeholder' => __('Select...', 'silver'),
						'postSelect'  => array(
							'post_type' => array_keys($ux_posts_types),
						),
					),
				),
			),
		),

		'tax_query_options' => array(
			'type'    => 'group',
			'heading' => __('Tax Query', 'silver'),
			'options' => $ux_posts_tax_fields,
		),

		'meta_query_options' => array(
			'type'    => 'group',
			'heading' => __('Meta Query', 'silver'),
			'options' => $ux_posts_meta_fields,
		),

		'layout_options'        => $ux_posts_layout,
		'layout_options_slider' => require __DIR__ . '/commons/repeater-slider.php',
		'relay_options'         => $ux_posts_relay,
		), array_diff_key($ux_posts_style_groups, array('style_options' => 1)), array(
		'shadow_options' => require __DIR__ . '/commons/box-shadow.php',
		'advanced_options'      => require __DIR__ . '/commons/advanced.php',
	)),
));

unset($ux_posts_layout, $ux_posts_relay, $ux_posts_style_groups, $ux_posts_types,$ux_posts_tax, $ux_posts_tax_options, $ux_posts_tax_fields);
