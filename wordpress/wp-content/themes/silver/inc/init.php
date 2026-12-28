<?php
/**
 * Silver Engine Room.
 * This is where all Theme Functions runs.
 *
 * @package silver
 */

require get_template_directory() . '/inc/functions/function-branding.php';

if ( ! defined( 'UXTHEMES_API_URL' ) ) {
  define( 'UXTHEMES_API_URL', 'https://api.uxthemes.com' );
}

if ( ! defined( 'UXTHEMES_ACCOUNT_URL' ) ) {
  define( 'UXTHEMES_ACCOUNT_URL', 'https://account.uxthemes.com' );
}

/**
 * Require Classes
 */
require get_template_directory() . '/inc/classes/class-silver.php';
require get_template_directory() . '/inc/classes/class-silver-default.php';
require get_template_directory() . '/inc/classes/class-silver-options.php';
require get_template_directory() . '/inc/classes/class-silver-theme-json.php';
require get_template_directory() . '/inc/classes/class-silver-cache.php';
require get_template_directory() . '/inc/classes/class-silver-upgrade.php';
require get_template_directory() . '/inc/classes/class-silver-base-registration.php';
require get_template_directory() . '/inc/classes/class-silver-wupdates-registration.php';
require get_template_directory() . '/inc/classes/class-silver-registration.php';
require get_template_directory() . '/inc/classes/class-silver-envato.php';
require get_template_directory() . '/inc/classes/class-silver-envato-admin.php';
require get_template_directory() . '/inc/classes/class-silver-instagram.php';
require get_template_directory() . '/inc/classes/class-silver-icon.php';
require get_template_directory() . '/inc/classes/class-silver-relay.php';
require get_template_directory() . '/inc/classes/class-silver-shortcode-image-extractor.php';
require get_template_directory() . '/inc/classes/class-uxthemes-api.php';

/**
 * Setup.
 * Enqueue styles, register widget regions, etc.
 */
require get_template_directory() . '/inc/functions/function-conditionals.php';
require get_template_directory() . '/inc/functions/function-global.php';
require get_template_directory() . '/inc/functions/function-ajax.php';
require get_template_directory() . '/inc/functions/function-register.php';
require get_template_directory() . '/inc/functions/function-upgrade.php';
require get_template_directory() . '/inc/functions/function-update.php';
require get_template_directory() . '/inc/functions/function-performance.php';
require get_template_directory() . '/inc/functions/function-setup.php';
require get_template_directory() . '/inc/functions/function-upload-filename.php';
require get_template_directory() . '/inc/admin/backend/media-require-alt.php';
require get_template_directory() . '/inc/admin/backend/media-external-images.php';
require get_template_directory() . '/inc/functions/function-theme-mods.php';
require get_template_directory() . '/inc/functions/function-plugins.php';
require get_template_directory() . '/inc/functions/function-custom-css.php';
require get_template_directory() . '/inc/functions/function-maintenance.php';
require get_template_directory() . '/inc/functions/function-fallbacks.php';
require get_template_directory() . '/inc/functions/function-site-health.php';
require get_template_directory() . '/inc/functions/function-short-description.php';
require get_template_directory() . '/inc/functions/function-term-description.php';
require get_template_directory() . '/inc/functions/fl-template-functions.php';
require get_template_directory() . '/inc/functions/function-fonts.php';
require get_template_directory() . '/inc/functions/function-deprecated.php';

// Get Presets for Theme Options and Demos
require get_template_directory() . '/inc/functions/function-presets.php';

/**
 * Helper functions
 */
require get_template_directory() . '/inc/helpers/helpers-frontend.php';
require get_template_directory() . '/inc/helpers/helpers-shortcode.php';
require get_template_directory() . '/inc/helpers/helpers-custom-css.php';
require get_template_directory() . '/inc/helpers/helpers-position.php';
require get_template_directory() . '/inc/helpers/helpers-spacing.php';
require get_template_directory() . '/inc/helpers/helpers-frame.php';
require get_template_directory() . '/inc/helpers/helpers-background.php';
require get_template_directory() . '/inc/helpers/helpers-text.php';
require get_template_directory() . '/inc/helpers/helpers-markup.php';
require get_template_directory() . '/inc/helpers/helpers-grid.php';
require get_template_directory() . '/inc/helpers/helpers-responsive.php';
require get_template_directory() . '/inc/helpers/helpers-icons.php';
if ( is_woocommerce_activated() ) { require get_template_directory() . '/inc/helpers/helpers-woocommerce.php'; }

/**
 * Structure.
 * Template functions used throughout the theme.
 */
