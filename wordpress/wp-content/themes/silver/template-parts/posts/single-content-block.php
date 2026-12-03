<?php
/**
 * CPT and taxonomy layouts built from a shared UX Block.
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

$with_header_footer = get_query_var( 'silver_content_layout_with_header_footer' );

if ( $with_header_footer ) :
	get_header();
else :
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?> class="<?php silver_html_classes(); ?>">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>

<?php do_action( 'silver_after_body_open' ); ?>
<?php wp_body_open(); ?>

<div id="wrapper">
	<main id="main" class="<?php silver_main_classes(); ?>">
<?php endif; ?>

<?php if ( is_tax() || is_post_type_archive() ) : ?>
	<?php
	add_filter( 'silver_show_block_edit_tooltip', '__return_false' );
	echo silver_apply_shortcode( 'block', array( 'id' => (int) get_query_var( 'silver_content_layout_block_id' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- UX Block markup.
	remove_filter( 'silver_show_block_edit_tooltip', '__return_false' );
	?>
<?php else : ?>
	<?php while ( have_posts() ) : the_post(); ?>
		<?php if ( post_password_required() ) : ?>
			<?php the_content(); ?>
		<?php else : ?>
			<?php echo silver_apply_shortcode( 'block', array( 'id' => (int) get_query_var( 'silver_content_layout_block_id' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- UX Block markup. ?>
			<?php wp_link_pages(); ?>
			<?php if ( comments_open() || get_comments_number() ) : ?>
				<?php comments_template(); ?>
			<?php endif; ?>
		<?php endif; ?>
	<?php endwhile; ?>
<?php endif; ?>

<?php
if ( $with_header_footer ) :
	get_footer();
else :
?>
	</main>
</div>

<?php wp_footer(); ?>
</body>
</html>
<?php endif; ?>
