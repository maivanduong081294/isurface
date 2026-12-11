<?php
/**
 * Responsive helpers for UX Builder shortcodes.
 *
 * Builder options marked `'responsive' => true` are saved mobile-first: the
 * unsuffixed attribute is the mobile value, "__md", "__ml" and "__lg" override
 * larger screens. These helpers turn such values into a scoped <style> tag
 * (one media query per breakpoint, same tiers as ux_builder_element_style_tag()).
 *
 * Shortcodes keep their original class/inline output for the base value
 * (backward compatibility, builder templates); the generated CSS uses
 * !important so it also overrides those classes on larger screens.
 */

/**
 * Responsive values of an option, indexed by breakpoint (0 = mobile).
 * Empty values are removed; the lowest configured tier becomes the base.
 *
 * UX Builder does not save a value equal to the option default, so a missing
 * mobile value means the default when the option has one ($default). Only
 * options without a default inherit the value of the next larger screen.
 *
 * @param array       $atts    Parsed shortcode attributes.
 * @param string      $name    Option name.
 * @param string|null $default Builder default of the option.
 * @return array
 */
function silver_responsive_values($atts, $name, $default = null)
{
	$atts = (array) $atts;
	if (! array_key_exists($name, $atts) || $atts[$name] === null || $atts[$name] === '') {
		$atts[$name] = ($default !== null && $default !== '') ? $default : null;
	}

	return ux_builder_process_breakpoint_values(ux_builder_get_responsive_values($name, $atts));
}

/**
 * Whether an option has a value for a larger screen (__md, __ml or __lg).
 *
 * @param array  $atts
 * @param string $name
 * @return bool
 */
function silver_responsive_has_overrides($atts, $name)
{
	foreach (array('md', 'ml', 'lg') as $suffix) {
		$key = $name . '__' . $suffix;
		if (isset($atts[$key]) && $atts[$key] !== '') return true;
	}
	return false;
}

/**
 * Build a scoped <style> tag for responsive options.
 *
 * Each rule is keyed by option name and accepts:
 * - selector:  CSS selector relative to "#$id" ('' = the element itself,
 *              comma separated for several selectors).
 * - property:  CSS property (comma separated for several) that receives the value.
 * - unit:      Unit appended to numeric values (e.g. "%", "px").
 * - map:       value => declarations ("prop: value; prop: value") for options
 *              whose values are keywords. Values missing from the map are ignored.
 * - callback:  callable( $value ) returning declarations.
 * - important: Add !important (default true).
 * - only_overrides: Skip the rule when the option has no __md/__ml/__lg value
 *              (the base value is already rendered by the shortcode itself).
 * - option:    Option name when the rule key is not the option name (lets
 *              several rules read the same option).
 * - values:    Precomputed values indexed by breakpoint (0 = mobile) used
 *              instead of reading the option from $atts.
 * - default:   Builder default of the option (used when the mobile value is
 *              missing, see silver_responsive_values()).
 *
 * A breakpoint that would print the same declarations as the previous one
 * is skipped (CSS inherits upwards).
 *
 * @param string $id    Element ID (without "#").
 * @param array  $atts  Parsed shortcode attributes.
 * @param array  $rules Rules, see above.
 * @return string
 */
/**
 * Whether a color option holds a CSS gradient (color options with
 * 'gradient' => true in UX Builder, see assets/js/builder/custom/theme-colors.js).
 * Only plain gradient syntax: functions, colors, numbers, units, var().
 *
 * @param mixed $value
 * @return bool
 */
function silver_css_is_gradient($value)
{
	if (! is_string($value)) return false;
	$value = trim($value);
	return (bool) preg_match('/^(repeating-)?(linear|radial|conic)-gradient\(/i', $value)
		&& (bool) preg_match('/^[a-z0-9#%.,()\s\-]+$/i', $value);
}

/**
 * Declarations of a background-color value: a gradient goes to
 * background-image (a background-color can not hold one); a color of an option
 * that holds a gradient on another screen also removes that gradient.
 *
 * @param string $value        Color or gradient.
 * @param bool   $has_gradient Whether the option holds a gradient on a screen.
 * @return array
 */
