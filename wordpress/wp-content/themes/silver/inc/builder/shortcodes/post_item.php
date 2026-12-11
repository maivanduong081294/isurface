<?php

/**
 * Nhóm element "Post Item" trong UX Builder.
 *
 * Dùng bên trong một vòng lặp bài viết (hoặc trang chi tiết bài viết): mỗi
 * element lấy dữ liệu từ bài viết hiện tại. Phần render nằm ở
 * inc/shortcodes/post_item.php.
 */

$post_item_category = __('Post Item', 'silver');

// Các element Post Item dùng chung nhóm Advanced.
$post_item_advanced = require __DIR__ . '/commons/advanced.php';

// Post Title ------------------------------------------------------------------
add_ux_builder_shortcode('post_title', array(
	'name'      => __('Post Title', 'silver'),
	'category'  => $post_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('title'),
	'info'      => __('Post Title', 'silver'),
	'wrap'      => false,
	'options'   => array(
		'tag_name'         => array(
			'type'    => 'select',
			'heading' => esc_html__('Tag', 'silver'),
			'default' => 'div',
			'options' => array(
				'h1'  => esc_html__('Heading 1', 'silver'),
				'h2'  => esc_html__('Heading 2', 'silver'),
				'h3'  => esc_html__('Heading 3', 'silver'),
				'h4'  => esc_html__('Heading 4', 'silver'),
				'div' => esc_html__('Container', 'silver'),
				'p'   => esc_html__('Paragraph', 'silver'),
			),
		),
		'link'             => array(
			'type'    => 'radio-buttons',
			'heading' => __('Link to post', 'silver'),
			'default' => 'no',
			'options' => array(
				'no'  => array('title' => __('No', 'silver')),
				'yes' => array('title' => __('Yes', 'silver')),
			),
		),
		'advanced_options' => $post_item_advanced,
	),
));

// Post Thumbnail --------------------------------------------------------------
add_ux_builder_shortcode('post_thumbnail', array(
	'name'      => __('Post Thumbnail', 'silver'),
	'category'  => $post_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('ux_image'),
	'info'      => __('Post Thumbnail', 'silver'),
	'wrap'      => false,
	'options'   => array(
		'size'             => array(
			'type'    => 'select',
			'heading' => __('Size', 'silver'),
			'default' => 'medium',
			'options' => silver_ux_builder_image_sizes(),
		),
		'ratio'            => array(
			'type'        => 'select',
			'heading'     => __('Tỉ lệ khung ảnh', 'silver'),
			'description' => __('Cắt ảnh theo cùng một tỉ lệ để các item đều nhau.', 'silver'),
			'default'     => '',
			'options'     => array(
				''       => __('Theo ảnh gốc', 'silver'),
				'1-1'    => '1:1',
				'4-3'    => '4:3',
				'3-4'    => '3:4',
				'4-5'    => '4:5',
				'16-9'   => '16:9',
				'custom' => __('Tự nhập', 'silver'),
			),
		),
		'ratio_custom'     => array(
			'type'       => 'scrubfield',
			'heading'    => __('Chiều cao (% chiều rộng)', 'silver'),
			'conditions' => 'ratio === "custom"',
			'default'    => '75',
			'min'        => 20,
			'max'        => 250,
			'step'       => 1,
		),
		'hover'            => array(
			'type'    => 'select',
			'heading' => __('Hover', 'silver'),
			'default' => '',
			'options' => require __DIR__ . '/values/image-hover.php',
		),
		'link'             => array(
			'type'    => 'radio-buttons',
			'heading' => __('Link to post', 'silver'),
			'default' => 'no',
			'options' => array(
				'no'  => array('title' => __('No', 'silver')),
				'yes' => array('title' => __('Yes', 'silver')),
			),
		),
		'advanced_options' => $post_item_advanced,
	),
));

// Post Excerpt ----------------------------------------------------------------
add_ux_builder_shortcode('post_excerpt', array(
	'name'      => __('Post Excerpt', 'silver'),
	'category'  => $post_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('text'),
	'info'      => __('Post Excerpt', 'silver'),
	'wrap'      => false,
	'options'   => array(
		'max_length'       => array(
			'type'        => 'scrubfield',
			'heading'     => __('Max Length', 'silver'),
			'description' => __('Số ký tự tối đa. Để trống hoặc 0 để hiển thị toàn bộ.', 'silver'),
			'default'     => '',
			'min'         => 0,
			'max'         => 1000,
			'step'        => 1,
		),
		'advanced_options' => $post_item_advanced,
	),
));

