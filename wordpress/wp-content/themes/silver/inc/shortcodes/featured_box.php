<?php
// [featured_box]
function featured_box($atts, $content = null)
{
	extract(
		ux_builder_shortcode_atts(array(
			'_id'        => '',
			'title'       => '',
			'title_small' => '',
			'title_color'       => '',
			'title_small_color' => '',
			'font_size'   => '',
			'class'				=> '',
			'visibility'	=> '',
			'icon_type'   => 'image',
			'img'         => '',
			'icon'        => '',
			'inline_svg'  => 'true',
			'img_width'   => '60',
			'pos'         => 'top',
			'box_align'   => '',
			'link'        => '',
			'target'      => '_self',
			'rel'         => '',
			'tooltip'     => '',
			'margin'      => '',
			'icon_border' => '',
			'icon_color'  => '',
			'icon_bg'      => '',
			'icon_padding' => '',
			'icon_gap'     => '',
			'icon_radius'  => '',
			'icon_ratio'   => '',
			'text_gap'     => '',
			'title_tag'       => 'div',
			'title_small_tag' => 'div',
		), $atts)
	);

	if ($visibility == 'hidden') return;

	// Box (.icon-box): background, padding, border and rounded corners, per screen.
	// Only the options that are set print CSS; border style and color only
	// with a width (the color falls back to the stylesheet's).
	$box_style = '';
	$box_atts  = is_array($atts) ? array_filter($atts, 'strlen') : array();
	$box_set   = static function ($name) use ($box_atts) {
		return (bool) preg_grep('/^' . $name . '(__(?:sm|md|ml|lg))?$/', array_keys($box_atts));
	};
	// The slider default (0) prints nothing.
	foreach (preg_grep('/^box_radius(__(?:sm|md|ml|lg))?$/', array_keys($box_atts)) as $key) {
		if ('box_radius' === $key && '0' === (string) $box_atts[$key]) unset($box_atts[$key]);
	}
	if ($box_set('box_bg') || $box_set('box_padding') || $box_set('box_border') || $box_set('box_radius')) {
		if (! $_id) {
			$_id = 'featured-box-' . wp_rand();
		}
		$box_rules = array(
			'box_bg'      => array('selector' => '', 'property' => 'background-color'),
			'box_padding' => array('selector' => '', 'property' => 'padding'),
			'box_radius' => array('selector' => '', 'property' => 'border-radius', 'unit' => 'px', 'css_value' => true),
		);
		if ($box_set('box_border')) {
			$box_rules += array(
				'box_border'       => array('selector' => '', 'property' => 'border-width'),
				'box_border_style' => array('selector' => '', 'property' => 'border-style'),
				'box_border_color' => array('selector' => '', 'property' => 'border-color'),
			);
			// Solid is the option default, which UX Builder does not save.
			if (empty($box_atts['box_border_style'])) $box_atts['box_border_style'] = 'solid';
			foreach (preg_grep('/^box_border_style(__(?:sm|md|ml|lg))?$/', array_keys($box_atts)) as $key) {
				if (! in_array($box_atts[$key], array('solid', 'dashed', 'dotted', 'double'), true)) unset($box_atts[$key]);
			}
		}
		// The style helper skips a rule without its base key (a value set
		// only for a larger screen).
		// A border set only for a larger screen: width 0 below it, else the solid style would draw a medium (3px) border there.
		if (isset($box_rules['box_border']) && ! isset($box_atts['box_border'])) $box_atts['box_border'] = '0';
		$box_atts += array_fill_keys(array_keys($box_rules), '');
		$box_style = ux_builder_element_style_tag($_id, $box_rules, $box_atts);
	}

	$classes     = array('featured-box');
	$classes_img = array('icon-box-img');

	if ($class) $classes[] = $class;
	if ($visibility) $classes[] = $visibility;
	if ($link) $classes[] = 'featured-box-has-link';

	$classes[] = 'icon-box-' . $pos;
	if ($pos == 'left-center') $classes[] = 'icon-box-left';
	if ($pos == 'right-center') $classes[] = 'icon-box-right';

	if ($tooltip) $classes[] = 'tooltip';
	if ($pos == 'center') $classes[] = 'text-center';
	if ($pos == 'left' || $pos == 'left-center' || $pos == 'top') $classes[] = 'text-left';
	if ($pos == 'right' || $pos == 'right-center') $classes[] = 'text-right';
	if ($font_size) $classes[] = 'is-' . $font_size;
	$img_width_value = intval($img_width);
	if ($img_width) $img_width = 'width: ' . intval($img_width) . 'px';
	if ($icon_border) $classes_img[] = 'has-icon-bg';

	// Icon Background / Icon Border Radius / Icon Padding / Icon Ratio: on
	// the icon box (.icon-box-img, silver.css). Icon Width stays the size of
	// the box, padding included.
	$icon_padding_value = max(0, intval($icon_padding));
	$img_styles         = array();
	if ($img_width) $img_styles[] = $img_width;
	if ($icon_bg) {
		$classes_img[] = 'has-icon-box-bg';
		$img_styles[]  = 'background-color: ' . $icon_bg;
	}
	if ('' !== (string) $icon_radius && intval($icon_radius) > 0) {
		$classes_img[] = 'has-icon-radius';
		$img_styles[]  = 'border-radius: ' . intval($icon_radius) . 'px';
	}
	if ($icon_padding_value) $img_styles[] = 'padding: ' . $icon_padding_value . 'px';
	$icon_ratios = array(
		'1-1'  => '1 / 1',
		'4-3'  => '4 / 3',
		'3-2'  => '3 / 2',
		'16-9' => '16 / 9',
		'3-4'  => '3 / 4',
		'2-3'  => '2 / 3',
	);
	if (isset($icon_ratios[$icon_ratio]) && ! $icon_border) {
		$classes_img[] = 'has-icon-ratio';
		$img_styles[]  = 'aspect-ratio: ' . $icon_ratios[$icon_ratio];
	}

	// Font icon (Font Awesome) instead of an image. Its size: the box minus
	// the padding (half of it inside the bordered circle).
	$use_icon  = ('icon' === $icon_type && $icon);
	$icon_size = null;
	if ($use_icon) {
		$classes_img[] = 'has-font-icon';
		$icon_inner    = max(1, $img_width_value - 2 * $icon_padding_value);
		$icon_size     = $img_width_value ? round($icon_inner * ($icon_border ? 0.5 : 1)) . 'px' : null;
	}

	// Title Tag / Title Small Tag: any other value falls back to div.
	$allowed_tags    = array('div', 'p', 'span', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6');
	$title_tag       = in_array($title_tag, $allowed_tags, true) ? $title_tag : 'div';
	$title_small_tag = in_array($title_small_tag, $allowed_tags, true) ? $title_small_tag : 'div';

	// Text Gap: flex gap between the elements of the text (silver.css).
	$text_styles = array();
	if ('' !== (string) $text_gap) {
		$text_styles[] = '--icon-box-text-gap: ' . max(0, intval($text_gap)) . 'px';
	}
	// Icon Gap: flex gap between the icon and the text (.icon-box is a flex
	// box, a column or a row by Icon Position), 1em when not set.
	$icon_gap = silver_builder_css_value($icon_gap, 'px');

	$css_args_out = array(
		'margin' => array(
			'attribute' => 'margin',
			'value'     => $margin,
		),
		'icon_gap' => array(
			'attribute' => '--icon-box-gap',
			'value'     => $icon_gap,
		),
	);
	if ('center' === $box_align) {
		$css_args_out += array(
			'width'        => array('attribute' => 'width', 'value' => 'fit-content'),
			'max_width'    => array('attribute' => 'max-width', 'value' => '100%'),
			'justify_self' => array('attribute' => 'justify-self', 'value' => 'center'),
			'margin_inline' => array('attribute' => 'margin-inline', 'value' => 'auto'),
		);
	}
	// Stretched link (like ux_container): it covers the box instead of
	// wrapping it, so links inside the content are never nested in it.
	if ($link) {
		$css_args_out['link_position'] = array('attribute' => 'position', 'value' => 'relative');
	}

	$css_args = array(
		'icon_border' => array(
			'attribute' => 'border-width',
			'unit'      => 'px',
			'value'     => $icon_border,
		),
		'icon_color'  => array(
			'attribute' => 'color',
			'value'     => $icon_color,
		),
	);

	$classes     = implode(' ', $classes);
	$classes_img = implode(' ', $classes_img);
	$link_atts   = array(
		'target' => $target,
		'rel'    => array($rel),
	);
	// The link has no text of its own: Label, else the linked item's name, else the box title.
	$link_label = $link ? silver_get_link_label($atts, true) : '';
	if ($link && '' === $link_label) {
		$link_label = trim(wp_strip_all_tags($title));
	}

	ob_start();
?>

	<div<?php if ($_id) : ?> id="<?php echo esc_attr($_id); ?>" <?php endif; ?> class="icon-box <?php echo esc_attr($classes); ?>" <?php if ($tooltip)
																																				echo 'title="' . esc_attr($tooltip) . '"' ?> <?php echo get_shortcode_inline_css($css_args_out); ?>>
		<?php if ($link) : ?>
			<a class="featured-box-link" href="<?php echo esc_url($link); ?>" <?php echo silver_parse_target_rel($link_atts); ?><?php echo $link_label ? ' aria-label="' . esc_attr($link_label) . '"' : ''; ?> style="position:absolute;top:0;right:0;bottom:0;left:0;z-index:2"></a>
		<?php endif; ?>
		<?php if ($img || $use_icon) { ?>
			<div class="<?php echo esc_attr($classes_img); ?>" style="<?php echo esc_attr(implode('; ', $img_styles)); ?>">
				<div class="icon">
					<div class="icon-inner" <?php echo get_shortcode_inline_css($css_args); ?>>
						<?php if ($use_icon) : ?>
							<?php echo get_silver_icon($icon, $icon_size); ?>
						<?php else : ?>
							<?php echo silver_get_image($img, $size = 'medium', $alt = $title, $inline_svg); ?>
						<?php endif; ?>
					</div>
				</div>
			</div>
		<?php } ?>
		<div class="icon-box-text last-reset" <?php if ($text_styles) : ?> style="<?php echo esc_attr(implode('; ', $text_styles)); ?>" <?php endif; ?>>
			<?php if ($title) : ?>
				<<?php echo $title_tag; ?> class="icon-box-title heading-font" <?php if ($title_color) : ?> style="color:<?php echo esc_attr(silver_css_var_value($title_color)); ?>;" <?php endif; ?>><?php echo wp_kses_post($title); ?></<?php echo $title_tag; ?>>
			<?php endif; ?>
			<?php if ($title_small) : ?>
				<<?php echo $title_small_tag; ?> class="icon-box-title-small" <?php if ($title_small_color) : ?> style="color:<?php echo esc_attr(silver_css_var_value($title_small_color)); ?>;" <?php endif; ?>><?php echo wp_kses_post($title_small); ?></<?php echo $title_small_tag; ?>>
			<?php endif; ?>
			<?php echo do_shortcode($content); ?>
		</div>
		<?php echo $box_style; // phpcs:ignore WordPress.Security.EscapeOutput ?>
		</div>

	<?php
	$content = ob_get_contents();
	ob_end_clean();

	return $content;
}

add_shortcode('featured_box', 'featured_box');
