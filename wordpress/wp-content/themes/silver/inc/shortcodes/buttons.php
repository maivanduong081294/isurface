<?php

/**
 * [button]
 */
function button_shortcode($atts, $content = null)
{
	extract(ux_builder_shortcode_atts(array(
		'_id'        => '',
		'as'          => '', // Internal use only.
		'text'        => '',
		'style'       => '',
		'color'       => 'default', // Style > Default Button; the primary color until that is set.
		'size'        => '',
		'animate'     => '',
		'link'        => '',
		'link_label'  => '',
		'target'      => '_self',
		'rel'         => '',
		'border'      => '',
		'expand'      => '',
		'tooltip'     => '',
		'padding'     => '',
		'radius'      => '',
		'letter_case' => '',
		'mobile_icon' => '',
		'icon'        => '',
		'icon_pos'    => '',
		'icon_reveal' => '',
		'icon_size'   => '',
		'text_align'  => 'inherit',
		'depth'       => '',
		'depth_hover' => '',
		'class'       => '',
		'visibility'  => '',
		'id'          => '',
		'block'       => '',
	), $atts));

	// Old button Fallback.
	if (strpos($style, 'primary') !== false) {
		$color = 'primary';
	} elseif (strpos($style, 'secondary') !== false) {
		$color = 'secondary';
	} elseif (strpos($style, 'white') !== false) {
		$color = 'white';
	} elseif (strpos($style, 'success') !== false) {
		$color = 'success';
	} elseif (strpos($style, 'alert') !== false) {
		$color = 'alert';
	}

	if (strpos($style, 'alt-button') !== false) {
		$style = 'outline';
	}

	$attributes = array();
	$icon_left  = $icon && $icon_pos == 'left' ? get_silver_icon($icon) : '';
	$icon_right = $icon && $icon_pos !== 'left' ? get_silver_icon($icon) : '';

	if ($as === 'button') {
		$link               = null;
		$target             = null;
		$rel                = null;
		$attributes['type'] = 'button';
	} else {
		$as = 'a';
	}

	// Add Button Classes.
	$classes   = array();
	$classes[] = 'button';

	if ($color) {
		$classes[] = $color;
	}
	if ($style) {
		$classes[] = 'is-' . $style;
	}
	if ($size) {
		$classes[] = 'is-' . $size;
	}
	if ($depth) {
		$classes[] = 'box-shadow-' . $depth;
	}
	if ($depth_hover) {
		$classes[] = 'box-shadow-' . $depth_hover . '-hover';
	}
	if ($letter_case) {
		$classes[] = $letter_case;
	}
	if ($icon && $icon_reveal) {
		$classes[] = 'reveal-icon';
	}
	if ($expand) {
		$classes[] = 'expand';
	}
	// Visibility goes on the outer .silver-button-wrapper (template), not on
	// the button: a hidden button must not leave an empty wrapper behind
	// (it still takes a slot / gap in a Stack or a flex row).
	if ($visibility) {
		$class = trim($class . ' ' . $visibility);
	}
	if ($animate) {
		$attributes['data-animate'] = esc_attr($animate);
	}
	if ($rel) {
		$attributes['rel'][] = esc_attr($rel);
	}
	if ($link) {
		// Smart links.
		$link               = silver_smart_links($link);
		$attributes['href'] = esc_url($link);
		if ($target) {
			$attributes['target'] = esc_attr($target);
		}
		$link_label = trim(wp_strip_all_tags($link_label));
		if ($link_label) {
			$attributes['aria-label'] = esc_attr($link_label);
		}
	}
	if ($tooltip) {
		$classes[]           = 'has-tooltip';
		$attributes['title'] = esc_attr($tooltip);
	}
	$styles = get_shortcode_inline_css(array(
		array(
			'unit'      => 'px',
			'attribute' => 'border-radius',
			'value'     => is_numeric($radius) ? intval($radius) : '', // Khung: 4 corners print in silver_frame_tag().
		),
		array(
			'unit'      => 'px',
			'attribute' => 'border-width',
			'value'     => intval($border),
		),
		array(
			'attribute' => 'padding',
			'value'     => $padding,
		),
	));

	$attributes['class'] = esc_attr(implode(' ', $classes));
	$attributes          = silver_html_atts($attributes);

	// Icon size (Icon > Font size), per screen. Nothing when empty.
	$icon_style = '';
	if ($icon && is_array($atts) && preg_grep('/^icon_size(__(?:sm|md|ml|lg))?$/', array_keys(array_filter($atts, 'strlen')))) {
		if (! $_id) {
			$_id = 'button-' . wp_rand();
		}
		$icon_style = silver_responsive_style_tag($_id, $atts + array('icon_size' => ''), array(
			'icon_size' => array(
				'selector'  => '> .button > i',
				'important' => false,
				'callback'  => static function ($value) {
					$css = silver_builder_css_value($value, 'px');
					return $css !== '' ? 'font-size: ' . $css : '';
				},
			),
		));
	}

	// Text align, per screen. Inherit is the default: no CSS until a screen
	// sets one. The wrapper then takes the whole line (a block) and places the
	// button in it; the text of an expanded button follows. A larger screen
	// back to Inherit: inline again (block when expanded), centered text.
	$align_style = '';
	if (is_array($atts) && preg_grep('/^text_align(__(?:sm|md|ml|lg))?$/', array_keys(array_filter($atts, 'strlen')))) {
		$align_values   = array();
		$previous_align = 'inherit';
		foreach (silver_responsive_filled($atts, 'text_align', 'inherit') as $index => $align) {
			if (! in_array($align, array('inherit', 'left', 'center', 'right'), true)) $align = 'inherit';
			if ($align !== $previous_align) {
				$align_values[$index] = $align;
				$previous_align       = $align;
			}
		}
		if ($align_values) {
			if (! $_id) {
				$_id = 'button-' . wp_rand();
			}
			$align_style = silver_responsive_style_tag($_id, $atts, array(
				'text_align'        => array(
					'selector'  => '',
					'values'    => $align_values,
					'important' => false,
					'map'       => array(
						'inherit' => 'display: ' . ($expand ? 'block' : 'inline-block') . '; text-align: inherit',
						'left'    => 'display: block; text-align: left',
						'center'  => 'display: block; text-align: center',
						'right'   => 'display: block; text-align: right',
					),
				),
				'text_align_button' => array(
					'option'    => 'text_align',
					'selector'  => '> .button',
					'values'    => $align_values,
					'important' => false,
					'map'       => array(
						'inherit' => 'text-align: center',
						'left'    => 'text-align: left',
						'center'  => 'text-align: center',
						'right'   => 'text-align: right',
					),
				),
			));
		}
	}

	// Template is located in template-parts/shortcodes.
	// Box Shadow on the button (inside .silver-button-wrapper, which has the ID).
	$shadow_style = '';
	if (silver_builder_has_box_shadow($atts)) {
		if (! $_id) {
			$_id = 'button-' . wp_rand();
		}
		$shadow_style = silver_builder_box_shadow_style($_id, $atts, '> .button');
	}

	return silver_template('shortcodes/button', get_defined_vars()) . $icon_style . $align_style . $shadow_style;
}