function silver_css_background_declarations($value, $has_gradient = false)
{
	if (silver_css_is_gradient($value)) return array('background-image: ' . trim($value));
	if ($has_gradient) return array('background-color: ' . $value, 'background-image: none');
	return array('background-color: ' . $value);
}

/**
 * One corner of a radius: a number gets the unit, a typed length is kept,
 * "-" (corner left empty: the theme value) and invalid values give ''.
 *
 * @param string $value Value.
 * @param string $unit  Unit of a number.
 * @return string
 */
function silver_css_radius_length($value, $unit = 'px')
{
	$value = trim((string) $value);
	if ($value === '' || $value === '-') return '';
	if (preg_match('/^(?:\d+(?:\.\d*)?|\.\d+)$/', $value)) return 0.0 === (float) $value ? '0' : $value . $unit;
	if (preg_match('/^(?:\d+(?:\.\d*)?|\.\d+)(?:px|em|rem|%|vh|vw|vmin|vmax|svh|dvh|ch|ex)$/i', $value) || preg_match('/^var\(--[\w-]+\)$/', $value)) return $value;
	return '';
}

/**
 * Corners of a radius field: 1 to 4 values in the order Trên trái, Trên
 * phải, Dưới phải, Dưới trái (CSS border-radius shorthand), "-" = empty.
 *
 * @param string $value Value ("10", "10px - 0 -", "50%").
 * @param string $unit  Unit of a number.
 * @return array Corner (top-left...) => length, only the set corners.
 */
function silver_css_radius_corners($value, $unit = 'px')
{
	$value = trim((string) $value);
	if ($value === '') return array();
	$t     = preg_split('/\s+/', $value);
	$count = count($t);
	if ($count > 4) return array();
	$t   = 1 === $count ? array($t[0], $t[0], $t[0], $t[0]) : (2 === $count ? array($t[0], $t[1], $t[0], $t[1]) : (3 === $count ? array($t[0], $t[1], $t[2], $t[1]) : $t));
	$out = array();
	foreach (array_combine(array('top-left', 'top-right', 'bottom-right', 'bottom-left'), $t) as $corner => $length) {
		$length = silver_css_radius_length($length, $unit);
		if ($length !== '') $out[$corner] = $length;
	}
	return $out;
}

/**
 * Declarations of a radius field: one border-radius when the 4 corners are
 * the same, else one per set corner (an empty corner keeps the theme value).
 *
 * @param string $value Value.
 * @param string $unit  Unit of a number.
 * @return string[]
 */
function silver_css_radius_declarations($value, $unit = 'px')
{
	$corners = silver_css_radius_corners($value, $unit);
	if (count($corners) === 4 && count(array_unique($corners)) === 1) return array('border-radius: ' . reset($corners));
	$out = array();
	foreach ($corners as $corner => $length) $out[] = 'border-' . $corner . '-radius: ' . $length;
	return $out;
}

/**
 * A radius field as one border-radius value (a CSS variable): an empty
 * corner is 0.
 *
 * @param string $value Value.
 * @param string $unit  Unit of a number.
 * @return string
 */
function silver_css_radius($value, $unit = 'px')
{
	$corners = silver_css_radius_corners($value, $unit);
	if (! $corners) return '';
	$out = array();
	foreach (array('top-left', 'top-right', 'bottom-right', 'bottom-left') as $corner) $out[] = isset($corners[$corner]) ? $corners[$corner] : '0';
	return count(array_unique($out)) === 1 ? $out[0] : implode(' ', $out);
}

/**
 * Splits a CSS list at its top-level commas ("a, rgba(1,2,3,.5) 10%").
 *
 * @param string $list List.
 * @return string[]
 */
function silver_css_split_commas($list)
{
	$parts = array();
	$depth = 0;
	$part  = '';
	foreach (str_split((string) $list) as $char) {
		if ('(' === $char) $depth++;
		if (')' === $char) $depth--;
		if (',' === $char && 0 === $depth) {
			$parts[] = trim($part);
			$part    = '';
			continue;
		}
		$part .= $char;
	}
	if ('' !== trim($part)) $parts[] = trim($part);
	return $parts;
}

