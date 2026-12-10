<?php

/** Renders a container and its child shortcodes. */

/**
 * Normalize a spacing value: a bare number from the old slider option
 * becomes "Npx", while a "margins" option value (e.g. "10px 0px 20px 0px")
 * is used as is.
 *
 * @param  mixed $value
 * @return mixed
 */
function silver_ux_container_spacing_value($value)
{
	if ($value === null || $value === '') {
		return $value;
	}

	return is_numeric($value) ? floatval($value) . 'px' : $value;
}

function silver_render_ux_container_shortcode($atts, $content = null, $tag = 'ux_container')
{
	$raw_atts = (array) $atts;
	$atts = ux_builder_shortcode_atts(array(
		'_id' => '',
		'class' => '',
		'visibility' => '',
		'width' => 'container',
		'custom_width' => '',
		'custom_min_width' => '',
		'custom_max_width' => '',
		'custom_width_align' => 'center',
		// Layout of the content (silver_ux_container_layout_style()).
		'layout' => 'block',
		'grid_columns' => '',
		'grid_rows' => '',
		'direction' => 'row',
		'wrap' => 'wrap',
		'flex_columns' => '',
		'justify' => 'stretch',
		'align' => 'stretch',
		'gap_row' => '',
		'gap_column' => '',
		'column_divided' => 'false',
		'row_divided' => 'false',
		// Grid spans of the children in order (silver_ux_container_child_span_rules()).
		'item_spans_mode' => 'loop',
		'item_col_spans' => '',
		'item_row_spans' => '',
		// As an item of a Flex / Grid parent (silver_ux_container_item_rules()).
		'item_col_span' => '',
		'item_row_span' => '',
		'item_width' => '',
		'item_order' => '',
		'item_align' => '',
		'padding' => null,
		'padding__lg' => null,
		'padding__md' => null,
		'padding__ml' => null,
		'margin' => null,
		'margin__lg' => null,
		'margin__md' => null,
		'margin__ml' => null,
		// Background.
		'bg' => '',
		'bg_visible' => 'show',
		'bg_size' => 'large',
		'bg_pos' => '',
		'bg_color' => '',
		'bg_overlay' => '',
		'bg_overlay__lg' => null,
		'bg_overlay__md' => null,
		'bg_overlay__ml' => null,
		'effect' => '',
		// Border (silver_ux_container_border_style()).
		'radius_clip' => 'false',
		// Link (commons/links.php): "link" is resolved by ux_builder_shortcode_atts().
		'link' => '',
		'link_label' => '',
		'target' => '',
		'rel' => '',
	) + silver_builder_box_shadow_atts(), $raw_atts, $tag);

	// UX Builder renders a container with a Text element holding the
	// <content> placeholder ([ux_text]<content></content>[/ux_text], see
	// UxBuilder\Ajax\DoShortcode). Its <div> would put every child inside
	// one box, so Flex / Grid / alignment would not apply in the editor:
	// keep the placeholder alone, the children then sit right in the content
	// box like on the front end.
	if (
		function_exists('ux_builder_is_doing_shortcode') && ux_builder_is_doing_shortcode()
		&& preg_match('#^\s*\[ux_text\b[^\]]*\]\s*(<content></content>)\s*\[/ux_text\]\s*$#', (string) $content)
	) {
		$content = '<content></content>';
	}

	foreach (array('padding', 'padding__md', 'padding__ml', 'padding__lg', 'margin', 'margin__md', 'margin__ml', 'margin__lg') as $key) {
		$atts[$key] = silver_ux_container_spacing_value($atts[$key]);
	}

	$id = sanitize_html_class($atts['_id']);
	if (! $id) {
		$id = 'ux-container-' . wp_rand();
	}
	$classes = array('ux-container', 'full-width' === $atts['width'] ? 'ux-container-full' : 'container');
	$classes[] = $atts['class'];
	$classes[] = $atts['visibility'];
	$effect = in_array($atts['effect'], array('rain', 'sparkle', 'sliding-glass', 'confetti', 'snow'), true) ? $atts['effect'] : '';
	if ($effect) {
		wp_enqueue_style('silver-effects');
	}

	if (! $atts['bg_size']) {
		$atts['bg_size'] = 'large';
	}

	// Background set on any breakpoint.
	$has_bg = silver_responsive_values($atts, 'bg') || silver_responsive_values($atts, 'bg_color') || silver_responsive_values($atts, 'bg_overlay');
	if ($has_bg) {
		$classes[] = 'has-bg';
	}

	$border_style = silver_ux_container_border_style($id, (array) $raw_atts);
	if ($border_style !== '' && 'true' === $atts['radius_clip']) {
		$classes[] = 'ux-container-clip';
	}

	$link = trim((string) $atts['link']);
	$rel  = trim((string) $atts['rel']);
	if ($link && '_blank' === $atts['target'] && false === strpos($rel, 'noopener')) {
		$rel = trim($rel . ' noopener');
	}
	if ($link) {
		$classes[] = 'ux-container-has-link';
	}

	// Accessible name of the link: the Label option, else derived from the
	// Link Type: post title, term name, or post type archive name.
	// Custom links have no known target name, so the label stays empty.
	$link_label = $link ? silver_get_link_label($raw_atts, true) : '';

	ob_start();
?>
	<div id="<?php echo esc_attr($id); ?>" class="<?php echo esc_attr(implode(' ', array_filter($classes))); ?>" <?php echo $link ? ' style="position:relative"' : ''; ?>>
		<?php if ($link) : ?>
			<?php // Stretched link: phủ toàn bộ container, tránh lồng thẻ <a> trong <a>. 
			?>
			<a class="ux-container-link" href="<?php echo esc_url($link); ?>" <?php echo $atts['target'] ? ' target="' . esc_attr($atts['target']) . '"' : ''; ?><?php echo $rel ? ' rel="' . esc_attr($rel) . '"' : ''; ?><?php echo $link_label ? ' aria-label="' . esc_attr($link_label) . '"' : ''; ?> style="position:absolute;top:0;right:0;bottom:0;left:0;z-index:2"></a>
		<?php endif; ?>
		<?php if ($has_bg) : ?>
			<div class="ux-container-bg" aria-hidden="true">
				<?php require __DIR__ . '/commons/background-image.php'; ?>
				<?php if ($atts['bg_overlay'] || $atts['bg_overlay__md'] || $atts['bg_overlay__ml'] || $atts['bg_overlay__lg']) : ?>
					<div class="ux-container-bg-overlay"></div>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ($effect) : ?>
			<div class="ux-container-effect effect-<?php echo esc_attr($effect); ?>" aria-hidden="true"></div>
		<?php endif; ?>
		<div class="ux-container-content"><?php echo do_shortcode($content ?? ''); ?></div>
		<?php // Render alignment before any explicit Margin setting. 
		?>
		<?php echo silver_ux_container_responsive_style($id, $atts); ?>
		<?php echo ux_builder_element_style_tag($id, array(
			'padding' => array(
				'selector' => '> .ux-container-content',
				'property' => 'padding',
			),
			'margin' => array(
				'selector' => '',
				'property' => 'margin',
			),
			'bg_color' => array(
				'selector' => '> .ux-container-bg',
				'property' => 'background-color',
			),
			'bg_overlay' => array(
				'selector' => '> .ux-container-bg > .ux-container-bg-overlay',
				'property' => 'background-color',
			),
			'bg_pos' => array(
				'selector' => '> .ux-container-bg img',
				'property' => 'object-position',
			),
		), $atts); ?>
		<?php echo silver_ux_container_layout_style($id, $atts); ?>
		<?php echo $border_style; ?>
		<?php echo silver_builder_box_shadow_style($id, $atts); ?>
	</div>
<?php
	return ob_get_clean();
}

