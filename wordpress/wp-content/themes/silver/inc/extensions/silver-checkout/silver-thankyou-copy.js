/**
 * Copy buttons of the "Payment information" block on the order received page
 * (silver_bacs_thankyou_block() in inc/woocommerce/structure-wc-bacs-qr.php):
 * account number and transfer content. The button shows "Copied" for 2s and
 * the block's live region announces it.
 */
(function () {
	'use strict';

	var copied = (window.silverThankyouCopy && window.silverThankyouCopy.copied) || 'Copied';

	function fallbackCopy(text) {
		var area = document.createElement('textarea');
		area.value = text;
		area.setAttribute('readonly', '');
		area.style.position = 'fixed';
		area.style.opacity = '0';
		document.body.appendChild(area);
		area.select();
		var ok = false;
		try {
			ok = document.execCommand('copy');
		} catch (e) {
			ok = false;
		}
		document.body.removeChild(area);
		return ok ? Promise.resolve() : Promise.reject();
	}

	function copy(text) {
		if (navigator.clipboard && window.isSecureContext) {
			return navigator.clipboard.writeText(text).catch(function () {
				return fallbackCopy(text);
			});
		}
		return fallbackCopy(text);
	}

	document.addEventListener('click', function (event) {
		var button = event.target.closest('.silver-pay__copy');
		if (!button) {
			return;
		}

		copy(button.getAttribute('data-copy') || '').then(function () {
			var label = button.querySelector('.silver-pay__copy-text');
			var block = button.closest('.silver-pay');
			var status = block && block.querySelector('.silver-pay__status');

			if (label) {
				if (!label.hasAttribute('data-text')) {
					label.setAttribute('data-text', label.textContent);
				}
				label.textContent = copied;
				clearTimeout(button._silverCopyTimer);
				button._silverCopyTimer = setTimeout(function () {
					label.textContent = label.getAttribute('data-text');
				}, 2000);
			}
			button.classList.add('is-copied');
			setTimeout(function () {
				button.classList.remove('is-copied');
			}, 2000);

			if (status) {
				status.textContent = '';
				status.textContent = copied + ': ' + (button.getAttribute('data-copy') || '');
			}
		}).catch(function () {});
	});
})();
