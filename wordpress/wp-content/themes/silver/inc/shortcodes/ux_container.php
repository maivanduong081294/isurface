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

/**
 * Old Align Vertical / Align Horizontal options (v_align / h_align, removed
 * from the builder) as the Justify / Align items options that replaced them,
 * for every screen that has no Justify / Align items value of its own.
 * v_align is kept: "top" still means a container as high as its content.
 *
 * Used by the shortcode and when UX Builder opens old content
 * (builder/core/server/filters/filters.php).
 *
 * @param array $atts Raw shortcode attributes / builder options.
 * @return array
 */
function silver_ux_container_migrate_align($atts)
{
	$atts = (array) $atts;
	$maps = array(
		'v_align' => array('justify', array('top' => 'start', 'equal' => 'start', 'middle' => 'center', 'bottom' => 'end')),
		'h_align' => array('align', array('left' => 'stretch', 'center' => 'center', 'right' => 'end')),
	);

	foreach ($maps as $old => $map) {
		list($new, $values) = $map;
		foreach (array('', '__md', '__ml', '__lg') as $suffix) {
			if (! isset($atts[$old . $suffix]) || isset($atts[$new . $suffix]) && $atts[$new . $suffix] !== '') continue;
			$value = $atts[$old . $suffix];
			if (isset($values[$value])) $atts[$new . $suffix] = $values[$value];
		}
	}

	return $atts;
}

function silver_render_ux_container_shortcode($atts, $content = null, $tag = 'ux_container')
{
	$atts     = silver_ux_container_migrate_align($atts);
	$raw_atts = $atts;
	$atts = ux_builder_shortcode_atts(array(
		'_id' => '',
		'class' => '',
		'visibility' => '',
		'width' => 'container',
		'custom_width' => '',
		'custom_width_align' => 'center',
		// Must match the builder defaults (default values are not saved).
		// v_align: no builder option any more, only "top" (height of the
		// content) of old content is read, see silver_ux_container_migrate_align().
		'v_align' => 'equal',
		// Layout of the content (silver_ux_container_layout_style()).
		'layout' => 'block',
		'grid_columns' => '',
		'grid_rows' => '',
		'direction' => 'row',
		'wrap' => 'wrap',
		'justify' => 'stretch',
		'align' => 'stretch',
		'gap_row' => '',
		'gap_column' => '',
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
		// Link (commons/links.php): "link" is resolved by ux_builder_shortcode_atts().
		'link' => '',
		'link_label' => '',
		'target' => '',
		'rel' => '',
	), $atts, $tag);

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
	// Alignment: flex column when any screen is aligned. The height (as high
	// as the parent unless old content set v_align "top") is a class for the
	// mobile value, larger screens in silver_ux_container_responsive_style();
	// Justify / Align items in silver_ux_container_layout_style().
	if (silver_ux_container_is_aligned($atts)) {
		$classes[] = 'ux-container-aligned';
	}
	if ('top' !== $atts['v_align']) {
		$classes[] = 'ux-container-v-equal';
	}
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
	$link_label = trim(wp_strip_all_tags((string) $atts['link_label']));
	if ($link && '' === $link_label) {
		$link_data = silver_get_link_data($raw_atts);

		switch ($link_data['object_type']) {
			case 'post_type':
				$link_label = get_the_title($link_data['object_id']);
				break;
			case 'taxonomy':
				$term       = get_term($link_data['object_id'], $link_data['object_name']);
				$link_label = ($term && ! is_wp_error($term)) ? $term->name : '';
				break;
			case 'post_type_archive':
				$post_type  = get_post_type_object($link_data['object_name']);
				$link_label = $post_type ? $post_type->labels->name : '';
				break;
		}

		$link_label = trim(wp_strip_all_tags((string) $link_label));
	}

	ob_start();
?>
	<div id="<?php echo esc_attr($id); ?>" class="<?php echo esc_attr(implode(' ', array_filter($classes))); ?>"<?php echo $link ? ' style="position:relative"' : ''; ?>>
		<?php if ($link) : ?>
			<?php // Stretched link: phủ toàn bộ container, tránh lồng thẻ <a> trong <a>. ?>
			<a class="ux-container-link" href="<?php echo esc_url($link); ?>"<?php echo $atts['target'] ? ' target="' . esc_attr($atts['target']) . '"' : ''; ?><?php echo $rel ? ' rel="' . esc_attr($rel) . '"' : ''; ?><?php echo $link_label ? ' aria-label="' . esc_attr($link_label) . '"' : ''; ?> style="position:absolute;top:0;right:0;bottom:0;left:0;z-index:2"></a>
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
		<?php // Render alignment before any explicit Margin setting. ?>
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
	</div>
<?php
	return ob_get_clean();
}