/**
 * A CSS gradient as an SVG gradient, for an SVG fill (Shape divider): fill
 * can not hold a CSS gradient, it points at this one (fill: url(#id)).
 * Linear and radial gradients; '' for others.
 *
 * @param string $value CSS gradient (silver_css_is_gradient()).
 * @param string $id    ID of the SVG gradient.
 * @return string <linearGradient> / <radialGradient>, '' when not possible.
 */
function silver_css_gradient_to_svg($value, $id)
{
	if (! silver_css_is_gradient($value) || ! preg_match('/^(?:repeating-)?(linear|radial)-gradient\((.*)\)$/is', trim($value), $found)) return '';
	$type  = strtolower($found[1]);
	$parts = silver_css_split_commas($found[2]);
	$angle = 180;
	if ($parts && 'linear' === $type) {
		$first = strtolower(trim($parts[0]));
		$sides = array('to top' => 0, 'to top right' => 45, 'to right top' => 45, 'to right' => 90, 'to bottom right' => 135, 'to right bottom' => 135, 'to bottom' => 180, 'to bottom left' => 225, 'to left bottom' => 225, 'to left' => 270, 'to top left' => 315, 'to left top' => 315);
		if (preg_match('/^(-?[\d.]+)(deg|turn|rad|grad)$/', $first, $unit)) {
			$angle = (float) $unit[1] * array('deg' => 1, 'turn' => 360, 'rad' => 180 / M_PI, 'grad' => 0.9)[$unit[2]];
			array_shift($parts);
		} elseif (isset($sides[preg_replace('/\s+/', ' ', $first)])) {
			$angle = $sides[preg_replace('/\s+/', ' ', $first)];
			array_shift($parts);
		}
	} elseif ($parts && preg_match('/^(circle|ellipse|closest|farthest|at\s)/i', trim($parts[0]))) {
		array_shift($parts); // Shape / position of a radial gradient: centered.
	}
	$stops = array();
	foreach ($parts as $part) {
		if (! preg_match('/^(.+?)(?:\s+(-?[\d.]+)%)?(?:\s+-?[\d.]+%)?$/s', trim($part), $stop)) continue;
		$stops[] = array('color' => trim($stop[1]), 'offset' => isset($stop[2]) && '' !== $stop[2] ? max(0, min(100, (float) $stop[2])) : null);
	}
	$count = count($stops);
	if ($count < 2) return '';
	// Offsets left out: first 0, last 100, the others spread between.
	if (null === $stops[0]['offset']) $stops[0]['offset'] = 0;
	if (null === $stops[$count - 1]['offset']) $stops[$count - 1]['offset'] = 100;
	for ($i = 1; $i < $count - 1; $i++) {
		if (null !== $stops[$i]['offset']) continue;
		$next = $i + 1;
		while (null === $stops[$next]['offset']) $next++;
		$stops[$i]['offset'] = $stops[$i - 1]['offset'] + ($stops[$next]['offset'] - $stops[$i - 1]['offset']) / ($next - $i + 1);
	}
	$markup = '';
	foreach ($stops as $stop) {
		$markup .= '<stop offset="' . round($stop['offset'], 2) . '%" stop-color="' . esc_attr($stop['color']) . '"/>';
	}
	if ('radial' === $type) {
		return '<radialGradient id="' . esc_attr($id) . '" cx="50%" cy="50%" r="50%">' . $markup . '</radialGradient>';
	}
	$rad = deg2rad($angle);
	$dx  = sin($rad) * 50;
	$dy  = -cos($rad) * 50;
	return sprintf('<linearGradient id="%s" x1="%s%%" y1="%s%%" x2="%s%%" y2="%s%%">%s</linearGradient>', esc_attr($id), round(50 - $dx, 2), round(50 - $dy, 2), round(50 + $dx, 2), round(50 + $dy, 2), $markup);
}

