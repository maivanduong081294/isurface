/**
 * Coupon field in the "Your order" card (silver_checkout_sidebar_coupon(),
 * structure-wc-checkout.php). Same request and events as WooCommerce's own
 * checkout coupon form (checkout.js, wc_checkout_coupons.submit): apply_coupon
 * endpoint, then update_checkout refreshes the totals above the field. The
 * message shows under the field.
 */
jQuery(function ($) {
  if (typeof wc_checkout_params === 'undefined') {
    return
  }

  var $body = $(document.body)

  function clearMessage ($box) {
    $box.find('.coupon-error-notice, .checkout-coupon__message').remove()
    $box.find('#coupon_code')
      .removeClass('has-error')
      .removeAttr('aria-invalid')
      .removeAttr('aria-describedby')
  }

  function apply ($box) {
    var $input = $box.find('#coupon_code')
    var code = $.trim($input.val())

    if ($box.hasClass('processing')) {
      return
    }

    clearMessage($box)

    if (!code) {
      $input.trigger('focus')
      return
    }

    $box.addClass('processing').block({ message: null, overlayCSS: { background: '#fff', opacity: 0.6 } })

    $.ajax({
      type: 'POST',
      url: wc_checkout_params.wc_ajax_url.toString().replace('%%endpoint%%', 'apply_coupon'),
      dataType: 'html',
      data: {
        security: wc_checkout_params.apply_coupon_nonce,
        coupon_code: code,
        billing_email: $('form.checkout').find('input[name="billing_email"]').val()
      },
      success: function (response) {
        $box.removeClass('processing').unblock()

        if (!response) {
          return
        }

        var isError = response.indexOf('woocommerce-error') !== -1 || response.indexOf('is-error') !== -1
        var message = $($.parseHTML(response)).text().trim()

        if (isError) {
          $input
            .addClass('has-error')
            .attr({ 'aria-invalid': 'true', 'aria-describedby': 'coupon-error-notice' })
            .trigger('focus')
          $('<p>', { class: 'coupon-error-notice', id: 'coupon-error-notice', role: 'alert', text: message }).appendTo($box)
          $body.trigger('errored_coupon_in_checkout', [code, response])
        } else {
          $input.val('')
          if (message) {
            $('<p>', { class: 'checkout-coupon__message', role: 'status', text: message }).appendTo($box)
          }
        }

        $body.trigger('applied_coupon_in_checkout', [code])
        $body.trigger('update_checkout', { update_shipping_method: false })
      },
      error: function () {
        $box.removeClass('processing').unblock()
      }
    })
  }

  $body.on('click', '.checkout-coupon__apply', function (e) {
    e.preventDefault()
    apply($(this).closest('.checkout-coupon'))
  })

  // Enter applies the coupon; it must not place the order.
  $body.on('keydown', '.checkout-coupon #coupon_code', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault()
      apply($(this).closest('.checkout-coupon'))
    }
  })

  $body.on('input', '.checkout-coupon #coupon_code', function () {
    clearMessage($(this).closest('.checkout-coupon'))
  })
})
