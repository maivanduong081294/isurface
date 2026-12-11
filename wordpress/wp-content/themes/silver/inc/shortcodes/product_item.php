<?php

/**
 * Render các shortcode thuộc nhóm "Product Item".
 *
 * Dùng trong UX Block làm item sản phẩm (vòng lặp: trang shop, danh mục,
 * sản phẩm liên quan, Products, Posts...): mỗi element lấy sản phẩm của bài
 * hiện tại và hiển thị như item sản phẩm mặc định (hàm vòng lặp của
 * WooCommerce). Tên và ảnh: Post Title, Post Thumbnail; danh mục: Post Terms
 * (inc/shortcodes/post_item.php). Element trang chi tiết sản phẩm nằm ở
 * inc/shortcodes/custom-product.php.
 *
 * @package Silver
 */

defined('ABSPATH') || exit;

/**
 * Sản phẩm của bài hiện tại.
 *
 * @return WC_Product|null
 */
function silver_product_item_current()
{
  if ('product' !== get_post_type()) return null;
  global $product;
  if ($product instanceof WC_Product && $product->get_id() === get_the_ID()) return $product;
  $current = wc_get_product(get_the_ID());
  return $current instanceof WC_Product ? $current : null;
}

/**
 * Chạy hàm vòng lặp của WooCommerce với $product là sản phẩm hiện tại.
 *
 * @param WC_Product $current  Sản phẩm.
 * @param callable   $callback Hàm in ra HTML.
 * @return string
 */
function silver_product_item_capture($current, $callback)
{
  global $product;
  $previous = $product;
  $product  = $current; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
  ob_start();
  $callback();
  $html    = ob_get_clean();
  $product = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
  return trim($html);
}

/** Bọc element Product Item (placeholder "Product …" trong UX Builder). */
function silver_product_item_wrap($name, $html, $atts)
{
  return silver_post_item_wrap('product-' . $name, $html, $atts, 'Product ' . ucfirst(str_replace('-', ' ', $name)));
}

// [product_item_attrs]
function silver_product_item_attrs_shortcode($atts, $content = null, $tag = 'product_item_attrs')
{
  $atts    = ux_builder_shortcode_atts(silver_post_item_common_atts(), $atts, $tag);
  $current = silver_product_item_current();
  $html    = $current ? silver_product_item_capture($current, 'silver_card_attrs_output') : '';

  return silver_product_item_wrap('attrs', $html, $atts);
}
add_shortcode('product_item_attrs', 'silver_product_item_attrs_shortcode');

// [product_item_price]
function silver_product_item_price_shortcode($atts, $content = null, $tag = 'product_item_price')
{
  $atts    = ux_builder_shortcode_atts(array('size' => '') + silver_post_item_common_atts(), $atts, $tag);
  $current = silver_product_item_current();
  // Chế độ catalog ẩn giá: woocommerce_get_price_html trả về rỗng.
  $html = $current ? silver_product_item_capture($current, 'woocommerce_template_loop_price') : '';
  if ('' !== $html) {
    $size = in_array($atts['size'], array('small', 'large', 'larger', 'xlarge'), true) ? ' is-' . $atts['size'] : '';
    $html = '<div class="price-wrapper' . $size . '">' . $html . '</div>';
  }
  return silver_product_item_wrap('price', $html, $atts);
}
add_shortcode('product_item_price', 'silver_product_item_price_shortcode');

