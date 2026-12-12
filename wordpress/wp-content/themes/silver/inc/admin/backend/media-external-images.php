<?php
/**
 * Editor button "Tải ảnh ngoài về": the images of the content hosted on
 * another domain are downloaded into the Media Library (attached to the
 * post), then their links in the content are replaced
 * (assets/js/src/admin/silver-external-images.js). The post is not saved:
 * the user checks the content and updates it.
 *
 * - Next to "Thêm Media" of every editor with media buttons (classic editor,
 *   term description...), for users who can upload files.
 * - Images only (JPEG, PNG, GIF, WebP, AVIF; the type is read from the file,
 *   not the URL), through wp_safe_remote_get (no local / private address).
 * - An image downloaded once is reused (attachment meta _silver_source_url).
 * - The alt text of the image in the content becomes the one (and the title)
 *   of the media, its caption ([caption], <figcaption>) the media caption.
 *
 * Own domains (not downloaded): the home and site URL hosts, plus
 * add_filter( 'silver_external_images_own_hosts', fn( $hosts ) => [ ...$hosts, 'cdn.example.com' ] );
 * Turn off: add_filter( 'silver_external_images', '__return_false' );
 *
 * @package silver
 */

defined( 'ABSPATH' ) || exit;

/** Attachment meta: URL the image was downloaded from. */
const SILVER_EXTERNAL_IMAGE_SOURCE = '_silver_source_url';

/**
 * Hosts of the site itself (lower case, with and without "www.").
 *
 * @return string[]
 */
function silver_external_images_own_hosts() {
	$hosts = array();
	foreach ( array( home_url(), site_url() ) as $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' !== $host ) {
			$hosts[] = $host;
			$hosts[] = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;
		}
	}
	$hosts = (array) apply_filters( 'silver_external_images_own_hosts', $hosts );
	return array_values( array_unique( array_filter( array_map( 'strtolower', array_map( 'strval', $hosts ) ) ) ) );
}

/**
 * The button, next to "Thêm Media".
 *
 * @param string $editor_id Editor ID.
 */
function silver_external_images_button( $editor_id ) {
	if ( ! apply_filters( 'silver_external_images', true ) || ! current_user_can( 'upload_files' ) ) {
		return;
	}
	// Styles next to the first button: the hook runs in the body, after the
	// head styles (an inline style of a stylesheet would not be printed).
	static $styled = false;
	if ( ! $styled ) {
		$styled = true;
		echo '<style id="silver-external-images-css">' . silver_external_images_css() . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput -- static CSS.
	}
	printf(
		'<button type="button" class="button silver-external-images" data-editor="%s" title="%s"><span class="dashicons dashicons-download" aria-hidden="true"></span><span class="silver-external-images__label">%s</span></button><span class="silver-external-images__status" role="status" aria-live="polite"></span>',
		esc_attr( $editor_id ),
		esc_attr__( 'Tải các ảnh không thuộc domain chính trong nội dung về Thư viện Media và thay link', 'silver' ),
		esc_html__( 'Tải ảnh ngoài về', 'silver' )
	);
	silver_external_images_enqueue();
}
// Every editor with media buttons: the post edit screen and the text editor
// of UX Builder (its wp_editor "uxbuilder", inc/builder/core/server/templates/tinymce.php).
add_action( 'media_buttons', 'silver_external_images_button', 20 );

/**
 * Styles of the button: the same on the post edit screen and in the text
 * editor of UX Builder, whose own rules for the media button icons
 * (.wp-editor-tools .wp-media-buttons .dashicons: margin-top 10px) it beats.
 *
 * @return string
 */
function silver_external_images_css() {
	$button = '.wp-editor-tools .wp-media-buttons .button.silver-external-images';
	return $button . '{display:inline-flex;align-items:center;gap:5px;padding-left:7px;padding-right:10px;vertical-align:top}'
		. $button . ' .dashicons{font-size:18px;width:18px;height:18px;line-height:1;margin:0;vertical-align:middle}'
		. $button . '[disabled] .dashicons{animation:silverExtImgPulse 1s ease-in-out infinite}'
		. '@keyframes silverExtImgPulse{50%{opacity:.35}}'
		. '.wp-media-buttons .silver-external-images__status{display:inline-block;margin:6px 0 0 4px;font-size:12px;line-height:1.5;color:#50575e;max-width:520px;vertical-align:top}'
		. '.wp-media-buttons .silver-external-images__status:empty{display:none}'
		. '.wp-media-buttons .silver-external-images__status.is-error{color:#b32d2e}'
		. '.wp-media-buttons .silver-external-images__status.is-success{color:#007017}'
		. '@media (prefers-reduced-motion:reduce){' . $button . '[disabled] .dashicons{animation:none}}';
}

/**
 * Script of the button (once per page, printed in the footer).
 */