/**
 * Border and rounded corners of a container (Border options), per screen:
 * only the options set; style and color only with a border width (Solid,
 * the option default, is not saved by UX Builder); a radius of 0 on the base
 * screen prints nothing. A border without a color takes the theme control
 * border (.ux-container in silver.css).
 *
 * @param string $id       Container id.
 * @param array  $raw_atts Shortcode attributes (responsive keys included).
 * @return string Style tag, '' when nothing is set.
 */
function silver_ux_container_border_style($id, $raw_atts)
{
	$atts = array_filter($raw_atts, static function ($value) {
		return is_scalar($value) && '' !== (string) $value;
	});
	$keys = static function ($name) use (&$atts) {
		return preg_grep('/^' . $name . '(__(?:sm|md|ml|lg))?$/', array_keys($atts));
	};

	if (isset($atts['radius']) && '0' === (string) $atts['radius']) {
		unset($atts['radius']);
	}

	$rules = array();
	if ($keys('radius')) {
		$rules['radius'] = array('selector' => '', 'property' => 'border-radius', 'unit' => 'px', 'css_value' => true);
	}
	if ($keys('border')) {
		$rules['border']       = array('selector' => '', 'property' => 'border-width');
		$rules['border_style'] = array('selector' => '', 'property' => 'border-style');
		$rules['border_color'] = array('selector' => '', 'property' => 'border-color');
		if (empty($atts['border_style'])) {
			$atts['border_style'] = 'solid';
		}
		foreach ($keys('border_style') as $key) {
			if (! in_array($atts[$key], array('solid', 'dashed', 'dotted', 'double'), true)) {
				unset($atts[$key]);
			}
		}
	}
	if (! $rules) {
		return '';
	}

	// The style helper skips a rule without its base key (a value set only
	// for a larger screen).
	// A border set only for a larger screen: width 0 below it, else the solid style would draw a medium (3px) border there.
	if (isset($rules['border']) && ! isset($atts['border'])) {
		$atts['border'] = '0';
	}
	$atts += array_fill_keys(array_keys($rules), '');

	return ux_builder_element_style_tag($id, $rules, $atts);
}

