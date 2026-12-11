<?php
/**
 * The template for displaying product content within loops
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/content-product.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see              https://woocommerce.com/document/template-structure/
 * @package          WooCommerce\Templates
 * @version          9.4.0
 * @silver-version 3.20.0
 */

defined( 'ABSPATH' ) || exit;

global $product;

// Check if the product is a valid WooCommerce product and ensure its visibility before proceeding.
if ( ! is_a( $product, WC_Product::class ) || ! $product->is_visible() ) {
	return;
}

// Check stock status.
$out_of_stock = ! $product->is_in_stock();

// Extra post classes.
$classes   = array();
$classes[] = 'product-small';
$classes[] = 'col';
$classes[] = 'has-hover';

if ( $out_of_stock ) $classes[] = 'out-of-stock';

// UX Block item of the products (inc/post-types/content-item-template.php).
$item_block = function_exists( 'silver_item_template_block' ) ? silver_item_template_block( 'product' ) : null;
if ( $item_block ) {
	$block_classes = array( 'col', 'has-hover', 'ux-posts-item', 'ux-posts-item-product' );
	if ( $out_of_stock ) $block_classes[] = 'out-of-stock';
	?><div <?php wc_product_class( $block_classes, $product ); ?>><div class="col-inner"><?php echo silver_item_template_render( $item_block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div></div><?php
	return;
}

?><div <?php wc_product_class( $classes, $product ); ?>>
	<div class="col-inner">
	<?php do_action( 'woocommerce_before_shop_loop_item' ); ?>
	<div class="product-small box <?php echo silver_product_box_class(); ?>">
		<div class="box-image">
			<div class="<?php echo silver_product_box_image_class(); ?>">
				<a href="<?php echo get_the_permalink(); ?>">
					<?php
						/**
						 *
						 * @hooked woocommerce_get_alt_product_thumbnail - 11
						 * @hooked woocommerce_template_loop_product_thumbnail - 10
						 */
						do_action( 'silver_woocommerce_shop_loop_images' );
					?>
				</a>
			</div>
			<?php
			// Each tool bar is printed only when its hook outputs something.
			silver_action_wrapper( 'silver_product_box_tools_top', 'image-tools is-small top right show-on-hover' );
			silver_action_wrapper( 'silver_product_box_tools_bottom', 'image-tools is-small hide-for-small bottom left show-on-hover' );
			silver_action_wrapper( 'silver_product_box_actions', 'image-tools ' . silver_product_box_actions_class() );
			?>
			<?php if ( $out_of_stock ) { ?><div class="out-of-stock-label"><?php _e( 'Out of stock', 'woocommerce' ); ?></div><?php } ?>
		</div>

		<div class="box-text <?php echo silver_product_box_text_class(); ?>">
			<?php
				do_action( 'woocommerce_before_shop_loop_item_title' );

				echo '<div class="title-wrapper">';
				do_action( 'woocommerce_shop_loop_item_title' );
				echo '</div>';

				// Rating and attributes, then <div class="price-wrapper">.
				silver_product_box_price_wrapper();

				do_action( 'silver_product_box_after' );

			?>
		</div>
	</div>
	<?php do_action( 'woocommerce_after_shop_loop_item' ); ?>
	</div>
</div><?php /* empty PHP to avoid whitespace */ ?>
