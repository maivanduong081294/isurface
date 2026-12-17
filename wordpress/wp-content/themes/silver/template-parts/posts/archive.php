<?php
/**
 * Posts archive.
 *
 * @package          Silver\Templates
 * @silver-version 3.19.9
 */

// A shared item style overrides presentation while retaining the archive layout.
$item_style = get_theme_mod( 'blog_post_item_style', '' );
if ( in_array( $item_style, array( 'none', 'default', 'normal', 'overlay', 'shade', 'vertical', 'label', 'push', 'badge', 'bounce' ), true ) ) {
	get_template_part( 'template-parts/posts/archive', 'items', array( 'layout' => 'normal', 'style' => $item_style ) );
	return;
}
// Posts with a UX Block item (inc/post-types/content-item-template.php), or
// with options of the post card (Blog > Post card).
if ( silver_blog_has_item_atts() || ( function_exists( 'silver_item_template_query_uses_block' ) && silver_item_template_query_uses_block() ) ) {
	get_template_part( 'template-parts/posts/archive', 'items', array( 'layout' => 'normal', 'style' => 'normal' ) );
	return;
}

if ( have_posts() ) : ?>
<div id="post-list">
	<?php echo silver_blog_list_title_html(); // Blog Layout > Posts list title (H2). ?>

<?php /* Start the Loop */ ?>
<?php while ( have_posts() ) : the_post(); ?>

<article id="post-<?php the_ID(); ?>" <?php post_class(); ?>>
	<div class="article-inner <?php silver_blog_article_classes(); ?>">
		<?php get_template_part( 'template-parts/posts/partials/entry-header', get_theme_mod( 'blog_posts_header_style', 'normal' ) ); ?>
		<?php get_template_part('template-parts/posts/content', 'default' ); ?>
		<?php get_template_part('template-parts/posts/partials/entry-footer', 'default' ); ?>
	</div>
</article>

<?php endwhile; ?>

<?php silver_posts_pagination(); ?>

</div>

<?php else : ?>

	<?php get_template_part( 'template-parts/posts/content','none'); ?>

<?php endif; ?>
