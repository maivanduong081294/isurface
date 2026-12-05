<?php
/**
 * Media modal: images need alt text before they can be chosen.
 *
 * Loaded wherever the media modal is (wp_enqueue_media): post editor,
 * featured image, galleries, UX Builder, Customizer, theme options…
 * The Media Library screen itself is not affected.
 *
 * Turn off: add_filter( 'silver_media_require_alt', '__return_false' );
 *
 * @package silver
 */

defined( 'ABSPATH' ) || exit;

/**
 * Enqueue the script and the styles for the media modal.
 */
function silver_media_require_alt_enqueue() {
	if ( ! apply_filters( 'silver_media_require_alt', true ) ) {
		return;
	}

	$file = '/assets/js/admin/silver-media-alt.js';
	$path = get_template_directory() . $file;
	if ( ! is_file( $path ) ) {
		return;
	}

	wp_enqueue_script( 'silver-media-alt', get_template_directory_uri() . $file, array( 'jquery', 'underscore', 'media-views' ), filemtime( $path ), true );

	wp_localize_script( 'silver-media-alt', 'silverMediaAlt', array(
		'badge' => __( 'Thiếu alt', 'silver' ),
		/* translators: %d: number of images. */
		'one'   => __( '%d ảnh chưa có Alt text, cần nhập trước khi chọn.', 'silver' ),
		/* translators: %d: number of images. */
		'many'  => __( '%d ảnh chưa có Alt text, cần nhập trước khi chọn.', 'silver' ),
		'fix'   => __( 'Nhập alt', 'silver' ),
	) );

	wp_add_inline_style( 'media-views', silver_media_require_alt_css() );
}
add_action( 'wp_enqueue_media', 'silver_media_require_alt_enqueue' );

/**
 * Badge, notice and highlighted Alt field.
 *
 * @return string
 */
function silver_media_require_alt_css() {
	return '.attachment.silver-no-alt::after{content:attr(data-silver-alt);position:absolute;left:14px;top:14px;z-index:5;padding:1px 6px;border-radius:3px;background:#d63638;color:#fff;font-size:11px;line-height:18px;font-weight:600;pointer-events:none}'
		. '.attachment.silver-no-alt .attachment-preview{box-shadow:inset 0 0 0 2px #d63638}'
		. '.media-toolbar .silver-alt-notice{position:absolute;right:16px;bottom:100%;margin-bottom:6px;padding:6px 10px;max-width:calc(100% - 32px);border-left:4px solid #d63638;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.15);font-size:13px;line-height:1.5;z-index:5}'
		. '.media-toolbar .silver-alt-notice .button-link{color:#2271b1;text-decoration:underline;cursor:pointer}'
		. '.attachment-details .setting.silver-alt-required textarea,.attachment-details .setting.silver-alt-required input{border-color:#d63638;box-shadow:0 0 0 1px #d63638}';
}
