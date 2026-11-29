/**
 * One page cart & checkout: edit cart items on the checkout page.
 * Markup: inc/woocommerce/structure-wc-onepage-checkout.php
 */
jQuery(function ($) {
  if (typeof silverOnepageCheckout === 'undefined') {
    return
  }

  var params = silverOnepageCheckout
  var timers = {}

  function showNotices (html) {
    $('.woocommerce-NoticeGroup-silverOnepageCart').remove()
    if (!html) {
      return
    }
    var $group = $('<div class="woocommerce-NoticeGroup woocommerce-NoticeGroup-silverOnepageCart"/>').html(html)
    $('form.checkout').prepend($group)
    if ($.scroll_to_notices) {
      $.scroll_to_notices($group)
    }
  }

  function updateItem (key, quantity) {
    var $wrap = $('#silver-onepage-cart')

    $wrap.block({ message: null, overlayCSS: { background: '#fff', opacity: 0.6 } })

    $.post(params.ajax_url, {
      security: params.nonce,
      cart_item_key: key,
      quantity: quantity
    }).done(function (response) {
      if (!response || !response.success || response.data.empty) {
        // Empty cart: WooCommerce sends the visitor back to the (empty) cart page.
        window.location.reload()
        return
      }
      $wrap.replaceWith(response.data.html)
      showNotices(response.data.notices)
      $(document.body).trigger('update_checkout')
      $(document.body).trigger('wc_fragment_refresh')
    }).fail(function () {
      window.location.reload()
    })
  }

  $(document.body).on('change', '#silver-onepage-cart .qty', function () {
    var input = this
    var key = $(input).closest('[data-cart-item-key]').data('cart-item-key')

    if (!key) {
      return
    }
    if (!input.checkValidity()) {
      input.reportValidity()
      return
    }

    clearTimeout(timers[key])
    timers[key] = setTimeout(function () {
      updateItem(key, input.value)
    }, 500)
  })

  // Enter in a quantity field must not submit (place) the order.
  $(document.body).on('keydown', '#silver-onepage-cart .qty', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault()
      $(this).trigger('change')
    }
  })

  $(document.body).on('click', '#silver-onepage-cart .remove', function (e) {
    var key = $(this).closest('[data-cart-item-key]').data('cart-item-key')

    if (!key) {
      return
    }
    e.preventDefault()
    clearTimeout(timers[key])
    updateItem(key, 0)
  })
})
