<?php
/**
 * Tools screen for configuring Silver content types.
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', static function () {
	$hook = add_management_page(
		__( 'Loại nội dung', 'silver' ),
		__( 'Loại nội dung', 'silver' ),
		'manage_options',
		'silver-content-types',
		'silver_content_types_screen'
	);
	if ( $hook ) {
		add_action( 'load-' . $hook, 'silver_content_types_handle_request' );
		add_action( 'admin_enqueue_scripts', static function ( $screen ) use ( $hook ) {
			if ( $screen !== $hook ) {
				return;
			}

			$directory = get_template_directory();
			$uri = get_template_directory_uri();
			$vendor = $uri . '/inc/admin/kirki/assets/vendor/selectWoo';
			$css = '/assets/css/admin/silver-content-types.css';
			$js = '/assets/js/admin/silver-content-types.js';

			wp_register_style( 'silver-content-selectwoo', $vendor . '/css/selectWoo.min.css', array(), '1.0.1' );
			wp_enqueue_style( 'silver-content-types', $uri . $css, array( 'dashicons', 'silver-content-selectwoo' ), filemtime( $directory . $css ) );

			list( $tab ) = silver_content_types_request();
			if ( 'transfer' === $tab ) {
				return;
			}

			wp_register_script( 'silver-content-selectwoo', $vendor . '/js/selectWoo.full.min.js', array( 'jquery' ), '1.0.1', true );
			wp_enqueue_script( 'silver-content-types', $uri . $js, array( 'silver-content-selectwoo', 'silver-dialog' ), filemtime( $directory . $js ), true );
			wp_localize_script( 'silver-content-types', 'silverContentTypes', array(
				'noResults' => __( 'Không tìm thấy kết quả.', 'silver' ),
				'search'    => __( 'Tìm tùy chọn', 'silver' ),
			) );
		} );
	}
} );

function silver_content_types_url( $tab, $key = '' ) {
	$args = array( 'page' => 'silver-content-types', 'tab' => $tab );
	if ( '' !== $key ) {
		$args['edit'] = $key;
	}
	return add_query_arg( $args, admin_url( 'tools.php' ) );
}

function silver_content_types_project_template() {
	return array(
		'version' => 1,
		'post_types' => array(
			'du_an' => array( 'label' => 'Dự án', 'singular' => 'Dự án', 'slug' => 'du-an', 'menu' => true, 'archive' => true ),
		),
		'taxonomies' => array(
			'loai_cong_trinh' => array(
				'label' => 'Loại công trình', 'singular' => 'Loại công trình', 'slug' => 'loai-cong-trinh',
				'post_types' => array( 'du_an' ), 'hierarchical' => true, 'public' => true,
			),
		),
	);
}

/**
 * Default UX Blocks before / after the content, by setting.
 *
 * @param bool $is_post_type CPT (archive and single) or taxonomy (its terms).
 * @return array<string, string> Setting => label.
 */
function silver_content_types_block_fields( $is_post_type ) {
	$fields = $is_post_type
		? array(
			'archive_before_block' => __( 'Trang danh sách: trước nội dung', 'silver' ),
			'archive_after_block'  => __( 'Trang danh sách: sau nội dung', 'silver' ),
			'single_before_block'  => __( 'Bài chi tiết: trước nội dung', 'silver' ),
			'single_after_block'   => __( 'Bài chi tiết: sau nội dung', 'silver' ),
		)
		: array(
			'archive_before_block' => __( 'Trang mục: trước nội dung', 'silver' ),
			'archive_after_block'  => __( 'Trang mục: sau nội dung', 'silver' ),
		);
	return $fields;
}

/**
 * Taxonomies a CPT can inherit UX Blocks from: those of the tool attached to
 * it, and the registered public ones attached to it (category...).
 *
 * @return array<string, string> Taxonomy => label.
 */
function silver_content_types_block_taxonomies( $config, $post_type ) {
	$choices = array();
	foreach ( $config['taxonomies'] as $key => $taxonomy ) {
		if ( in_array( $post_type, (array) ( $taxonomy['post_types'] ?? array() ), true ) ) {
			$choices[ $key ] = $taxonomy['label'];
		}
	}
	if ( '' !== $post_type ) {
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $name => $taxonomy ) {
			if ( ! isset( $choices[ $name ] ) && $taxonomy->public && $taxonomy->show_ui && 'post_format' !== $name ) {
				$choices[ $name ] = $taxonomy->label;
			}
		}
	}
	return $choices;
}

function silver_content_types_definition( $definition, $group, $key ) {
	$max_length = 'post_types' === $group ? 20 : 32;
	if ( ! is_array( $definition ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,' . ( $max_length - 1 ) . '}$/D', $key ) ) {
		return new WP_Error( 'invalid_key', sprintf( __( 'Mã nội bộ không hợp lệ. Dùng tối đa %d ký tự, bắt đầu bằng chữ thường và chỉ dùng a–z, 0–9, dấu gạch ngang hoặc gạch dưới.', 'silver' ), $max_length ) );
	}

	$item = array();
	foreach ( array( 'label', 'singular', 'slug' ) as $field ) {
		$item[ $field ] = is_string( $definition[ $field ] ?? null ) ? sanitize_text_field( $definition[ $field ] ) : '';
	}
	$item['slug'] = sanitize_title( $item['slug'] );
	if ( '' === $item['label'] || '' === $item['singular'] || '' === $item['slug'] ) {
		return new WP_Error( 'required', __( 'Hãy nhập tên danh sách, tên số ít và slug URL.', 'silver' ) );
	}

	$flags = 'post_types' === $group ? array( 'menu', 'archive' ) : array( 'hierarchical', 'public' );
	foreach ( $flags as $flag ) {
		$item[ $flag ] = in_array( $definition[ $flag ] ?? false, array( true, 1, '1' ), true );
	}
	if ( 'post_types' === $group ) {
		$primary = $definition['primary_taxonomy'] ?? '';
		if ( ! is_string( $primary ) || sanitize_key( $primary ) !== $primary ) {
			return new WP_Error( 'invalid_primary_taxonomy', __( 'Nhóm danh mục chính không hợp lệ.', 'silver' ) );
		}
		$structure = $definition['url_taxonomy'] ?? '';
		if ( '__root' === $structure || ! empty( $definition['url_root'] ) ) {
			$item['url_root'] = true;
		} elseif ( '__primary' === $structure ) {
			// Link structure "primary taxonomy prefix": /cpt/term/post/.
			if ( '' === $primary ) {
				return new WP_Error( 'missing_primary_taxonomy', __( 'Đường dẫn “Theo danh mục chính” cần chọn nhóm danh mục chính.', 'silver' ) );
			}
			$item['url_taxonomy'] = $primary;
		} elseif ( ! empty( $structure ) ) {
			// A taxonomy key (configurations saved before the field, JSON):
			// the taxonomy in the URL is the primary one.
			if ( ! is_string( $structure ) || sanitize_key( $structure ) !== $structure ) {
				return new WP_Error( 'invalid_url_taxonomy', __( 'Taxonomy dùng trong URL không hợp lệ.', 'silver' ) );
			}
			$item['url_taxonomy'] = $structure;
			$primary = $structure;
		}
		if ( '' !== $primary ) {
			$item['primary_taxonomy'] = $primary;
		}
	}
	foreach ( silver_content_layout_options( 'post_types' === $group ) as $field => list( $label, $choices ) ) {
		$value = $definition[ $field ] ?? '';
		if ( ! is_string( $value ) || ! isset( $choices[ $value ] ) ) {
			return new WP_Error( 'invalid_content_setting', sprintf( __( 'Tuỳ chọn “%s” không hợp lệ.', 'silver' ), $label ) );
		}
		if ( '' !== $value ) {
			$item[ $field ] = $value;
		}
	}
	foreach ( array( 'single_layout' => 'single_block', 'archive_layout' => 'archive_block' ) as $layout_field => $block_field ) {
		// "term-block": the shared block, used by the terms without their own.
		if ( ! in_array( $item[ $layout_field ] ?? '', array( 'ux-block', 'ux-block-main', 'term-block' ), true ) ) {
			continue;
		}
		$path = $definition[ $block_field ] ?? '';
		$segments = is_string( $path ) ? array_map( 'sanitize_title', explode( '/', trim( $path, " /\t\n\r" ) ) ) : array();
		if ( ! $segments || in_array( '', $segments, true ) ) {
			return new WP_Error( 'missing_layout_block', __( 'Hãy chọn một UX Block làm bố cục dùng chung.', 'silver' ) );
		}
		$item[ $block_field ] = implode( '/', $segments );
	}
	foreach ( silver_content_page_layout_fields() as $layout_field => $page_field ) {
		if ( 'page' !== ( $item[ $layout_field ] ?? '' ) ) {
			continue;
		}
		$path = $definition[ $page_field ] ?? '';
		$segments = is_string( $path ) ? array_map( 'sanitize_title', explode( '/', trim( $path, " /\t\n\r" ) ) ) : array();
		if ( ! $segments || in_array( '', $segments, true ) ) {
			return new WP_Error( 'missing_layout_page', 'single_page' === $page_field
				? __( 'Hãy chọn một Page làm bố cục bài chi tiết.', 'silver' )
				: __( 'Hãy chọn một Page làm bố cục trang danh sách.', 'silver' ) );
		}
		$item[ $page_field ] = implode( '/', $segments );
	}
	// UX Blocks before / after the content (inc/structure/structure-term-blocks.php).
	if ( in_array( $definition['content_blocks'] ?? false, array( true, 1, '1' ), true ) ) {
		$item['content_blocks'] = true;
	}
	// Breadcrumbs of the posts end at their parent (silver_breadcrumb_hide_last()).
	if ( 'post_types' === $group && in_array( $definition['breadcrumb_hide_last'] ?? false, array( true, 1, '1' ), true ) ) {
		$item['breadcrumb_hide_last'] = true;
	}
	foreach ( silver_content_types_block_fields( 'post_types' === $group ) as $block_field => $block_label ) {
		$path = $definition[ $block_field ] ?? '';
		$segments = is_string( $path ) && '' !== trim( $path, " /\t\n\r" ) ? array_map( 'sanitize_title', explode( '/', trim( $path, " /\t\n\r" ) ) ) : array();
		if ( $segments && ! in_array( '', $segments, true ) ) {
			$item[ $block_field ] = implode( '/', $segments );
		}
	}
	// UX Block item of the posts in the listings (inc/post-types/content-item-template.php).
	if ( 'post_types' === $group ) {
		$path = $definition['item_block'] ?? '';
		$segments = is_string( $path ) && '' !== trim( $path, " /\t\n\r" ) ? array_map( 'sanitize_title', explode( '/', trim( $path, " /\t\n\r" ) ) ) : array();
		if ( $segments && ! in_array( '', $segments, true ) ) {
			$item['item_block'] = implode( '/', $segments );
		}
	}
	if ( 'post_types' === $group && ! empty( $definition['block_taxonomy'] ) ) {
		$block_taxonomy = $definition['block_taxonomy'];
		if ( ! is_string( $block_taxonomy ) || sanitize_key( $block_taxonomy ) !== $block_taxonomy ) {
			return new WP_Error( 'invalid_block_taxonomy', __( 'Taxonomy lấy UX Block cho bài không hợp lệ.', 'silver' ) );
		}
		$item['block_taxonomy'] = $block_taxonomy;
	}
	if ( 'builder' === ( $item['single_layout'] ?? '' ) && empty( $item['builder_access'] ) ) {
		return new WP_Error( 'builder_access_required', __( 'Bố cục “Toàn chiều rộng cho UX Builder” cần bật quyền sử dụng UX Builder.', 'silver' ) );
	}
	if ( 'taxonomies' === $group ) {
		foreach ( array( 'strip_base', 'parent_slugs' ) as $flag ) {
			if ( in_array( $definition[ $flag ] ?? false, array( true, 1, '1' ), true ) ) {
				$item[ $flag ] = true;
			}
		}
		$prefix = $definition['url_prefix_taxonomy'] ?? '';
		if ( '' !== $prefix ) {
			if ( ! is_string( $prefix ) || sanitize_key( $prefix ) !== $prefix ) {
				return new WP_Error( 'invalid_url_prefix', __( 'Taxonomy dùng cho URL kết hợp không hợp lệ.', 'silver' ) );
			}
			$item['url_prefix_taxonomy'] = $prefix;
			$combo_template = $definition['combo_template'] ?? '';
			if ( ! in_array( $combo_template, array( '', 'self' ), true ) ) {
				return new WP_Error( 'invalid_combo_template', __( 'Template trang kết hợp không hợp lệ.', 'silver' ) );
			}
			if ( 'self' === $combo_template ) {
				$item['combo_template'] = 'self';
			}
			$combo_source = $definition['combo_source'] ?? '';
			if ( ! in_array( $combo_source, array( '', 'page', 'child' ), true ) ) {
				return new WP_Error( 'invalid_combo_source', __( 'Nguồn URL kết hợp không hợp lệ.', 'silver' ) );
			}
			if ( '' !== $combo_source ) {
				$item['combo_source'] = $combo_source;
			}
			$combo_breadcrumb = $definition['combo_breadcrumb'] ?? '';
			if ( ! in_array( $combo_breadcrumb, array( '', 'term', 'replace' ), true ) ) {
				return new WP_Error( 'invalid_combo_breadcrumb', __( 'Breadcrumb trang kết hợp không hợp lệ.', 'silver' ) );
			}
			if ( '' !== $combo_breadcrumb ) {
				$item['combo_breadcrumb'] = $combo_breadcrumb;
			}
			// Canonical to the prefix term: on by default (no key); the form
			// sends "combo_canonical_shown" with its checkbox.
			if ( ! empty( $definition['combo_self_canonical'] ) || ( isset( $definition['combo_canonical_shown'] ) && empty( $definition['combo_canonical'] ) ) ) {
				$item['combo_self_canonical'] = true;
			}
			$combo_label = is_string( $definition['combo_label'] ?? null ) ? sanitize_text_field( $definition['combo_label'] ) : '';
			if ( '' !== $combo_label ) {
				$item['combo_label'] = $combo_label;
			}
			// Layout of the combined archives ('' = the main term's).
			$combo_layout = $definition['combo_layout'] ?? '';
			if ( ! in_array( $combo_layout, array( '', 'no-sidebar', 'left-sidebar', 'right-sidebar', 'ux-block-main', 'ux-block' ), true ) ) {
				return new WP_Error( 'invalid_combo_layout', __( 'Bố cục trang kết hợp không hợp lệ.', 'silver' ) );
			}
			if ( '' !== $combo_layout ) {
				$item['combo_layout'] = $combo_layout;
			}
			if ( in_array( $combo_layout, array( 'ux-block-main', 'ux-block' ), true ) ) {
				$path = $definition['combo_block'] ?? '';
				$segments = is_string( $path ) ? array_map( 'sanitize_title', explode( '/', trim( $path, " /\t\n\r" ) ) ) : array();
				if ( ! $segments || in_array( '', $segments, true ) ) {
					return new WP_Error( 'missing_combo_block', __( 'Hãy chọn UX Block cho bố cục trang kết hợp.', 'silver' ) );
				}
				$item['combo_block'] = implode( '/', $segments );
			}
		}
		$item['post_types'] = array();
		foreach ( (array) ( $definition['post_types'] ?? array() ) as $post_type ) {
			if ( ! is_string( $post_type ) ) {
				return new WP_Error( 'invalid_post_type', __( 'CPT được gắn không hợp lệ.', 'silver' ) );
			}
			$item['post_types'][] = $post_type;
		}
		$item['post_types'] = array_values( array_unique( $item['post_types'] ) );
		sort( $item['post_types'] );
	}
	return $item;
}

