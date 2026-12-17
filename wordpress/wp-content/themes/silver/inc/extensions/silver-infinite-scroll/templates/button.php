<?php
/**
 * Load more button (Shop / Blog pagination: Load more button, or Infinite
 * scroll with Loading type: Button). A link to the next page, shown from the
 * start: no layout shift when the script is ready, and it still works without
 * the script. Not printed on the last page.
 *
 * @var Silver_Infinite_Scroll $this
 */

$silver_next_page_url = $this->get_next_page_url();
if ( ! $silver_next_page_url ) {
	return;
}

$silver_archive_class = 'blog' === $this->context ? 'posts-archive' : 'products-archive';
?>
<div class="view-more-wrap text-center">
	<a href="<?php echo esc_url( $silver_next_page_url ); ?>" class="view-more-button <?php echo esc_attr( $silver_archive_class ); ?> button primary"><?php esc_html_e( 'Load more', 'silver' ); ?></a>
</div>