function silver_external_images_enqueue() {
	if ( wp_script_is( 'silver-external-images', 'enqueued' ) ) {
		return;
	}
	$file = '/assets/js/admin/silver-external-images.js';
	$path = get_template_directory() . $file;
	if ( ! is_file( $path ) ) {
		return;
	}
	wp_enqueue_script( 'silver-external-images', get_template_directory_uri() . $file, array( 'jquery' ), filemtime( $path ), true );

	$post_id = get_the_ID();
	if ( ! $post_id && isset( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_id = absint( $_GET['post'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
	wp_localize_script( 'silver-external-images', 'silverExternalImages', array(
		'ajaxUrl' => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'silver_external_images' ),
		'postId'  => (int) $post_id,
		'hosts'   => silver_external_images_own_hosts(),
		'i18n'    => array(
			'none'     => __( 'Không có ảnh nào ngoài domain chính.', 'silver' ),
			/* translators: 1: current image, 2: total. */
			'progress' => __( 'Đang tải ảnh %1$d/%2$d…', 'silver' ),
			/* translators: %d: number of images. */
			'done'     => __( 'Đã tải %d ảnh về và thay link. Kiểm tra rồi bấm Cập nhật để lưu.', 'silver' ),
			/* translators: %d: number of images. */
			'doneUxb'  => __( 'Đã tải %d ảnh về và thay link. Bấm OK rồi Lưu trang để lưu.', 'silver' ),
			/* translators: %d: number of images. */
			'failed'   => __( '%d ảnh không tải được (giữ link cũ):', 'silver' ),
			/* translators: %d: number of images. */
			'confirm'  => __( 'Tải %d ảnh ngoài domain chính về Thư viện Media và thay link trong nội dung?', 'silver' ),
			'busy'     => __( 'Đang tải…', 'silver' ),
		),
	) );
}

/**
 * Attachment already downloaded from a URL.
 *
 * @param string $url Source URL.
 * @return int Attachment ID, 0 when none.
 */
function silver_external_images_existing( $url ) {
	$ids = get_posts( array(
		'post_type'   => 'attachment',
		'post_status' => 'inherit',
		'numberposts' => 1,
		'fields'      => 'ids',
		'meta_key'    => SILVER_EXTERNAL_IMAGE_SOURCE, // phpcs:ignore WordPress.DB.SlowDBQuery
		'meta_value'  => $url, // phpcs:ignore WordPress.DB.SlowDBQuery
	) );
	return $ids ? (int) $ids[0] : 0;
}

/**
 * AJAX: download one image into the Media Library.
 * POST url, alt, post_id. Success: { id, url, reused }.
 */
function silver_external_images_ajax() {
	check_ajax_referer( 'silver_external_images', 'nonce' );
	if ( ! current_user_can( 'upload_files' ) ) {
		wp_send_json_error( array( 'message' => __( 'Bạn không có quyền tải tệp lên.', 'silver' ) ), 403 );
	}

	$url     = isset( $_POST['url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['url'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$alt     = isset( $_POST['alt'] ) ? sanitize_text_field( wp_unslash( $_POST['alt'] ) ) : '';
	$caption = isset( $_POST['caption'] ) ? sanitize_text_field( wp_unslash( $_POST['caption'] ) ) : '';
	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	if ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) {
		$post_id = 0;
	}

	$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
	$host   = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || '' === $host ) {
		wp_send_json_error( array( 'message' => __( 'Link ảnh không hợp lệ.', 'silver' ) ) );
	}
	if ( in_array( $host, silver_external_images_own_hosts(), true ) ) {
		wp_send_json_error( array( 'message' => __( 'Ảnh đã thuộc domain chính.', 'silver' ) ) );
	}

	// Downloaded before: the same media (its empty alt / caption filled).
	$existing = silver_external_images_existing( $url );
	if ( $existing && wp_get_attachment_url( $existing ) ) {
		if ( '' !== $alt && '' === (string) get_post_meta( $existing, '_wp_attachment_image_alt', true ) ) {
			update_post_meta( $existing, '_wp_attachment_image_alt', $alt );
		}
		if ( '' !== $caption && '' === (string) get_post_field( 'post_excerpt', $existing ) && current_user_can( 'edit_post', $existing ) ) {
			wp_update_post( array( 'ID' => $existing, 'post_excerpt' => $caption ) );
		}
		wp_send_json_success( array( 'id' => $existing, 'url' => wp_get_attachment_url( $existing ), 'reused' => true ) );
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	// download_url() goes through wp_safe_remote_get (no local address).
	$tmp = download_url( $url, 30 );
	if ( is_wp_error( $tmp ) ) {
		wp_send_json_error( array( 'message' => $tmp->get_error_message() ) );
	}

	// Type from the file itself (an image URL often has no extension).
	$types = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/gif'  => 'gif',
		'image/webp' => 'webp',
		'image/avif' => 'avif',
	);
	$mime = (string) wp_get_image_mime( $tmp );
	if ( ! isset( $types[ $mime ] ) ) {
		wp_delete_file( $tmp );
		wp_send_json_error( array( 'message' => __( 'Tệp không phải ảnh JPEG, PNG, GIF, WebP hoặc AVIF.', 'silver' ) ) );
	}

	$base = sanitize_file_name( pathinfo( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ), PATHINFO_FILENAME ) );
	if ( '' === $base ) {
		$base = sanitize_title( '' !== $alt ? $alt : 'image' );
	}
	$file = array(
		'name'     => ( '' !== $base ? $base : 'image' ) . '.' . $types[ $mime ],
		'tmp_name' => $tmp,
	);

	// Title: the alt text; caption (post excerpt): the one of the content.
	$id = media_handle_sideload( $file, $post_id, '' !== $alt ? $alt : null, '' !== $caption ? array( 'post_excerpt' => $caption ) : array() );
	if ( is_wp_error( $id ) ) {
		wp_delete_file( $tmp );
		wp_send_json_error( array( 'message' => $id->get_error_message() ) );
	}

	update_post_meta( $id, SILVER_EXTERNAL_IMAGE_SOURCE, $url );
	if ( '' !== $alt ) {
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	}

	wp_send_json_success( array( 'id' => (int) $id, 'url' => wp_get_attachment_url( $id ), 'reused' => false ) );
}
add_action( 'wp_ajax_silver_external_images', 'silver_external_images_ajax' );