// Post Content ----------------------------------------------------------------
add_ux_builder_shortcode('post_content', array(
	'name'      => __('Post Content', 'silver'),
	'category'  => $post_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('text'),
	'info'      => __('Post Content', 'silver'),
	'wrap'      => false,
	'options'   => array(
		'advanced_options' => $post_item_advanced,
	),
));

// Post Comments ---------------------------------------------------------------
add_ux_builder_shortcode('post_comments', array(
	'name'      => __('Post Comments', 'silver'),
	'category'  => $post_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('text'),
	'info'      => __('Bình luận của bài viết (khi bài cho phép bình luận)', 'silver'),
	'wrap'      => false,
	'options'   => array(
		'advanced_options' => $post_item_advanced,
	),
));

// Post Author -----------------------------------------------------------------
add_ux_builder_shortcode('post_author', array(
	'name'      => __('Post Author', 'silver'),
	'category'  => $post_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('woo_meta'),
	'info'      => '{{ label }}',
	'wrap'      => false,
	'options'   => array(
		'label'            => array(
			'type'        => 'textfield',
			'heading'     => __('Text', 'silver'),
			'description' => __('Nhãn hiển thị trước tên tác giả, ví dụ: Tác giả:', 'silver'),
			'default'     => '',
		),
		'advanced_options' => $post_item_advanced,
	),
));

// Post Created ----------------------------------------------------------------
add_ux_builder_shortcode('post_created', array(
	'name'      => __('Post Created', 'silver'),
	'category'  => $post_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('woo_meta'),
	'info'      => '{{ label }}',
	'wrap'      => false,
	'options'   => array(
		'label'            => array(
			'type'        => 'textfield',
			'heading'     => __('Text', 'silver'),
			'description' => __('Nhãn hiển thị trước ngày đăng, ví dụ: Ngày tạo:', 'silver'),
			'default'     => '',
		),
		'advanced_options' => $post_item_advanced,
	),
));

// Post Share ------------------------------------------------------------------
add_ux_builder_shortcode('post_share', array(
	'name'      => __('Post Share', 'silver'),
	'category'  => $post_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('share'),
	'info'      => __('Post Share', 'silver'),
	'wrap'      => false,
	'options'   => array(
		'networks'         => array(
			'type'        => 'select',
			'heading'     => __('Social share', 'silver'),
			'description' => __('Chọn mạng xã hội. Để trống để dùng cấu hình mặc định của theme.', 'silver'),
			// Empty, as the shortcode default: the theme share settings.
			'default'     => '',
			'full_width'  => true,
			'config'      => array(
				'placeholder' => __('Select...', 'silver'),
				'multiple'    => true,
				'sortable'    => true,
				'options'     => array(
					'facebook'  => 'Facebook',
					'x'         => 'X',
					'twitter'   => 'Twitter',
					'threads'   => 'Threads',
					'email'     => 'Email',
					'pinterest' => 'Pinterest',
					'linkedin'  => 'LinkedIn',
					'whatsapp'  => 'WhatsApp',
					'telegram'  => 'Telegram',
					'tumblr'    => 'Tumblr',
					'vk'        => 'VKontakte',
				),
			),
		),
		'advanced_options' => $post_item_advanced,
	),
));