/**
 * Responsive width, container alignment and item placement.
 *
 * @param string $id
 * @param array  $atts
 * @return string
 */
function silver_ux_container_responsive_style($id, $atts)
{
	$rules = array();

	// Combine width and its optional limits per breakpoint. The Container and
	// Full width modes get their base width from CSS classes.
	$widths = silver_responsive_filled($atts, 'width', 'container');
	if ('custom' === $widths[0] || silver_responsive_any_overrides($atts, array('width', 'custom_width', 'custom_min_width', 'custom_max_width'))) {
		$custom_widths = silver_responsive_filled($atts, 'custom_width', '');
		$custom_mins   = silver_responsive_filled($atts, 'custom_min_width', 'none');
		$custom_limits = silver_responsive_filled($atts, 'custom_max_width', 'none');
		$css_keywords  = array('inherit', 'initial', 'unset', 'revert', 'normal');
		$values        = array();
		$min_values    = array();
		$previous_min  = '';
		$previous_full = 'full-width' === $widths[0];
		$previous_basis = '';
		$basis_set     = false;

		foreach ($widths as $index => $width) {
			$custom = 'custom' === $width ? silver_builder_css_value($custom_widths[$index], 'px') : '';
			$limit = 'custom' === $width ? silver_builder_css_value($custom_limits[$index], 'px') : '';
			if ($limit !== '') {
				$custom = $custom !== '' && ! in_array($custom, $css_keywords, true) && ! in_array($limit, $css_keywords, true)
					? 'min(' . $custom . ', ' . $limit . ')'
					: $limit;
			}
			$is_full = 'full-width' === $width;
			$max_width = $is_full ? 'none' : ($custom ?: silver_responsive_container_width());
			$values[$index] = 'max-width: ' . $max_width;
			// Flex basis in a Flex row parent (its children rule reads it), so a
			// 50% item takes half the line and the items wrap.
			$basis = $custom !== '' && ! in_array($custom, $css_keywords, true) ? silver_ux_container_flex_basis($custom) : '';
			if ($basis !== $previous_basis) {
				$values[$index] .= '; --ux-item-basis: ' . ($basis !== '' ? $basis : '0%');
				$previous_basis = $basis;
				$basis_set = true;
			}
			$minimum = 'custom' === $width ? silver_builder_css_value($custom_mins[$index], 'px') : '';
			if ($minimum !== $previous_min) {
				$min_values[$index] = $minimum ?: 'auto';
				$previous_min = $minimum;
			}
			// The CSS controls the padding, including nested containers. Only
			// switch its value when the responsive width crosses Full width.
			if ($is_full !== $previous_full) {
				$values[$index] .= '; --ux-container-width-padding: ' . ($is_full ? '0px' : 'var(--container-side-padding)');
				$previous_full = $is_full;
			}
		}

		// The base Container / Full width is already the class.
		if ('custom' !== $widths[0]) {
			$values[0] = null;
		}

		$rules['width'] = array(
			'selector' => '',
			'values'   => $values,
			'callback' => static function ($declarations) {
				return $declarations;
			},
		);
		if ($basis_set) {
			// The basis is for this container only, not its nested containers.
			$rules['width|basis'] = array(
				'selector'  => '> .ux-container-content',
				'values'    => array('--ux-item-basis: initial'),
				'important' => false,
				'callback'  => static function ($declarations) {
					return $declarations;
				},
			);
		}
		if ($min_values) {
			// The selected minimum takes precedence over Item width's min-width reset.
			$rules['custom_min_width'] = array(
				'selector' => '&.ux-container',
				'property' => 'min-width',
				'values'   => $min_values,
			);
		}
	}

	$alignment_margins = array(
		'left'   => 'margin-left: 0; margin-right: auto',
		'center' => 'margin-left: auto; margin-right: auto',
		'right'  => 'margin-left: auto; margin-right: 0',
	);
	$alignments         = silver_responsive_filled($atts, 'custom_width_align', 'center');
	$alignment_values   = array();
	$previous_alignment = 'center';
	foreach ($widths as $index => $width) {
		$alignment = $alignments[$index];
		if ('custom' !== $width || ! isset($alignment_margins[$alignment])) {
			$alignment = 'center';
		}
		// The width classes already provide the initial centered margins.
		if ($alignment !== $previous_alignment) {
			$alignment_values[$index] = $alignment;
			$previous_alignment = $alignment;
		}
	}
	$rules['custom_width_align'] = array(
		'selector'  => '',
		'values'    => $alignment_values,
		'important' => false,
		'map'       => $alignment_margins,
	);

	return silver_responsive_style_tag($id, $atts, array_merge($rules, silver_ux_container_item_rules()));
}

