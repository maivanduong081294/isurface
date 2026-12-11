<?php
/**
 * Add / Edit post screens (classic editor, every post type): the look of the
 * CPT & Taxonomy tool (assets/css/admin/silver-post-screen.css): title,
 * editor, panels, fields and buttons. Only the style changes: the panels keep
 * their order, drag and drop and Screen Options.
 *
 * List screens (posts of every type, terms): the same look for the status
 * links, filters, search, buttons and table (assets/css/admin/silver-list-screen.css).
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

/** Whether the current screen is a classic Add / Edit post screen. */
function silver_post_screen_is_classic() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	return $screen && 'post' === $screen->base && ! ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() );
}

/** Whether the current screen is a list of posts or of terms. */
function silver_list_screen_is_current() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	return $screen && in_array( $screen->base, array( 'edit', 'edit-tags' ), true );
}

/**
 * Loads the style of the screen.
 *
 * @param string $hook Admin page.
 */
function silver_post_screen_enqueue( $hook ) {
	if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && silver_post_screen_is_classic() ) {
		$handle = 'silver-post-screen';
	} elseif ( in_array( $hook, array( 'edit.php', 'edit-tags.php' ), true ) && silver_list_screen_is_current() ) {
		$handle = 'silver-list-screen';
	} else {
		return;
	}

	$css = '/assets/css/admin/' . $handle . '.css';
	wp_enqueue_style( $handle, get_template_directory_uri() . $css, array( 'dashicons' ), filemtime( get_template_directory() . $css ) );
}
add_action( 'admin_enqueue_scripts', 'silver_post_screen_enqueue' );

/**
 * Body class of the styled screens (the style applies under it only).
 *
 * @param string $classes Admin body classes.
 * @return string
 */
function silver_post_screen_body_class( $classes ) {
	if ( silver_post_screen_is_classic() ) {
		$classes .= ' silver-post-screen';
	} elseif ( silver_list_screen_is_current() ) {
		$classes .= ' silver-list-screen';
	}

	return $classes;
}
add_filter( 'admin_body_class', 'silver_post_screen_body_class' );