// Post Meta -------------------------------------------------------------------
add_ux_builder_shortcode('post_meta', array(
	'name'      => __('Post Meta', 'silver'),
	'category'  => $post_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('woo_meta'),
	'info'      => '{{ meta_key }}',
	'wrap'      => false,
	// Reused by Term Meta (term_item.php).
	'options'   => ($GLOBALS['silver_post_meta_builder_options'] = array(
		'label'            => array(
			'type'        => 'textfield',
			'heading'     => __('Text', 'silver'),
			'description' => __('Nhãn hiển thị trước giá trị meta.', 'silver'),
			'default'     => '',
		),
		'meta_key'         => array(
			'type'    => 'textfield',
			'heading' => __('Meta key', 'silver'),
			'default' => '',
		),
		// Part of an array / object value: keys joined by dots (url,
		// 0.title, address.city).
		'sub_key'          => array(
			'type'        => 'textfield',
			'heading'     => __('Sub key', 'silver'),
			'description' => __('Giá trị là mảng/object: lấy phần con theo key, nối bằng dấu chấm (url, 0.title, address.city).', 'silver'),
			'default'     => '',
			'placeholder' => 'url, 0.title',
		),
		'display'          => array(
			'type'        => 'select',
			'heading'     => __('Display', 'silver'),
			'description' => __('Auto: URL thành link, field ảnh/file/gallery của ACF thành media, còn lại là chữ. Media: attachment ID hiện theo loại file (ảnh, video, audio, file tải về).', 'silver'),
			'default'     => 'auto',
			'options'     => array(
				'auto'  => __('Auto', 'silver'),
				'text'  => __('Text', 'silver'),
				'media' => __('Media (attachment ID)', 'silver'),
				'image' => __('Image', 'silver'),
				'video' => __('Video', 'silver'),
				'audio' => __('Audio', 'silver'),
				'embed' => __('Embed (YouTube, TikTok, Vimeo...)', 'silver'),
				'thumbnail' => __('Video thumbnail (link to the video)', 'silver'),
				'file'  => __('File (download link)', 'silver'),
				'link'  => __('Link', 'silver'),
			),
		),
		'image_size'       => array(
			'type'       => 'select',
			'heading'    => __('Image size', 'silver'),
			'default'    => 'large',
			'conditions' => 'display === "auto" || display === "media" || display === "image"',
			'options'    => silver_ux_builder_image_sizes(),
		),
		// Embed box (Embed, and Video with a YouTube / TikTok... link).
		'embed_ratio'      => array(
			'type'        => 'select',
			'heading'     => __('Embed ratio', 'silver'),
			'description' => __('Auto: theo kích thước nền tảng trả về (Shorts, TikTok dọc 9:16; video thường 16:9).', 'silver'),
			'default'     => 'auto',
			'conditions'  => 'display === "embed" || display === "video" || display === "thumbnail"',
			'options'     => array(
				'auto' => __('Auto', 'silver'),
				'16-9' => '16:9',
				'9-16' => '9:16 (Shorts, TikTok)',
				'4-3'  => '4:3',
				'3-4'  => '3:4',
				'1-1'  => '1:1',
				'4-5'  => '4:5',
				'21-9' => '21:9',
			),
		),
		'thumb_quality'    => array(
			'type'        => 'select',
			'heading'     => __('Thumbnail quality', 'silver'),
			'description' => __('YouTube. Auto: Shorts lấy ảnh dọc 720x1280, video ngang ảnh 1280x720 (không có thì 480x360).', 'silver'),
			'default'     => 'auto',
			'conditions'  => 'display === "thumbnail"',
			'options'     => array(
				'auto'   => __('Auto (vertical for Shorts)', 'silver'),
				'max'    => __('Max (1280x720)', 'silver'),
				'high'   => __('High (640x480)', 'silver'),
				'medium' => __('Medium (480x360)', 'silver'),
				'low'    => __('Low (320x180)', 'silver'),
			),
		),
		'embed_width'      => array(
			'type'        => 'textfield',
			'heading'     => __('Embed max width', 'silver'),
			'description' => __('Số là px, hoặc 50%, 20rem... Trống: hết chiều rộng.', 'silver'),
			'default'     => '',
			'placeholder' => '360px',
			'conditions'  => 'display === "embed" || display === "video" || display === "thumbnail"',
		),
		// Several values: array value, or every row of the key (All values).
		'separator'        => array(
			'type'    => 'select',
			'heading' => __('Separator', 'silver'),
			'default' => 'auto',
			'options' => array(
				'auto'  => __('Auto (comma for text, media side by side)', 'silver'),
				'comma' => __('Comma', 'silver'),
				'space' => __('Space', 'silver'),
				'br'    => __('New line', 'silver'),
				'list'  => __('List', 'silver'),
				'none'  => __('None (media side by side)', 'silver'),
			),
		),
		'all_values'       => array(
			'type'        => 'checkbox',
			'heading'     => __('All values', 'silver'),
			'description' => __('Lấy mọi dòng meta cùng key (mặc định chỉ dòng đầu).', 'silver'),
			'default'     => 'false',
		),
		'advanced_options' => $post_item_advanced,
	)),
));

