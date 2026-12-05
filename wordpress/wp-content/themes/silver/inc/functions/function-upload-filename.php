<?php
/**
 * Clean image file names on upload.
 *
 * "Ảnh Sản Phẩm Đẹp (1).JPG" => "anh-san-pham-dep-1.jpg"
 *
 * Runs for the media library, the editor, the REST API and sideloads
 * (media_sideload_image). Only images by default; use the filter
 * 'silver_clean_upload_filename' to change that.
 *
 * @package silver
 */

defined( 'ABSPATH' ) || exit;

/**
 * Turn a file name into a clean, lowercase, ASCII slug with "-".
 *
 * @param string $filename File name with extension.
 *
 * @return string
 */
function silver_clean_filename( $filename ) {
	$info = pathinfo( (string) $filename );
	$ext  = isset( $info['extension'] ) ? strtolower( preg_replace( '/[^A-Za-z0-9]/', '', $info['extension'] ) ) : '';
	$name = isset( $info['filename'] ) ? $info['filename'] : '';

	$name = str_replace( array( 'đ', 'Đ' ), 'd', $name );
	$name = remove_accents( $name );
	$name = strtolower( $name );
	$name = preg_replace( '/[^a-z0-9]+/', '-', $name );
	$name = trim( $name, '-' );

	// Keep it short; WordPress still adds -1, -scaled, -300x200 later.
	if ( strlen( $name ) > 80 ) {
		$name = rtrim( substr( $name, 0, 80 ), '-' );
	}

	if ( '' === $name ) {
		$name = 'image-' . gmdate( 'YmdHis' );
	}

	if ( 'jpeg' === $ext ) {
		$ext = 'jpg';
	}

	return '' !== $ext ? $name . '.' . $ext : $name;
}

/**
 * Upload / sideload prefilter.
 *
 * @param array $file Uploaded file data (name, type, tmp_name...).
 *
 * @return array
 */
function silver_clean_upload_filename( $file ) {
	if ( empty( $file['name'] ) || ! empty( $file['error'] ) ) {
		return $file;
	}

	$type     = wp_check_filetype( $file['name'] );
	$is_image = ( ! empty( $type['type'] ) && 0 === strpos( $type['type'], 'image/' ) );

	/**
	 * Whether to clean this file's name.
	 *
	 * @param bool  $clean True for images.
	 * @param array $file  Uploaded file data.
	 */
	if ( ! apply_filters( 'silver_clean_upload_filename', $is_image, $file ) ) {
		return $file;
	}

	$file['name'] = silver_clean_filename( $file['name'] );

	return $file;
}
add_filter( 'wp_handle_upload_prefilter', 'silver_clean_upload_filename' );
add_filter( 'wp_handle_sideload_prefilter', 'silver_clean_upload_filename' );