function silver_responsive_style_tag($id, $atts, $rules)
{
	if (! $id || empty($atts)) return '';

	$breakpoints = array_values(get_ux_builder_breakpoints());
	$styles      = array_fill(0, count($breakpoints), array());

	foreach ($rules as $key => $rule) {
		$name = isset($rule['option']) ? $rule['option'] : $key;
		if (! isset($rule['values']) && ! empty($rule['only_overrides']) && ! silver_responsive_has_overrides($atts, $name)) continue;

		$important = ! isset($rule['important']) || $rule['important'];
		$selectors = array_map('trim', explode(',', isset($rule['selector']) ? $rule['selector'] : ''));
		$values    = isset($rule['values'])
			? (array) $rule['values']
			: silver_responsive_values($atts, $name, isset($rule['default']) ? $rule['default'] : null);
		$previous  = null;
		$has_gradient = ! empty($rule['property']) && count(array_filter($values, 'silver_css_is_gradient')) > 0;

		ksort($values);
		foreach ($values as $index => $value) {
			if ($value === null || $value === '') continue;
			if (! isset($styles[$index])) continue;
			$value = trim((string) $value);

			// Same value as the previous breakpoint: inherited, nothing to print.
			if ($previous === $value) continue;
			$previous = $value;

			$declarations = array();
			if (isset($rule['map'])) {
				if (! array_key_exists($value, $rule['map'])) continue;
				$declarations = silver_responsive_split_declarations($rule['map'][$value]);
			} elseif (isset($rule['callback'])) {
				$declarations = silver_responsive_split_declarations(call_user_func($rule['callback'], $value));
			} elseif (! empty($rule['property']) && 'border-radius' === trim($rule['property'])) {
				// Radius fields: 1 to 4 corners (silver_css_radius_corners()).
				$declarations = silver_css_radius_declarations($value, isset($rule['unit']) ? $rule['unit'] : 'px');
			} elseif (! empty($rule['property'])) {
				if (isset($rule['unit']) && is_numeric($value)) $value = floatval($value) . $rule['unit'];
				foreach (array_map('trim', explode(',', $rule['property'])) as $property) {
					if ($property === 'background-color') {
						$declarations = array_merge($declarations, silver_css_background_declarations($value, $has_gradient));
					} elseif ($property !== '') {
						$declarations[] = $property . ': ' . $value;
					}
				}
			}

			foreach ($declarations as $declaration) {
				// Values come from shortcode attributes: never allow breaking out of the rule.
				$declaration = str_replace(array('{', '}', '<', '>'), '', $declaration);
				if ($important && false === stripos($declaration, '!important')) $declaration .= ' !important';

				foreach ($selectors as $selector) {
					// "&.class" targets the element itself, like in Sass.
					$full = strpos($selector, '&') === 0
						? '#' . $id . substr($selector, 1)
						: trim('#' . $id . ' ' . $selector);
					$styles[$index][$full][] = $declaration . ';';
				}
			}
		}
	}

	$output = '';
	foreach ($styles as $index => $rules_by_selector) {
		if (empty($rules_by_selector)) continue;

		$css = '';
		foreach ($rules_by_selector as $selector => $declarations) {
			$css .= $selector . '{' . implode('', array_unique($declarations)) . '}';
		}

		$output .= $index > 0
			? '@media (min-width:' . (int) $breakpoints[$index - 1]['width'] . 'px){' . $css . '}'
			: $css;
	}

	return silver_inline_style_tag( $output );
}

/**
 * Value of an option for every breakpoint, inheriting from smaller screens
 * (mobile-first), as the browser would see it.
 *
 * @param array  $atts
 * @param string $name
 * @param mixed  $default Value used when nothing is set.
 * @return array Index => value for every breakpoint.
 */
function silver_responsive_filled($atts, $name, $default = '')
{
	$count  = count(get_ux_builder_breakpoints());
	$values = silver_responsive_values($atts, $name, $default);
	$filled = array();
	$last   = $default;

	for ($i = 0; $i < $count; $i++) {
		if (isset($values[$i])) $last = $values[$i];
		$filled[$i] = $last;
	}

	return $filled;
}

/**
 * Whether any of the given options has a value for a larger screen.
 *
 * @param array $atts
 * @param array $names
 * @return bool
 */
function silver_responsive_any_overrides($atts, $names)
{
	foreach ($names as $name) {
		if (silver_responsive_has_overrides($atts, $name)) return true;
	}
	return false;
}

/**
 * Max width of the theme container / rows (see function-custom-css.php).
 *
 * @param string $row_style Row style: '', 'collapse', 'small' or 'large'.
 * @return string
 */
