/* global jQuery, silverContentTypes */
jQuery(function ($) {
	const $screen = $('.silver-content-types');
	const $editor = $screen.find('.silver-content-editor');

	$editor.find('[data-layout][data-layout-values]').each(function () {
		const field = this;
		const $layout = $editor.find('#silver-content-' + field.dataset.layout);
		const values = field.dataset.layoutValues.split(' ');

		function updateVisibility() {
			field.hidden = !values.includes($layout.val());
		}

		$layout.on('change', updateVisibility);
		updateVisibility();
	});

	// The full-width builder layout needs UX Builder access.
	const $access = $editor.find('#silver-content-builder_access');
	const $single = $editor.find('#silver-content-single_layout');
	const builderOption = $single.find('option[value="builder"]')[0];

	if ($access.length && builderOption && !builderOption.disabled) {
		const syncBuilderLayout = function () {
			builderOption.disabled = !$access.val() && $single.val() !== 'builder';
			$single.trigger('change.select2');
		};

		$access.add($single).on('change', syncBuilderLayout);
		syncBuilderLayout();
	}

	// Link style "Theo danh mục chính": a public main taxonomy.
	const $primary = $editor.find('#silver-content-primary-taxonomy');
	const $structure = $editor.find('#silver-content-url-taxonomy');
	const primaryOption = $structure.find('option[value="__primary"]')[0];

	if ($primary.length && primaryOption) {
		const syncPrimaryPrefix = function () {
			const option = $primary.find('option:selected')[0];
			const usable = !!(option && option.value && option.hasAttribute('data-public'));
			primaryOption.disabled = !usable;
			if (!usable && $structure.val() === '__primary') {
				$structure.val('');
			}
			$structure.trigger('change.select2');
		};

		$primary.on('change', syncPrimaryPrefix);
		syncPrimaryPrefix();
	}

	// Delete: confirmed in a Silver Dialog (the browser confirm without it).
	$editor.find('.silver-content-delete').on('click', function (event) {
		const button = this;
		if (button.dataset.confirmed) {
			return;
		}
		event.preventDefault();
		const submit = function () {
			button.dataset.confirmed = '1';
			button.click();
		};
		if (!window.silverDialog) {
			if (window.confirm(button.dataset.confirmText)) {
				submit();
			}
			return;
		}
		window.silverDialog
			.confirm(button.dataset.confirmHtml, {
				title: button.dataset.confirmTitle,
				icon: 'warning',
				html: true,
				danger: true,
				yesText: button.dataset.confirmYes,
			})
			.then(function (yes) {
				if (yes) {
					submit();
				}
			});
	});

	if (!$.fn.selectWoo) {
		return;
	}

	$editor.find('select').each(function () {
		const $select = $(this);
		const label = this.labels[0];
		const description = $select.attr('aria-describedby');
		const options = {
			width: '100%',
			dropdownParent: $screen,
			language: {
				noResults: () => silverContentTypes.noResults,
			},
		};

		if (this.id === 'silver-content-associations') {
			const filter = $editor.find('#silver-content-all-post-types')[0];
			const defaultMatcher = $.fn.selectWoo.defaults.defaults.matcher;

			options.matcher = function (params, group) {
				if (filter.checked) {
					return defaultMatcher(params, group);
				}

				const children = group.children.filter(({ element }) => element.selected || element.hasAttribute('data-primary'));
				return children.length ? defaultMatcher(params, { ...group, children }) : null;
			};
			filter.closest('label').hidden = false;
		}

		$select.selectWoo(options);

		const $selection = $select.next('.select2-container').find('.select2-selection');
		const $control = this.multiple ? $selection.find('.select2-search__field') : $selection;

		label.id = this.id + '-label';
		$control.attr('aria-labelledby', [label.id, $control.attr('aria-labelledby')].filter(Boolean).join(' '));
		if (description) {
			$control.attr('aria-describedby', description);
		}

		$(label).on('click', function (event) {
			event.preventDefault();
			$control.trigger('focus');
		});

		$select.on('select2:open', function () {
			$screen.find('.select2-search--dropdown .select2-search__field').attr('aria-label', silverContentTypes.search);
		});
	});
});