/**
 * Rules of the Item options: the container as an item of a parent container
 * set to Flex / Grid. Each one only prints CSS when it is set. !important:
 * the parent's rule for nested containers in a Flex row
 * (#parent > .ux-container-content > .ux-container) is more specific.
 *
 * @return array
 */
function silver_ux_container_item_rules()
{
	return array(
		// Grid: span N columns, or "full" for the whole row.
		'item_col_span' => array(
			'selector' => '',
			'callback' => static function ($value) {
				$value = strtolower(trim($value));
				if ('full' === $value) return 'grid-column: 1 / -1';
				return preg_match('/^\d+$/', $value) && (int) $value > 0 ? 'grid-column: span ' . min((int) $value, 24) : '';
			},
		),
		'item_row_span' => array(
			'selector' => '',
			'callback' => static function ($value) {
				return preg_match('/^\d+$/', trim($value)) && (int) $value > 0 ? 'grid-row: span ' . min((int) $value, 24) : '';
			},
		),
		// Flex: fixed size on the main axis (a bare number = %).
		'item_width' => array(
			'selector' => '',
			'callback' => static function ($value) {
				$css = silver_builder_css_value($value, '%');
				return $css !== '' ? 'flex: 0 0 ' . silver_ux_container_flex_basis($css) . '; min-width: 0' : '';
			},
		),
		'item_order' => array(
			'selector' => '',
			'callback' => static function ($value) {
				return preg_match('/^-?\d+$/', trim($value)) ? 'order: ' . (int) $value : '';
			},
		),
		'item_align' => array(
			'selector' => '',
			'map'      => array(
				'stretch' => 'align-self: stretch',
				'start'   => 'align-self: flex-start',
				'center'  => 'align-self: center',
				'end'     => 'align-self: flex-end',
			),
		),
	);
}

