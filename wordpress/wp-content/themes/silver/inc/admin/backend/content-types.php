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
	if ( 'post_types' === $group && ! empty( $definition['url_taxonomy'] ) ) {
		$taxonomy = $definition['url_taxonomy'];
		if ( ! is_string( $taxonomy ) || sanitize_key( $taxonomy ) !== $taxonomy ) {
			return new WP_Error( 'invalid_url_taxonomy', __( 'Taxonomy dùng trong URL không hợp lệ.', 'silver' ) );
		}
		$item['url_taxonomy'] = $taxonomy;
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
		if ( ! in_array( $item[ $layout_field ] ?? '', array( 'ux-block', 'ux-block-main' ), true ) ) {
			continue;
		}
		$path = $definition[ $block_field ] ?? '';
		$segments = is_string( $path ) ? array_map( 'sanitize_title', explode( '/', trim( $path, " /\t\n\r" ) ) ) : array();
		if ( ! $segments || in_array( '', $segments, true ) ) {
			return new WP_Error( 'missing_layout_block', __( 'Hãy chọn một UX Block làm bố cục dùng chung.', 'silver' ) );
		}
		$item[ $block_field ] = implode( '/', $segments );
	}
	if ( 'taxonomies' === $group ) {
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

				if ( ! empty( $item['url_taxonomy'] ) ) {
					$taxonomy = $config['taxonomies'][ $item['url_taxonomy'] ] ?? null;
					if ( empty( $taxonomy['public'] ) || ! in_array( $key, $taxonomy['post_types'], true ) ) {
						return new WP_Error( 'invalid_url_taxonomy', sprintf( __( 'Taxonomy dùng trong URL của “%s” phải có trang công khai và được gắn với CPT này.', 'silver' ), $item['label'] ) );
					}
				}
				continue;
			}

			if ( ! $item['post_types'] || array_diff( $item['post_types'], array_keys( $config['post_types'] ) ) ) {
				return new WP_Error( 'missing_post_type', sprintf( __( 'Hãy gắn “%s” với ít nhất một CPT được quản lý trong công cụ này.', 'silver' ), $item['label'] ) );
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
				return new WP_Error( 'slug_exists', sprintf( __( 'Slug “%s” thuộc CPT khác. Chọn taxonomy này trong mục Taxonomy trong URL bài của CPT để dùng chung tiền tố.', 'silver' ), $slug ) );
			}
			$taxonomy_paths[ $slug ] = true;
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
	?>
	<div class="wrap">
		<h1><?php echo esc_html( $tabs['post_types'] ); ?></h1>
		<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Cài đặt loại nội dung', 'silver' ); ?>">
			<?php foreach ( $tabs as $name => $label ) : ?>
				<a class="nav-tab<?php echo $name === $tab ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( silver_content_types_url( $name ) ); ?>" <?php echo $name === $tab ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php if ( $errors ) : ?>
			<?php foreach ( $errors as $error ) : ?>
				<div class="notice notice-error" role="alert"><p><?php echo esc_html( $error['message'] ); ?></p></div>
			<?php endforeach; ?>
		<?php elseif ( isset( $_GET['saved'] ) ) : ?>
			<div class="notice notice-success" role="status"><p><?php esc_html_e( 'Đã lưu cấu hình.', 'silver' ); ?></p></div>
		<?php endif; ?>
		<?php if ( 'transfer' === $tab ) : ?>
			<?php silver_content_types_transfer_form( $config, $input ); ?>
		<?php else : ?>
			<?php silver_content_types_list( $tab, $config ); ?>
			<?php if ( '' === $edit || $saved_item ) : ?>
				<?php silver_content_types_edit_form( $tab, $edit, $config, $saved_item, $input ); ?>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php
}