function silver_responsive_container_width($row_style = '')
{
	$site_width = (int) get_theme_mod('site_width');

	if (! $site_width) {
		// Defaults from assets/css/silver.css.
		$defaults = array('' => 1080, 'collapse' => 1050, 'small' => 1065, 'large' => 1110);
		return (isset($defaults[$row_style]) ? $defaults[$row_style] : 1080) . 'px';
	}

	// Same as the Site Width CSS of function-custom-css.php: the site width is
	// the content width, a collapsed row has no side space. A large row only
	// gets its wider box from 1200px (CSS there), so it shares the default one.
	return 'collapse' === $row_style ? 'var(--fs-site-width)' : 'var(--fs-container-width)';
}

/**
 * Background <img> for a background image option (bg + bg_size).
 *
 * Without srcset by default. With $srcset the browser picks the file that
 * fits the screen among the sizes of the image (sizes="100vw": the image
 * covers a box as wide as the screen at most, e.g. a banner).
 *
 * @param mixed  $bg     Attachment ID or URL.
 * @param string $size   Image size (the src, and the fallback without srcset).
 * @param array  $attrs  Extra attributes.
 * @param bool   $srcset Print srcset / sizes.
 * @return string
 */
function silver_responsive_background_image($bg, $size, $attrs = array(), $srcset = false)
{
	if (empty($bg)) return '';

	$extra_class = isset($attrs['class']) ? ' ' . $attrs['class'] : '';
	$image_id    = is_numeric($bg) ? (int) $bg : attachment_url_to_postid($bg);

	if ($image_id) {
		$attrs['class'] = "bg attachment-{$size} size-{$size}" . $extra_class;
		if ($srcset) {
			$attrs['sizes'] = '100vw';
			return wp_get_attachment_image($image_id, $size, false, $attrs);
		}
		return silver_get_attachment_image_no_srcset($image_id, $size, false, $attrs);
	}

	// External URL (same markup as before).
	$attrs['class'] = 'bg' . $extra_class;
	$html_attrs     = '';
	foreach ($attrs as $name => $value) {
		$html_attrs .= ' ' . esc_attr($name) . '="' . esc_attr($value) . '"';
	}
	return '<img src="' . esc_url($bg) . '" alt=""' . $html_attrs . ' />';
}

/**
 * Background image of every breakpoint: the inherited "bg" value, or '' where
 * "Image visibility" (bg_visible) is "hide".
 *
 * @param array $atts
 * @return array Index => image ID/URL.
 */
function silver_responsive_background_values($atts)
{
	$images  = silver_responsive_filled($atts, 'bg', '');
	$visible = silver_responsive_filled($atts, 'bg_visible', 'show');

	foreach ($images as $index => $image) {
		if ($visible[$index] === 'hide') $images[$index] = '';
	}

	return $images;
}

/**
 * Whether the background image changes between breakpoints (another image,
 * size, or hidden on some screens).
 *
 * @param array $atts
 * @return bool
 */
function silver_responsive_background_is_responsive($atts)
{
	$atts = (array) $atts;
	return silver_responsive_any_overrides($atts, array('bg', 'bg_size', 'bg_visible'))
		|| (isset($atts['bg_visible']) && $atts['bg_visible'] === 'hide');
}

/**
 * Background images that change per breakpoint (bg / bg_size options).
 *
 * One <img> is printed for every run of breakpoints sharing the same image
 * and size; CSS shows the right one. Hidden images are lazy loaded so the
 * browser does not download them.
 *
 * @param array $atts   Parsed shortcode attributes.
 * @param bool  $srcset Print srcset / sizes (silver_responsive_background_image()).
 * @return string
 */