//if(!is_admin()){
  require get_template_directory() . '/inc/structure/structure-footer.php';
  require get_template_directory() . '/inc/structure/structure-header.php';
  require get_template_directory() . '/inc/structure/structure-pages.php';
  require get_template_directory() . '/inc/structure/structure-posts.php';
  require get_template_directory() . '/inc/structure/structure-related-posts.php';
  require get_template_directory() . '/inc/structure/structure-term-blocks.php';
  require get_template_directory() . '/inc/structure/structure-search-types.php';
  require get_template_directory() . '/inc/structure/structure-breadcrumbs-visibility.php';
  require get_template_directory() . '/inc/structure/structure-sidebars.php';

  if(is_portfolio_activated()){
      require get_template_directory() . '/inc/structure/structure-portfolio.php';
  }
//}

if(is_admin()){
  require get_template_directory() . '/inc/admin/classes/class-features.php';
  require get_template_directory() . '/inc/structure/structure-admin.php';
  require get_template_directory() . '/inc/admin/gutenberg/class-gutenberg.php';
  require get_template_directory() . '/inc/admin/backend/term-thumbnail.php';
  require get_template_directory() . '/inc/admin/backend/term-sections.php';
  require get_template_directory() . '/inc/admin/backend/post-screen.php';
  require get_template_directory() . '/inc/admin/backend/media-medium-large.php';
  require get_template_directory() . '/inc/admin/backend/duplicate-post.php';
}

/**
 * Silver Shortcodes.
 */

require get_template_directory() . '/inc/shortcodes/row.php';
require get_template_directory() . '/inc/shortcodes/text_box.php';
require get_template_directory() . '/inc/shortcodes/sections.php';
require get_template_directory() . '/inc/shortcodes/ux_slider.php';
require get_template_directory() . '/inc/shortcodes/ux_banner.php';
require get_template_directory() . '/inc/shortcodes/ux_banner_grid.php';
require get_template_directory() . '/inc/shortcodes/accordion.php';
require get_template_directory() . '/inc/shortcodes/tabs.php';
require get_template_directory() . '/inc/shortcodes/table.php';
require get_template_directory() . '/inc/shortcodes/gap.php';
require get_template_directory() . '/inc/shortcodes/featured_box.php';
require get_template_directory() . '/inc/shortcodes/ux_sidebar.php';
require get_template_directory() . '/inc/shortcodes/buttons.php';
require get_template_directory() . '/inc/shortcodes/share.php';
require get_template_directory() . '/inc/shortcodes/follow.php';
require get_template_directory() . '/inc/shortcodes/titles_dividers.php';
require get_template_directory() . '/inc/shortcodes/lightbox.php';
require get_template_directory() . '/inc/shortcodes/blog_posts.php';
require get_template_directory() . '/inc/shortcodes/google_maps.php';
require get_template_directory() . '/inc/shortcodes/testimonials.php';
require get_template_directory() . '/inc/shortcodes/team_members.php';
require get_template_directory() . '/inc/shortcodes/messages.php';
require get_template_directory() . '/inc/shortcodes/search.php';
require get_template_directory() . '/inc/shortcodes/ux_html.php';
require get_template_directory() . '/inc/shortcodes/ux_logo.php';
require get_template_directory() . '/inc/shortcodes/ux_image.php';
require get_template_directory() . '/inc/shortcodes/ux_image_box.php';
require get_template_directory() . '/inc/shortcodes/ux_menu_link.php';
require get_template_directory() . '/inc/shortcodes/ux_menu_title.php';
require get_template_directory() . '/inc/shortcodes/ux_menu.php';
require get_template_directory() . '/inc/shortcodes/price_table.php';
require get_template_directory() . '/inc/shortcodes/scroll_to.php';
require get_template_directory() . '/inc/shortcodes/ux_pages.php';
require get_template_directory() . '/inc/shortcodes/ux_gallery.php';
require get_template_directory() . '/inc/shortcodes/ux_hotspot.php';
require get_template_directory() . '/inc/shortcodes/page_header.php';
require get_template_directory() . '/inc/shortcodes/ux_instagram_feed.php';
require get_template_directory() . '/inc/shortcodes/ux_countdown/ux-countdown.php';
require get_template_directory() . '/inc/shortcodes/ux_video.php';
require get_template_directory() . '/inc/shortcodes/ux_nav.php';
require get_template_directory() . '/inc/shortcodes/ux_wp_menu.php';
require get_template_directory() . '/inc/shortcodes/ux_payment_icons.php';
require get_template_directory() . '/inc/shortcodes/ux_stack.php';
require get_template_directory() . '/inc/shortcodes/ux_container.php';
require get_template_directory() . '/inc/shortcodes/ux_text.php';
require get_template_directory() . '/inc/shortcodes/ux_lottie.php';

