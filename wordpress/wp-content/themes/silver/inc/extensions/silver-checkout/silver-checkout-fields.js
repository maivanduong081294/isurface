/**
 * Checkout fields settings after a country change
 * (inc/woocommerce/structure-wc-checkout-fields.php).
 *
 * WooCommerce's address-i18n.js applies the country locale to the billing and
 * shipping forms alike (order, labels, required fields). The theme settings
 * can differ per form ("Ship to a different address" with its own settings),
 * so this puts each form's order, labels and required fields back right after
 * it, and once when the page loads (WooCommerce's first pass runs before this
 * script is ready).
 *
 * Data (silverCheckoutFields): { billing: { key: { priority, label, required } }, shipping: {...} }
 * label / required null = WooCommerce's (country) value.
 */
jQuery(function ($) {
	'use strict';

	var data = window.silverCheckoutFields;
	if (!data || typeof wc_address_i18n_params === 'undefined') {
		return;
	}

	// Same markup as field_is_required() in address-i18n.js.
	function setRequired(field, required) {
		var label = field.find('label').first();

		if (required) {
			label.find('.optional').remove();
			field.addClass('validate-required');
			if (!label.find('.required[aria-hidden="true"]').length) {
				label.append('&nbsp;<span class="required" aria-hidden="true">*</span>');
			}
		} else {
			label.find('.required').remove();
			field.removeClass('validate-required woocommerce-invalid woocommerce-invalid-required-field');
			if (!label.find('.optional').length) {
				label.append('&nbsp;<span class="optional">(' + wc_address_i18n_params.i18n_optional_text + ')</span>');
			}
		}
	}

	function apply(group) {
		var fields = data[group];
		if (!fields || $.isEmptyObject(fields)) {
			return;
		}

		var sorted = false;
		var wrapper = null;

		$.each(fields, function (key, conf) {
			var field = $('#' + group + '_' + key + '_field');
			if (!field.length) {
				return;
			}

			wrapper = wrapper || field.parent();

			// A field the country hides is never required (as on the server).
			var hidden = field.css('display') === 'none';
			var required = conf.required === null ? field.hasClass('validate-required') : (conf.required && !hidden);

			if (conf.label !== null) {
				var label = field.find('label').first();
				label.contents().filter(function () {
					return this.nodeType === 3 || !$(this).is('.required, .optional');
				}).remove();
				label.prepend(document.createTextNode(conf.label));
				label.find('.required, .optional').remove();
				setRequired(field, required);
			} else if (conf.required !== null) {
				setRequired(field, required);
			}

			if (parseInt(field.data('priority'), 10) !== conf.priority) {
				field.data('priority', conf.priority);
				sorted = true;
			}
		});

		if (!sorted || !wrapper) {
			return;
		}

		var rows = wrapper.children('.form-row');
		rows.sort(function (a, b) {
			return (parseInt($(a).data('priority'), 10) || 0) - (parseInt($(b).data('priority'), 10) || 0);
		});
		rows.detach().appendTo(wrapper);
	}

	function applyAll() {
		apply('billing');
		apply('shipping');
	}

	$(document.body).on('country_to_state_changing', applyAll);
	applyAll();
});
