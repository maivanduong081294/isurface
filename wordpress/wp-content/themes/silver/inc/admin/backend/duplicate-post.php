<?php
/**
 * "Nhân bản" (duplicate) row action of the post lists (posts, pages, custom
 * post types, UX Blocks): a draft copy with the same content, excerpt,
 * featured image, terms and custom fields, by the current user.
 *
 * Not for WooCommerce products (WooCommerce has its own "Duplicate") nor
 * media. Filter silver_duplicate_post_excluded_types to change that list.
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether a post can be duplicated by the current user: a post type with
 * the action, which the user can edit and create.
 *
 * @param WP_Post $post Post.
 * @return bool
 */
function silver_duplicate_post_allowed( $post ) {
	if ( ! $post instanceof WP_Post || 'trash' === $post->post_status ) {
		return false;
	}

	$type = get_post_type_object( $post->post_type );
	if ( ! $type || ! $type->show_ui ) {
		return false;
	}

	$excluded = (array) apply_filters( 'silver_duplicate_post_excluded_types', array( 'attachment', 'product', 'product_variation', 'shop_order', 'shop_coupon', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation' ) );
	if ( in_array( $post->post_type, $excluded, true ) ) {
		return false;
	}

	return current_user_can( 'edit_post', $post->ID ) && current_user_can( $type->cap->create_posts );
}

/**
 * Row action link.
 *
 * @param string[] $actions Row actions.
 * @param WP_Post  $post    Post.
 * @return string[]
 */
function silver_duplicate_post_row_action( $actions, $post ) {
	if ( ! silver_duplicate_post_allowed( $post ) ) {
		return $actions;
	}

	$url = wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'silver_duplicate_post',
				'post'   => $post->ID,
			),
			admin_url( 'admin.php' )
		),
		'silver_duplicate_post_' . $post->ID
	);

	$actions['silver_duplicate'] = '<a href="' . esc_url( $url ) . '" aria-label="' . esc_attr(
		/* translators: %s: post title */
		sprintf( __( 'Nhân bản “%s”', 'silver' ), wp_strip_all_tags( get_the_title( $post ) ) )
	) . '">' . esc_html__( 'Nhân bản', 'silver' ) . '</a>';

	return $actions;
}
add_filter( 'post_row_actions', 'silver_duplicate_post_row_action', 10, 2 );
add_filter( 'page_row_actions', 'silver_duplicate_post_row_action', 10, 2 );

/**
 * Copy of a post: a draft by the current user, same parent and order; its
 * terms and custom fields (not the edit lock and old slugs).
 *
 * @param WP_Post $post Post.
 * @return int|WP_Error New post ID.
 */
function silver_duplicate_post_create( $post ) {
	$data = array(
		'post_type'      => $post->post_type,
		'post_status'    => 'draft',
		'post_author'    => get_current_user_id(),
		/* translators: %s: title of the original post */
		'post_title'     => sprintf( __( '%s (bản sao)', 'silver' ), $post->post_title ),
		'post_content'   => $post->post_content,
		'post_excerpt'   => $post->post_excerpt,
		'post_parent'    => $post->post_parent,
		'menu_order'     => $post->menu_order,
		'post_password'  => $post->post_password,
		'comment_status' => $post->comment_status,
		'ping_status'    => $post->ping_status,
		'post_mime_type' => $post->post_mime_type,
	);

	// wp_insert_post() expects slashed data.
	$new_id = wp_insert_post( wp_slash( $data ), true );
	if ( is_wp_error( $new_id ) ) {
		return $new_id;
	}

	foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
		$terms = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );
		if ( ! is_wp_error( $terms ) && $terms ) {
			wp_set_object_terms( $new_id, $terms, $taxonomy );
		}
	}

	$skip = (array) apply_filters( 'silver_duplicate_post_skip_meta', array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_trash_meta_status', '_wp_trash_meta_time' ), $post );
	foreach ( get_post_meta( $post->ID ) as $key => $values ) {
		if ( in_array( $key, $skip, true ) || 0 === strpos( $key, '_oembed_' ) ) {
			continue;
		}
		foreach ( $values as $value ) {
			// add_post_meta() unslashes: the value is slashed back.
			add_post_meta( $new_id, $key, wp_slash( maybe_unserialize( $value ) ) );
		}
	}

	do_action( 'silver_duplicate_post', $new_id, $post );

	return $new_id;
}

/**
 * admin.php?action=silver_duplicate_post: makes the copy, back to the list.
 */
function silver_duplicate_post_handle() {
	$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
	check_admin_referer( 'silver_duplicate_post_' . $id );

	$post = get_post( $id );
	if ( ! silver_duplicate_post_allowed( $post ) ) {
		wp_die( esc_html__( 'Bạn không có quyền nhân bản nội dung này.', 'silver' ), 403 );
	}

	$new_id = silver_duplicate_post_create( $post );
	if ( is_wp_error( $new_id ) ) {
		wp_die( esc_html( $new_id->get_error_message() ) );
	}

	$back = wp_get_referer();
	if ( ! $back || false === strpos( $back, 'edit.php' ) ) {
		$back = admin_url( 'edit.php' . ( 'post' === $post->post_type ? '' : '?post_type=' . $post->post_type ) );
	}
	wp_safe_redirect( add_query_arg( 'silver_duplicated', $new_id, remove_query_arg( array( 'silver_duplicated', 'trashed', 'untrashed', 'deleted', 'ids' ), $back ) ) );
	exit;
}
add_action( 'admin_action_silver_duplicate_post', 'silver_duplicate_post_handle' );

/**
 * Notice after a copy, with a link to edit it.
 */
function silver_duplicate_post_notice() {
	$id = isset( $_GET['silver_duplicated'] ) ? absint( $_GET['silver_duplicated'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
		return;
	}

	$link = get_edit_post_link( $id );
	echo '<div class="notice notice-success is-dismissible"><p>'
		. esc_html__( 'Đã tạo bản nháp nhân bản.', 'silver' )
		. ( $link ? ' <a href="' . esc_url( $link ) . '">' . esc_html__( 'Chỉnh sửa bản sao', 'silver' ) . '</a>' : '' )
		. '</p></div>';
}
add_action( 'admin_notices', 'silver_duplicate_post_notice' );
