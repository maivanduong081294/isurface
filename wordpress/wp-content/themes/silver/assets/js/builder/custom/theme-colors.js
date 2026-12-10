/**
 * Theme colors in the UX Builder color options.
 *
 * A color option can hold a CSS variable of the theme, for example
 * var(--fs-color-primary), so the element follows the theme options. The color
 * picker only understands real colors: given a variable it shows black and, as
 * soon as it is opened and closed, writes that black back into the option.
 *
 * This extends the color picker so that it
 * - shows the color the variable stands for right now, and
 * - keeps the variable until the user really picks another color.
 *
 * The variables are defined on the editor document by
 * inc/builder/theme-colors.php.
 *
 * Background colors ('gradient' => true in the option) can also hold a CSS
 * gradient: a "Gradient" button opens a panel (type, angle, two colors and
 * their positions, or the CSS typed in). The front end prints it as
 * background-image (silver_css_is_gradient(), inc/helpers/helpers-responsive.php).
 */
(function (angular, window, document) {
	'use strict';

	if (!angular) {
		return;
	}

	var VARIABLE = /^var\(\s*(--[\w-]+)\s*\)$/;

	// CSS keywords offered as swatches ("None" = transparent, "Default" =
	// inherit). The picker does not understand them (or turns transparent into
	// black without alpha), so they are kept like variables.
	var KEYWORD = /^(inherit|initial|unset|transparent)$/i;

	// Value saved when the color is cleared on a larger screen: an empty value
	// there means "inherit the smaller screen", so clearing would bring the
	// mobile color back. Text colors (swatch "Default") go back to the normal
	// color, other colors become transparent.
	function clearedValue(option) {
		var helpers = (option && option.helpers) || [];
		for (var i = 0; i < helpers.length; i++) {
			if (helpers[i] && helpers[i].value === 'inherit') {
				return 'inherit';
			}
		}
		return 'transparent';
	}

	var GRADIENT = /^(repeating-)?(linear|radial|conic)-gradient\(/i;

	// Characters the front end accepts in a gradient (silver_css_is_gradient()).
	var GRADIENT_SAFE = /^[a-z0-9#%.,()\s-]+$/i;

	var COLOR = /^(rgba?\([^)]*\)|hsla?\([^)]*\)|#[0-9a-f]{3,8}|var\(--[\w-]+\)|[a-z]+)$/i;
	var DIRECTIONS = { 'to top': 0, 'to right': 90, 'to bottom': 180, 'to left': 270 };

	function isGradient(value) {
		return typeof value === 'string' && GRADIENT.test(value.trim());
	}

	// Splits a list on the commas outside parentheses.
	function splitTop(text) {
		var out = [];
		var depth = 0;
		var current = '';
		for (var i = 0; i < text.length; i++) {
			var ch = text[i];
			if (ch === '(') depth++;
			if (ch === ')') depth--;
			if (ch === ',' && depth === 0) {
				out.push(current.trim());
				current = '';
			} else {
				current += ch;
			}
		}
		out.push(current.trim());
		return out;
	}

	// A gradient the panel can edit: { repeat, type, angle, stops: [{ c, p, u }] }
	// (linear with an angle or "to side", radial circle; colors with one
	// position in % or px). Other gradients: null (edited as CSS only).
	function parseGradient(value) {
		var m = /^(repeating-)?(linear|radial)-gradient\((.*)\)$/i.exec(typeof value === 'string' ? value.trim() : '');
		if (!m) {
			return null;
		}
		var g = { repeat: !!m[1], type: m[2].toLowerCase(), angle: 180, stops: [] };
		var parts = splitTop(m[3]);
		var first = parts[0].toLowerCase().replace(/\s+/g, ' ');
		if (g.type === 'linear' && /^-?[\d.]+deg$/.test(first)) {
			g.angle = parseFloat(first);
			parts.shift();
		} else if (g.type === 'linear' && DIRECTIONS.hasOwnProperty(first)) {
			g.angle = DIRECTIONS[first];
			parts.shift();
		} else if (g.type === 'radial' && /^(circle|ellipse)$/.test(first)) {
			parts.shift();
		} else if (!COLOR.test(parts[0].split(/\s+/)[0]) || /^to /.test(first)) {
			return null;
		}
		for (var i = 0; i < parts.length; i++) {
			var stop = /^(.+?)(?:\s+(-?[\d.]+)(%|px))?$/i.exec(parts[i]);
			if (!stop || !COLOR.test(stop[1])) {
				return null;
			}
			g.stops.push({ c: stop[1], p: stop[2] !== undefined ? parseFloat(stop[2]) : null, u: stop[3] ? stop[3].toLowerCase() : '%' });
		}
		if (g.stops.length < 2) {
			return null;
		}
		// Missing positions: spread evenly, as the browser does.
		g.stops.forEach(function (stop, index) {
			if (stop.p === null) {
				stop.p = Math.round(index / (g.stops.length - 1) * 100);
				stop.u = '%';
			}
		});
		return g;
	}

	function buildGradient(g) {
		var stops = g.stops.map(function (stop) {
			return stop.c + ' ' + stop.p + stop.u;
		}).join(', ');
		return (g.repeat ? 'repeating-' : '') + g.type + '-gradient('
			+ (g.type === 'radial' ? 'circle' : g.angle + 'deg') + ', ' + stops + ')';
	}

	// First color of a gradient (what the color swatch falls back to).
	function firstColor(value) {
		var m = /(rgba?\([^)]*\)|hsla?\([^)]*\)|#[0-9a-f]{3,8}\b|var\([^)]*\))/i.exec(value || '');
		return m ? m[1] : null;
	}

	function isVariable(value) {
		return typeof value === 'string' && (VARIABLE.test(value.trim()) || KEYWORD.test(value.trim()));
	}

	// The color a theme variable stands for; any other value is returned as is.
	function resolve(value) {
		if (isGradient(value)) {
			var first = firstColor(value);
			return first ? resolve(first) : 'transparent';
		}

		if (!isVariable(value)) {
			return value;
		}

		if (KEYWORD.test(value.trim())) {
			return 'transparent';
		}

		var name = VARIABLE.exec(value.trim())[1];
		var color = window.getComputedStyle(document.documentElement).getPropertyValue(name).trim();

		return color || value;
	}

	function addGradientStyle() {
		if (document.getElementById('silver-gradient-style')) {
			return;
		}
		var style = document.createElement('style');
		style.id = 'silver-gradient-style';
		var P = '.silver-gradient-panel';
		style.textContent = '.has-silver-gradient{flex-wrap:wrap}'
			+ '.option-colorpicker-gradient{vertical-align:middle;padding:0 4px!important;opacity:.55}'
			+ '.option-colorpicker-gradient.is-active{opacity:1;color:#72aee6!important}'
			+ P + '{flex:0 0 100%;width:100%;box-sizing:border-box;order:99;margin-top:8px;padding:10px;border:1px solid rgba(255,255,255,.12);border-radius:4px;background:rgba(255,255,255,.04);font-size:12px}'
			+ P + '[hidden]{display:none!important}'
			+ P + ' .sg-preview{height:28px;margin-bottom:10px;border-radius:3px;border:1px solid rgba(255,255,255,.15)}'
			+ P + ' .sg-row{display:flex;align-items:center;gap:6px;margin-bottom:8px}'
			+ P + ' .sg-label{flex:0 0 44px;opacity:.75}'
			+ P + ' .sg-unit{flex:0 0 auto;opacity:.75}'
			+ P + ' select,' + P + ' input[type=number],' + P + ' .sg-css{height:28px;min-width:0;margin:0;padding:0 6px;box-sizing:border-box}'
			+ P + ' select{flex:1 1 auto;width:auto}'
			+ P + ' input[type=number]{flex:0 0 64px;width:64px}'
			+ P + ' .sg-css{flex:1 1 auto;width:auto;font:11px/1 Consolas,Monaco,monospace}'
			+ P + ' .sp-replacer{flex:1 1 auto;width:auto!important;min-width:40px;height:28px;box-sizing:border-box;margin:0}'
			+ P + ' .sp-preview{width:100%!important;height:100%!important;margin:0!important}'
			+ P + ' .sp-dd{display:none}'
			+ P + ' .sg-actions{display:flex;gap:6px;margin-top:4px}'
			+ P + ' .sg-actions button{flex:1;height:28px;padding:0 8px;border:1px solid rgba(255,255,255,.2);border-radius:3px;background:transparent;color:inherit;cursor:pointer;font-size:12px}'
			+ P + ' .sg-actions button:hover{background:rgba(255,255,255,.08)}'
			+ P + ' .sg-actions{margin-bottom:8px}'
			+ P + ' .sg-actions:last-child{margin-bottom:0}'
			+ P + ' .sg-check{display:flex;align-items:center;gap:6px;cursor:pointer}'
			+ P + ' .sg-check input{margin:0}'
			+ P + ' .sg-hint{margin:-4px 0 8px 50px;font-size:11px;opacity:.6;line-height:1.4}'
			+ P + ' .sg-stop .sp-replacer{min-width:36px}'
			+ P + ' .sg-stop input[type=number]{flex:0 0 52px;width:52px}'
			+ P + ' .sg-stop select{flex:0 0 46px;width:46px;padding:0 2px}'
			+ P + ' .sg-del{flex:0 0 24px;height:28px;padding:0;border:1px solid rgba(255,255,255,.2);border-radius:3px;background:transparent;color:inherit;cursor:pointer;font-size:14px;line-height:1}'
			+ P + ' .sg-del:disabled{opacity:.3;cursor:default}';
		document.head.appendChild(style);
	}

	angular.module('uxBuilder').config(['$provide', function ($provide) {
		$provide.decorator('uxOptionColorpickerDirective', ['$delegate', function ($delegate) {
			var directive = $delegate[0];
			var Base = directive.controller;

			function ThemeColorpicker(app, $element, $scope, store) {
				var controller = Reflect.construct(Base, [app, $element, $scope], ThemeColorpicker);

				// Breakpoints of the editor (current / default index).
				controller.uxStore = store;
				var $input = controller.$colorpicker;
				var spectrum = $input.spectrum;

				// What the picker shows while the option holds a variable.
				controller.shownColor = null;

				// Hand the picker the resolved color instead of the variable.
				$input.spectrum = function (method, value) {
					var args = Array.prototype.slice.call(arguments);
					var setsColor = false;

					if (method === 'set') {
						args[1] = resolve(value);
						setsColor = true;
					} else if (method && typeof method === 'object') {
						args[0] = angular.extend({}, method, { color: resolve(method.color) });
						setsColor = true;
					}

					var result = spectrum.apply(this, args);

					if (setsColor) {
						var shown = spectrum.call(this, 'get');
						controller.shownColor = shown ? shown.toString() : null;
					}

					return result;
				};

				controller.$el = $element;

				// The swatch shows the gradient the option holds.
				$scope.$watch(function () {
					return controller.model;
				}, function (value) {
					controller.updatePreview(value);
					controller.syncGradientPanel(value);
				});

				return controller;
			}

			ThemeColorpicker.prototype = Object.create(Base.prototype);
			ThemeColorpicker.prototype.constructor = ThemeColorpicker;

			ThemeColorpicker.prototype.$onInit = function () {
				Base.prototype.$onInit.call(this);
				if (this.option && this.option.gradient) {
					this.setupGradient();
				}
				this.updatePreview(this.model);
			};

			ThemeColorpicker.prototype.$onDestroy = function () {
				if (this.$gradientPanel) {
					if (this.destroyGradientStops) {
						this.destroyGradientStops();
					}
					this.$gradientPanel.remove();
					this.$gradientPanel = null;
				}
				Base.prototype.$onDestroy.call(this);
			};

			ThemeColorpicker.prototype.updatePreview = function (value) {
				if (!this.$el) {
					return;
				}
				var gradient = isGradient(value) ? value.trim() : '';
				this.$el.find('.sp-preview-inner').css('background-image', gradient);
				if (this.$gradientButton) {
					this.$gradientButton.toggleClass('is-active', !!gradient);
				}
			};

			// "Gradient" button and panel (jQuery, under the color swatch).
			ThemeColorpicker.prototype.setupGradient = function () {
				var $ = window.jQuery;
				var ctrl = this;
				addGradientStyle();

				ctrl.$gradientButton = $('<button type="button" class="option-colorpicker-gradient button blank" title="Gradient"><span class="dashicons dashicons-admin-appearance"></span></button>')
					.appendTo(ctrl.$el);

				var $panel = ctrl.$gradientPanel = $(
					'<div class="silver-gradient-panel" hidden>'
					+ '<div class="sg-preview"></div>'
					+ '<div class="sg-row"><span class="sg-label">Kiểu</span><select class="sg-type"><option value="linear">Thẳng (linear)</option><option value="radial">Tròn (radial)</option></select></div>'
					+ '<div class="sg-row sg-angle-wrap"><span class="sg-label">Góc</span><input type="number" class="sg-angle" min="0" max="360" step="1"><span class="sg-unit">độ</span></div>'
					+ '<div class="sg-row"><span class="sg-label">Lặp lại</span><label class="sg-check"><input type="checkbox" class="sg-repeat"> Lặp dải màu (repeating)</label></div>'
					+ '<div class="sg-hint sg-repeat-hint">Dải màu lặp lại theo khoảng của màu cuối: dùng px hoặc % nhỏ (ví dụ 0px, 10px, 20px).</div>'
					+ '<div class="sg-stops"></div>'
					+ '<div class="sg-actions"><button type="button" class="sg-add">+ Thêm màu</button></div>'
					+ '<div class="sg-row sg-row-css"><span class="sg-label">CSS</span><input type="text" class="sg-css" placeholder="linear-gradient(...)" spellcheck="false"></div>'
					+ '<div class="sg-actions"><button type="button" class="sg-remove">Bỏ gradient</button><button type="button" class="sg-close">Đóng</button></div>'
					+ '</div>'
				).appendTo(ctrl.$el);
				ctrl.$el.addClass('has-silver-gradient');

				var $stops = $panel.find('.sg-stops');
				ctrl.gradient = null;

				function show(value) {
					$panel.find('.sg-css').val(value);
					$panel.find('.sg-preview').css('background-image', value);
				}

				function apply() {
					var value = buildGradient(ctrl.gradient);
					show(value);
					Base.prototype.setColor.call(ctrl, value);
				}

				function destroyStops() {
					$stops.find('.sg-color').each(function () {
						$(this).spectrum('destroy');
					});
					$stops.empty();
				}
				ctrl.destroyGradientStops = destroyStops;

				function renderStops() {
					destroyStops();
					var many = ctrl.gradient.stops.length > 2;
					ctrl.gradient.stops.forEach(function (stop, index) {
						var $row = $('<div class="sg-row sg-stop">'
							+ '<span class="sg-label">Màu ' + (index + 1) + '</span>'
							+ '<input type="text" class="sg-color">'
							+ '<input type="number" class="sg-pos" step="1" title="Vị trí">'
							+ '<select class="sg-u" title="Đơn vị"><option value="%">%</option><option value="px">px</option></select>'
							+ '<button type="button" class="sg-del" title="Xóa màu"' + (many ? '' : ' disabled') + '>&times;</button>'
							+ '</div>').attr('data-index', index).appendTo($stops);
						$row.find('.sg-pos').val(stop.p);
						$row.find('.sg-u').val(stop.u);
						$row.find('.sg-color').spectrum({
							color: resolve(stop.c),
							allowEmpty: false,
							showInput: true,
							showAlpha: true,
							preferredFormat: 'rgb',
							move: function (color) {
								stop.c = color.toString();
								apply();
							},
							change: function (color) {
								stop.c = color.toString();
								apply();
							}
						});
					});
				}

				ctrl.fillGradientPanel = function (g) {
					ctrl.gradient = g;
					$panel.find('.sg-type').val(g.type);
					$panel.find('.sg-angle').val(g.angle);
					$panel.find('.sg-angle-wrap').toggle(g.type === 'linear');
					$panel.find('.sg-repeat').prop('checked', g.repeat);
					$panel.find('.sg-repeat-hint').toggle(g.repeat);
					renderStops();
					show(isGradient(ctrl.model) ? ctrl.model.trim() : buildGradient(g));
				};

				function stopOf(el) {
					return ctrl.gradient.stops[parseInt($(el).closest('.sg-stop').attr('data-index'), 10)];
				}

				ctrl.$gradientButton.on('click', function (event) {
					event.preventDefault();
					if (!$panel.prop('hidden')) {
						$panel.prop('hidden', true);
						return;
					}
					var g = parseGradient(ctrl.model);
					if (!g) {
						var current = ctrl.model && !isGradient(ctrl.model) ? resolve(ctrl.model) : null;
						g = { repeat: false, type: 'linear', angle: 135, stops: [
							{ c: current || 'rgb(255, 255, 255)', p: 0, u: '%' },
							{ c: 'rgb(0, 0, 0)', p: 100, u: '%' }
						] };
					}
					$panel.prop('hidden', false);
					ctrl.fillGradientPanel(g);
					if (!isGradient(ctrl.model)) {
						apply();
					}
				});

				$panel.on('change', '.sg-type', function () {
					ctrl.gradient.type = this.value;
					$panel.find('.sg-angle-wrap').toggle(this.value === 'linear');
					apply();
				});

				$panel.on('input change', '.sg-angle', function () {
					var number = parseFloat(this.value);
					if (!isNaN(number)) {
						ctrl.gradient.angle = number;
						apply();
					}
				});

				// Repeating: positions over the whole box (last at 100%) repeat
				// nothing, so they become a 20px band per color.
				$panel.on('change', '.sg-repeat', function () {
					var g = ctrl.gradient;
					g.repeat = this.checked;
					var last = g.stops[g.stops.length - 1];
					if (g.repeat && last.u === '%' && last.p >= 100) {
						g.stops.forEach(function (stop, index) {
							stop.p = index * 20;
							stop.u = 'px';
						});
						renderStops();
					}
					$panel.find('.sg-repeat-hint').toggle(g.repeat);
					apply();
				});

				$panel.on('input change', '.sg-pos', function () {
					var number = parseFloat(this.value);
					if (!isNaN(number)) {
						stopOf(this).p = number;
						apply();
					}
				});

				$panel.on('change', '.sg-u', function () {
					stopOf(this).u = this.value;
					apply();
				});

				$panel.on('click', '.sg-del', function (event) {
					event.preventDefault();
					if (ctrl.gradient.stops.length <= 2) {
						return;
					}
					ctrl.gradient.stops.splice(parseInt($(this).closest('.sg-stop').attr('data-index'), 10), 1);
					renderStops();
					apply();
				});

				// New color between the last two: their middle, the color of the
				// one before.
				$panel.on('click', '.sg-add', function (event) {
					event.preventDefault();
					var stops = ctrl.gradient.stops;
					var a = stops[stops.length - 2];
					var b = stops[stops.length - 1];
					var p = a.u === b.u ? Math.round((a.p + b.p) / 2) : b.p;
					stops.splice(stops.length - 1, 0, { c: a.c, p: p, u: b.u });
					renderStops();
					apply();
				});

				// Any gradient typed in (conic-, several positions per color...).
				$panel.on('change', '.sg-css', function () {
					var value = this.value.trim();
					if (!isGradient(value) || !GRADIENT_SAFE.test(value)) {
						$(this).val(isGradient(ctrl.model) ? ctrl.model : '');
						return;
					}
					Base.prototype.setColor.call(ctrl, value);
					var g = parseGradient(value);
					if (g) {
						ctrl.fillGradientPanel(g);
					} else {
						show(value);
					}
				});

				$panel.on('click', '.sg-close', function (event) {
					event.preventDefault();
					$panel.prop('hidden', true);
				});

				$panel.on('click', '.sg-remove', function (event) {
					event.preventDefault();
					var first = ctrl.gradient ? ctrl.gradient.stops[0].c : firstColor(ctrl.model);
					$panel.prop('hidden', true);
					Base.prototype.setColor.call(ctrl, first || null);
				});
			};

			// Another screen (responsive) or an undo changed the value while
			// the panel is open: show its gradient.
			ThemeColorpicker.prototype.syncGradientPanel = function (value) {
				if (!this.$gradientPanel || this.$gradientPanel.prop('hidden') || !this.fillGradientPanel) {
					return;
				}
				if (!isGradient(value)) {
					this.$gradientPanel.prop('hidden', true);
					return;
				}
				var g = parseGradient(value);
				if (g && (!this.gradient || buildGradient(this.gradient) !== value.trim())) {
					this.fillGradientPanel(g);
				}
			};

			// The picker reports its color when it moves and when it closes.
			// Closing it untouched reports the resolved color of the variable:
			// keep the variable in that case.
			ThemeColorpicker.prototype.setColor = function (color) {
				if (color && (isVariable(this.model) || isGradient(this.model)) && color.toString() === this.shownColor) {
					return;
				}

				// Cleared (x) on a larger screen while a color is shown: save
				// "no color" instead of an empty value, which would inherit the
				// color of the smaller screen again.
				if (!color && this.model && this.isLargerScreen()) {
					var cleared = clearedValue(this.option);
					if (this.model !== cleared) {
						Base.prototype.setColor.call(this, cleared);
					}
					return;
				}

				Base.prototype.setColor.call(this, color);
			};

			// Whether the editor shows a screen larger than the default (mobile) one.
			ThemeColorpicker.prototype.isLargerScreen = function () {
				var breakpoints = this.uxStore && this.uxStore.breakpoints;
				return !!(this.option && this.option.responsive && breakpoints
					&& typeof breakpoints.current === 'number'
					&& breakpoints.current > (breakpoints['default'] || 0));
			};

			ThemeColorpicker.$inject = Base.$inject.concat(['store']);
			directive.controller = ThemeColorpicker;

			return $delegate;
		}]);
	}]);
})(window.angular, window, document);
