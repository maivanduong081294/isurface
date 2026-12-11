<?php
/**
 * Admin of combined pages (CPT silver_combo_page): pair of terms, slug,
 * checks and list column. See inc/post-types/content-taxonomy-combo.php.
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pair submitted with the combined page form, after nonce check.
 *
 * @return array|null array( taxonomy, prefix term, term ), or null when not submitted or invalid.
 */
function silver_combo_page_submitted_pair() {
	static $pair = false;
	if ( false !== $pair ) {
		return $pair;
	}
	$pair = null;
	if ( ! isset( $_POST['silver_combo_page_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['silver_combo_page_nonce'] ) ), 'silver_combo_page' ) ) {
		return $pair;
	}
	$taxonomy = isset( $_POST['silver_combo_taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['silver_combo_taxonomy'] ) ) : '';
	$prefix = silver_content_combo_taxonomies( silver_content_types_config() )[ $taxonomy ] ?? '';
	if ( '' === $prefix ) {
		return $pair;
	}
	$prefix_id = absint( $_POST['silver_combo_prefix'][ $taxonomy ] ?? 0 );
	$term_id = absint( $_POST['silver_combo_term'][ $taxonomy ] ?? 0 );
	$prefix_term = $prefix_id ? get_term( $prefix_id, $prefix ) : null;
	$term = $term_id ? get_term( $term_id, $taxonomy ) : null;
	if ( $prefix_term instanceof WP_Term && $term instanceof WP_Term ) {
		$pair = array( $taxonomy, $prefix_term, $term );
	}
	return $pair;
}

/**
 * Name of the combined pages of a combination: "combo_label" of the
 * taxonomy, else "Trang kết hợp: {taxonomy}".
 */
function silver_combo_page_label( $taxonomy ) {
	$label = trim( (string) ( silver_content_types_config()['taxonomies'][ $taxonomy ]['combo_label'] ?? '' ) );
	if ( '' !== $label ) {
		return $label;
	}
	$object = get_taxonomy( $taxonomy );
	return sprintf( __( 'Trang kết hợp: %s', 'silver' ), $object ? $object->label : $taxonomy );
}

/**
 * Combination asked in the URL (?silver_combo=taxonomy), or ''.
 */
function silver_combo_page_requested_taxonomy() {
	$taxonomy = isset( $_GET['silver_combo'] ) && is_string( $_GET['silver_combo'] ) ? sanitize_key( wp_unslash( $_GET['silver_combo'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	return isset( silver_content_combo_taxonomies( silver_content_types_config() )[ $taxonomy ] ) ? $taxonomy : '';
}

/**
 * Combination of the current admin screen: the filtered list, "Add New"
 * from a submenu, or the combined page being edited.
 */
function silver_combo_page_screen_taxonomy() {
	global $pagenow, $typenow;
	if ( SILVER_COMBO_PAGE_TYPE !== $typenow ) {
		return '';
	}
	if ( 'post.php' === $pagenow ) {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : absint( $_POST['post_ID'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		$taxonomy = (string) get_post_meta( $post_id, '_silver_combo_taxonomy', true );
		return isset( silver_content_combo_taxonomies( silver_content_types_config() )[ $taxonomy ] ) ? $taxonomy : '';
	}
	return silver_combo_page_requested_taxonomy();
}

/**
 * Admin menu holding a combination: the menu of the post type its prefix
 * taxonomy is attached to (the one shared with the taxonomy first).
 */
function silver_combo_page_menu_parent( $taxonomy ) {
	$prefix = silver_content_combo_taxonomies( silver_content_types_config() )[ $taxonomy ] ?? '';
	$prefix_types = $prefix ? (array) get_taxonomy( $prefix )->object_type : array();
	$shared = array_values( array_intersect( $prefix_types, (array) get_taxonomy( $taxonomy )->object_type ) );
	$object = get_post_type_object( $shared[0] ?? ( $prefix_types[0] ?? 'post' ) );
	if ( ! $object || ! $object->show_ui ) {
		return 'tools.php';
	}
	if ( is_string( $object->show_in_menu ) ) {
		return $object->show_in_menu;
	}
	if ( ! $object->show_in_menu ) {
		return 'tools.php';
	}
	return 'post' === $object->name ? 'edit.php' : 'edit.php?post_type=' . $object->name;
}

function silver_combo_page_menu_slug( $taxonomy ) {
	return 'edit.php?post_type=' . SILVER_COMBO_PAGE_TYPE . '&silver_combo=' . $taxonomy;
}

// One submenu per combination, next to its prefix taxonomy.
add_action( 'admin_menu', static function () {
	$type = get_post_type_object( SILVER_COMBO_PAGE_TYPE );
	if ( ! $type ) {
		return;
	}
	foreach ( array_keys( silver_content_combo_taxonomies( silver_content_types_config() ) ) as $taxonomy ) {
		$label = silver_combo_page_label( $taxonomy );
		add_submenu_page( silver_combo_page_menu_parent( $taxonomy ), $label, $label, $type->cap->edit_posts, silver_combo_page_menu_slug( $taxonomy ) );
	}
}, 20 );

// Keep the menu of the combination open on its list, new and edit screens.
add_filter( 'parent_file', static function ( $parent_file ) {
	$taxonomy = silver_combo_page_screen_taxonomy();
	return '' !== $taxonomy ? silver_combo_page_menu_parent( $taxonomy ) : $parent_file;
} );
add_filter( 'submenu_file', static function ( $submenu_file ) {
	$taxonomy = silver_combo_page_screen_taxonomy();
	return '' !== $taxonomy ? silver_combo_page_menu_slug( $taxonomy ) : $submenu_file;
} );

// Screens of a combination take its name (list title, Add New, Edit).
add_action( 'current_screen', static function ( $screen ) {
	if ( SILVER_COMBO_PAGE_TYPE !== $screen->post_type ) {
		return;
	}
	$taxonomy = silver_combo_page_screen_taxonomy();
	$type = get_post_type_object( SILVER_COMBO_PAGE_TYPE );
	if ( '' === $taxonomy || ! $type ) {
		return;
	}
	$label = silver_combo_page_label( $taxonomy );
	$type->labels->name = $label;
	$type->labels->singular_name = $label;
	$type->labels->menu_name = $label;
	$type->labels->add_new_item = sprintf( __( 'Thêm: %s', 'silver' ), $label );
	$type->labels->edit_item = sprintf( __( 'Sửa: %s', 'silver' ), $label );
} );

// List: filter by combination (submenu or dropdown).
add_action( 'pre_get_posts', static function ( $query ) {
	global $pagenow;
	if ( ! is_admin() || 'edit.php' !== $pagenow || ! $query->is_main_query() || SILVER_COMBO_PAGE_TYPE !== $query->get( 'post_type' ) ) {
		return;
	}
	$taxonomy = silver_combo_page_requested_taxonomy();
	if ( '' !== $taxonomy ) {
		$query->set( 'meta_query', array( array( 'key' => '_silver_combo_taxonomy', 'value' => $taxonomy ) ) );
	}
} );

add_action( 'restrict_manage_posts', static function ( $post_type ) {
	$combos = silver_content_combo_taxonomies( silver_content_types_config() );
	if ( SILVER_COMBO_PAGE_TYPE !== $post_type || count( $combos ) < 2 ) {
		return;
	}
	$current = silver_combo_page_requested_taxonomy();
	echo '<label class="screen-reader-text" for="silver-combo-filter">' . esc_html__( 'Lọc theo loại kết hợp', 'silver' ) . '</label>';
	echo '<select name="silver_combo" id="silver-combo-filter"><option value="">' . esc_html__( 'Tất cả loại kết hợp', 'silver' ) . '</option>';
	foreach ( array_keys( $combos ) as $taxonomy ) {
		echo '<option value="' . esc_attr( $taxonomy ) . '"' . selected( $taxonomy, $current, false ) . '>' . esc_html( silver_combo_page_label( $taxonomy ) ) . '</option>';
	}
	echo '</select>';
} );

// "Add New" and the status links keep the combination.
add_filter( 'admin_url', static function ( $url, $path ) {
	return 'post-new.php?post_type=' . SILVER_COMBO_PAGE_TYPE === $path && '' !== silver_combo_page_requested_taxonomy()
		? add_query_arg( 'silver_combo', silver_combo_page_requested_taxonomy(), $url )
		: $url;
}, 10, 2 );
add_filter( 'views_edit-' . SILVER_COMBO_PAGE_TYPE, static function ( $views ) {
	$taxonomy = silver_combo_page_requested_taxonomy();
	if ( '' === $taxonomy ) {
		return $views;
	}
	return array_map( static function ( $view ) use ( $taxonomy ) {
		return preg_replace_callback( '/href=([\'"])(.*?)\1/', static function ( $match ) use ( $taxonomy ) {
			return 'href=' . $match[1] . esc_url( add_query_arg( 'silver_combo', $taxonomy, html_entity_decode( $match[2] ) ) ) . $match[1];
		}, $view );
	}, $views );
} );

function silver_combo_page_notice( $message, $type = 'warning' ) {
	$key = 'silver_combo_page_notice_' . get_current_user_id();
	$notices = (array) get_transient( $key );
	$notices[] = array( $type, $message );
	set_transient( $key, array_filter( $notices ), MINUTE_IN_SECONDS );
}

add_action( 'admin_notices', static function () {
	$key = 'silver_combo_page_notice_' . get_current_user_id();
	$notices = get_transient( $key );
	if ( ! $notices ) {
		return;
	}
	delete_transient( $key );
	foreach ( (array) $notices as $notice ) {
		if ( is_array( $notice ) && 2 === count( $notice ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $notice[0] ), esc_html( $notice[1] ) );
		}
	}
} );

add_action( 'add_meta_boxes_' . SILVER_COMBO_PAGE_TYPE, static function () {
	add_meta_box( 'silver-combo-page', __( 'Cặp danh mục', 'silver' ), 'silver_combo_page_meta_box', SILVER_COMBO_PAGE_TYPE, 'side', 'high' );
	add_meta_box( 'silver-combo-page-layout', __( 'Bố cục trang', 'silver' ), 'silver_combo_page_layout_meta_box', SILVER_COMBO_PAGE_TYPE, 'side', 'default' );
	if ( function_exists( 'silver_content_block_select' ) ) {
		add_meta_box( 'silver-combo-page-blocks', __( 'UX Blocks', 'silver' ), 'silver_combo_page_blocks_meta_box', SILVER_COMBO_PAGE_TYPE, 'side', 'default' );
	}
} );

/**
 * Layout of the combined archive of this page (silver_content_combo_layout()):
 * '' = the layout of the combination in the tool, else the main term's.
 */
function silver_combo_page_layout_meta_box( $post ) {
	wp_nonce_field( 'silver_combo_page_layout', 'silver_combo_page_layout_nonce' );
	$choices = silver_content_combo_layout_choices();
	$layout = (string) get_post_meta( $post->ID, SILVER_COMBO_LAYOUT, true );
	$block = (int) get_post_meta( $post->ID, SILVER_COMBO_LAYOUT_BLOCK, true );

	// What "Mặc định" gives: the layout of the combination in the tool.
	$taxonomy = (string) get_post_meta( $post->ID, '_silver_combo_taxonomy', true );
	$taxonomy = '' !== $taxonomy ? $taxonomy : silver_combo_page_requested_taxonomy();
	$settings = silver_content_types_config()['taxonomies'][ $taxonomy ] ?? array();
	$default = $choices[ $settings['combo_layout'] ?? '' ] ?? __( 'theo mục chính', 'silver' );
	?>
	<p>
		<label for="silver-combo-layout"><strong><?php esc_html_e( 'Bố cục', 'silver' ); ?></strong></label><br>
		<select id="silver-combo-layout" name="silver_combo_layout" class="widefat">
			<option value=""><?php echo esc_html( sprintf( __( 'Mặc định — %s', 'silver' ), $default ) ); ?></option>
			<?php foreach ( $choices as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $layout ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<?php if ( silver_content_layout_is_available( 'ux-block' ) ) : ?>
		<?php
		$blocks = get_posts( array(
			'post_type'      => 'blocks',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		) );
		?>
		<p class="silver-combo-layout-block" <?php echo in_array( $layout, array( 'ux-block', 'ux-block-main' ), true ) ? '' : 'hidden'; ?>>
			<label for="silver-combo-layout-block"><strong><?php esc_html_e( 'UX Block', 'silver' ); ?></strong></label><br>
			<select id="silver-combo-layout-block" name="silver_combo_layout_block" class="widefat">
				<option value=""><?php esc_html_e( '— Chọn UX Block —', 'silver' ); ?></option>
				<?php foreach ( $blocks as $item ) : ?>
					<option value="<?php echo (int) $item->ID; ?>" <?php selected( $item->ID, $block ); ?>><?php echo esc_html( sprintf( '%s (#%d)', '' !== $item->post_title ? $item->post_title : __( '(không tiêu đề)', 'silver' ), $item->ID ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
	<?php endif; ?>
	<p class="description"><?php esc_html_e( 'Block cần phần tử Bài theo danh mục (hoặc Product Archive với sản phẩm) để hiện danh sách bài của cặp mục. Block bị xoá hoặc chưa chọn: dùng bố cục mặc định.', 'silver' ); ?></p>
	<script>
	( function () {
		var select = document.getElementById( 'silver-combo-layout' );
		var row = document.querySelector( '.silver-combo-layout-block' );
		if ( ! select || ! row ) {
			return;
		}
		select.addEventListener( 'change', function () {
			row.hidden = 'ux-block' !== select.value && 'ux-block-main' !== select.value;
		} );
	}() );
	</script>
	<?php
}

add_action( 'save_post_' . SILVER_COMBO_PAGE_TYPE, static function ( $post_id ) {
	if ( ! isset( $_POST['silver_combo_page_layout_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['silver_combo_page_layout_nonce'] ) ), 'silver_combo_page_layout' )
		|| wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$layout = isset( $_POST['silver_combo_layout'] ) ? sanitize_key( wp_unslash( $_POST['silver_combo_layout'] ) ) : '';
	$block = absint( $_POST['silver_combo_layout_block'] ?? 0 );
	// A UX Block layout keeps its saved value while UX Blocks are unavailable.
	$known = array( 'no-sidebar', 'left-sidebar', 'right-sidebar', 'ux-block-main', 'ux-block' );
	if ( in_array( $layout, $known, true ) ) {
		update_post_meta( $post_id, SILVER_COMBO_LAYOUT, $layout );
	} else {
		delete_post_meta( $post_id, SILVER_COMBO_LAYOUT );
	}
	if ( in_array( $layout, array( 'ux-block-main', 'ux-block' ), true ) && $block && 'blocks' === get_post_type( $block ) ) {
		update_post_meta( $post_id, SILVER_COMBO_LAYOUT_BLOCK, $block );
	} elseif ( isset( $_POST['silver_combo_layout_block'] ) || ! in_array( $layout, array( 'ux-block-main', 'ux-block' ), true ) ) {
		delete_post_meta( $post_id, SILVER_COMBO_LAYOUT_BLOCK );
	}
} );

/**
 * UX Blocks before / after the content of the combined archive
 * (inc/structure/structure-term-blocks.php).
 */
function silver_combo_page_blocks_meta_box( $post ) {
	wp_nonce_field( 'silver_term_blocks', 'silver_term_blocks_nonce' );
	foreach ( array(
		SILVER_TERM_BLOCK_BEFORE => __( 'Trước nội dung (UX Block)', 'silver' ),
		SILVER_TERM_BLOCK_AFTER  => __( 'Sau nội dung (UX Block)', 'silver' ),
	) as $key => $label ) {
		echo '<p><label for="' . esc_attr( str_replace( '_', '-', $key ) ) . '"><strong>' . esc_html( $label ) . '</strong></label></p>';
		echo silver_content_block_select( $key, get_post_meta( $post->ID, $key, true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the function.
	}
	echo '<p class="description">' . esc_html__( 'Mặc định: block của mục tiền tố (vd. danh mục T-Shirts), sau đó theo Theme Options hoặc cấu hình trong tool.', 'silver' ) . '</p>';
}

add_action( 'save_post_' . SILVER_COMBO_PAGE_TYPE, static function ( $post_id ) {
	if ( function_exists( 'silver_save_content_blocks' ) && ! wp_is_post_revision( $post_id )
		&& ! ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) && current_user_can( 'edit_post', $post_id ) ) {
		silver_save_content_blocks( 'post', $post_id );
	}
} );

function silver_combo_page_meta_box( $post ) {
	$combos = silver_content_combo_taxonomies( silver_content_types_config() );
	if ( ! $combos ) {
		echo '<p>' . esc_html__( 'Chưa có taxonomy nào bật URL kết hợp.', 'silver' ) . '</p>';
		return;
	}
	wp_nonce_field( 'silver_combo_page', 'silver_combo_page_nonce' );
	$saved_taxonomy = (string) get_post_meta( $post->ID, '_silver_combo_taxonomy', true );
	// "Add New" from a combination submenu: that combination.
	$saved_taxonomy = '' !== $saved_taxonomy ? $saved_taxonomy : silver_combo_page_requested_taxonomy();
	// The combination is fixed (saved or from the submenu): no choice shown.
	$fixed = isset( $combos[ $saved_taxonomy ] );
	if ( $fixed ) {
		$combos = array( $saved_taxonomy => $combos[ $saved_taxonomy ] );
	}
	$saved_taxonomy = $fixed ? $saved_taxonomy : (string) array_key_first( $combos );
	$saved_prefix = (int) get_post_meta( $post->ID, '_silver_combo_prefix', true );
	$saved_term = (int) get_post_meta( $post->ID, '_silver_combo_term', true );
	?>
	<div class="silver-combo-page-box">
		<?php if ( count( $combos ) > 1 ) : ?>
			<p>
				<label for="silver-combo-taxonomy"><strong><?php esc_html_e( 'Taxonomy', 'silver' ); ?></strong></label><br>
				<select id="silver-combo-taxonomy" name="silver_combo_taxonomy" class="widefat">
					<?php foreach ( $combos as $taxonomy => $prefix ) : ?>
						<option value="<?php echo esc_attr( $taxonomy ); ?>" <?php selected( $taxonomy, $saved_taxonomy ); ?>><?php echo esc_html( silver_combo_page_label( $taxonomy ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		<?php else : ?>
			<input type="hidden" id="silver-combo-taxonomy" name="silver_combo_taxonomy" value="<?php echo esc_attr( $saved_taxonomy ); ?>">
		<?php endif; ?>

		<?php foreach ( $combos as $taxonomy => $prefix ) : ?>
			<div class="silver-combo-group" data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>" <?php echo $taxonomy === $saved_taxonomy ? '' : 'hidden'; ?>>
				<?php
				$roles = array(
					'prefix' => __( 'Mục tiền tố', 'silver' ),
					'term'   => __( 'Mục kết hợp', 'silver' ),
				);
				foreach ( array( 'prefix' => $prefix, 'term' => $taxonomy ) as $field => $name ) {
					$id = 'silver-combo-' . $field . '-' . $taxonomy;
					// The taxonomy's name (as in the tool), with its role in the pair.
					echo '<p><label for="' . esc_attr( $id ) . '"><strong>' . esc_html( get_taxonomy( $name )->labels->name ) . '</strong> <span class="description">(' . esc_html( $roles[ $field ] ) . ')</span></label><br>';
					wp_dropdown_categories( array(
						'taxonomy'          => $name,
						'name'              => 'silver_combo_' . $field . '[' . $taxonomy . ']',
						'id'                => $id,
						'class'             => 'widefat',
						'hide_empty'        => false,
						'hierarchical'      => true,
						'orderby'           => 'name',
						'selected'          => $taxonomy === $saved_taxonomy ? ( 'prefix' === $field ? $saved_prefix : $saved_term ) : 0,
						'show_option_none'  => __( '— Chọn —', 'silver' ),
						'option_none_value' => '',
					) );
					echo '</p>';
				}
				?>
			</div>
		<?php endforeach; ?>

		<?php foreach ( $combos as $taxonomy => $prefix ) : ?>
			<?php
			// Example with the base of the prefix taxonomy (e.g. /danh-muc/...).
			$prefix_object = get_taxonomy( $prefix );
			$base = is_array( $prefix_object->rewrite ?? null ) && ! empty( $prefix_object->rewrite['slug'] ) ? '/' . trim( $prefix_object->rewrite['slug'], '/' ) : '';
			$source_help = array(
				'page'  => sprintf( __( 'Đường dẫn: slug của bài (sửa ở Đường dẫn tĩnh dưới tiêu đề), thay mục tiền tố, vd. %s/slug-bai/.', 'silver' ), $base ),
				'child' => sprintf( __( 'Đường dẫn: slug của bài (sửa ở Đường dẫn tĩnh dưới tiêu đề), dưới mục tiền tố, vd. %s/muc-tien-to/slug-bai/.', 'silver' ), $base ),
				'auto'  => sprintf( __( 'Đường dẫn tự động theo cặp mục, vd. %s/muc-tien-to/muc-ket-hop/; slug của bài không dùng. Trang này đặt tiêu đề, nội dung và SEO (Rank Math) cho URL đó.', 'silver' ), $base ),
			);
			?>
			<p class="description silver-combo-group" data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>" <?php echo $taxonomy === $saved_taxonomy ? '' : 'hidden'; ?>><?php echo esc_html( $source_help[ silver_content_combo_source( $taxonomy ) ] ); ?></p>
		<?php endforeach; ?>
	</div>
	<script>
	( function () {
		var select = document.getElementById( 'silver-combo-taxonomy' );
		if ( ! select || 'SELECT' !== select.tagName ) {
			return;
		}
		select.addEventListener( 'change', function () {
			document.querySelectorAll( '.silver-combo-group' ).forEach( function ( group ) {
				group.hidden = group.getAttribute( 'data-taxonomy' ) !== select.value;
			} );
		} );
	}() );
	</script>
	<?php
}

add_action( 'save_post_' . SILVER_COMBO_PAGE_TYPE, static function ( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$pair = silver_combo_page_submitted_pair();
	if ( ! $pair ) {
		if ( isset( $_POST['silver_combo_page_nonce'] ) ) {
			silver_combo_page_notice( __( 'Hãy chọn đủ danh mục và mục cho trang kết hợp; trang chưa có URL.', 'silver' ) );
		}
		return;
	}
	list( $taxonomy, $prefix_term, $term ) = $pair;

	// One combined page per pair (and per language).
	$others = get_posts( array(
		'post_type'        => SILVER_COMBO_PAGE_TYPE,
		'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
		'post__not_in'     => array( $post_id ),
		'posts_per_page'   => -1,
		'fields'           => 'ids',
		'lang'             => '',
		'suppress_filters' => true,
		'meta_query'       => array(
			array( 'key' => '_silver_combo_taxonomy', 'value' => $taxonomy ),
			array( 'key' => '_silver_combo_prefix', 'value' => $prefix_term->term_id ),
			array( 'key' => '_silver_combo_term', 'value' => $term->term_id ),
		),
	) );
	foreach ( $others as $other_id ) {
		if ( silver_content_same_language( $post_id, $other_id ) ) {
			silver_combo_page_notice( sprintf( __( 'Cặp “%1$s + %2$s” đã có trang kết hợp “%3$s”. Chọn cặp khác.', 'silver' ), $prefix_term->name, $term->name, get_the_title( $other_id ) ), 'error' );
			return;
		}
	}

	update_post_meta( $post_id, '_silver_combo_taxonomy', $taxonomy );
	update_post_meta( $post_id, '_silver_combo_prefix', $prefix_term->term_id );
	update_post_meta( $post_id, '_silver_combo_term', $term->term_id );

	$url = silver_content_combo_page_link( $post, array( $prefix_term, $term ) );
	if ( '' !== $url && ! silver_content_combo_url_available( $url, silver_content_types_config() ) ) {
		silver_combo_page_notice( sprintf( __( 'URL “%s” đang được dùng bởi nội dung khác (bài, trang hoặc danh mục). Hãy đổi slug.', 'silver' ), urldecode( $url ) ), 'error' );
	}
	if ( function_exists( 'silver_page_cache_clear' ) ) {
		silver_page_cache_clear();
	}
}, 10, 2 );

// List: combined URL and pair.
add_filter( 'manage_' . SILVER_COMBO_PAGE_TYPE . '_posts_columns', static function ( $columns ) {
	$result = array();
	foreach ( $columns as $key => $label ) {
		$result[ $key ] = $label;
		if ( 'title' === $key ) {
			$result['silver_combo_pair'] = __( 'Cặp taxonomy', 'silver' );
			$result['silver_combo_url'] = __( 'URL', 'silver' );
		}
	}
	return $result;
} );

add_action( 'manage_' . SILVER_COMBO_PAGE_TYPE . '_posts_custom_column', static function ( $column, $post_id ) {
	$post = get_post( $post_id );
	$pair = $post ? silver_content_combo_page_pair( $post ) : null;
	if ( ! $pair ) {
		echo $column === 'silver_combo_pair' ? '<em>' . esc_html__( 'Chưa chọn', 'silver' ) . '</em>' : '—';
		return;
	}
	if ( 'silver_combo_pair' === $column ) {
		echo esc_html( $pair[0]->name . ' + ' . $pair[1]->name );
		echo '<br><span class="description">' . esc_html( silver_combo_page_label( $pair[1]->taxonomy ) ) . '</span>';
	} elseif ( 'silver_combo_url' === $column ) {
		$url = silver_content_combo_page_link( $post, $pair );
		if ( '' === $url ) {
			echo '—';
		} elseif ( 'publish' === $post->post_status ) {
			echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( urldecode( wp_make_link_relative( $url ) ) ) . '</a>';
		} else {
			echo '<code>' . esc_html( urldecode( wp_make_link_relative( $url ) ) ) . '</code>';
		}
	}
}, 10, 2 );