/**
 * Whether the content is a flex column (.ux-container-aligned) on any screen:
 * the container fills its parent's height, a Justify / Align items value is
 * set, or the Display is Flex / Grid. Otherwise the content is a plain block.
 *
 * @param array $atts
 * @return bool
 */
function silver_ux_container_is_aligned($atts)
{
	foreach (silver_responsive_filled($atts, 'v_align', 'equal') as $value) {
		if ('top' !== $value) return true;
	}
	foreach (silver_responsive_filled($atts, 'justify', 'stretch') as $value) {
		if (! in_array($value, array('stretch', 'start'), true)) return true;
	}
	foreach (silver_responsive_filled($atts, 'align', 'stretch') as $value) {
		if ('stretch' !== $value) return true;
	}
	foreach (silver_responsive_filled($atts, 'layout', 'block') as $value) {
		if ('block' !== $value) return true;
	}
	return false;
}

/**
 * Responsive width, container alignment and height.
 *
 * Mirrors the classes used for the base value: container / ux-container-full
 * and ux-container-v-equal (assets/css/silver.css). The height only changes
 * the --ux-height variable, so `display` (and the visibility classes) are
 * never touched.
 *
 * @param string $id
 * @param array  $atts
 * @return string
 */
function silver_ux_container_responsive_style($id, $atts)
{
	$rules = array();

	// Width + Custom width, combined per breakpoint. The base value is the
	// class (container / ux-container-full) unless it is Custom, whose max
	// width only exists here.
	$widths = silver_responsive_filled($atts, 'width', 'container');
	if ('custom' === $widths[0] || silver_responsive_any_overrides($atts, array('width', 'custom_width'))) {
		$custom_widths = silver_responsive_filled($atts, 'custom_width', '');
		$side          = 'padding-left: var(--fs-container-padding); padding-right: var(--fs-container-padding)';
		$values        = array();

		foreach ($widths as $index => $width) {
			$custom = 'custom' === $width ? silver_builder_css_value($custom_widths[$index], 'px') : '';
			if ('full-width' === $width) {
				$values[$index] = 'max-width: none; padding-left: 0; padding-right: 0';
			} elseif ('' !== $custom) {
				$values[$index] = 'max-width: ' . $custom . '; ' . $side;
			} else {
				// Container, or Custom without a width.
				$values[$index] = 'max-width: ' . silver_responsive_container_width() . '; ' . $side;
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

	// No !important: the ID already beats the ux-container-v-equal class.
	$rules['v_align'] = array(
		'selector'       => '',
		'only_overrides' => true,
		'default'        => 'equal',
		'important'      => false,
		'map'            => array(
			'top'    => '--ux-height: auto',
			'equal'  => '--ux-height: 100%',
			'middle' => '--ux-height: 100%',
			'bottom' => '--ux-height: 100%',
		),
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
				return $css !== '' ? 'flex: 0 0 ' . $css . '; min-width: 0' : '';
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
	$justifies  = silver_responsive_filled($atts, 'justify', 'stretch');
	$aligns     = silver_responsive_filled($atts, 'align', 'stretch');
	$gap_rows   = silver_responsive_filled($atts, 'gap_row', '');
	$gap_cols   = silver_responsive_filled($atts, 'gap_column', '');
	$aligned    = silver_ux_container_is_aligned($atts);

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
	$changed  = false;
	$sized    = false;
	$block_set = false;
	foreach ($layouts as $index => $layout) {
		// Nested containers are width: 100%: in a Flex row they share the line
		// instead (equal widths), elsewhere they get their full width back.
		$flex_row = $layout === 'flex' && in_array($directions[$index], array('row', 'row-reverse'), true);
		if ($flex_row) {
			$children[$index] = 'width: auto; flex: 1 1 0%; min-width: 0';
			$sized            = true;
		} else {
			$children[$index] = $sized ? 'width: 100%; flex: 0 1 auto; min-width: auto' : null;
		}

		if ($layout !== 'flex' && $layout !== 'grid') {
			// Block: the content is a column (.ux-container-aligned), Justify
			// places it vertically, Align items horizontally.
			$justify = isset($flex_justify[$justifies[$index]]) ? $flex_justify[$justifies[$index]] : 'flex-start';
			$align   = isset($align_map[$aligns[$index]]) ? $align_map[$aligns[$index]] : 'stretch';
			$place   = 'justify-content: ' . $justify . '; align-items: ' . $align;

			if ($changed) {
				// Block after a Flex / Grid screen: back to the default content box.
				$values[$index] = $aligned
					? 'display: flex; flex-direction: column; flex-wrap: nowrap; ' . $place . '; justify-items: normal; gap: normal; grid-template-columns: none; grid-template-rows: none'
					: 'display: flow-root; gap: normal; grid-template-columns: none; grid-template-rows: none';
			} elseif ($block_set || 'flex-start' !== $justify || 'stretch' !== $align) {
				// The class defaults (top, stretch) need no CSS until a screen differs.
				$values[$index] = $place;
				$block_set      = true;
			} else {
				$values[$index] = null;
			}
			continue;
		}
		$changed = true;

		$gap_row = silver_builder_css_value($gap_rows[$index], 'px');
		$gap_col = silver_builder_css_value($gap_cols[$index], 'px');
		$gap     = 'row-gap: ' . ($gap_row !== '' ? $gap_row : 'var(--row-gap, var(--fs-row-gap))')
			. '; column-gap: ' . ($gap_col !== '' ? $gap_col : 'var(--column-gap, var(--fs-column-gap))');
		$align   = 'align-items: ' . (isset($align_map[$aligns[$index]]) ? $align_map[$aligns[$index]] : 'stretch');

		if ($layout === 'flex') {
			$direction = in_array($directions[$index], array('row', 'column', 'row-reverse', 'column-reverse'), true) ? $directions[$index] : 'row';
			$values[$index] = 'display: flex; flex-direction: ' . $direction
				. '; flex-wrap: ' . ($wraps[$index] === 'nowrap' ? 'nowrap' : 'wrap')
				. '; justify-content: ' . (isset($flex_justify[$justifies[$index]]) ? $flex_justify[$justifies[$index]] : 'flex-start')
				. '; justify-items: normal; ' . $align . '; ' . $gap
				. '; grid-template-columns: none; grid-template-rows: none';
			continue;
		}

		$template_columns = silver_ux_container_grid_template($columns[$index], 'minmax(0, 1fr)');
		$template_rows    = silver_ux_container_grid_template($rows[$index], 'auto');
		$values[$index] = 'display: grid; grid-template-columns: ' . ($template_columns !== '' ? $template_columns : 'minmax(0, 1fr)')
			. '; grid-template-rows: ' . ($template_rows !== '' ? $template_rows : 'none')
			. '; ' . (isset($grid_justify[$justifies[$index]]) ? $grid_justify[$justifies[$index]] : $grid_justify['start'])
			. '; ' . $align . '; ' . $gap;
	}

	$identity = static function ($declarations) {
		return $declarations;
	};

	// No !important: the ID beats .ux-container-aligned > .ux-container-content.
	return silver_responsive_style_tag($id, $atts, silver_ux_container_child_span_rules($atts) + array(
		'layout' => array(
			'selector'  => '> .ux-container-content',
			'values'    => $values,
			'important' => false,
			'callback'  => $identity,
		),
		'layout|children' => array(
			'selector'  => '> .ux-container-content > .ux-container',
			'values'    => $children,
			'important' => false,
			'callback'  => $identity,
		),
	));
}

add_shortcode('ux_container', 'silver_render_ux_container_shortcode');
add_shortcode('ux_container_inner', 'silver_render_ux_container_shortcode');
for ($ux_container_level = 1; $ux_container_level <= 9; $ux_container_level++) {
	add_shortcode('ux_container_inner_' . $ux_container_level, 'silver_render_ux_container_shortcode');
}
unset($ux_container_level);