function silver_responsive_background_images($atts, $srcset = false)
{
	$images = silver_responsive_background_values($atts);
	$sizes  = silver_responsive_filled($atts, 'bg_size', ! empty($atts['bg_size']) ? $atts['bg_size'] : 'large');

	// Group consecutive breakpoints with the same image and size.
	$groups = array();
	foreach ($images as $index => $image) {
		$key  = $image . '|' . $sizes[$index];
		$last = end($groups);
		if ($last && $last['key'] === $key) {
			$groups[key($groups)]['to'] = $index;
		} else {
			$groups[] = array('key' => $key, 'bg' => $image, 'size' => $sizes[$index], 'from' => $index, 'to' => $index);
		}
	}

	if (count($groups) === 1) {
		return silver_responsive_background_image($groups[0]['bg'], $groups[0]['size'], array(), $srcset);
	}

	$breakpoints = array_values(get_ux_builder_breakpoints());
	// Random (not wp_unique_id): AJAX renders (load more, builder preview)
	// restart counters and could reuse a class already on the page.
	$uid         = 'bg-rsp-' . wp_rand();
	$html        = '';
	$css         = '';

	foreach ($groups as $i => $group) {
		if (empty($group['bg'])) continue;

		$class = $uid . '-' . $i;
		$attrs = array('class' => $class);
		if ($group['from'] > 0) $attrs['loading'] = 'lazy';

		$html .= silver_responsive_background_image($group['bg'], $group['size'], $attrs, $srcset);

		$media = array();
		if ($group['from'] > 0) $media[] = '(min-width:' . (int) $breakpoints[$group['from'] - 1]['width'] . 'px)';
		if ($group['to'] < count($breakpoints) - 1) $media[] = '(max-width:' . ((int) $breakpoints[$group['to']]['width'] - 0.02) . 'px)';

		$css .= $media
			? '.' . $class . '{display:none !important}@media ' . implode(' and ', $media) . '{.' . $class . '{display:block !important}}'
			: '';
	}

	return $html . silver_inline_style_tag( $css );
}

/**
 * Responsive rules of the "Box styles" options (commons/box-styles.php):
 * image height/width, text position/align/color/background.
 *
 * @param string $scope Selector (relative to the element ID) that contains the boxes.
 * @param bool   $self  The element with the ID is the .box itself (Image box, Team member).
 * @return array
 */
function silver_responsive_box_rules($scope = '', $self = false)
{
	$scope = trim($scope) !== '' ? trim($scope) . ' ' : '';
	$box   = $self ? '&' : $scope;

	return array_merge(
		array(
			'image_height' => array(
				'selector'       => $scope . '.box-image .image-cover:not(.image-cover--ratio)',
				'property'       => 'padding-top',
				'only_overrides' => true,
			),
			// Aspect-ratio frames (blog posts): the custom property instead.
			'image_height_ratio' => array(
				'option'         => 'image_height',
				'selector'       => $scope . '.box-image .image-cover--ratio',
				'only_overrides' => true,
				'callback'       => function ($value) {
					return silver_ratio_height_css($value, '--sv-image-h');
				},
			),
			// Number = %, or a typed unit (300px, 20rem, calc(...)).
			'image_width'  => array(
				'selector'       => $scope . '.box-image',
				'only_overrides' => true,
				'default'        => '100',
				'callback'       => function ($value) {
					$css = silver_builder_css_value($value, '%');
					return $css !== '' ? 'width: ' . $css : '';
				},
			),
			// Number = % (old slider values), or a typed unit (12px, 1rem).
			// Some layouts round .box-image, others .box-image-inner (inline).
			'image_radius' => array(
				'selector'       => $scope . '.box-image, ' . $scope . '.box-image-inner',
				'only_overrides' => true,
				'default'        => '0',
				'callback'       => function ($value) {
					return implode('; ', silver_css_radius_declarations($value, '%'));
				},
			),
			'text_pos'     => array(
				'selector'       => $box . '.box-overlay .box-text, ' . $box . '.box-shade .box-text',
				'only_overrides' => true,
				'default'        => 'bottom',
				'map'            => array(
					'top'    => 'top: 0; bottom: auto; transform: none',
					'middle' => 'top: 50%; bottom: auto; transform: translateY(-50%)',
					'bottom' => 'top: auto; bottom: 0; transform: none',
				),
			),
			'text_pos|vertical' => array(
				'option'         => 'text_pos',
				'selector'       => $box . '.box-vertical .box-text',
				'only_overrides' => true,
				'default'        => 'bottom',
				'map'            => array(
					'top'    => 'vertical-align: top',
					'middle' => 'vertical-align: middle',
					'bottom' => 'vertical-align: bottom',
				),
			),
			'text_align'   => array(
				'selector'       => $scope . '.box-text',
				'only_overrides' => true,
				'map'            => silver_responsive_map('text_align'),
			),
			'text_bg'      => array(
				'selector'       => $scope . '.box-text',
				'property'       => 'background-color',
				'only_overrides' => true,
			),
		),
		// "dark" adds the `dark` class (light text), "light" is the default.
		silver_responsive_scheme_rules('text_color', $scope . '.box-text', 'dark', 'light', array('only_overrides' => true, 'default' => 'light'))
	);
}