// [product_item_add_to_cart]
function silver_product_item_add_to_cart_shortcode($atts, $content = null, $tag = 'product_item_add_to_cart')
{
  $atts = ux_builder_shortcode_atts(array(
    'style'  => 'outline',
    'color'  => 'primary',
    'size'   => 'small',
    'expand' => '',
  ) + silver_post_item_common_atts(), $atts, $tag);

  $current = silver_product_item_current();
  if (! $current || get_theme_mod('catalog_mode')) return silver_product_item_wrap('add-to-cart', '', $atts);

  $classes = array();
  if (in_array($atts['color'], array('primary', 'secondary', 'success', 'alert', 'white'), true)) $classes[] = $atts['color'];
  if (in_array($atts['style'], array('outline', 'link', 'underline', 'shade', 'bevel', 'gloss'), true)) $classes[] = 'is-' . $atts['style'];
  if (in_array($atts['size'], array('xxsmall', 'xsmall', 'smaller', 'small', 'medium', 'large', 'larger', 'xlarge'), true)) $classes[] = 'is-' . $atts['size'];
  if ('true' === $atts['expand']) $classes[] = 'expand';
  $classes[] = 'mb-0';

  // Giữ class mặc định của WooCommerce (add_to_cart_button, ajax_add_to_cart...).
  $add_classes = static function ($args) use ($classes) {
    $args['class'] = trim(($args['class'] ?? '') . ' ' . implode(' ', $classes));
    return $args;
  };
  add_filter('woocommerce_loop_add_to_cart_args', $add_classes, 20);
  $html = silver_product_item_capture($current, 'woocommerce_template_loop_add_to_cart');
  remove_filter('woocommerce_loop_add_to_cart_args', $add_classes, 20);

  return silver_product_item_wrap('add-to-cart', $html, $atts);
}
add_shortcode('product_item_add_to_cart', 'silver_product_item_add_to_cart_shortcode');

// [product_item_rating]
function silver_product_item_rating_shortcode($atts, $content = null, $tag = 'product_item_rating')
{
  $atts = ux_builder_shortcode_atts(silver_post_item_common_atts(), $atts, $tag);

  $current = silver_product_item_current();
  if (! $current || ! wc_review_ratings_enabled()) return silver_product_item_wrap('rating', '', $atts);

  $html = silver_product_item_capture($current, 'woocommerce_template_loop_rating');
  return silver_product_item_wrap('rating', $html, $atts);
}
add_shortcode('product_item_rating', 'silver_product_item_rating_shortcode');

// [product_item_badge]
function silver_product_item_badge_shortcode($atts, $content = null, $tag = 'product_item_badge')
{
  $atts = ux_builder_shortcode_atts(array(
    'position' => 'overlay', // overlay (góc trên trái item) | inline
    'stock'    => 'yes',
  ) + silver_post_item_common_atts(), $atts, $tag);

  $current = silver_product_item_current();
  if (! $current) return silver_product_item_wrap('badge', '', $atts);

  // Như woocommerce/loop/sale-flash.php: Sale (%), New (silver_product_labels),
  // cùng kiểu badge (Customizer › Sale & new badges).
  $style = get_theme_mod('bubble_style', 'pill');
  $style = array('style1' => 'circle', 'style2' => 'square', 'style3' => 'frame')[$style] ?? $style;
  $post  = get_post();
  $html  = '';
  if (get_theme_mod('sale_bubble', 1) && $current->is_on_sale()) {
    $text = get_theme_mod('sale_bubble_text') ?: __('Sale!', 'woocommerce');
    if (get_theme_mod('sale_bubble_percentage', 1) && function_exists('silver_presentage_bubble')) {
      $text = silver_presentage_bubble($current, $text);
    }
    $html .= apply_filters('woocommerce_sale_flash', '<div class="callout badge badge-' . esc_attr($style) . '"><div class="badge-inner secondary on-sale"><span class="onsale">' . $text . '</span></div></div>', $post, $current);
  }
  $html .= apply_filters('silver_product_labels', '', $post, $current, $style);
  if ('yes' === $atts['stock'] && ! $current->is_in_stock()) {
    $html .= '<div class="callout badge badge-' . esc_attr($style) . '"><div class="badge-inner out-of-stock-badge" style="background-color:#777">' . esc_html__('Out of stock', 'woocommerce') . '</div></div>';
  }
  if ('' === trim($html)) return silver_product_item_wrap('badge', '', $atts);

  $container = 'inline' === $atts['position'] ? 'badge-container' : 'badge-container absolute left top z-1';
  return silver_product_item_wrap('badge', '<div class="' . $container . '">' . $html . '</div>', $atts);
}
add_shortcode('product_item_badge', 'silver_product_item_badge_shortcode');
