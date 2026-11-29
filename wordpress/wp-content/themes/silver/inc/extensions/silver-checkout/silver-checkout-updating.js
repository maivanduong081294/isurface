/**
 * Checkout "Order summary" card while WooCommerce recalculates the order
 * (update_checkout → updated_checkout): WooCommerce only blocks the totals
 * table and the payment methods; the coupon field and the place order block
 * (silver_checkout_place_order(), form-checkout.php) live outside them, so
 * the card gets .is-updating too (faded, not clickable: no order placed or
 * coupon applied on stale totals). Styles: silver-modern.css.
 * Enqueued by silver_checkout_inline_errors_script() (structure-wc-checkout.php).
 */
jQuery(function ($) {
  var $body = $(document.body)
  var safety = null

  function setUpdating (on) {
    $('.checkout-card--review').toggleClass('is-updating', on).attr('aria-busy', on ? 'true' : null)
    clearTimeout(safety)
    if (on) {
      // Never leave the button locked if no "updated" event comes back.
      safety = setTimeout(function () { setUpdating(false) }, 15000)
    }
  }

  $body.on('update_checkout', function () { setUpdating(true) })
  $body.on('updated_checkout checkout_error', function () { setUpdating(false) })
})