function silver_content_types_validate( $config, $saved ) {
	global $wp;
	$post_type_paths = array();
	$taxonomy_paths = array();
	$used_keys = array();
	$query_vars = array_merge( $wp->public_query_vars, $wp->private_query_vars, array( 'silver_content_term', 'silver_content_flat' ) );
	$available_types = array_keys( $config['post_types'] + silver_content_taxonomy_post_types() );

	foreach ( array( 'post_types', 'taxonomies' ) as $group ) {
		foreach ( $config[ $group ] as $key => $item ) {
			$is_new = ! isset( $saved[ $group ][ $key ] );
			$key_taken = $is_new && ( post_type_exists( $key ) || taxonomy_exists( $key ) || in_array( $key, $query_vars, true ) );
			if ( isset( $used_keys[ $key ] ) || $key_taken ) {
				return new WP_Error( 'key_exists', sprintf( __( 'Mã nội bộ “%s” đã được sử dụng.', 'silver' ), $key ) );
			}
			$used_keys[ $key ] = true;

			$slug = $item['slug'];
			if ( 'post_types' === $group ) {
				if ( isset( $post_type_paths[ $slug ] ) ) {
					return new WP_Error( 'slug_exists', sprintf( __( 'Slug URL “%s” đã được dùng trong cấu hình.', 'silver' ), $slug ) );
				}
				$post_type_paths[ $slug ] = $key;

				if ( ! empty( $item['primary_taxonomy'] ) ) {
					$taxonomy = $config['taxonomies'][ $item['primary_taxonomy'] ] ?? null;
					if ( ! $taxonomy || ! in_array( $key, $taxonomy['post_types'], true ) ) {
						return new WP_Error( 'invalid_primary_taxonomy', sprintf( __( 'Nhóm danh mục chính của “%s” phải là nhóm đã gắn với loại nội dung này.', 'silver' ), $item['label'] ) );
					}
				}
				if ( ! empty( $item['url_taxonomy'] ) ) {
					$taxonomy = $config['taxonomies'][ $item['url_taxonomy'] ] ?? null;
					if ( empty( $taxonomy['public'] ) || ! in_array( $key, $taxonomy['post_types'], true ) ) {
						return new WP_Error( 'invalid_url_taxonomy', sprintf( __( 'Đường dẫn “Theo danh mục chính” của “%s” cần nhóm danh mục chính có trang công khai.', 'silver' ), $item['label'] ) );
					}
				}
				if ( ! empty( $item['block_taxonomy'] ) && ! isset( silver_content_types_block_taxonomies( $config, $key )[ $item['block_taxonomy'] ] )
					&& $item['block_taxonomy'] !== ( $saved['post_types'][ $key ]['block_taxonomy'] ?? '' ) ) {
					return new WP_Error( 'invalid_block_taxonomy', sprintf( __( 'Taxonomy lấy UX Block cho bài của “%s” phải được gắn với CPT này.', 'silver' ), $item['label'] ) );
				}
				continue;
			}

			if ( ! $item['post_types'] ) {
				return new WP_Error( 'missing_post_type', sprintf( __( 'Hãy gắn “%s” với ít nhất một loại nội dung.', 'silver' ), $item['label'] ) );
			}
			$unavailable = array_diff( $item['post_types'], $available_types, $saved['taxonomies'][ $key ]['post_types'] ?? array() );
			if ( $unavailable ) {
				return new WP_Error( 'invalid_post_type', sprintf( __( 'Loại nội dung gắn với “%1$s” chưa khả dụng trên website này: %2$s.', 'silver' ), $item['label'], implode( ', ', $unavailable ) ) );
			}
			if ( ! empty( $item['url_prefix_taxonomy'] ) ) {
				$prefix = $item['url_prefix_taxonomy'];
				if ( ! $item['public'] || $prefix === $key || ! in_array( $prefix, silver_content_combo_prefix_choices(), true )
					|| ! array_intersect( get_taxonomy( $prefix )->object_type, $item['post_types'] ) ) {
					return new WP_Error( 'invalid_url_prefix', sprintf( __( 'URL kết hợp của “%s” cần bật trang công khai và chọn một taxonomy công khai khác, gắn cùng loại nội dung.', 'silver' ), $item['label'] ) );
				}
			}
			if ( ! $item['public'] ) {
				continue;
			}

			$linked_type = $post_type_paths[ $slug ] ?? '';
			$shared_base = '' !== $linked_type && $key === ( $config['post_types'][ $linked_type ]['url_taxonomy'] ?? '' );
			if ( isset( $taxonomy_paths[ $slug ] ) ) {
				return new WP_Error( 'slug_exists', sprintf( __( 'Slug URL “%s” đã được dùng trong cấu hình.', 'silver' ), $slug ) );
			}
			if ( '' !== $linked_type && ! $shared_base ) {
				return new WP_Error( 'slug_exists', sprintf( __( 'Slug “%s” thuộc CPT khác. Chọn taxonomy này làm nhóm danh mục chính của CPT đó, kiểu đường dẫn “Theo danh mục chính”, để dùng chung tiền tố.', 'silver' ), $slug ) );
			}
			$taxonomy_paths[ $slug ] = true;
		}
	}
	return silver_content_validate_taxonomy_urls( $config, $saved );
}

/**
 * Pages that cannot be archive layouts: front page, posts page, WooCommerce pages.
 *
 * @return int[]
 */
function silver_content_reserved_page_ids() {
	$ids = array( (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) );
	if ( function_exists( 'wc_get_page_id' ) ) {
		foreach ( array( 'shop', 'cart', 'checkout', 'myaccount', 'terms' ) as $wc_page ) {
			$ids[] = (int) wc_get_page_id( $wc_page );
		}
	}
	return array_values( array_filter( $ids, static function ( $id ) {
		return $id > 0;
	} ) );
}

/**
 * URL base an archive layout page shares with its item: the CPT slug, or the
 * taxonomy base when term URLs keep it. Empty when there is none.
 */
function silver_content_layout_page_base( $config, $group, $key, $item ) {
	if ( 'post_types' === $group ) {
		return $item['slug'] ?? '';
	}
	return empty( $item['strip_base'] ) && '' !== $key ? silver_content_taxonomy_base( $config, $key ) : '';
}

/**
 * CPTs an archive layout item belongs to: the CPT itself, or the CPTs a
 * taxonomy is attached to. Items sharing a layout page need one in common.
 *
 * @return string[]
 */
function silver_content_layout_page_owners( $group, $key, $item ) {
	return 'post_types' === $group ? array( $key ) : array_values( (array) ( $item['post_types'] ?? array() ) );
}

/**
 * Checks archive layout pages: shared only by a CPT and its taxonomies (they
 * all redirect to the same archive), a published page, not a reserved page,
 * and no child pages hidden by the item's URLs.
 * Imports may name pages that do not exist on this site yet.
 */