/**
 * Flex basis of an item width. A percentage leaves room for its share of the
 * parent's column gap (--ux-gap-column), so 50% + 50% or 3 × 33.33% fit on
 * one line and the next item wraps: N% - gap × (1 - N / 100).
 *
 * @param string $css Sanitized width (silver_builder_css_value()).
 * @return string
 */
function silver_ux_container_flex_basis($css)
{
	if (! preg_match('/^(\d+(?:\.\d+)?)%$/', $css, $match)) {
		return $css;
	}
	$percent = (float) $match[1];
	if ($percent <= 0 || $percent >= 100) {
		return $css;
	}

	return 'calc(' . $css . ' - var(--ux-gap-column, 0px) * ' . round(1 - $percent / 100, 4) . ')';
}

/**
 * One Grid span typed in a list: N columns / rows, or "full" (columns only)
 * for the whole row. Anything else is "auto" (one cell).
 *
 * @param string $value
 * @param bool   $allow_full
 * @return string
 */
function silver_ux_container_span_value($value, $allow_full = true)
{
	$value = strtolower(trim((string) $value));
	if ($allow_full && 'full' === $value) return '1 / -1';
	return preg_match('/^\d+$/', $value) && (int) $value > 0 ? 'span ' . min((int) $value, 24) : 'auto';
}

/**
 * Rules of the Item column spans / Item row spans options of a Grid
 * container, by Item spans mode:
 * - loop: the list is a pattern repeated over the children: with K values,
 *   value i applies to :nth-child(Kn+i). "1, 2" = odd children 1 column,
 *   even children 2. Columns and rows repeat on their own (each list its K).
 * - number: value i applies to child i only (:nth-child(i)), the children
 *   after the list take one cell.
 * They apply to any child element (Title, Text, Image...). No !important:
 * the Item options of a child container win.
 *
 * On the front end the element <style> tags are merged before the shortcode
 * tree, so the children are counted with :nth-child(Kn+i). In UX Builder
 * each element prints its own <style> tag next to it: those are skipped
 * (:nth-child(Kn+i of ...), editor browsers only).
 *
 * @param array $atts
 * @return array silver_responsive_style_tag() rules.
 */
function silver_ux_container_child_span_rules($atts)
{
	$merged = function_exists('silver_merge_inline_styles') && silver_merge_inline_styles();
	$loop   = ! isset($atts['item_spans_mode']) || 'number' !== $atts['item_spans_mode'];
	$rules  = array();
	$props  = array(
		'item_col_spans' => array('grid-column', true),
		'item_row_spans' => array('grid-row', false),
	);

	foreach ($props as $option => $prop) {
		list($property, $allow_full) = $prop;
		$lists    = silver_responsive_filled($atts, $option, '');
		$previous = '';
		$longest  = 0;

		foreach ($lists as $index => $list) {
			$list = trim((string) $list);
			// Same list as the smaller screen: inherited, nothing to print.
			if ($list === '' || $list === $previous) continue;
			$previous = $list;

			$values = array_slice(array_map('trim', explode(',', $list)), 0, 48);
			$period = count($values);

			// Loop: a new pattern covers every child (Kn+1 ... Kn+K), so it
			// fully replaces the one of a smaller screen. Number: the children
			// a smaller screen's longer list set get one cell back.
			if (! $loop) {
				$values  = array_pad($values, $longest, 'auto');
				$longest = max($longest, $period);
			}

			foreach ($values as $i => $value) {
				$nth = ! $loop ? (string) ($i + 1) : ($period === 1 ? 'n' : $period . 'n+' . ($i + 1));
				$rules[$option . '|' . $index . '|' . $i] = array(
					// No comma in the selector: silver_responsive_style_tag()
					// splits selector lists on commas.
					'selector'  => '> .ux-container-content > ' . ($merged ? ':nth-child(' . $nth . ')' : ':nth-child(' . $nth . ' of :not(style):not(script):not(link))'),
					'values'    => array($index => $property . ': ' . silver_ux_container_span_value($value, $allow_full)),
					'important' => false,
					'callback'  => static function ($declarations) {
						return $declarations;
					},
				);
			}
		}
	}

	return $rules;
}

