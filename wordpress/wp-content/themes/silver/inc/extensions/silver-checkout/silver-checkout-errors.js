/**
 * Checkout errors next to their field.
 *
 * WooCommerce prints every error in a notice on top of the form and also adds
 * the field errors under their field (.checkout-inline-error-message, from the
 * li[data-id] of the notice). Field errors are removed from the top notice, so
 * it only keeps the errors that are not about a field (payment, stock, ...).
 * When no error is left on top, the first invalid field gets the focus.
 * Enqueued by silver_checkout_inline_errors_script() (structure-wc-checkout.php).
 */
jQuery(function ($) {
  function scrollOffset () {
    var vars = window.silverVars || {}
    return (parseInt(vars.scrollPaddingTop, 10) || 0) + 24
  }

  function fieldFor (id) {
    var field = id ? document.getElementById(id) : null
    return field && $(field).closest('.form-row').length ? field : null
  }

  $(document.body).on('checkout_error', function () {
    var $group = $('.woocommerce-NoticeGroup-checkout')
    var first = null

    if (!$group.length) {
      return
    }

    $group.find('li[data-id]').each(function () {
      var field = fieldFor($(this).attr('data-id'))
      if (field) {
        first = first || field
        $(this).remove()
      }
    })

    if (!first) {
      return
    }

    // Lists left without items, then the whole notice when nothing is left.
    $group.find('.woocommerce-error').each(function () {
      if (!$(this).find('li').length) {
        $(this).remove()
      }
    })

    if ($group.find('li, .woocommerce-error').length) {
      return // Other errors stay on top: WooCommerce already scrolled to them.
    }

    $group.remove()

    // After WooCommerce has added the inline messages (same tick, after this event).
    setTimeout(function () {
      var $target = $(first).closest('.form-row')
      $('html, body').stop().animate({ scrollTop: Math.max(0, $target.offset().top - scrollOffset()) }, 300)
      try {
        first.focus({ preventScroll: true })
      } catch (e) {
        first.focus()
      }
    }, 0)
  })
})