/**
 * Responsive CSS of a repeater row (get_silver_repeater_start()):
 * Layout width, column alignment and Box styles, scoped to the row ID.
 *
 * @param string $id   Row ID.
 * @param array  $atts Parsed shortcode attributes.
 * @return string
 */
function silver_responsive_repeater_style($id, $atts)
{
	$spacing = isset($atts['col_spacing']) ? $atts['col_spacing'] : '';
	if (! in_array($spacing, array('collapse', 'small', 'large'), true)) $spacing = '';

	$rules = array(
		'width'        => array(
			'selector'       => '',
			'only_overrides' => true,
			'map'            => array(
				'container'  => 'max-width: ' . silver_responsive_container_width($spacing),
				'full-width' => 'max-width: 100%',
			),
		),
	);

	$rules['width']['default'] = 'container';

	return silver_responsive_style_tag($id, $atts, array_merge($rules, silver_responsive_row_align_rules(), silver_responsive_box_rules()));
}

/**
 * Column alignment of a row (v_align / h_align), same result as the
 * align-* classes. `display` is never changed so visibility classes
 * (hide-for-small...) keep working.
 *
 * @return array
 */
function silver_responsive_row_align_rules()
{
	return array(
		'v_align'       => array(
			'selector'       => '',
			'only_overrides' => true,
			'default'        => 'top',
			'map'            => silver_responsive_map('row_v_align'),
		),
		// "Equal": the column content fills the column height.
		'v_align|cols'  => array(
			'option'         => 'v_align',
			'selector'       => '> .col',
			'only_overrides' => true,
			'default'        => 'top',
			'map'            => array(
				'top'    => 'align-items: flex-start',
				'equal'  => 'align-items: stretch',
				'middle' => 'align-items: flex-start',
				'bottom' => 'align-items: flex-start',
			),
		),
		'v_align|inner' => array(
			'option'         => 'v_align',
			'selector'       => '> .col > .col-inner',
			'only_overrides' => true,
			'default'        => 'top',
			'map'            => array(
				'top'    => 'height: auto',
				'equal'  => 'height: 100%',
				'middle' => 'height: auto',
				'bottom' => 'height: auto',
			),
		),
		'h_align'       => array(
			'selector'       => '',
			'only_overrides' => true,
			'default'        => 'left',
			'map'            => silver_responsive_map('justify'),
		),
		// Between / Around: the clearfix ::after of .row is a flex item and
		// would take the last gap.
		'h_align|after' => array(
			'option'         => 'h_align',
			'selector'       => '&::after',
			'only_overrides' => true,
			'default'        => 'left',
			'map'            => array(
				'left'    => 'display: table',
				'center'  => 'display: table',
				'right'   => 'display: table',
				'between' => 'display: none',
				'around'  => 'display: none',
			),
		),
	);
}

/**
 * Options of commons/box-styles.php that can change per breakpoint.
 *
 * @return array
 */
function silver_responsive_box_options()
{
	return array('image_height', 'image_width', 'image_radius', 'text_pos', 'text_align', 'text_bg', 'text_color');
}

/**
 * ID + <style> for a single box element (Image box, Team member) when one of
 * its Box styles options has a value for a larger screen.
 *
 * @param string $id   Element ID ('' to generate one when needed).
 * @param array  $atts Shortcode attributes.
 * @param string $prefix Prefix of a generated ID.
 * @return array { string $id, string $style }
 */
function silver_responsive_single_box($id, $atts, $prefix)
{
	if (! silver_responsive_any_overrides((array) $atts, silver_responsive_box_options())) {
		return array($id, '');
	}

	if (! $id) $id = $prefix . wp_rand();

	return array($id, silver_responsive_style_tag($id, (array) $atts, silver_responsive_box_rules('', true)));
}

