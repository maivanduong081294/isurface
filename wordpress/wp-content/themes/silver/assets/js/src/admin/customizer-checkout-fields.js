/**
 * Customizer control of the checkout fields
 * (inc/admin/customizer/customizer-checkout-fields-control.php).
 *
 * One row per field: drag to order, eye to hide (not the locked ones: the
 * country), click to open its settings: label, required, columns of 12 on
 * desktop / tablet landscape / tablet / mobile (0 = as the bigger screen,
 * mobile 0 = automatic). The setting holds a JSON list
 * ([{"k":"first_name","w":{"d":6,"tl":0,"t":0,"m":0},"h":1,"l":"…","r":"yes"}, ...]);
 * "" means the WooCommerce default, which the list then shows.
 */
(function (api, $) {
	'use strict';

	if (!api || !$ || !$.fn.sortable) {
		return;
	}

	api.controlConstructor['silver-checkout-fields'] = api.Control.extend({
		ready: function () {
			var control = this;
			var params = control.params;
			var fields = params.fields || [];
			var screens = params.screens || [];
			var t = params.i18n || {};
			var list = control.container.find('.silver-checkout-fields');
			var state = control.container.find('.silver-checkout-fields__state');
			var reset = control.container.find('.silver-checkout-fields__reset');
			var meta = {};
			var open = {};
			var timer = null;

			fields.forEach(function (field) {
				meta[field.k] = field;
			});

			function blankWidth(d) {
				return { d: d, tl: 0, t: 0, m: 0 };
			}

			function int(value) {
				return parseInt(value, 10) || 0;
			}

			// Saved rows (only the fields of this group), then the missing ones in their default place.
			function items(value) {
				var saved = [];
				var seen = {};
				var out = [];

				try {
					saved = value ? JSON.parse(value) : [];
				} catch (e) {
					saved = [];
				}

				(Array.isArray(saved) ? saved : []).forEach(function (row) {
					if (!row || !meta[row.k] || seen[row.k]) {
						return;
					}
					seen[row.k] = true;

					var w = row.w && typeof row.w === 'object' ? row.w : { d: int(row.w) };
					var item = {
						k: row.k,
						w: { d: int(w.d) || 12, tl: int(w.tl), t: int(w.t), m: int(w.m) }
					};
					// A locked field (the country while customers can choose) keeps its saved
					// "hidden" choice, shown as visible: it applies once the store has one country.
					if (row.h) {
						item.h = 1;
					}
					if (row.l) {
						item.l = String(row.l);
					}
					if ((row.r === 'yes' || row.r === 'no') && !meta[row.k].reqLocked) {
						item.r = row.r;
					}
					out.push(item);
				});

				fields.forEach(function (field) {
					if (!seen[field.k]) {
						out.push({ k: field.k, w: blankWidth(field.w) });
					}
				});

				return out;
			}

			function columnsSelect(screen, value) {
				var select = $('<select/>').attr('data-screen', screen);

				if (screen !== 'd') {
					$('<option/>').val(0).text(screen === 'm' ? t.auto : t.inherit).appendTo(select);
				}
				for (var n = 12; n >= 1; n--) {
					$('<option/>').val(n).text(n + '/12').appendTo(select);
				}

				return select.val(String(value));
			}

			function badge(item) {
				return screens.map(function (screen) {
					var n = item.w[screen.k];
					return n ? n : (screen.k === 'm' ? 'A' : '·');
				}).join(' ');
			}

			function rowLabel(li, item) {
				var label = li.find('.silver-checkout-fields__label').empty();
				label.text(item.l || meta[item.k].label);
				if (item.l) {
					label.append(' ', $('<small/>').text('(' + meta[item.k].label + ')'));
				}
				li.find('.silver-checkout-fields__cols').text(badge(item)).attr('title', t.columns);
			}

			function row(item) {
				var field = meta[item.k];
				var li = $('<li/>').attr('data-key', item.k).data('item', item);
				var head = $('<div class="silver-checkout-fields__row"/>');
				var eye = $('<button type="button" class="silver-checkout-fields__eye"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button>');

				if (field.locked) {
					eye.prop('disabled', true).attr('title', t.locked);
				} else {
					eye.attr({ title: item.h ? t.show : t.hide, 'aria-pressed': item.h ? 'true' : 'false' });
				}

				head.append(eye);
				head.append('<span class="silver-checkout-fields__label"></span>');
				head.append('<span class="silver-checkout-fields__cols"></span>');
				head.append($('<button type="button" class="silver-checkout-fields__toggle"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>').attr({ title: t.settings, 'aria-expanded': open[item.k] ? 'true' : 'false' }));
				head.append('<span class="dashicons dashicons-menu" aria-hidden="true"></span>');

				var panel = $('<div class="silver-checkout-fields__panel"/>');
				var id = control.id + '-' + item.k;

				var labelGroup = $('<div class="silver-checkout-fields__group"/>');
				labelGroup.append($('<label/>').attr('for', id + '-label').text(t.label));
				labelGroup.append($('<input type="text" class="silver-checkout-fields__input-label"/>').attr({ id: id + '-label', placeholder: field.label + ' — ' + t.labelHint, maxlength: 100 }).val(item.l || ''));
				panel.append(labelGroup);

				var reqGroup = $('<div class="silver-checkout-fields__group"/>');
				var req = $('<select class="silver-checkout-fields__input-required"/>').attr('id', id + '-required');
				if (field.reqLocked) {
					$('<option/>').val('').text(t.reqLocked).appendTo(req);
					req.prop('disabled', true);
				} else {
					$('<option/>').val('').text(t.reqDefault).appendTo(req);
					$('<option/>').val('yes').text(t.reqYes).appendTo(req);
					$('<option/>').val('no').text(t.reqNo).appendTo(req);
					req.val(item.r || '');
				}
				reqGroup.append($('<label/>').attr('for', id + '-required').text(t.required), req);
				panel.append(reqGroup);

				var colsGroup = $('<div class="silver-checkout-fields__group"/>');
				var grid = $('<div class="silver-checkout-fields__screens"/>');
				screens.forEach(function (screen) {
					var select = columnsSelect(screen.k, item.w[screen.k]).attr('id', id + '-' + screen.k);
					grid.append($('<div/>').append($('<label/>').attr('for', id + '-' + screen.k).text(screen.label), select));
				});
				colsGroup.append($('<label/>').text(t.columns), grid);
				panel.append(colsGroup);

				li.append(head, panel);
				li.toggleClass('is-hidden', !!item.h && !field.locked).toggleClass('is-open', !!open[item.k]);
				rowLabel(li, item);

				return li;
			}

			function current() {
				return list.children('li').map(function () {
					var item = $(this).data('item');
					var out = { k: item.k, w: { d: item.w.d, tl: item.w.tl, t: item.w.t, m: item.w.m } };
					if (item.h) {
						out.h = 1;
					}
					if (item.l) {
						out.l = item.l;
					}
					if (item.r) {
						out.r = item.r;
					}
					return out;
				}).get();
			}

			function render(value) {
				list.empty();
				items(value).forEach(function (item) {
					list.append(row(item));
				});
				status(value);
			}

			function status(value) {
				state.text(value ? '' : t['default']);
				reset.toggle(!!value);
			}

			function save() {
				control.setting.set(JSON.stringify(current()));
			}

			function itemOf(el) {
				var li = $(el).closest('li');
				return { li: li, item: li.data('item') };
			}

			list.sortable({
				axis: 'y',
				handle: '.silver-checkout-fields__row',
				cancel: 'button, input, select, .silver-checkout-fields__panel',
				tolerance: 'pointer',
				update: save
			});

			list.on('click', '.silver-checkout-fields__eye', function () {
				var o = itemOf(this);
				if (meta[o.item.k].locked) {
					return;
				}
				if (o.item.h) {
					delete o.item.h;
				} else {
					o.item.h = 1;
				}
				o.li.toggleClass('is-hidden', !!o.item.h);
				$(this).attr({ title: o.item.h ? t.show : t.hide, 'aria-pressed': o.item.h ? 'true' : 'false' });
				save();
			});

			list.on('click', '.silver-checkout-fields__toggle, .silver-checkout-fields__label', function () {
				var o = itemOf(this);
				open[o.item.k] = !open[o.item.k];
				o.li.toggleClass('is-open', open[o.item.k]);
				o.li.find('.silver-checkout-fields__toggle').attr('aria-expanded', open[o.item.k] ? 'true' : 'false');
			});

			list.on('input', '.silver-checkout-fields__input-label', function () {
				var o = itemOf(this);
				var value = $.trim($(this).val());
				if (value) {
					o.item.l = value;
				} else {
					delete o.item.l;
				}
				rowLabel(o.li, o.item);
				clearTimeout(timer);
				timer = setTimeout(save, 400);
			});

			list.on('change', '.silver-checkout-fields__input-required', function () {
				var o = itemOf(this);
				var value = $(this).val();
				if (value) {
					o.item.r = value;
				} else {
					delete o.item.r;
				}
				save();
			});

			list.on('change', '.silver-checkout-fields__screens select', function () {
				var o = itemOf(this);
				o.item.w[$(this).attr('data-screen')] = int($(this).val());
				if (!o.item.w.d) {
					o.item.w.d = 12;
				}
				rowLabel(o.li, o.item);
				save();
			});

			reset.on('click', function () {
				control.setting.set('');
			});

			control.setting.bind(function (value) {
				// Re-render only when the value comes from elsewhere (reset, changeset):
				// typing keeps its focus and the open panels stay open.
				if (value !== JSON.stringify(current())) {
					render(value);
				} else {
					status(value);
				}
			});

			render(control.setting.get());
		}
	});
})(window.wp && window.wp.customize, window.jQuery);