function silver_content_types_list( $tab, $config ) {
	?>
	<h2><?php esc_html_e( 'Cấu hình hiện có', 'silver' ); ?></h2>
	<ul>
		<?php if ( empty( $config[ $tab ] ) ) : ?>
			<li><?php esc_html_e( 'Chưa có cấu hình.', 'silver' ); ?></li>
		<?php endif; ?>
		<?php foreach ( $config[ $tab ] as $key => $item ) : ?>
			<li>
				<a href="<?php echo esc_url( silver_content_types_url( $tab, $key ) ); ?>"><?php echo esc_html( $item['label'] ); ?></a>
				<code><?php echo esc_html( $key ); ?></code>
				<?php if ( 'post_types' === $tab && post_type_exists( $key ) ) : ?>
					· <a href="<?php echo esc_url( add_query_arg( 'post_type', $key, admin_url( 'edit.php' ) ) ); ?>"><?php esc_html_e( 'Quản lý bài', 'silver' ); ?></a>
				<?php elseif ( 'taxonomies' === $tab && taxonomy_exists( $key ) ) : ?>
					· <a href="<?php echo esc_url( add_query_arg( array( 'taxonomy' => $key, 'post_type' => reset( $item['post_types'] ) ), admin_url( 'edit-tags.php' ) ) ); ?>"><?php esc_html_e( 'Quản lý mục phân loại', 'silver' ); ?></a>
				<?php endif; ?>
				<?php if ( 'post_types' === $tab && class_exists( 'RankMath\Helper' ) && is_callable( array( 'RankMath\Helper', 'get_settings_url' ) ) && current_user_can( 'rank_math_titles' ) ) : ?>
					· <a href="<?php echo esc_url( RankMath\Helper::get_settings_url( 'titles', 'post-type-' . $key ) ); ?>"><?php esc_html_e( 'Primary Taxonomy trong Rank Math', 'silver' ); ?></a>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php
}