/**
 * Base value of a responsive option: the mobile value, or the value of the
 * smallest screen that has one (UX Builder inherits from larger screens).
 *
 * @param array  $atts
 * @param string $name
 * @return string
 */
function silver_responsive_base($atts, $name)
{
	$values = silver_responsive_values($atts, $name);
	return isset($values[0]) ? (string) $values[0] : '';
}

/**
 * Split "a: 1; b: 2" into array( 'a: 1', 'b: 2' ).
 *
 * @param string|array $declarations
 * @return array
 */
function silver_responsive_split_declarations($declarations)
{
	if (is_array($declarations)) return array_filter(array_map('trim', $declarations));
	return array_filter(array_map('trim', explode(';', (string) $declarations)));
}

/**
 * Responsive value maps shared by several shortcodes.
 *
 * @param string $type
 * @return array
 */
function silver_responsive_map($type)
{
	switch ($type) {
		// Text alignment (text-left / text-center / text-right classes).
		case 'text_align':
			return array(
				'left'   => 'text-align: left',
				'center' => 'text-align: center',
				'right'  => 'text-align: right',
			);

		// Justify flex children (align-center / -right / -between / -around on rows).
		case 'justify':
			return array(
				'left'    => 'justify-content: flex-start',
				'center'  => 'justify-content: center',
				'right'   => 'justify-content: flex-end',
				'between' => 'justify-content: space-between',
				'around'  => 'justify-content: space-around',
			);

		// Share / Follow icons: inline or a full width line (full-width + text-*).
		// Use with 'important' => false: `display` must not beat visibility
		// classes, the other declarations carry their own !important.
		case 'icons_align':
			return array(
				'inline' => 'display: inline-block; width: auto !important; text-align: inherit !important',
				'left'   => 'display: block; width: 100% !important; text-align: left !important',
				'center' => 'display: block; width: 100% !important; text-align: center !important',
				'right'  => 'display: block; width: 100% !important; text-align: right !important',
			);

		// Navigation alignment (nav-left / nav-center / nav-right).
		case 'nav_align':
			return array(
				'left'   => 'justify-content: flex-start',
				'center' => 'justify-content: center',
				'right'  => 'justify-content: flex-end',
			);

		// Vertical alignment of row columns (align-middle/bottom/equal);
		// "top" is the row without class (default stretch).
		case 'row_v_align':
			return array(
				'top'    => 'align-items: stretch',
				'equal'  => 'align-items: stretch',
				'middle' => 'align-items: center',
				'bottom' => 'align-items: flex-end',
			);

	}

	return array();
}

/**
 * Rules that emulate the `dark` class (light text) per breakpoint for options
 * that switch between a light and a dark text color scheme.
 *
 * @param string $option      Option name.
 * @param string $selector    Element (relative to the ID) that gets/loses the `dark` class.
 * @param string $light_value Option value that renders light text (adds `dark`).
 * @param string $dark_value  Option value that renders the default dark text.
 * @param array  $extra       Extra rule settings (e.g. only_overrides).
 * @return array
 */
function silver_responsive_scheme_rules($option, $selector, $light_value, $dark_value, $extra = array())
{
	$base     = trim($selector);
	$text     = array();
	$headings = array();

	foreach (array('', ' p', ' td') as $suffix) {
		$text[] = $base . $suffix;
	}
	foreach (array(' h1', ' h2', ' h3', ' h4', ' h5', ' h6', ' label', ' .heading-font', ' a.lead') as $suffix) {
		$headings[] = $base . $suffix;
	}

	$heading_color = get_theme_mod('type_headings_color') ?: '#555';

	return array(
		$option . '|text'     => array_merge(array(
			'option'   => $option,
			'selector' => implode(', ', $text),
			'map'      => array(
				$light_value => 'color: #f1f1f1',
				$dark_value  => 'color: var(--fs-color-base, #777)',
			),
		), $extra),
		$option . '|headings' => array_merge(array(
			'option'   => $option,
			'selector' => implode(', ', $headings),
			'map'      => array(
				$light_value => 'color: #fff',
				$dark_value  => 'color: ' . $heading_color,
			),
		), $extra),
	);
}