add_shortcode('button', 'button_shortcode');

/**
 * [facebook_login_button]
 */
function facebook_login_shortcode($atts, $content = null)
{
	extract(ux_builder_shortcode_atts(array(
		'text' => 'Login / Register with Facebook',
		'size' => 'medium',
	), $atts));
	ob_start();

	$facebook_url = add_query_arg(array('loginSocial' => 'facebook'), wp_login_url());
?>
	<a href="<?php echo esc_url($facebook_url); ?>" class="button <?php echo esc_attr($size); ?> facebook-button" data-plugin="nsl" data-action="connect" data-redirect="current" data-provider="facebook" data-popupwidth="475" data-popupheight="175">
		<?php echo get_silver_icon('icon-facebook'); ?>
		<?php echo wp_kses_post($text); ?>
	</a>
<?php
	$content = ob_get_contents();
	ob_end_clean();

	return $content;
}

add_shortcode('facebook_login_button', 'facebook_login_shortcode');


/**
 * Phone button
 */
function ux_phone($atts, $content = null)
{
	$atts = ux_builder_shortcode_atts(array(
		'number'  => '+000 000 000',
		'tooltip' => '',
		'border'  => '2px',
	), $atts);

	ob_start();

	echo '<div class="header-button">';
	echo silver_apply_shortcode('button', array(
		'style'    => 'outline',
		'class'    => 'circle',
		'icon'     => 'icon-phone',
		'icon_pos' => 'left',
		'text'     => $atts['number'],
		'link'     => 'tel:' . $atts['number'],
		'tooltip'  => $atts['tooltip'],
		'border'   => $atts['border'],
	));
	echo '</div>';

	return ob_get_clean();
}

add_shortcode('phone', 'ux_phone');


/**
 * Header button
 */
function ux_header_button($atts, $content = null)
{
	$atts = ux_builder_shortcode_atts(array(
		'text'    => 'Order Now',
		'link'    => '',
		'tooltip' => '',
		'border'  => '2px',
		'target'  => '_self',

	), $atts);

	ob_start();

	echo '<div class="header-button">';
	echo silver_apply_shortcode('button', array(
		'style'   => 'outline',
		'class'   => 'circle',
		'text'    => $atts['text'],
		'link'    => $atts['link'],
		'target'  => $atts['target'],
		'tooltip' => $atts['tooltip'],
		'border'  => $atts['border'],
	));
	echo '</div>';

	return ob_get_clean();
}

add_shortcode('header_button', 'ux_header_button');


function ux_video_button($atts, $content = null)
{
	extract(ux_builder_shortcode_atts(array(
		'video' => 'https://www.youtube.com/watch?v=f3Hh_qSkpaA',
		'size'  => '',
	), $atts));

	$wrapper_atts = array(
		'class' => 'video-button-wrapper',
	);

	if ($size) {
		$wrapper_atts['style'] = 'font-size:' . esc_attr($size) . '%';
	}

	$link_atts = array(
		'href'       => esc_url($video),
		'class'      => 'button open-video icon circle is-outline is-xlarge',
		'role'       => 'button',
		'aria-label' => esc_attr__('Open video in lightbox', 'silver'),
	);

	return sprintf(
		'<div %s><a %s>%s</a></div>',
		silver_html_atts($wrapper_atts),
		silver_html_atts($link_atts),
		get_silver_icon('icon-play', '1.5em')
	);
}

add_shortcode('video_button', 'ux_video_button');