function silver_content_types_edit_form( $tab, $edit, $config, $saved_item, $input ) {
	$is_post_type = 'post_types' === $tab;
	if ( ! $is_post_type && ! $config['post_types'] ) {
		?>
		<p><a href="<?php echo esc_url( silver_content_types_url( 'post_types' ) ); ?>"><?php esc_html_e( 'Tạo CPT trước khi thêm taxonomy.', 'silver' ); ?></a></p>
		<?php
		return;
	}

	$defaults = array( 'menu' => true, 'archive' => true, 'public' => true, 'hierarchical' => true );
	$item = $input ?: $saved_item + $defaults;
	$fields = array(
		'key'      => __( 'Mã nội bộ', 'silver' ),
		'label'    => __( 'Tên danh sách', 'silver' ),
		'singular' => __( 'Tên số ít', 'silver' ),
		'slug'     => __( 'Slug URL', 'silver' ),
	);
	$flags = $is_post_type
		? array( 'menu' => __( 'Hiện CPT trong menu quản trị', 'silver' ), 'archive' => __( 'Bật trang danh sách công khai', 'silver' ) )
		: array( 'hierarchical' => __( 'Cho phép phân cấp cha và con', 'silver' ), 'public' => __( 'Bật trang công khai cho từng mục taxonomy', 'silver' ) );
	?>
	<h2><?php echo '' !== $edit ? esc_html__( 'Chỉnh sửa cấu hình', 'silver' ) : esc_html__( 'Thêm cấu hình', 'silver' ); ?></h2>
	<?php if ( '' !== $edit ) : ?>
		<p><a href="<?php echo esc_url( silver_content_types_url( $tab ) ); ?>"><?php esc_html_e( 'Tạo mục mới', 'silver' ); ?></a></p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( silver_content_types_url( $tab, $edit ) ); ?>">
		<?php wp_nonce_field( 'silver_content_types_' . $tab . '_' . $edit, 'silver_content_types_nonce' ); ?>
		<table class="form-table" role="presentation">
			<?php foreach ( $fields as $field => $label ) : ?>
				<?php
				$value = 'key' === $field && '' !== $edit ? $edit : ( $item[ $field ] ?? '' );
				$value = is_string( $value ) ? $value : '';
				?>
				<tr>
					<th scope="row"><label for="silver-content-<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label></th>
					<td>
						<input class="regular-text" type="text" id="silver-content-<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $value ); ?>" required
						<?php if ( 'key' === $field ) : ?>
							aria-describedby="silver-content-key-help" maxlength="<?php echo $is_post_type ? '20' : '32'; ?>" pattern="[a-z][a-z0-9_\-]*" <?php wp_readonly( '' !== $edit ); ?>
						<?php endif; ?>>
						<?php if ( 'key' === $field ) : ?>
							<p class="description" id="silver-content-key-help"><?php esc_html_e( 'Ví dụ du_an. Mã được giữ cố định sau khi tạo để nội dung đã lưu vẫn dùng đúng loại.', 'silver' ); ?></p>
						<?php elseif ( 'slug' === $field && ! $is_post_type && '' !== $edit && silver_content_taxonomy_base( $config, $edit ) !== $saved_item['slug'] ) : ?>
							<p class="description"><?php printf( esc_html__( 'URL taxonomy dùng tiền tố CPT “%s”. Slug riêng ở trên được giữ để chuyển hướng URL cũ.', 'silver' ), esc_html( silver_content_taxonomy_base( $config, $edit ) ) ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			<?php if ( $is_post_type ) : ?>
				<tr>
					<th scope="row"><label for="silver-content-url-taxonomy"><?php esc_html_e( 'Taxonomy trong URL bài', 'silver' ); ?></label></th>
					<td>
						<select id="silver-content-url-taxonomy" name="url_taxonomy" aria-describedby="silver-content-url-taxonomy-help">
							<option value=""><?php esc_html_e( 'Chỉ dùng slug CPT và slug bài', 'silver' ); ?></option>
							<?php foreach ( $config['taxonomies'] as $key => $taxonomy ) : ?>
								<?php if ( $taxonomy['public'] && in_array( $edit, $taxonomy['post_types'], true ) ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $item['url_taxonomy'] ?? '' ); ?>><?php echo esc_html( $taxonomy['label'] ); ?></option>
								<?php endif; ?>
							<?php endforeach; ?>
						</select>
						<p class="description" id="silver-content-url-taxonomy-help"><?php esc_html_e( 'Khi chỉ một CPT chọn taxonomy này, trang taxonomy dùng chung tiền tố của CPT. Bài chưa gán mục taxonomy dùng slug CPT và slug bài.', 'silver' ); ?></p>
					</td>
				</tr>
			<?php endif; ?>
			<?php if ( ! $is_post_type ) : ?>
				<tr>
					<th scope="row"><span id="silver-content-associations"><?php esc_html_e( 'Gắn vào CPT', 'silver' ); ?></span></th>
					<td><fieldset aria-labelledby="silver-content-associations">
						<?php foreach ( $config['post_types'] as $key => $type ) : ?>
							<label><input type="checkbox" name="post_types[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, (array) ( $item['post_types'] ?? array() ), true ) ); ?>> <?php echo esc_html( $type['label'] ); ?></label><br>
						<?php endforeach; ?>
					</fieldset></td>
				</tr>
			<?php endif; ?>
			<?php foreach ( silver_content_layout_options( $is_post_type ) as $field => list( $label, $choices ) ) : ?>
				<tr>
					<th scope="row"><label for="silver-content-<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label></th>
					<td>
						<select id="silver-content-<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $field ); ?>">
							<?php foreach ( $choices as $value => $option ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $item[ $field ] ?? '' ); ?>><?php echo esc_html( $option ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<?php if ( 'single_layout' === $field ) : ?>
					<?php silver_content_layout_block_field( 'single_block', $item['single_block'] ?? '', $is_post_type ); ?>
				<?php elseif ( 'archive_layout' === $field ) : ?>
					<?php silver_content_layout_block_field( 'archive_block', $item['archive_block'] ?? '', $is_post_type ); ?>
				<?php endif; ?>
			<?php endforeach; ?>
			<tr>
				<th scope="row"><span id="silver-content-options"><?php esc_html_e( 'Tuỳ chọn', 'silver' ); ?></span></th>
				<td><fieldset aria-labelledby="silver-content-options">
					<?php foreach ( $flags as $flag => $label ) : ?>
						<label><input type="checkbox" name="<?php echo esc_attr( $flag ); ?>" value="1" <?php checked( in_array( $item[ $flag ] ?? false, array( true, '1' ), true ) ); ?>> <?php echo esc_html( $label ); ?></label><br>
					<?php endforeach; ?>
				</fieldset></td>
			</tr>
		</table>
		<?php submit_button( __( 'Lưu cấu hình', 'silver' ) ); ?>
	</form>
	<?php
}

function silver_content_layout_block_field( $field, $selected, $is_post_type ) {
	static $published_choices = null;
	if ( null === $published_choices ) {
		$published_choices = array();
		$blocks = get_posts( array(
			'post_type'      => 'blocks',
			'post_status'    => 'publish',
			'has_password'   => false,
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );
		foreach ( $blocks as $block ) {
			$path = get_page_uri( $block );
			$published_choices[ $path ] = sprintf( '%s (%s)', get_the_title( $block ), $path );
		}
	}
	$choices = $published_choices;
	$selected = is_string( $selected ) ? $selected : '';
	if ( '' !== $selected && ! isset( $choices[ $selected ] ) ) {
		$choices[ $selected ] = sprintf( __( '%s (chưa có trên site này)', 'silver' ), $selected );
	}
	$id = 'silver-content-' . str_replace( '_', '-', $field );
	$is_archive = 'archive_block' === $field;
	$label = $is_archive ? __( 'UX Block trang danh sách', 'silver' ) : __( 'UX Block bài chi tiết', 'silver' );
	$help = __( 'Thêm phần tử Post Content vào block để hiển thị nội dung của từng bài.', 'silver' );
	if ( $is_archive ) {
		$help = $is_post_type
			? __( 'Thêm phần tử Bài theo archive CPT vào block để hiển thị các bài và phân trang của CPT.', 'silver' )
			: __( 'Thêm phần tử Bài theo danh mục vào block để hiển thị các bài và phân trang của danh mục đang mở.', 'silver' );
	}
	?>
	<tr>
		<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
		<td>
			<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field ); ?>" aria-describedby="<?php echo esc_attr( $id . '-help' ); ?>">
				<option value=""><?php esc_html_e( 'Chọn UX Block', 'silver' ); ?></option>
				<?php foreach ( $choices as $path => $label ) : ?>
					<option value="<?php echo esc_attr( $path ); ?>" <?php selected( $path, $selected ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="description" id="<?php echo esc_attr( $id . '-help' ); ?>"><?php esc_html_e( 'Chế độ #main giữ header và footer của theme.', 'silver' ); ?> <?php echo esc_html( $help ); ?></p>
		</td>
	</tr>
	<?php
}

function silver_content_types_transfer_form( $config, $input ) {
	$json = wp_json_encode( $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	?>
	<h2><?php esc_html_e( 'Mẫu Dự án', 'silver' ); ?></h2>
	<p><?php esc_html_e( 'Tạo CPT Dự án và taxonomy Loại công trình.', 'silver' ); ?></p>
	<form method="post" action="<?php echo esc_url( silver_content_types_url( 'transfer' ) ); ?>">
		<input type="hidden" name="silver_content_types_nonce" value="<?php echo esc_attr( wp_create_nonce( 'silver_content_types_transfer_' ) ); ?>">
		<button class="button" name="operation" value="project"><?php esc_html_e( 'Dùng mẫu Dự án', 'silver' ); ?></button>
	</form>
	<h2><label for="silver-content-export"><?php esc_html_e( 'Xuất JSON', 'silver' ); ?></label></h2>
	<textarea class="large-text code" id="silver-content-export" rows="8" readonly><?php echo esc_textarea( $json ); ?></textarea>
	<h2><label for="silver-content-import"><?php esc_html_e( 'Nhập JSON', 'silver' ); ?></label></h2>
	<form method="post" action="<?php echo esc_url( silver_content_types_url( 'transfer' ) ); ?>">
		<input type="hidden" name="silver_content_types_nonce" value="<?php echo esc_attr( wp_create_nonce( 'silver_content_types_transfer_' ) ); ?>">
		<p id="silver-content-import-help"><?php esc_html_e( 'Dán JSON đã xuất từ Silver. Mục có mã trùng và cấu hình khác sẽ báo lỗi.', 'silver' ); ?></p>
		<textarea class="large-text code" id="silver-content-import" name="json" aria-describedby="silver-content-import-help" rows="8" required><?php echo esc_textarea( is_string( $input['json'] ?? null ) ? $input['json'] : '' ); ?></textarea>
		<?php submit_button( __( 'Nhập cấu hình', 'silver' ) ); ?>
	</form>
	<?php
}