require get_template_directory() . '/inc/shortcodes/post_item.php';
require get_template_directory() . '/inc/shortcodes/term_item.php';
require get_template_directory() . '/inc/shortcodes/ux_posts.php';
require get_template_directory() . '/inc/shortcodes/user_meta.php';
require get_template_directory() . '/inc/shortcodes/ux_mega_menu.php';
require get_template_directory() . '/inc/shortcodes/ux_shortcode.php';
require get_template_directory() . '/inc/shortcodes/ux_counter.php';
require get_template_directory() . '/inc/shortcodes/ux_toc.php';
require get_template_directory() . '/inc/shortcodes/ux_breadcrumbs.php';
require get_template_directory() . '/inc/shortcodes/ux_readmore.php';
require get_template_directory() . '/inc/shortcodes/ux_terms.php';
require get_template_directory() . '/inc/shortcodes/ux_stack_spacer.php';

if(is_portfolio_activated()){
  require get_template_directory() . '/inc/shortcodes/portfolio.php';
}

if (is_woocommerce_activated()) {
  require get_template_directory() . '/inc/shortcodes/ux_products.php';
  require get_template_directory() . '/inc/shortcodes/ux_products_list.php';
  require get_template_directory() . '/inc/shortcodes/ux_product_archive.php';
  require get_template_directory() . '/inc/shortcodes/product_flip.php';
  require get_template_directory() . '/inc/shortcodes/product_categories.php';
  require get_template_directory() . '/inc/shortcodes/custom-product.php';
  require get_template_directory() . '/inc/shortcodes/product_item.php';
  require get_template_directory() . '/inc/shortcodes/ux_quick_cart.php';
}

/**
 * Silver Blocks
 */
if ( function_exists( 'register_block_type' ) ) {
  require get_template_directory() . '/inc/blocks/uxbuilder/index.php';
}


/**
 * Load WooCommerce classes
 */
if ( is_woocommerce_activated() ) {
	require get_template_directory() . '/inc/woocommerce/class-shipping.php';
	require get_template_directory() . '/inc/woocommerce/class-mini-cart.php';
	require get_template_directory() . '/inc/woocommerce/class-buy-now.php';
	require get_template_directory() . '/inc/woocommerce/class-brands.php';
}

/**
 * Load WooCommerce Custom Fields
 */
if (is_woocommerce_activated()) {
  require get_template_directory() . '/inc/classes/class-wc-product-data-fields.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-product-page-fields.php';
}

/**
 * Load WooCommerce functions
 */
if ( is_woocommerce_activated() ) {
  require get_template_directory() . '/inc/woocommerce/structure-wc-translations.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-conditionals.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-global.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-price.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-attribute-display-name.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-card-attributes.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-category-page.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-layouts.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-category-page-header.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-category-description.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-blog-promo.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-product-box.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-quick-description.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-faq.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-product-buy-box.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-product-siblings.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-spec-groups.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-quick-attributes.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-variation-sync.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-linked-sync.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-cart-notices.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-product-reviews.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-helpers.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-checkout.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-checkout-fields.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-thankyou.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-bacs-qr.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-onepage-checkout.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-cart.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-product-page.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-product-page-header.php';
  require get_template_directory() . '/inc/woocommerce/structure-wc-single-product-custom.php';
  if ( get_theme_mod( 'catalog_mode' ) ) require get_template_directory() . '/inc/woocommerce/structure-wc-catalog-mode.php';
}


/**
 * Silver Theme Widgets
 */
require get_template_directory() . '/inc/widgets/widget-recent-posts.php';
require get_template_directory() . '/inc/widgets/widget-blocks.php';
if (is_woocommerce_activated() ) { require get_template_directory() . '/inc/widgets/widget-upsell.php'; }


/**
 * Custom Theme Post Types
 */
require get_template_directory() . '/inc/post-types/post-type-ux-blocks.php';
require get_template_directory() . '/inc/post-types/content-types.php';

if(is_portfolio_activated()){
  require get_template_directory() . '/inc/post-types/post-type-ux-portfolio.php';
}


/**
 * Theme Integrations
 */

require get_template_directory() . '/inc/integrations/integrations.php';

/**
 * Theme Extenstions
 */
require get_template_directory() . '/inc/extensions/extensions.php';

/**
 * Include Kirki.
 *
 * options-type.php - Needs to be reachable on the frontend to generate local Font CSS
 * on the kirki-inline-styles <style> element.
 */
require get_template_directory() . '/inc/admin/kirki/kirki.php';
require get_template_directory() . '/inc/admin/kirki-config.php';
require get_template_directory() . '/inc/admin/options/styles/options-type.php';

/**
 * Theme Admin
 */
if ( current_user_can( 'manage_options' ) ) {
	require get_template_directory() . '/inc/admin/admin-init.php';
}

/**
 * UX Builder
 */
require get_template_directory() . '/inc/builder/builder.php';