// Post Comments Count ---------------------------------------------------------
add_ux_builder_shortcode('post_comments_count', array(
	'name'      => __('Post Comments Count', 'silver'),
	'category'  => $post_item_category,
	'thumbnail' => silver_ux_builder_thumbnail('woo_meta'),
	'info'      => '{{ label }}',
	'wrap'      => false,
	'options'   => array(
		'label'            => array(
			'type'        => 'textfield',
			'heading'     => __('Text', 'silver'),
			'description' => __('Nhãn hiển thị trước số bình luận.', 'silver'),
			'default'     => '',
		),
		'hide_zero'        => array(
			'type'    => 'radio-buttons',
			'heading' => __('Ẩn khi chưa có bình luận', 'silver'),
			'default' => 'yes',
			'options' => array(
				'no'  => array('title' => __('No', 'silver')),
				'yes' => array('title' => __('Yes', 'silver')),
			),
		),
		'link'             => array(
			'type'    => 'radio-buttons',
			'heading' => __('Link tới phần bình luận', 'silver'),
			'default' => 'no',
			'options' => array(
				'no'  => array('title' => __('No', 'silver')),
				'yes' => array('title' => __('Yes', 'silver')),
			),
		),
		'advanced_options' => $post_item_advanced,
	),
));

// Post Terms ------------------------------------------------------------------
// Taxonomies of the CPTs of the tool register on init (priority 20).
$post_terms_register = static function () use ($post_item_category, $post_item_advanced) {
	$taxonomies = array('' => __('Tự động (danh mục chính)', 'silver'));
	foreach (get_taxonomies(array('public' => true, 'show_ui' => true), 'objects') as $name => $taxonomy) {
		if ('post_format' !== $name) $taxonomies[$name] = $taxonomy->label . ' (' . $name . ')';
	}
	add_ux_builder_shortcode('post_terms', array(
		'name'      => __('Post Terms', 'silver'),
		'category'  => $post_item_category,
		'thumbnail' => silver_ux_builder_thumbnail('categories'),
		'info'      => '{{ taxonomy }}',
		'wrap'      => false,
		'options'   => array(
			'taxonomy'         => array(
				'type'        => 'select',
				'heading'     => __('Taxonomy', 'silver'),
				'description' => __('Tự động: Danh mục sản phẩm (sản phẩm), Chuyên mục (bài viết), nhóm danh mục chính (CPT).', 'silver'),
				'default'     => '',
				'options'     => $taxonomies,
			),
			'style'            => array(
				'type'    => 'radio-buttons',
				'heading' => __('Style', 'silver'),
				'default' => 'text',
				'options' => array(
					'text'  => array('title' => __('Text', 'silver')),
					'label' => array('title' => __('Label', 'silver')),
				),
			),
			'limit'            => array(
				'type'        => 'scrubfield',
				'heading'     => __('Số mục tối đa', 'silver'),
				'description' => __('0: tất cả. Mục chính đứng đầu.', 'silver'),
				'default'     => '0',
				'min'         => 0,
				'max'         => 20,
				'step'        => 1,
			),
			'separator'        => array(
				'type'       => 'textfield',
				'heading'    => __('Separator', 'silver'),
				'default'    => ', ',
				'conditions' => 'style === "text"',
			),
			'label'            => array(
				'type'        => 'textfield',
				'heading'     => __('Text', 'silver'),
				'description' => __('Nhãn hiển thị trước danh sách, ví dụ: Danh mục:', 'silver'),
				'default'     => '',
			),
			'link'             => array(
				'type'    => 'radio-buttons',
				'heading' => __('Link to term', 'silver'),
				'default' => 'yes',
				'options' => array(
					'no'  => array('title' => __('No', 'silver')),
					'yes' => array('title' => __('Yes', 'silver')),
				),
			),
			'advanced_options' => $post_item_advanced,
		),
	));
};
if (doing_action('init')) {
	add_action('init', $post_terms_register, 30);
} else {
	$post_terms_register();
}

unset($post_item_category, $post_item_advanced, $post_terms_register);