function silver_content_types_validate_pages( $config, $saved, $allow_missing ) {
	$assigned = array(); // path => array( 'labels' => string[], 'owners' => string[] )
	foreach ( silver_content_page_layout_fields() as $layout_field => $page_field ) {
		foreach ( array( 'post_types', 'taxonomies' ) as $group ) {
			foreach ( $config[ $group ] as $key => $item ) {
				if ( 'page' !== ( $item[ $layout_field ] ?? '' ) ) {
					continue;
				}
				$path = $item[ $page_field ];
				$owners = silver_content_layout_page_owners( $group, $key, $item );
				if ( isset( $assigned[ $path ] ) ) {
					$common = array_values( array_intersect( $assigned[ $path ]['owners'], $owners ) );
					if ( ! $common ) {
						return new WP_Error( 'layout_page_taken', sprintf(
							__( 'Page “/%1$s/” không dùng chung được cho “%2$s” và “%3$s” vì chúng thuộc các CPT khác nhau. Một page chỉ dùng chung cho một CPT và các taxonomy của CPT đó.', 'silver' ),
							$path,
							implode( '”, “', $assigned[ $path ]['labels'] ),
							$item['label']
						) );
					}
					$assigned[ $path ]['owners'] = $common;
					$assigned[ $path ]['labels'][] = $item['label'];
				} else {
					$assigned[ $path ] = array( 'labels' => array( $item['label'] ), 'owners' => $owners );
				}
				if ( $path === ( $saved[ $group ][ $key ][ $page_field ] ?? null ) ) {
					continue;
				}

				$page = silver_content_get_layout_page( $path );
				if ( ! $page ) {
					if ( $allow_missing ) {
						continue;
					}
					return new WP_Error( 'layout_page_unavailable', sprintf( __( 'Page “/%1$s/” của “%2$s” không tồn tại, chưa được đăng hoặc đang đặt mật khẩu.', 'silver' ), $path, $item['label'] ) );
				}
				if ( in_array( (int) $page->ID, silver_content_reserved_page_ids(), true ) ) {
					return new WP_Error( 'layout_page_reserved', sprintf( __( 'Page “%s” đang là trang chủ, trang blog hoặc trang WooCommerce nên không dùng làm bố cục được.', 'silver' ), get_the_title( $page ) ) );
				}
				$has_children = get_children( array( 'post_parent' => $page->ID, 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids' ) );
				if ( $has_children && $path === silver_content_layout_page_base( $config, $group, $key, $item ) ) {
					return new WP_Error( 'layout_page_children', sprintf( __( 'Page “/%1$s/” có page con. Các page con sẽ bị đường dẫn của “%2$s” che mất, hãy chuyển chúng sang page cha khác trước.', 'silver' ), $path, $item['label'] ) );
				}
			}
		}
	}
	return true;
}

function silver_content_types_import( $import, $saved ) {
	if ( ! is_array( $import ) || 1 !== ( $import['version'] ?? null ) || ! is_array( $import['post_types'] ?? null ) || ! is_array( $import['taxonomies'] ?? null ) ) {
		return new WP_Error( 'invalid_json', __( 'JSON không đúng định dạng cấu hình Silver phiên bản 1.', 'silver' ) );
	}

	$config = $saved;
	foreach ( array( 'post_types', 'taxonomies' ) as $group ) {
		foreach ( $import[ $group ] as $key => $definition ) {
			$item = silver_content_types_definition( $definition, $group, $key );
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			if ( isset( $saved[ $group ][ $key ] ) && $saved[ $group ][ $key ] !== $item ) {
				return new WP_Error( 'import_conflict', sprintf( __( 'Cấu hình “%s” đã tồn tại và có giá trị khác.', 'silver' ), $key ) );
			}
			$config[ $group ][ $key ] = $item;
		}
	}
	return $config;
}

function silver_content_types_save( $tab, $edit, $input, $saved ) {
	if ( 'transfer' === $tab ) {
		$import = 'project' === ( $input['operation'] ?? '' )
			? silver_content_types_project_template()
			: json_decode( is_string( $input['json'] ?? null ) ? $input['json'] : '', true );
		$config = silver_content_types_import( $import, $saved );
	} else {
		$config = $saved;
		$key = '' === $edit && is_string( $input['key'] ?? null ) ? trim( $input['key'] ) : $edit;
		if ( '' === $edit && isset( $saved[ $tab ][ $key ] ) ) {
			return new WP_Error( 'key_exists', __( 'Mã nội bộ đã được dùng. Mở mục hiện có để chỉnh sửa.', 'silver' ) );
		}
		// A disabled layout choice is omitted from the form submission.
		foreach ( array( 'single_layout' => 'single_block', 'archive_layout' => 'archive_block' ) as $field => $block_field ) {
			$saved_layout = $saved[ $tab ][ $key ][ $field ] ?? '';
			$layout = $input[ $field ] ?? $saved_layout;
			if ( silver_content_layout_is_available( $layout ) ) {
				continue;
			}
			if ( $saved_layout !== $layout ) {
				return new WP_Error( 'layout_unavailable', __( 'Bố cục này cần UX Builder hoặc UX Block đang khả dụng trên website.', 'silver' ) );
			}
			$input[ $field ] = $saved_layout;
			$input[ $block_field ] = $saved[ $tab ][ $key ][ $block_field ] ?? '';
		}
		// Without UX Blocks the block section is not in the form: keep its settings.
		if ( ! silver_content_layout_is_available( 'ux-block' ) ) {
			foreach ( array_merge( array( 'content_blocks', 'block_taxonomy', 'item_block' ), array_keys( silver_content_types_block_fields( 'post_types' === $tab ) ) ) as $field ) {
				if ( isset( $saved[ $tab ][ $key ][ $field ] ) ) {
					$input[ $field ] = $saved[ $tab ][ $key ][ $field ];
				}
			}
		}
		$item = silver_content_types_definition( $input, $tab, $key );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$config[ $tab ][ $key ] = $item;
	}
	if ( is_wp_error( $config ) ) {
		return $config;
	}
	$valid = silver_content_types_validate( $config, $saved );
	if ( is_wp_error( $valid ) ) {
		return $valid;
	}
	$valid = silver_content_types_validate_pages( $config, $saved, 'transfer' === $tab );
	if ( is_wp_error( $valid ) ) {
		return $valid;
	}

	if ( $config !== $saved ) {
		if ( ! update_option( 'silver_content_types', $config ) && $config !== silver_content_types_config() ) {
			return new WP_Error( 'save_failed', __( 'Không lưu được cấu hình. Vui lòng thử lại.', 'silver' ) );
		}
		// WordPress regenerates these rules after the new types are registered.
		delete_option( 'rewrite_rules' );
		if ( function_exists( 'silver_page_cache_clear' ) ) {
			silver_page_cache_clear();
		}
	}
	return true;
}

/**
 * Settings of the tool that use a CPT or taxonomy and would break without it
 * (URLs of posts and combined URLs).
 *
 * @return string[] Labels of the items using it.
 */
function silver_content_types_dependents( $tab, $key, $config ) {
	$dependents = array();
	if ( 'taxonomies' === $tab ) {
		foreach ( $config['post_types'] as $item ) {
			if ( $key === ( $item['url_taxonomy'] ?? '' ) ) {
				$dependents[] = sprintf( __( 'CPT “%s” (Kiểu đường dẫn bài viết)', 'silver' ), $item['label'] );
			}
		}
		foreach ( $config['taxonomies'] as $other_key => $item ) {
			if ( $other_key !== $key && $key === ( $item['url_prefix_taxonomy'] ?? '' ) ) {
				$dependents[] = sprintf( __( 'Taxonomy “%s” (URL kết hợp)', 'silver' ), $item['label'] );
			}
		}
	} else {
		foreach ( $config['taxonomies'] as $item ) {
			if ( array( $key ) === array_values( (array) ( $item['post_types'] ?? array() ) ) ) {
				$dependents[] = sprintf( __( 'Taxonomy “%s” (chỉ gắn với CPT này)', 'silver' ), $item['label'] );
			}
		}
	}
	return $dependents;
}

/**
 * Removes a CPT or taxonomy from the configuration. Its posts / terms stay in
 * the database (hidden until a configuration with the same key exists again).
 *
 * @return string|WP_Error Label of the removed item.
 */
function silver_content_types_delete( $tab, $key, $config ) {
	if ( ! in_array( $tab, array( 'post_types', 'taxonomies' ), true ) || ! isset( $config[ $tab ][ $key ] ) ) {
		return new WP_Error( 'missing_item', __( 'Mục cần xoá không còn tồn tại.', 'silver' ) );
	}
	$dependents = silver_content_types_dependents( $tab, $key, $config );
	if ( $dependents ) {
		return new WP_Error( 'item_in_use', sprintf( __( 'Chưa xoá được: đang được dùng bởi %s. Hãy bỏ liên kết đó trước.', 'silver' ), implode( ', ', $dependents ) ) );
	}

	$saved = $config;
	$label = $config[ $tab ][ $key ]['label'];
	unset( $config[ $tab ][ $key ] );
	// References that only add a feature are cleared.
	if ( 'post_types' === $tab ) {
		foreach ( $config['taxonomies'] as $taxonomy => $item ) {
			$config['taxonomies'][ $taxonomy ]['post_types'] = array_values( array_diff( (array) ( $item['post_types'] ?? array() ), array( $key ) ) );
		}
	} else {
		foreach ( $config['post_types'] as $post_type => $item ) {
			if ( $key === ( $item['block_taxonomy'] ?? '' ) ) {
				unset( $config['post_types'][ $post_type ]['block_taxonomy'] );
			}
			if ( $key === ( $item['primary_taxonomy'] ?? '' ) ) {
				unset( $config['post_types'][ $post_type ]['primary_taxonomy'] );
			}
		}
	}
	$valid = silver_content_types_validate( $config, $saved );
	if ( is_wp_error( $valid ) ) {
		return $valid;
	}
	if ( ! update_option( 'silver_content_types', $config ) ) {
		return new WP_Error( 'save_failed', __( 'Không lưu được cấu hình. Vui lòng thử lại.', 'silver' ) );
	}
	delete_option( 'rewrite_rules' );
	if ( function_exists( 'silver_page_cache_clear' ) ) {
		silver_page_cache_clear();
	}
	return $label;
}

function silver_content_types_tabs() {
	return array(
		'post_types' => __( 'Loại nội dung', 'silver' ),
		'taxonomies' => __( 'Taxonomy', 'silver' ),
		'transfer'   => __( 'Mẫu và JSON', 'silver' ),
	);
}

function silver_content_types_request() {
	$tabs = silver_content_types_tabs();
	$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
	$tab = isset( $tabs[ $tab ] ) ? $tab : 'post_types';
	$edit = isset( $_GET['edit'] ) && is_string( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : '';
	return array( $tab, 'transfer' === $tab ? '' : $edit );
}

function silver_content_types_handle_request() {
	if ( ! isset( $_POST['silver_content_types_nonce'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Bạn không có quyền chỉnh sửa loại nội dung.', 'silver' ) );
	}

	list( $tab, $edit ) = silver_content_types_request();
	if ( isset( $_POST['silver_content_types_delete'] ) ) {
		check_admin_referer( 'silver_content_types_delete_' . $tab . '_' . $edit, 'silver_content_types_nonce' );
		$result = silver_content_types_delete( $tab, $edit, silver_content_types_config() );
		if ( is_wp_error( $result ) ) {
			add_settings_error( 'silver_content_types', $result->get_error_code(), $result->get_error_message() );
			return;
		}
		wp_safe_redirect( add_query_arg( 'deleted', rawurlencode( $result ), silver_content_types_url( $tab ) ) );
		exit;
	}
	check_admin_referer( 'silver_content_types_' . $tab . '_' . $edit, 'silver_content_types_nonce' );
	$config = silver_content_types_config();
	$result = '' !== $edit && ! isset( $config[ $tab ][ $edit ] )
		? new WP_Error( 'missing_item', __( 'Mục cần chỉnh sửa không còn tồn tại.', 'silver' ) )
		: silver_content_types_save( $tab, $edit, wp_unslash( $_POST ), $config );

	if ( is_wp_error( $result ) ) {
		add_settings_error( 'silver_content_types', $result->get_error_code(), $result->get_error_message() );
		return;
	}
	wp_safe_redirect( add_query_arg( 'saved', '1', silver_content_types_url( $tab, $edit ) ) );
	exit;
}

function silver_content_types_screen() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Bạn không có quyền chỉnh sửa loại nội dung.', 'silver' ) );
	}

	list( $tab, $edit ) = silver_content_types_request();
	$tabs = silver_content_types_tabs();
	$config = silver_content_types_config();
	$saved_item = $config[ $tab ][ $edit ] ?? array();
	$errors = get_settings_errors( 'silver_content_types' );
	$input = $errors ? wp_unslash( $_POST ) : array();
	$icons = array( 'post_types' => 'dashicons-index-card', 'taxonomies' => 'dashicons-category', 'transfer' => 'dashicons-migrate' );
	?>
	<div class="wrap silver-content-types">
		<header class="silver-content-hero">
			<span class="silver-content-hero-icon dashicons dashicons-layout" aria-hidden="true"></span>
			<div>
				<h1 class="silver-content-hero-title"><?php esc_html_e( 'Cấu hình nội dung', 'silver' ); ?></h1>
				<p><?php esc_html_e( 'Quản lý loại nội dung, phân loại và bố cục hiển thị.', 'silver' ); ?></p>
			</div>
		</header>
		<hr class="wp-header-end">
		<nav class="silver-content-nav" aria-label="<?php esc_attr_e( 'Cài đặt loại nội dung', 'silver' ); ?>">
			<?php foreach ( $tabs as $name => $label ) : ?>
				<a href="<?php echo esc_url( silver_content_types_url( $name ) ); ?>" <?php echo $name === $tab ? 'aria-current="page"' : ''; ?>>
					<span class="dashicons <?php echo esc_attr( $icons[ $name ] ); ?>" aria-hidden="true"></span>
					<?php echo esc_html( $label ); ?>
				</a>
			<?php endforeach; ?>
		</nav>
		<?php if ( $errors ) : ?>
			<?php foreach ( $errors as $error ) : ?>
				<div class="notice notice-error" role="alert"><p><?php echo esc_html( $error['message'] ); ?></p></div>
			<?php endforeach; ?>
		<?php elseif ( isset( $_GET['saved'] ) ) : ?>
			<div class="notice notice-success" role="status"><p><?php esc_html_e( 'Đã lưu cấu hình.', 'silver' ); ?></p></div>
		<?php elseif ( isset( $_GET['deleted'] ) && is_string( $_GET['deleted'] ) ) : ?>
			<div class="notice notice-success" role="status"><p><?php printf( esc_html__( 'Đã xoá cấu hình “%s”. Bài viết hoặc mục phân loại đã tạo vẫn còn trong database.', 'silver' ), esc_html( sanitize_text_field( wp_unslash( $_GET['deleted'] ) ) ) ); ?></p></div>
		<?php endif; ?>
		<?php if ( 'transfer' === $tab ) : ?>
			<?php silver_content_types_transfer_form( $config, $input ); ?>
		<?php else : ?>
			<div class="silver-content-workspace">
				<?php silver_content_types_list( $tab, $edit, $config ); ?>
				<?php if ( '' === $edit || $saved_item ) : ?>
					<?php silver_content_types_edit_form( $tab, $edit, $config, $saved_item, $input ); ?>
				<?php else : ?>
					<section class="silver-content-card silver-content-empty">
						<h2><?php esc_html_e( 'Cấu hình không còn tồn tại', 'silver' ); ?></h2>
						<p><?php esc_html_e( 'Chọn một mục trong danh sách hoặc tạo cấu hình mới.', 'silver' ); ?></p>
					</section>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
	<?php
}

function silver_content_types_list( $tab, $edit, $config ) {
	$is_post_type = 'post_types' === $tab;
	$items = $config[ $tab ];
	uasort( $items, static function ( $first, $second ) {
		return strnatcasecmp( remove_accents( $first['label'] ), remove_accents( $second['label'] ) );
	} );
	$can_manage_seo = $is_post_type && is_callable( array( 'RankMath\Helper', 'get_settings_url' ) ) && current_user_can( 'rank_math_titles' );
	$manage_label = $is_post_type ? __( 'Quản lý bài', 'silver' ) : __( 'Quản lý mục phân loại', 'silver' );
	?>
	<aside class="silver-content-card silver-content-library" aria-labelledby="silver-content-library-title">
		<h2 id="silver-content-library-title"><?php esc_html_e( 'Cấu hình đã lưu', 'silver' ); ?></h2>
		<a class="silver-content-button silver-content-add" href="<?php echo esc_url( silver_content_types_url( $tab ) ); ?>">
			<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
			<?php echo $is_post_type ? esc_html__( 'Thêm loại nội dung', 'silver' ) : esc_html__( 'Thêm taxonomy', 'silver' ); ?>
		</a>
		<?php if ( ! $items ) : ?>
			<p class="silver-content-empty-list"><?php esc_html_e( 'Chưa có cấu hình nào.', 'silver' ); ?></p>
		<?php else : ?>
			<ul class="silver-content-library-list">
				<?php foreach ( $items as $key => $item ) : ?>
					<?php
					$taxonomy = $is_post_type ? false : get_taxonomy( $key );
					$manage_url = '';
					if ( $is_post_type && post_type_exists( $key ) ) {
						$manage_url = add_query_arg( 'post_type', $key, admin_url( 'edit.php' ) );
					} elseif ( $taxonomy && $taxonomy->object_type ) {
						$manage_url = add_query_arg( array( 'taxonomy' => $key, 'post_type' => reset( $taxonomy->object_type ) ), admin_url( 'edit-tags.php' ) );
					}
					?>
					<li <?php echo $key === $edit ? 'class="is-current"' : ''; ?>>
						<a class="silver-content-item" href="<?php echo esc_url( silver_content_types_url( $tab, $key ) ); ?>" <?php echo $key === $edit ? 'aria-current="page"' : ''; ?>>
							<span class="silver-content-item-identity">
								<strong><?php echo esc_html( $item['label'] ); ?></strong>
								<code><?php echo esc_html( $key ); ?></code>
								<?php
								$attached = $is_post_type ? array() : (array) ( $item['post_types'] ?? array() );
								if ( $attached ) :
									?>
									<span class="silver-content-item-types">
										<span class="screen-reader-text"><?php esc_html_e( 'Gắn vào:', 'silver' ); ?></span>
										<?php
										foreach ( $attached as $post_type ) :
											$type_object = get_post_type_object( $post_type );
											$type_label = $config['post_types'][ $post_type ]['label'] ?? ( $type_object ? $type_object->labels->name : $post_type );
											?>
											<span class="silver-content-item-type" title="<?php echo esc_attr( $post_type ); ?>"><?php echo esc_html( $type_label ); ?></span>
										<?php endforeach; ?>
									</span>
								<?php endif; ?>
							</span>
							<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
						</a>
						<?php if ( $manage_url || $can_manage_seo ) : ?>
							<div class="silver-content-item-links">
								<?php if ( $manage_url ) : ?>
									<a href="<?php echo esc_url( $manage_url ); ?>">
										<span class="dashicons dashicons-editor-ul" aria-hidden="true"></span>
										<span><?php echo esc_html( $manage_label ); ?><span class="screen-reader-text"><?php printf( esc_html__( ' của %s', 'silver' ), esc_html( $item['label'] ) ); ?></span></span>
									</a>
								<?php endif; ?>
								<?php if ( $can_manage_seo ) : ?>
									<a href="<?php echo esc_url( RankMath\Helper::get_settings_url( 'titles', 'post-type-' . $key ) ); ?>">
										<span class="dashicons dashicons-admin-settings" aria-hidden="true"></span>
										<span><?php esc_html_e( 'Primary Taxonomy trong Rank Math', 'silver' ); ?><span class="screen-reader-text"><?php printf( esc_html__( ' của %s', 'silver' ), esc_html( $item['label'] ) ); ?></span></span>
									</a>
								<?php endif; ?>
							</div>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</aside>
	<?php
}

function silver_content_types_edit_form( $tab, $edit, $config, $saved_item, $input ) {
	$is_post_type = 'post_types' === $tab;
	$defaults = array( 'menu' => true, 'archive' => true, 'public' => true, 'hierarchical' => true );
	$item = $input ?: $saved_item + $defaults;
	if ( ! $is_post_type ) {
		$available_types = silver_content_taxonomy_post_types();
		$selected_types = (array) ( $item['post_types'] ?? array() );
		$core_types = array();
		$custom_types = array();
		$unavailable_types = array();
		$primary_types = array();
		$secondary_types = array( 'attachment', 'blocks', 'ux_template', 'shop_order', 'shop_order_refund' );
		foreach ( $available_types as $name => $type ) {
			if ( $type->show_ui && is_post_type_viewable( $type ) && ! in_array( $name, $secondary_types, true ) ) {
				$primary_types[ $name ] = true;
			}
			if ( $type->_builtin ) {
				$core_types[ $name ] = $type->labels->name;
			} else {
				$custom_types[ $name ] = $type->labels->name;
			}
		}
		foreach ( array_diff( $saved_item['post_types'] ?? array(), array_keys( $available_types ) ) as $name ) {
			$unavailable_types[ $name ] = $config['post_types'][ $name ]['label'] ?? $name;
		}
		asort( $core_types, SORT_NATURAL | SORT_FLAG_CASE );
		asort( $custom_types, SORT_NATURAL | SORT_FLAG_CASE );
		$post_type_groups = array_filter( array(
			__( 'WordPress', 'silver' )              => $core_types,
			__( 'Loại nội dung tùy chỉnh', 'silver' ) => $custom_types,
			__( 'Tạm không khả dụng', 'silver' )     => $unavailable_types,
		) );
	}
	$fields = array(
		'label'    => __( 'Tên danh sách', 'silver' ),
		'singular' => __( 'Tên số ít', 'silver' ),
		'key'      => __( 'Mã nội bộ', 'silver' ),
		'slug'     => __( 'Slug URL', 'silver' ),
	);
	$flags = $is_post_type
		? array( 'menu' => __( 'Hiện CPT trong menu quản trị', 'silver' ), 'archive' => __( 'Bật trang danh sách công khai', 'silver' ) )
		: array( 'hierarchical' => __( 'Cho phép phân cấp cha và con', 'silver' ), 'public' => __( 'Bật trang công khai cho từng mục taxonomy', 'silver' ) );
	$url_flags = array(
		'strip_base'   => array(
			__( 'Bỏ tiền tố URL', 'silver' ),
			__( 'Vd. /loai-cong-trinh/nha-pho/ → /nha-pho/. Trùng URL thì giữ tiền tố.', 'silver' ),
		),
		'parent_slugs' => array(
			__( 'Dùng slug mục cha', 'silver' ),
			__( 'Vd. /loai-cong-trinh/dan-dung/nha-pho/. Chỉ với taxonomy phân cấp.', 'silver' ),
		),
	);
	$title = $is_post_type ? __( 'Thêm loại nội dung', 'silver' ) : __( 'Thêm taxonomy', 'silver' );
	$taxonomy_base = ! $is_post_type && '' !== $edit ? silver_content_taxonomy_base( $config, $edit ) : '';
	$layout_options = silver_content_layout_options( $is_post_type );
	$has_ux_blocks = silver_content_layout_is_available( 'ux-block' );
	$layout_sections = array();
	if ( $is_post_type ) {
		$layout_sections['builder'] = array( __( 'Quyền UX Builder', 'silver' ), array( 'builder_access' ) );
		$layout_sections['single'] = array( __( 'Trang chi tiết', 'silver' ), array( 'single_layout' ) );
	}
	$layout_sections['archive'] = array( __( 'Trang danh sách', 'silver' ), array( 'archive_layout', 'archive_style' ) );
	$layout_headers = array(
		'single'  => array(
			'dashicons-media-document',
			__( 'Áp dụng cho từng bài. Bài hoặc danh mục chính của bài có thể chọn mẫu riêng.', 'silver' ),
		),
		'archive' => array(
			'dashicons-list-view',
			$is_post_type
				? __( 'Áp dụng cho trang danh sách bài.', 'silver' )
				: __( 'Áp dụng cho trang của từng mục phân loại.', 'silver' ),
		),
	);
	$block_fields = array( 'single_layout' => 'single_block', 'archive_layout' => 'archive_block' );
	?>
	<form class="silver-content-card silver-content-editor" method="post" action="<?php echo esc_url( silver_content_types_url( $tab, $edit ) ); ?>" aria-labelledby="silver-content-form-title">
		<?php wp_nonce_field( 'silver_content_types_' . $tab . '_' . $edit, 'silver_content_types_nonce' ); ?>
		<header class="silver-content-editor-header">
			<?php if ( '' !== $edit ) : ?>
				<p><?php esc_html_e( 'Chỉnh sửa cấu hình', 'silver' ); ?></p>
			<?php endif; ?>
			<h2 id="silver-content-form-title"><?php echo esc_html( '' !== $edit ? $saved_item['label'] : $title ); ?></h2>
		</header>
		<section class="silver-content-section" aria-labelledby="silver-content-identity">
			<h3 id="silver-content-identity"><?php esc_html_e( 'Thông tin cơ bản', 'silver' ); ?></h3>
			<div class="silver-content-fields">
				<?php foreach ( $fields as $field => $label ) : ?>
					<?php
					$id = 'silver-content-' . $field;
					$value = 'key' === $field && '' !== $edit ? $edit : ( $item[ $field ] ?? '' );
					$value = is_string( $value ) ? $value : '';
					$has_slug_help = 'slug' === $field && '' !== $taxonomy_base && $taxonomy_base !== $saved_item['slug'];
					?>
					<div class="silver-content-field">
						<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
						<input type="text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $value ); ?>" required
							<?php if ( 'key' === $field || $has_slug_help ) : ?>
								aria-describedby="<?php echo esc_attr( $id . '-help' ); ?>"
							<?php endif; ?>
							<?php if ( 'key' === $field ) : ?>
								maxlength="<?php echo $is_post_type ? '20' : '32'; ?>" pattern="[a-z][a-z0-9_\-]*" <?php wp_readonly( '' !== $edit ); ?>
							<?php endif; ?>>
						<?php if ( 'key' === $field ) : ?>
							<p class="description" id="silver-content-key-help"><?php esc_html_e( 'Vd. du_an. Không đổi được sau khi tạo.', 'silver' ); ?></p>
						<?php elseif ( $has_slug_help ) : ?>
							<p class="description" id="silver-content-slug-help"><?php printf( esc_html__( 'URL dùng tiền tố CPT “%s”; slug riêng chỉ để chuyển hướng URL cũ.', 'silver' ), esc_html( $taxonomy_base ) ); ?></p>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="silver-content-section" aria-labelledby="silver-content-links">
			<h3 id="silver-content-links"><?php echo $is_post_type ? esc_html__( 'Liên kết và hiển thị', 'silver' ) : esc_html__( 'Phạm vi áp dụng', 'silver' ); ?></h3>
			<div class="silver-content-fields<?php echo $is_post_type ? '' : ' silver-content-taxonomy-links'; ?>">
				<?php if ( $is_post_type ) : ?>
					<?php
					$url_structure = (string) ( $item['url_taxonomy'] ?? '' );
					$primary = is_string( $item['primary_taxonomy'] ?? null ) && '' !== $item['primary_taxonomy'] ? $item['primary_taxonomy'] : ( '__primary' === $url_structure || '__root' === $url_structure ? '' : $url_structure );
					// Configurations saved before the field: the taxonomy the posts took their UX Blocks from.
					$primary = '' !== $primary || ! is_string( $item['block_taxonomy'] ?? null ) ? $primary : $item['block_taxonomy'];
					$url_structure = ! empty( $item['url_root'] ) || '__root' === $url_structure ? '__root' : ( '' !== $url_structure ? '__primary' : '' );
					$example_base = is_string( $item['slug'] ?? null ) && '' !== $item['slug'] ? sanitize_title( $item['slug'] ) : 'loai-noi-dung';
					?>
					<div class="silver-content-field-stack">
						<div class="silver-content-field">
							<label for="silver-content-primary-taxonomy"><?php esc_html_e( 'Nhóm danh mục chính', 'silver' ); ?></label>
							<select id="silver-content-primary-taxonomy" name="primary_taxonomy" aria-describedby="silver-content-primary-taxonomy-help">
								<option value=""><?php esc_html_e( 'Không dùng', 'silver' ); ?></option>
								<?php foreach ( $config['taxonomies'] as $key => $taxonomy ) : ?>
									<?php if ( in_array( $edit, $taxonomy['post_types'], true ) || $key === $primary ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $primary ); ?> <?php echo $taxonomy['public'] ? 'data-public' : ''; ?>><?php echo esc_html( $taxonomy['label'] . ' (' . $key . ')' ); ?></option>
									<?php endif; ?>
								<?php endforeach; ?>
							</select>
							<p class="description" id="silver-content-primary-taxonomy-help"><?php esc_html_e( 'Bài thuộc nhiều mục thì mục chính lấy trong nhóm này (chọn ở ô Primary khi sửa bài). Dùng cho breadcrumb, mẫu giao diện theo mục và đường dẫn bài. Chỉ hiện nhóm đã gắn với loại nội dung này.', 'silver' ); ?></p>
						</div>
						<div class="silver-content-field">
							<label for="silver-content-url-taxonomy"><?php esc_html_e( 'Kiểu đường dẫn bài viết', 'silver' ); ?></label>
							<select id="silver-content-url-taxonomy" name="url_taxonomy" aria-describedby="silver-content-url-taxonomy-help">
								<option value=""><?php printf( esc_html__( 'Cơ bản — /%s/ten-bai/', 'silver' ), esc_html( $example_base ) ); ?></option>
								<option value="__primary" <?php selected( '__primary', $url_structure ); ?>><?php esc_html_e( 'Theo danh mục chính — link danh mục + /ten-bai/', 'silver' ); ?></option>
								<option value="__root" <?php selected( '__root', $url_structure ); ?>><?php esc_html_e( 'Ngắn gọn — /ten-bai/', 'silver' ); ?></option>
							</select>
							<p class="description" id="silver-content-url-taxonomy-help"><?php printf( esc_html__( 'Theo danh mục chính: link của mục chính rồi thêm tên bài, vd. /%s/thiet-ke/ten-bai/; nhóm danh mục cần có trang công khai. Ngắn gọn: bài trùng tên với trang khác giữ dạng cơ bản. Link cũ tự chuyển 301.', 'silver' ), esc_html( $example_base ) ); ?></p>
						</div>
					</div>
				<?php else : ?>
					<div class="silver-content-field">
						<div class="silver-content-associations-heading">
							<label for="silver-content-associations"><?php esc_html_e( 'Gắn vào loại nội dung', 'silver' ); ?></label>
							<label class="silver-content-associations-filter" hidden>
								<input type="checkbox" id="silver-content-all-post-types" aria-controls="silver-content-associations">
								<?php esc_html_e( 'Hiện tất cả loại khả dụng', 'silver' ); ?>
							</label>
						</div>
						<select id="silver-content-associations" name="post_types[]" multiple data-placeholder="<?php esc_attr_e( 'Chọn loại nội dung', 'silver' ); ?>" aria-describedby="silver-content-associations-help">
							<?php foreach ( $post_type_groups as $group_label => $choices ) : ?>
								<optgroup label="<?php echo esc_attr( $group_label ); ?>">
									<?php foreach ( $choices as $name => $label ) : ?>
										<option value="<?php echo esc_attr( $name ); ?>" <?php selected( in_array( $name, $selected_types, true ) ); ?> <?php echo isset( $primary_types[ $name ] ) ? 'data-primary' : ''; ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</optgroup>
							<?php endforeach; ?>
						</select>
						<p class="description" id="silver-content-associations-help"><?php esc_html_e( 'Các loại được chọn dùng chung mục phân loại.', 'silver' ); ?></p>
					</div>
				<?php endif; ?>
				<fieldset class="silver-content-flags">
					<legend><?php esc_html_e( 'Tùy chọn hiển thị', 'silver' ); ?></legend>
					<div class="silver-content-flag-list<?php echo $is_post_type ? '' : ' silver-content-flag-list--columns'; ?>">
						<?php foreach ( $flags as $flag => $label ) : ?>
							<label class="silver-content-flag">
								<input type="checkbox" name="<?php echo esc_attr( $flag ); ?>" value="1" <?php checked( in_array( $item[ $flag ] ?? false, array( true, '1' ), true ) ); ?>>
								<?php echo esc_html( $label ); ?>
							</label>
						<?php endforeach; ?>
					</div>
				</fieldset>
			</div>
		</section>

		<?php if ( ! $is_post_type ) : ?>
			<section class="silver-content-section" aria-labelledby="silver-content-taxonomy-urls" aria-describedby="silver-content-taxonomy-urls-help">
				<h3 id="silver-content-taxonomy-urls"><?php esc_html_e( 'Đường dẫn taxonomy', 'silver' ); ?></h3>
				<p class="description" id="silver-content-taxonomy-urls-help"><?php esc_html_e( 'Cần bật đường dẫn tĩnh.', 'silver' ); ?></p>
				<div class="silver-content-flag-list silver-content-flag-list--columns">
					<?php foreach ( $url_flags as $flag => list( $label, $help ) ) : ?>
						<?php $help_id = 'silver-content-' . $flag . '-help'; ?>
						<div>
							<label class="silver-content-flag">
								<input type="checkbox" name="<?php echo esc_attr( $flag ); ?>" value="1" aria-describedby="<?php echo esc_attr( $help_id ); ?>" <?php checked( in_array( $item[ $flag ] ?? false, array( true, '1' ), true ) ); ?>>
								<?php echo esc_html( $label ); ?>
							</label>
							<p class="description" id="<?php echo esc_attr( $help_id ); ?>"><?php echo esc_html( $help ); ?></p>
						</div>
					<?php endforeach; ?>
				</div>
				<div class="silver-content-combo" role="group" aria-labelledby="silver-content-combo-title">
				<h4 id="silver-content-combo-title"><?php esc_html_e( 'URL kết hợp', 'silver' ); ?></h4>
				<p class="description"><?php esc_html_e( 'Trang liệt kê bài thuộc cả mục của taxonomy này và mục của taxonomy được chọn, vd. /danh-muc-san-pham/men/may-lanh/.', 'silver' ); ?></p>
				<div class="silver-content-fields silver-content-combo-fields">
					<div class="silver-content-field">
						<?php $prefix = is_string( $item['url_prefix_taxonomy'] ?? null ) ? $item['url_prefix_taxonomy'] : ''; ?>
						<label for="silver-content-url-prefix"><?php esc_html_e( 'URL kết hợp với taxonomy', 'silver' ); ?></label>
						<select id="silver-content-url-prefix" name="url_prefix_taxonomy" aria-describedby="silver-content-url-prefix-help">
							<option value=""><?php esc_html_e( 'Không dùng', 'silver' ); ?></option>
							<?php foreach ( array_unique( array_filter( array_merge( silver_content_combo_prefix_choices(), array( $prefix ) ) ) ) as $name ) : ?>
								<?php if ( $name !== $edit ) : ?>
									<?php $prefix_object = get_taxonomy( $name ); ?>
									<option value="<?php echo esc_attr( $name ); ?>" <?php selected( $name, $prefix ); ?>><?php echo esc_html( $prefix_object ? $prefix_object->label . ' (' . $name . ')' : $name ); ?></option>
								<?php endif; ?>
							<?php endforeach; ?>
						</select>
						<p class="description" id="silver-content-url-prefix-help"><?php esc_html_e( 'Link của mục được chọn làm tiền tố URL. URL đã có nội dung khác thì không tạo.', 'silver' ); ?></p>
					</div>
					<div class="silver-content-field">
						<label for="silver-content-combo-source"><?php esc_html_e( 'Nguồn URL kết hợp', 'silver' ); ?></label>
						<select id="silver-content-combo-source" name="combo_source" aria-describedby="silver-content-combo-source-help">
							<option value=""><?php esc_html_e( 'Slug mục taxonomy — /men/t-shirts/may-lanh/', 'silver' ); ?></option>
							<option value="child" <?php selected( 'child', $item['combo_source'] ?? '' ); ?>><?php esc_html_e( 'Slug trang kết hợp dưới mục tiền tố — /men/t-shirts/t-shirts-may-lanh/', 'silver' ); ?></option>
							<option value="page" <?php selected( 'page', $item['combo_source'] ?? '' ); ?>><?php esc_html_e( 'Slug trang kết hợp thay mục tiền tố — /men/t-shirts-may-lanh/', 'silver' ); ?></option>
						</select>
						<p class="description" id="silver-content-combo-source-help"><?php esc_html_e( 'Slug mục: URL tự có cho mọi cặp có bài. Slug trang kết hợp: chỉ cặp đã có trang kết hợp; URL slug mục cũ chuyển 301. Mọi kiểu đều dùng trang kết hợp (nếu có) cho tiêu đề, nội dung và SEO.', 'silver' ); ?></p>
					</div>
					<div class="silver-content-field">
						<label for="silver-content-combo-label"><?php esc_html_e( 'Tên trang kết hợp', 'silver' ); ?></label>
						<input type="text" id="silver-content-combo-label" name="combo_label" maxlength="60" value="<?php echo esc_attr( is_string( $item['combo_label'] ?? null ) ? $item['combo_label'] : '' ); ?>" placeholder="<?php echo esc_attr( sprintf( __( 'Trang kết hợp: %s', 'silver' ), is_string( $item['label'] ?? null ) && '' !== $item['label'] ? $item['label'] : __( 'tên taxonomy', 'silver' ) ) ); ?>" aria-describedby="silver-content-combo-label-help">
						<p class="description" id="silver-content-combo-label-help"><?php esc_html_e( 'Tên menu con (đặt cạnh taxonomy tiền tố) và tiêu đề màn hình của các trang kết hợp, vd. Trang máy lạnh theo danh mục.', 'silver' ); ?></p>
					</div>
					<div class="silver-content-field">
						<label for="silver-content-combo-breadcrumb"><?php esc_html_e( 'Breadcrumb trang kết hợp', 'silver' ); ?></label>
						<select id="silver-content-combo-breadcrumb" name="combo_breadcrumb" aria-describedby="silver-content-combo-breadcrumb-help">
							<option value=""><?php esc_html_e( 'Tiêu đề trang kết hợp — Men › T-Shirts › T shirts - máy lạnh', 'silver' ); ?></option>
							<option value="term" <?php selected( 'term', $item['combo_breadcrumb'] ?? '' ); ?>><?php esc_html_e( 'Tên mục taxonomy — Men › T-Shirts › Máy lạnh', 'silver' ); ?></option>
							<option value="replace" <?php selected( 'replace', $item['combo_breadcrumb'] ?? '' ); ?>><?php esc_html_e( 'Thay mục tiền tố — Men › T shirts - máy lạnh', 'silver' ); ?></option>
						</select>
						<p class="description" id="silver-content-combo-breadcrumb-help"><?php esc_html_e( 'URL tự động không có trang kết hợp: tiêu đề là tên mục taxonomy.', 'silver' ); ?></p>
					</div>
					<div class="silver-content-field">
						<label for="silver-content-combo-template"><?php esc_html_e( 'Template trang kết hợp', 'silver' ); ?></label>
						<select id="silver-content-combo-template" name="combo_template" aria-describedby="silver-content-combo-template-help">
							<option value=""><?php esc_html_e( 'Theo taxonomy tiền tố', 'silver' ); ?></option>
							<option value="self" <?php selected( 'self', $item['combo_template'] ?? '' ); ?>><?php esc_html_e( 'Theo taxonomy này', 'silver' ); ?></option>
						</select>
						<p class="description" id="silver-content-combo-template-help"><?php esc_html_e( 'Theo tiền tố: Danh mục dùng bố cục blog, Danh mục sản phẩm dùng template shop. Theo taxonomy này: bố cục trang danh sách bên dưới.', 'silver' ); ?></p>
					</div>
					<?php
					$combo_layouts = silver_content_combo_layout_choices();
					$combo_layout = is_string( $item['combo_layout'] ?? null ) ? $item['combo_layout'] : '';
					if ( '' !== $combo_layout && ! isset( $combo_layouts[ $combo_layout ] ) ) {
						$combo_layouts[ $combo_layout ] = sprintf( __( '%s (tạm không khả dụng)', 'silver' ), $combo_layout );
					}
					?>
					<div class="silver-content-field">
						<label for="silver-content-combo_layout"><?php esc_html_e( 'Bố cục trang kết hợp', 'silver' ); ?></label>
						<select id="silver-content-combo_layout" name="combo_layout" aria-describedby="silver-content-combo-layout-help">
							<option value=""><?php esc_html_e( 'Theo mục chính (template ở trên)', 'silver' ); ?></option>
							<?php foreach ( $combo_layouts as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $combo_layout ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description" id="silver-content-combo-layout-help"><?php esc_html_e( 'Áp dụng cho mọi trang kết hợp của taxonomy này; từng trang kết hợp có thể chọn bố cục riêng khi sửa trang.', 'silver' ); ?></p>
					</div>
					<?php if ( silver_content_layout_is_available( 'ux-block' ) ) : ?>
						<?php
						$combo_block = is_string( $item['combo_block'] ?? null ) ? $item['combo_block'] : '';
						$combo_block_choices = silver_content_types_block_choices();
						if ( '' !== $combo_block && ! isset( $combo_block_choices[ $combo_block ] ) ) {
							$combo_block_choices[ $combo_block ] = sprintf( __( '%s (chưa có trên site này)', 'silver' ), $combo_block );
						}
						?>
						<div class="silver-content-field" data-layout="combo_layout" data-layout-values="ux-block ux-block-main">
							<label for="silver-content-combo-block"><?php esc_html_e( 'UX Block trang kết hợp', 'silver' ); ?></label>
							<select id="silver-content-combo-block" name="combo_block" aria-describedby="silver-content-combo-block-help">
								<option value=""><?php esc_html_e( 'Chọn UX Block', 'silver' ); ?></option>
								<?php foreach ( $combo_block_choices as $path => $label ) : ?>
									<?php if ( '' !== $path ) : ?>
										<option value="<?php echo esc_attr( $path ); ?>" <?php selected( $path, $combo_block ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endif; ?>
								<?php endforeach; ?>
							</select>
							<p class="description" id="silver-content-combo-block-help"><?php esc_html_e( 'Block cần phần tử Bài theo danh mục (hoặc Product Archive với sản phẩm) để hiện danh sách bài của cặp mục; không có thì /page/2/… chuyển 301 về trang 1.', 'silver' ); ?></p>
						</div>
					<?php endif; ?>
					<div class="silver-content-flag-list silver-content-full">
						<div>
							<input type="hidden" name="combo_canonical_shown" value="1">
							<label class="silver-content-flag">
								<input type="checkbox" name="combo_canonical" value="1" aria-describedby="silver-content-combo-canonical-help" <?php checked( empty( $item['combo_self_canonical'] ) && ! ( $input && empty( $input['combo_canonical'] ) ) ); ?>>
								<?php esc_html_e( 'Canonical về mục tiền tố khi chưa có trang kết hợp', 'silver' ); ?>
							</label>
							<p class="description" id="silver-content-combo-canonical-help"><?php esc_html_e( 'Vd. /men/t-shirts/may-lanh/ chưa có trang kết hợp → canonical /men/t-shirts/, tránh trang lọc mỏng bị index. Cặp có trang kết hợp luôn canonical về URL của chính nó. Chỉ áp dụng nguồn URL slug mục; cần Rank Math.', 'silver' ); ?></p>
						</div>
					</div>
				</div>
				</div>
			</section>
		<?php endif; ?>

		<?php foreach ( $layout_sections as $section => list( $heading, $section_fields ) ) : ?>
			<?php
			$heading_id = 'silver-content-section-' . $section;
			$header = $layout_headers[ $section ] ?? null;
			?>
			<section class="<?php echo $header ? 'silver-content-template' : 'silver-content-section'; ?>" aria-labelledby="<?php echo esc_attr( $heading_id ); ?>">
				<?php if ( $header ) : ?>
					<header class="silver-content-template-header">
						<span class="silver-content-template-icon dashicons <?php echo esc_attr( $header[0] ); ?>" aria-hidden="true"></span>
						<div>
							<h3 id="<?php echo esc_attr( $heading_id ); ?>"><?php echo esc_html( $heading ); ?></h3>
							<p><?php echo esc_html( $header[1] ); ?></p>
						</div>
					</header>
				<?php else : ?>
					<h3 id="<?php echo esc_attr( $heading_id ); ?>"><?php echo esc_html( $heading ); ?></h3>
				<?php endif; ?>
				<div class="silver-content-fields silver-content-layout-fields">
					<?php foreach ( $section_fields as $field ) : ?>
						<?php
						list( $label, $choices ) = $layout_options[ $field ];
						$id = 'silver-content-' . $field;
						$saved_layout = $saved_item[ $field ] ?? '';
						$selected_value = $item[ $field ] ?? ( silver_content_layout_is_available( $saved_layout ) ? '' : $saved_layout );
						?>
						<div class="silver-content-field"<?php if ( 'archive_style' === $field ) : ?> data-layout="archive_layout" data-layout-values="no-sidebar left-sidebar right-sidebar"<?php endif; ?>>
							<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
							<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field ); ?>">
								<?php foreach ( $choices as $value => $option ) : ?>
									<?php
									$available = silver_content_layout_is_available( $value );
									if ( ! $available && $value !== $saved_layout ) {
										continue;
									}
									?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $selected_value ); ?> <?php disabled( ! $available ); ?>><?php echo esc_html( $available ? $option : sprintf( __( '%s (tạm không khả dụng)', 'silver' ), $option ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<?php if ( $has_ux_blocks && isset( $block_fields[ $field ] ) ) : ?>
							<?php silver_content_layout_block_field( $block_fields[ $field ], $item[ $block_fields[ $field ] ] ?? '', $is_post_type ); ?>
						<?php endif; ?>
						<?php if ( isset( silver_content_page_layout_fields()[ $field ] ) ) : ?>
							<?php silver_content_layout_page_field( $config, $tab, $edit, $item, $field ); ?>
						<?php endif; ?>
					<?php endforeach; ?>
					<?php if ( 'single' === $section ) : ?>
						<div class="silver-content-flag-list silver-content-full">
							<div>
								<label class="silver-content-flag">
									<input type="checkbox" name="breadcrumb_hide_last" value="1" aria-describedby="silver-content-breadcrumb-hide-last-help" <?php checked( in_array( $item['breadcrumb_hide_last'] ?? false, array( true, '1' ), true ) ); ?>>
									<?php esc_html_e( 'Breadcrumb: ẩn mục cuối (tên bài)', 'silver' ); ?>
								</label>
								<p class="description" id="silver-content-breadcrumb-hide-last-help"><?php esc_html_e( 'Breadcrumb dừng ở danh mục của bài, mục này vẫn là link. Áp dụng cho mọi bố cục (cả phần tử Breadcrumbs). Schema vẫn giữ đủ.', 'silver' ); ?></p>
							</div>
						</div>
					<?php endif; ?>
				</div>
			</section>
		<?php endforeach; ?>

		<?php if ( $has_ux_blocks && $is_post_type ) : ?>
			<?php
			// UX Block item of the posts in the listings (inc/post-types/content-item-template.php).
			$item_choices = silver_content_types_block_choices();
			$item_selected = is_string( $item['item_block'] ?? null ) ? $item['item_block'] : '';
			if ( '' !== $item_selected && ! isset( $item_choices[ $item_selected ] ) ) {
				$item_choices[ $item_selected ] = sprintf( __( '%s (chưa có trên site này)', 'silver' ), $item_selected );
			}
			?>
			<section class="silver-content-template" aria-labelledby="silver-content-section-item">
				<header class="silver-content-template-header">
					<span class="silver-content-template-icon dashicons dashicons-grid-view" aria-hidden="true"></span>
					<div>
						<h3 id="silver-content-section-item"><?php esc_html_e( 'Item trong danh sách', 'silver' ); ?></h3>
						<p><?php esc_html_e( 'Giao diện từng bài ở trang danh sách, danh mục, tìm kiếm và phần tử Blog posts / Posts (không chọn template).', 'silver' ); ?></p>
					</div>
				</header>
				<div class="silver-content-fields silver-content-layout-fields">
					<div class="silver-content-field">
						<label for="silver-content-item-block"><?php esc_html_e( 'UX Block làm item', 'silver' ); ?></label>
						<select id="silver-content-item-block" name="item_block" aria-describedby="silver-content-item-block-help">
							<option value=""><?php esc_html_e( '— Theo item bài viết (Blog) —', 'silver' ); ?></option>
							<?php foreach ( $item_choices as $path => $label ) : ?>
								<option value="<?php echo esc_attr( $path ); ?>" <?php selected( $path, $item_selected ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description" id="silver-content-item-block-help"><?php esc_html_e( 'Dựng block bằng các phần tử Post Item (Post Title, Post Image...). Không chọn: dùng item của bài viết (Customizer › Blog: UX Block làm item bài viết, nếu không có thì Post Item Style).', 'silver' ); ?></p>
					</div>
				</div>
			</section>
		<?php endif; ?>

		<?php if ( $has_ux_blocks ) : ?>
			<?php
			$block_choices = silver_content_types_block_choices();
			?>
			<section class="silver-content-template" aria-labelledby="silver-content-section-blocks">
				<header class="silver-content-template-header">
					<span class="silver-content-template-icon dashicons dashicons-align-wide" aria-hidden="true"></span>
					<div>
						<h3 id="silver-content-section-blocks"><?php esc_html_e( 'UX Block trước/sau nội dung', 'silver' ); ?></h3>
						<p><?php esc_html_e( 'Chèn thêm UX Block toàn chiều rộng dưới tiêu đề trang và cuối trang (trước footer). Khác với bố cục UX Block ở trên: bố cục thay cả trang.', 'silver' ); ?></p>
					</div>
				</header>
				<div class="silver-content-fields silver-content-layout-fields">
					<div class="silver-content-flag-list silver-content-full">
						<div>
							<label class="silver-content-flag">
								<input type="checkbox" name="content_blocks" value="1" aria-describedby="silver-content-content-blocks-help" <?php checked( in_array( $item['content_blocks'] ?? false, array( true, '1' ), true ) ); ?>>
								<?php echo $is_post_type ? esc_html__( 'Cho phép chọn UX Block riêng cho từng bài', 'silver' ) : esc_html__( 'Cho phép chọn UX Block riêng cho từng mục', 'silver' ); ?>
							</label>
							<p class="description" id="silver-content-content-blocks-help"><?php echo $is_post_type
								? esc_html__( 'Thêm hộp "UX Blocks" (trước/sau nội dung) khi sửa bài.', 'silver' )
								: esc_html__( 'Thêm ô trước/sau nội dung khi sửa mục. Ô của các bài trong mục chỉ có khi taxonomy là nhóm danh mục chính của một loại nội dung.', 'silver' ); ?></p>
						</div>
					</div>
					<?php if ( $is_post_type ) : ?>
						<div class="silver-content-field silver-content-full">
							<p class="description"><?php esc_html_e( 'Bài để "Mặc định" lấy block "các bài trong mục" theo nhóm danh mục chính (mục Liên kết và hiển thị): mục chính của bài (ô Primary), các mục khác rồi mục cha. Nhóm danh mục chính tự có tab Trang chi tiết khi sửa mục.', 'silver' ); ?></p>
						</div>
					<?php endif; ?>
					<?php foreach ( silver_content_types_block_fields( $is_post_type ) as $block_field => $block_label ) : ?>
						<?php
						$block_id = 'silver-content-' . str_replace( '_', '-', $block_field );
						$block_selected = is_string( $item[ $block_field ] ?? null ) ? $item[ $block_field ] : '';
						$field_choices = $block_choices;
						if ( '' !== $block_selected && ! isset( $field_choices[ $block_selected ] ) ) {
							$field_choices[ $block_selected ] = sprintf( __( '%s (chưa có trên site này)', 'silver' ), $block_selected );
						}
						?>
						<div class="silver-content-field">
							<label for="<?php echo esc_attr( $block_id ); ?>"><?php echo esc_html( $block_label ); ?></label>
							<select id="<?php echo esc_attr( $block_id ); ?>" name="<?php echo esc_attr( $block_field ); ?>">
								<option value=""><?php esc_html_e( '— Không dùng —', 'silver' ); ?></option>
								<?php foreach ( $field_choices as $path => $label ) : ?>
									<option value="<?php echo esc_attr( $path ); ?>" <?php selected( $path, $block_selected ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					<?php endforeach; ?>
					<p class="description silver-content-full"><?php echo $is_post_type
						? esc_html__( 'Thứ tự: block của bài → block "các bài trong mục" của mục (kế thừa mục cha) → mặc định ở đây.', 'silver' )
						: esc_html__( 'Thứ tự: block của mục → mặc định ở đây. Trang kết hợp có ô riêng, để trống thì theo mục tiền tố.', 'silver' ); ?></p>
				</div>
			</section>
		<?php endif; ?>

		<footer class="silver-content-actions">
			<?php submit_button( __( 'Lưu cấu hình', 'silver' ), 'primary silver-content-button', 'submit', false ); ?>
			<?php if ( '' !== $edit ) : ?>
				<?php
				$dependents = silver_content_types_dependents( $tab, $edit, $config );
				if ( $is_post_type ) {
					$counts = post_type_exists( $edit ) ? (array) wp_count_posts( $edit ) : array();
					unset( $counts['auto-draft'] );
					$count = array_sum( array_map( 'intval', $counts ) );
					$data = sprintf( _n( '%d bài', '%d bài', $count, 'silver' ), $count );
				} else {
					$count = taxonomy_exists( $edit ) ? (int) wp_count_terms( array( 'taxonomy' => $edit, 'hide_empty' => false ) ) : 0;
					$data = sprintf( _n( '%d mục', '%d mục', $count, 'silver' ), $count );
				}
				$confirm_title = sprintf( __( 'Xoá cấu hình “%s”?', 'silver' ), $saved_item['label'] );
				$confirm_text = sprintf(
					/* translators: %s: number of posts / terms. */
					__( '%s đã tạo vẫn còn trong database nhưng sẽ bị ẩn khỏi website và trang quản trị, cho đến khi tạo lại cấu hình cùng mã nội bộ. URL của chúng sẽ thành 404.', 'silver' ),
					$data
				);
				// HTML for silverDialog (escaped here); text for the browser confirm.
				$confirm_html = '<p>' . esc_html( $confirm_text ) . '</p><p><strong>' . esc_html__( 'Không thể hoàn tác.', 'silver' ) . '</strong></p>';
				?>
				<button type="submit" form="silver-content-delete-form" class="silver-content-button silver-content-delete"
					<?php if ( $dependents ) : ?>
						disabled title="<?php echo esc_attr( sprintf( __( 'Đang được dùng bởi %s.', 'silver' ), implode( ', ', $dependents ) ) ); ?>"
					<?php endif; ?>
					data-confirm-title="<?php echo esc_attr( $confirm_title ); ?>"
					data-confirm-html="<?php echo esc_attr( $confirm_html ); ?>"
					data-confirm-text="<?php echo esc_attr( $confirm_title . "\n\n" . $confirm_text ); ?>"
					data-confirm-yes="<?php esc_attr_e( 'Xoá cấu hình', 'silver' ); ?>">
					<span class="dashicons dashicons-trash" aria-hidden="true"></span>
					<?php esc_html_e( 'Xoá cấu hình', 'silver' ); ?>
				</button>
				<?php if ( $dependents ) : ?>
					<p class="description silver-content-delete-help"><?php printf( esc_html__( 'Chưa xoá được: đang được dùng bởi %s.', 'silver' ), esc_html( implode( ', ', $dependents ) ) ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</footer>
	</form>
	<?php if ( '' !== $edit ) : ?>
		<form id="silver-content-delete-form" method="post" action="<?php echo esc_url( silver_content_types_url( $tab, $edit ) ); ?>" hidden>
			<?php wp_nonce_field( 'silver_content_types_delete_' . $tab . '_' . $edit, 'silver_content_types_nonce' ); ?>
			<input type="hidden" name="silver_content_types_delete" value="1">
		</form>
	<?php endif; ?>
	<?php
}

/**
 * Published UX Blocks, by path (as stored in the configuration).
 *
 * @return array<string, string> Path => label.
 */
function silver_content_types_block_choices() {
	static $choices = null;
	if ( null === $choices ) {
		$choices = array();
		foreach ( get_posts( array(
			'post_type'      => 'blocks',
			'post_status'    => 'publish',
			'has_password'   => false,
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		) ) as $block ) {
			$path = get_page_uri( $block );
			$choices[ $path ] = sprintf( '%s (%s)', get_the_title( $block ), $path );
		}
	}
	return $choices;
}

function silver_content_layout_block_field( $field, $selected, $is_post_type ) {
	static $blocks = null;
	if ( null === $blocks ) {
		$blocks = get_posts( array(
			'post_type'      => 'blocks',
			'post_status'    => 'publish',
			'has_password'   => false,
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );
	}
	$choices = array();
	foreach ( $blocks as $block ) {
		$path = get_page_uri( $block );
		$choices[ $path ] = sprintf( '%s (%s)', get_the_title( $block ), $path );
	}
	$selected = is_string( $selected ) ? $selected : '';
	if ( '' !== $selected && ! isset( $choices[ $selected ] ) ) {
		$choices[ $selected ] = sprintf( __( '%s (chưa có trên site này)', 'silver' ), $selected );
	}
	$id = 'silver-content-' . str_replace( '_', '-', $field );
	$is_archive = 'archive_block' === $field;
	$label = $is_archive ? __( 'UX Block trang danh sách', 'silver' ) : __( 'UX Block bài chi tiết', 'silver' );
	$help = __( 'Block cần phần tử Post Content.', 'silver' );
	if ( $is_archive ) {
		$help = $is_post_type
			? __( 'Block cần phần tử Bài theo archive CPT.', 'silver' )
			: __( 'Block cần phần tử Bài theo danh mục. Riêng từng mục: đây là block chung cho mục chưa chọn block riêng (Sửa mục › Bố cục trang mục); block không có danh sách bài thì /page/2/… chuyển 301 về trang 1.', 'silver' );
	}
	?>
	<div class="silver-content-field silver-content-block" data-layout="<?php echo $is_archive ? 'archive_layout' : 'single_layout'; ?>" data-layout-values="ux-block ux-block-main<?php echo $is_archive && ! $is_post_type ? ' term-block' : ''; ?>">
		<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
		<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field ); ?>" aria-describedby="<?php echo esc_attr( $id . '-help' ); ?>">
			<option value=""><?php esc_html_e( 'Chọn UX Block', 'silver' ); ?></option>
			<?php foreach ( $choices as $path => $label ) : ?>
				<option value="<?php echo esc_attr( $path ); ?>" <?php selected( $path, $selected ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<p class="description" id="<?php echo esc_attr( $id . '-help' ); ?>"><?php esc_html_e( '#main: giữ header, footer.', 'silver' ); ?> <?php echo esc_html( $help ); ?></p>
	</div>
	<?php
}

/**
 * Page select of a "Dùng Page" layout (archive or CPT single), plus a notice
 * when a page at the CPT slug is hidden by the archive.
 */
function silver_content_layout_page_field( $config, $tab, $key, $item, $layout_field = 'archive_layout' ) {
	$page_field = silver_content_page_layout_fields()[ $layout_field ];
	$is_archive = 'archive_layout' === $layout_field;
	$selected = is_string( $item[ $page_field ] ?? null ) ? $item[ $page_field ] : '';
	// Only an archive layout page can share the archive URL.
	$base = $is_archive ? silver_content_layout_page_base( $config, $tab, $key, $item ) : '';
	// Pages that cannot be layouts stay listed, disabled, with the reason.
	$reasons = array( (int) get_option( 'page_on_front' ) => __( 'trang chủ', 'silver' ), (int) get_option( 'page_for_posts' ) => __( 'trang blog', 'silver' ) );
	foreach ( silver_content_reserved_page_ids() as $reserved_id ) {
		$reasons += array( $reserved_id => __( 'trang WooCommerce', 'silver' ) );
	}
	unset( $reasons[0] );

	// Pages chosen by other items: shared when they belong to the same CPT as
	// this item (a CPT and its taxonomies), otherwise taken.
	$owners = silver_content_layout_page_owners( $tab, $key, $item );
	$taken = array();
	$shared = array();
	foreach ( silver_content_page_layout_fields() as $other_layout => $other_page ) {
		foreach ( array( 'post_types', 'taxonomies' ) as $group ) {
			foreach ( $config[ $group ] as $other_key => $other ) {
				if ( ( $group === $tab && $other_key === $key ) || 'page' !== ( $other[ $other_layout ] ?? '' ) ) {
					continue;
				}
				$other_path = $other[ $other_page ];
				if ( array_intersect( $owners, silver_content_layout_page_owners( $group, $other_key, $other ) ) ) {
					$shared[ $other_path ][] = $other['label'];
				} else {
					$taken[ $other_path ][] = $other['label'];
				}
			}
		}
	}
	$shared = array_map( 'array_unique', $shared );
	$taken = array_map( 'array_unique', $taken );

	$recommended = array();
	$choices = array();
	$pages = get_pages( array(
		'post_status' => array( 'publish', 'private', 'draft', 'pending', 'future' ),
		'sort_column' => 'menu_order,post_title',
	) );
	foreach ( $pages as $page ) {
		$path = get_page_uri( $page );
		$label = sprintf( '%s (/%s/)', get_the_title( $page ) ?: __( '(không tiêu đề)', 'silver' ), $path );
		$reason = $reasons[ (int) $page->ID ] ?? '';
		if ( '' === $reason && isset( $taken[ $path ] ) ) {
			$reason = sprintf( __( 'đang dùng cho “%s”', 'silver' ), implode( '”, “', $taken[ $path ] ) );
		} elseif ( '' === $reason && 'publish' !== $page->post_status ) {
			$status = get_post_status_object( $page->post_status );
			$reason = sprintf( __( '%s — cần đăng trước', 'silver' ), $status ? mb_strtolower( $status->label ) : $page->post_status );
		} elseif ( '' === $reason && '' !== $page->post_password ) {
			$reason = __( 'đang đặt mật khẩu', 'silver' );
		}
		$choice = array( 'label' => $label, 'disabled' => '' !== $reason && $path !== $selected );
		if ( '' === $reason && isset( $shared[ $path ] ) ) {
			$choice['label'] .= ' — ' . sprintf( __( 'dùng chung với “%s”', 'silver' ), implode( '”, “', $shared[ $path ] ) );
		}
		if ( '' !== $reason ) {
			$choice['label'] .= ' — ' . $reason;
		} elseif ( '' !== $base && $path === $base ) {
			$choice['label'] .= ' — ' . __( 'cùng đường dẫn, khuyên dùng', 'silver' );
			$recommended[ $path ] = $choice;
			continue;
		}
		$choices[ $path ] = $choice;
	}
	$choices = $recommended + $choices;
	if ( '' !== $selected && ! isset( $choices[ $selected ] ) ) {
		$choices[ $selected ] = array( 'label' => sprintf( __( '/%s/ (chưa có trên site này)', 'silver' ), $selected ), 'disabled' => false );
	}

	// A page at the CPT slug is hidden by the archive unless it becomes its layout.
	$hidden_page = 'post_types' === $tab && '' !== $base ? get_page_by_path( $base, OBJECT, 'page' ) : null;
	$is_layout = 'page' === ( $item['archive_layout'] ?? '' ) && $base === ( $item['archive_page'] ?? '' );
	?>
	<?php if ( $is_archive && $hidden_page && 'publish' === $hidden_page->post_status && ! $is_layout ) : ?>
		<div class="silver-content-field notice notice-warning inline">
			<p><?php printf( esc_html__( 'Page “%1$s” trùng đường dẫn /%2$s/ nên bị trang danh sách che. Chọn “Dùng Page” với page này để dùng nó.', 'silver' ), esc_html( get_the_title( $hidden_page ) ), esc_html( $base ) ); ?></p>
		</div>
	<?php endif; ?>
	<?php $id = 'silver-content-' . str_replace( '_', '-', $page_field ); ?>
	<div class="silver-content-field silver-content-block" data-layout="<?php echo esc_attr( $layout_field ); ?>" data-layout-values="page">
		<label for="<?php echo esc_attr( $id ); ?>"><?php echo $is_archive ? esc_html__( 'Page trang danh sách', 'silver' ) : esc_html__( 'Page bài chi tiết', 'silver' ); ?></label>
		<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $page_field ); ?>" aria-describedby="<?php echo esc_attr( $id . '-help' ); ?>">
			<option value=""><?php esc_html_e( 'Chọn Page', 'silver' ); ?></option>
			<?php foreach ( $choices as $path => $choice ) : ?>
				<option value="<?php echo esc_attr( $path ); ?>" <?php selected( $path, $selected ); ?> <?php disabled( $choice['disabled'] ); ?>><?php echo esc_html( $choice['label'] ); ?></option>
			<?php endforeach; ?>
		</select>
		<p class="description" id="<?php echo esc_attr( $id . '-help' ); ?>"><?php echo $is_archive
			? esc_html__( 'Dùng template của page. Link page tự chuyển 301 về trang danh sách (trừ người có quyền sửa).', 'silver' )
			: esc_html__( 'Dùng template và nội dung page; lấy dữ liệu bài bằng Post Title, Post Content… Link page tự chuyển 301 (trừ người có quyền sửa).', 'silver' ); ?></p>
	</div>
	<?php
}

function silver_content_types_transfer_form( $config, $input ) {
	$json = wp_json_encode( $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	?>
	<div class="silver-content-transfer">
		<section class="silver-content-card silver-content-section silver-content-project">
			<div>
				<h2><?php esc_html_e( 'Mẫu Dự án', 'silver' ); ?></h2>
				<p><?php esc_html_e( 'Tạo CPT Dự án và taxonomy Loại công trình.', 'silver' ); ?></p>
			</div>
			<form method="post" action="<?php echo esc_url( silver_content_types_url( 'transfer' ) ); ?>">
				<input type="hidden" name="silver_content_types_nonce" value="<?php echo esc_attr( wp_create_nonce( 'silver_content_types_transfer_' ) ); ?>">
				<button class="silver-content-button" name="operation" value="project"><?php esc_html_e( 'Dùng mẫu Dự án', 'silver' ); ?></button>
			</form>
		</section>
		<section class="silver-content-card silver-content-section">
			<h2><label for="silver-content-export"><?php esc_html_e( 'Xuất JSON', 'silver' ); ?></label></h2>
			<textarea class="large-text code" id="silver-content-export" rows="8" readonly><?php echo esc_textarea( $json ); ?></textarea>
		</section>
		<section class="silver-content-card silver-content-section">
			<h2><label for="silver-content-import"><?php esc_html_e( 'Nhập JSON', 'silver' ); ?></label></h2>
			<form method="post" action="<?php echo esc_url( silver_content_types_url( 'transfer' ) ); ?>">
				<input type="hidden" name="silver_content_types_nonce" value="<?php echo esc_attr( wp_create_nonce( 'silver_content_types_transfer_' ) ); ?>">
				<p id="silver-content-import-help"><?php esc_html_e( 'Dán JSON xuất từ Silver. Mã trùng mà cấu hình khác sẽ báo lỗi.', 'silver' ); ?></p>
				<textarea class="large-text code" id="silver-content-import" name="json" aria-describedby="silver-content-import-help" rows="8" required><?php echo esc_textarea( is_string( $input['json'] ?? null ) ? $input['json'] : '' ); ?></textarea>
				<?php submit_button( __( 'Nhập cấu hình', 'silver' ), 'primary silver-content-button', 'submit', false ); ?>
			</form>
		</section>
	</div>
	<?php
}
