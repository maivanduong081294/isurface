<?php

/**
 * Enable the native editor when saving a page builder layout.
 * HS ticket #179473
 *
 * @param bool $is_translation_with_native_editor Whether to use native editor for translation.
 *
 * @return bool
 */
function ux_builder_is_editing_translation_with_native_editor( $is_translation_with_native_editor ) {
	if ( isset( $_POST['action'] ) && 'ux_builder_save' === $_POST['action'] ) {
		return true;
	}

	return $is_translation_with_native_editor;
}

add_filter( 'wpml_pb_is_editing_translation_with_native_editor', 'ux_builder_is_editing_translation_with_native_editor' );

/**
 * Post search of the "Post" select fields (Link group…), for sites with many
 * posts: a number finds the post with that ID, a pasted URL finds its post,
 * and the query skips the total count and the meta / term caches (only IDs
 * and titles are sent back, 25 at most).
 *
 * @param array $args get_posts() arguments of UxBuilder\Ajax\Posts::search_posts().
 *
 * @return array
 */
function silver_ux_builder_search_posts_args( $args ) {
	$args['no_found_rows']          = true;
	$args['update_post_meta_cache'] = false;
	$args['update_post_term_cache'] = false;

	$search = trim( (string) ( $args['s'] ?? '' ) );
	$post_id = 0;
	if ( '' !== $search && ctype_digit( $search ) ) {
		$post_id = (int) $search;
	} elseif ( '' !== $search && preg_match( '#^(https?:)?//|^/#i', $search ) ) {
		$url     = str_starts_with( $search, '/' ) && ! str_starts_with( $search, '//' ) ? home_url( $search ) : $search;
		$post_id = url_to_postid( $url );
		// CPT URLs routed by the theme: no prefix, or under their term.
		if ( ! $post_id && function_exists( 'silver_content_types_config' ) ) {
			$path   = trim( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ), '/' );
			$home   = trim( (string) wp_parse_url( get_option( 'home' ), PHP_URL_PATH ), '/' );
			$path   = '' !== $home && str_starts_with( $path, $home . '/' ) ? substr( $path, strlen( $home ) + 1 ) : $path;
			$path   = silver_content_strip_language( $path );
			$config = silver_content_types_config();
			$post   = silver_content_post_at_taxonomy_path( $path, $config ) ?: silver_content_root_post_at_path( $path, $config );
			$post_id = $post ? $post->ID : 0;
		}
	}
	if ( $post_id ) {
		unset( $args['s'] );
		$args['post__in'] = array( $post_id );
	}

	return $args;
}
add_filter( 'ux_builder_ajax_posts_search_posts_get_posts_args', 'silver_ux_builder_search_posts_args' );