/**
 * A grid template typed in the builder: a number N becomes N equal tracks
 * ($repeat, e.g. "minmax(0, 1fr)" for columns, "auto" for rows), anything
 * else is used as grid-template-* when it only holds track sizing syntax
 * (1fr 2fr, 300px auto, repeat(auto-fill, minmax(250px, 1fr)), var(--x)...).
 *
 * @param string $value
 * @param string $repeat Track size of the N tracks.
 * @return string '' when empty or invalid.
 */
function silver_ux_container_grid_template($value, $repeat)
{
	$value = trim((string) $value);
	if ($value === '') return '';

	if (preg_match('/^\d+$/', $value)) {
		$count = (int) $value;
		return $count > 0 ? 'repeat(' . min($count, 24) . ', ' . $repeat . ')' : '';
	}

	// Letters, numbers, units, spaces and the grid functions only: no ";",
	// braces, quotes or comments.
	if (! preg_match('/^[a-zA-Z0-9_.,%()+*\s\/\-\[\]]+$/', $value) || strpos($value, '/*') !== false) return '';
	preg_match_all('/([a-zA-Z][a-zA-Z0-9_-]*)\s*\(/', $value, $functions);
	foreach ($functions[1] as $function) {
		if (! in_array(strtolower($function), array('repeat', 'minmax', 'fit-content', 'calc', 'min', 'max', 'clamp', 'var'), true)) return '';
	}

	return $value;
}

/**
 * Display of the content (.ux-container-content) per breakpoint: Block (the
 * default flow / alignment of the container), Flex or Grid with their
 * options. Each breakpoint prints the whole set for its Display, so options
 * set on a smaller screen do not leak into a larger one that switched Display.
 *
 * @param string $id
 * @param array  $atts
 * @return string
 */
