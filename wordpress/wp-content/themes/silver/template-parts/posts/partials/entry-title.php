<?php
/**
 * Post-entry title.
 *
 * @package          Silver\Templates
 * @silver-version 3.16.0
 */

// Blog Single Post > Breadcrumbs (posts) or Breadcrumbs cho CPT: above the
// category, aligned with the title.
if ( is_singular() ) {
	silver_blog_breadcrumbs();
}

if ( is_single() ) :
	if ( get_theme_mod( 'blog_single_header_category', 1 ) ) :
		echo '<div class="entry-category is-xsmall heading-font">';
		echo get_the_category_list( __( ', ', 'silver' ) );
		echo '</div>';
	endif;
else :
	echo '<div class="entry-category is-xsmall heading-font">';
	echo get_the_category_list( __( ', ', 'silver' ) );
	echo '</div>';
endif;

if ( is_single() ) :
	if ( get_theme_mod( 'blog_single_header_title', 1 ) ) :
		echo '<h1 class="entry-title">' . get_the_title() . '</h1>';
		echo '<div class="entry-divider is-divider small"></div>';
	endif;
else :
	echo '<h2 class="entry-title"><a href="' . get_the_permalink() . '" rel="bookmark" class="plain">' . get_the_title() . '</a></h2>';
	echo '<div class="entry-divider is-divider small"></div>';
endif;
?>

<?php
$single_post = is_singular( 'post' );
if ( $single_post && get_theme_mod( 'blog_single_header_meta', 1 ) ) : ?>
	<?php // Author, date, reading time (inc/structure/structure-posts.php). ?>
	<?php silver_single_post_meta(); ?>
<?php elseif ( ! $single_post && 'post' == get_post_type() ) : ?>
	<div class="entry-meta uppercase is-xsmall">
		<?php silver_posted_on(); ?>
	</div>
<?php endif; ?>
