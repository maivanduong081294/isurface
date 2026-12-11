<?php
/**
 * Product page with the "UX Block toàn trang" layout: the custom product
 * layout (UX Block) without the header and the footer.
 *
 * WooCommerce hooks of the page are kept: notices, the product wrapper
 * (#product-ID, used by the cart and variation scripts) and the scripts of
 * wp_footer().
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;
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
		<?php
		// Opens .shop-container (woocommerce/global/wrapper-start.php).
		do_action( 'woocommerce_before_main_content' );
		while ( have_posts() ) :
			the_post();
			wc_get_template_part( 'content', 'single-product-custom' );
		endwhile;
		do_action( 'woocommerce_after_main_content' );
		?>
	</main>
</div>

<?php wp_footer(); ?>
</body>
</html>