function silver_ux_container_layout_style($id, $atts)
{
	$layouts = silver_responsive_filled($atts, 'layout', 'block');

	$columns   = silver_responsive_filled($atts, 'grid_columns', '');
	$rows       = silver_responsive_filled($atts, 'grid_rows', '');
	$directions = silver_responsive_filled($atts, 'direction', 'row');
	$wraps      = silver_responsive_filled($atts, 'wrap', 'wrap');
	$flex_cols  = silver_responsive_filled($atts, 'flex_columns', '');
	$justifies  = silver_responsive_filled($atts, 'justify', 'stretch');
	$aligns     = silver_responsive_filled($atts, 'align', 'stretch');
	$gap_rows   = silver_responsive_filled($atts, 'gap_row', '');
	$gap_cols   = silver_responsive_filled($atts, 'gap_column', '');

	$align_map = array('stretch' => 'stretch', 'start' => 'flex-start', 'center' => 'center', 'end' => 'flex-end', 'baseline' => 'baseline');
	$flex_justify = array('start' => 'flex-start', 'center' => 'center', 'end' => 'flex-end', 'stretch' => 'flex-start', 'between' => 'space-between', 'around' => 'space-around', 'evenly' => 'space-evenly');
	// Grid: justify-items places the content in its cell, the space-* values
	// share the free space between the column tracks.
	$grid_justify = array(
		'start'   => 'justify-items: start; justify-content: normal',
		'center'  => 'justify-items: center; justify-content: normal',
		'end'     => 'justify-items: end; justify-content: normal',
		'stretch' => 'justify-items: stretch; justify-content: normal',
		'between' => 'justify-items: stretch; justify-content: space-between',
		'around'  => 'justify-items: stretch; justify-content: space-around',
		'evenly'  => 'justify-items: stretch; justify-content: space-evenly',
	);

	$values   = array();
	$children = array();
	$items    = array();
	$changed  = false;
	$sized    = false;
	$block_set = false;
	// Gaps: the stylesheet sets the default (--fs-row-gap / --fs-column-gap on
	// .ux-container-content). Only a Row gap / Column gap typed for a Flex /
	// Grid screen is printed, and the default comes back on a larger screen
	// that leaves it empty (or switches to Block).
	$default_row_gap    = 'var(--fs-row-gap)';
	$default_column_gap = 'var(--fs-column-gap)';
	$gaps               = array();
	$previous_gap_row   = '';
	$previous_gap_col   = '';
	$previous_cols = 0;
	foreach ($layouts as $index => $layout) {
		// Nested containers are width: 100%: in a Flex row they share the line
		// instead (equal widths), elsewhere they get their full width back.
		$flex_row = $layout === 'flex' && in_array($directions[$index], array('row', 'row-reverse'), true);
		// Columns: N items per line, each N-th of the line minus its gap share.
		$cols = $flex_row && preg_match('/^\d+$/', (string) $flex_cols[$index]) ? max(0, min(12, (int) $flex_cols[$index])) : 0;
		$col_basis = $cols > 1 ? 'calc((100% - var(--ux-gap-column, 0px) * ' . ($cols - 1) . ') / ' . $cols . ')' : '100%';
		if ($cols) {
			// A child container's custom width still wins (--ux-item-basis).
			$children[$index] = 'width: auto; flex: 0 1 var(--ux-item-basis, ' . $col_basis . '); min-width: 0';
			$sized            = true;
		} elseif ($flex_row) {
			// A child with a custom width starts from it (--ux-item-basis).
			$children[$index] = 'width: auto; flex: 1 1 var(--ux-item-basis, 0%); min-width: 0';
			$sized            = true;
		} else {
			$children[$index] = $sized ? 'width: 100%; flex: 0 1 auto; min-width: auto' : null;
		}
		// Any other child element (Title, Text, Image...) takes one column too.
		if ($cols !== $previous_cols) {
			$items[$index] = $cols ? 'flex: 0 1 ' . $col_basis . '; min-width: 0' : 'flex: 0 1 auto; min-width: auto';
			$previous_cols = $cols;
		}

		// Row gap / Column gap only apply to Flex / Grid ('' = stylesheet default).
		$is_flex_grid = $layout === 'flex' || $layout === 'grid';
		$gap_row      = $is_flex_grid ? silver_builder_css_value($gap_rows[$index], 'px') : '';
		$gap_col      = $is_flex_grid ? silver_builder_css_value($gap_cols[$index], 'px') : '';
		$gap          = array();
		if ($gap_row !== $previous_gap_row) {
			$gap[] = 'row-gap: ' . ($gap_row !== '' ? $gap_row : $default_row_gap);
			$previous_gap_row = $gap_row;
		}
		if ($gap_col !== $previous_gap_col) {
			$column_gap = $gap_col !== '' ? $gap_col : $default_column_gap;
			$gap[] = 'column-gap: ' . $column_gap . '; --ux-gap-column: ' . $column_gap;
			$previous_gap_col = $gap_col;
		}
		if ($gap) {
			$gaps[$index] = implode('; ', $gap);
		}

		if (! $is_flex_grid) {
			// Block: the content is a flex column, Justify
			// places it vertically, Align items horizontally.
			$justify = isset($flex_justify[$justifies[$index]]) ? $flex_justify[$justifies[$index]] : 'flex-start';
			$align   = isset($align_map[$aligns[$index]]) ? $align_map[$aligns[$index]] : 'stretch';
			$place   = 'justify-content: ' . $justify . '; align-items: ' . $align;

			if ($changed) {
				// Block after a Flex / Grid screen: back to the default content box.
				$values[$index] = 'display: flex; flex-direction: column; flex-wrap: nowrap; ' . $place . '; justify-items: normal; grid-template-columns: none; grid-template-rows: none';
			} elseif ($block_set || 'flex-start' !== $justify || 'stretch' !== $align) {
				$values[$index] = $place;
				$block_set      = true;
			}
			continue;
		}
		$changed = true;

		$align = 'align-items: ' . (isset($align_map[$aligns[$index]]) ? $align_map[$aligns[$index]] : 'stretch');

		if ($layout === 'flex') {
			$direction = in_array($directions[$index], array('row', 'column', 'row-reverse', 'column-reverse'), true) ? $directions[$index] : 'row';
			$values[$index] = 'display: flex; flex-direction: ' . $direction
				. '; flex-wrap: ' . ($wraps[$index] === 'nowrap' ? 'nowrap' : 'wrap')
				. '; justify-content: ' . (isset($flex_justify[$justifies[$index]]) ? $flex_justify[$justifies[$index]] : 'flex-start')
				. '; justify-items: normal; ' . $align
				. '; grid-template-columns: none; grid-template-rows: none';
			continue;
		}

		$template_columns = silver_ux_container_grid_template($columns[$index], 'minmax(0, 1fr)');
		$template_rows    = silver_ux_container_grid_template($rows[$index], 'auto');
		$values[$index] = 'display: grid; grid-template-columns: ' . ($template_columns !== '' ? $template_columns : 'minmax(0, 1fr)')
			. '; grid-template-rows: ' . ($template_rows !== '' ? $template_rows : 'none')
			. '; ' . (isset($grid_justify[$justifies[$index]]) ? $grid_justify[$justifies[$index]] : $grid_justify['start'])
			. '; ' . $align;
	}

	$identity = static function ($declarations) {
		return $declarations;
	};

	$rules = silver_ux_container_child_span_rules($atts) + array(
		'layout' => array(
			'selector'  => '> .ux-container-content',
			'values'    => $values,
			'important' => false,
			'callback'  => $identity,
		),
		'layout|gap' => array(
			'selector'  => '> .ux-container-content',
			'values'    => $gaps,
			'important' => false,
			'callback'  => $identity,
		),
		'layout|items' => array(
			'selector'  => '> .ux-container-content > :not(style):not(script):not(link)',
			'values'    => $items,
			'important' => false,
			'callback'  => $identity,
		),
		'layout|children' => array(
			'selector'  => '> .ux-container-content > .ux-container',
			'values'    => $children,
			'important' => false,
			'callback'  => $identity,
		),
	);

	foreach (array('column' => 'column_divided', 'row' => 'row_divided') as $axis => $option) {
		$settings = silver_responsive_filled($atts, $option, 'false');
		$states   = array();
		$previous = false;
		foreach ($layouts as $index => $layout) {
			$enabled = ('flex' === $layout || 'grid' === $layout) && 'true' === $settings[$index];
			if ($enabled !== $previous) {
				$states[$index] = $enabled ? 'true' : 'false';
				$previous = $enabled;
			}
		}
		$rules[$option] = array(
			'selector'  => '> .ux-container-content',
			'values'    => $states,
			'important' => false,
			'map'       => array(
				'true'  => $axis . '-rule: 1px solid rgba(128, 128, 128, .3); ' . $axis . '-rule-visibility-items: between',
				'false' => $axis . '-rule: none',
			),
		);
	}

	// The ID overrides the default content layout in the stylesheet.
	return silver_responsive_style_tag($id, $atts, $rules);
}

add_shortcode('ux_container', 'silver_render_ux_container_shortcode');
add_shortcode('ux_container_inner', 'silver_render_ux_container_shortcode');
for ($ux_container_level = 1; $ux_container_level <= 9; $ux_container_level++) {
	add_shortcode('ux_container_inner_' . $ux_container_level, 'silver_render_ux_container_shortcode');
}
unset($ux_container_level);
