<?php

/**
 * Chữ viết tắt tên tác giả, thay cho ảnh khi hồ sơ chưa có ảnh. Là SVG nên chữ
 * to nhỏ theo khung.
 *
 * @param int  $author_id User ID.
 * @param bool $cover     Khung có chiều cao (tỉ lệ) riêng: phủ kín khung.
 * @return string
 */
function silver_image_author_initials($author_id, $cover)
{
	return sprintf(
		'<svg role="img" aria-label="%s" viewBox="0 0 100 100" style="display:block;width:100%%;height:%s;background-color:color-mix(in srgb, var(--fs-color-primary) 10%%, #fff)"><text x="50" y="50" dy=".35em" text-anchor="middle" font-size="34" font-weight="700" fill="var(--fs-color-primary)">%s</text></svg>',
		esc_attr(get_the_author_meta('display_name', $author_id)),
		$cover ? '100%;position:absolute;inset:0' : 'auto',
		esc_html(silver_author_initials($author_id))
	);
}

function ux_image($atts, $content = null)
{
	extract(ux_builder_shortcode_atts(array(
		'_id'                 => 'image_' . rand(),
		'class'               => '',
		'visibility'          => '',
		'image_source'        => '', // '' = thư viện | author = ảnh trong hồ sơ tác giả.
		'author'              => 'current',
		'image_id'            => '',
		'org_img'             => '',
		'caption'             => '',
		'animate'             => '',
		'animate_delay'       => '',
		'lightbox'            => '',
		'lightbox_image_size' => 'large',
		'lightbox_caption'    => '',
		'image_title'         => '',
		'height'              => '',
		'image_overlay'       => '',
		'image_hover'         => '',
		'image_hover_alt'     => '',
		'image_size'          => 'large',
		'icon'                => '',
		'width'               => '',
		'margin'              => '',
		'position_x'          => '',
		'position_x__sm'      => '',
		'position_x__md'      => '',
		'position_y'          => '',
		'position_y__sm'      => '',
		'position_y__md'      => '',
		'depth'               => '',
		'parallax'            => '',
		'depth_hover'         => '',
		'link'                => '',
		'link_label'          => '',
		'target'              => '_self',
		'rel'                 => '',
	) + silver_builder_box_shadow_atts(), $atts));

	$author_id = 'author' === $image_source ? silver_ux_author_id($author) : 0;
	if ('author' === $image_source) {
		// Tác giả đã xóa, hoặc "đang xem" ở trang không có tác giả.
		if (! $author_id || ! get_userdata($author_id)) {
			return silver_post_item_is_builder() ? '<div class="uxb-no-content uxb-image">Ảnh tác giả</div>' : '';
		}
		$photo    = (int) get_user_meta($author_id, SILVER_AUTHOR_PHOTO, true);
		$image_id = $photo && wp_attachment_is_image($photo) ? $photo : 0;
		$org_img  = '';
		if (! $image_id) $lightbox = '';
	} elseif (empty($image_id)) {
		return '<div class="uxb-no-content uxb-image">Upload Image...</div>';
	}

	// Ensure key existence when builder setting is
	// not touched, to extract responsive widths.
	if (! array_key_exists('width', $atts)) {
		$atts['width'] = '100';
	}

	$classes = array();
	if ($class) $classes[] = $class;
	if ($visibility) $classes[] = $visibility;

	$classes_inner = array('img-inner');
	$image_meta    = $image_id ? wp_prepare_attachment_for_js($image_id) : null;
	$image_title   = filter_var($image_title, FILTER_VALIDATE_BOOLEAN);
	$link_atts     = array(
		'target' => $target,
		'rel'    => array($rel),
	);

	if (is_numeric($image_id)) {
		if (! $org_img) {
			$org_img = wp_get_attachment_image_src($image_id, $lightbox_image_size);
			$org_img = $org_img ? $org_img[0] : '';
		}
		if ($caption && $caption == 'true') {
			$caption = is_array($image_meta) ? $image_meta['caption'] : '';
		}
	} else {
		if (! $org_img) {
			$org_img = $image_id;
		}
	}

	// If caption is enabled.
	$link_start = '';
	$link_end   = '';
	$link_class = '';

	if ($link) {
		if (strpos($link, 'watch?v=') !== false) {
			$icon       = 'icon-play';
			$link_class = 'open-video';
			if (! $image_overlay) {
				$image_overlay = 'rgba(0,0,0,.2)';
			}
		}
		$link_start = '<a class="' . esc_attr($link_class) . '" href="' . esc_url($link) . '"' . silver_parse_target_rel($link_atts) . silver_link_label_attr($link_label) . '>';
		$link_end   = '</a>';
	} elseif ($lightbox) {
		$title      = $lightbox_caption ? $image_meta['caption'] : '';
		$link_start = '<a class="image-lightbox lightbox-gallery" title="' . esc_attr($title) . '" href="' . esc_url($org_img) . '">';
		$link_end   = '</a>';
	}

	// Set positions
	if (function_exists('ux_builder_is_active') && ux_builder_is_active()) {
		// Do not add positions if builder is active.
		// They will be set by the onChange handler.
	} else {
		$classes[] = silver_position_classes('x', $position_x, $position_x__md, $position_x__ml, $position_x__lg);
		$classes[] = silver_position_classes('y', $position_y, $position_y__md, $position_y__ml, $position_y__lg);
	}

	if ($image_hover) {
		$classes_inner[] = 'image-' . $image_hover;
	}
	if ($image_hover_alt) {
		$classes_inner[] = 'image-' . $image_hover_alt;
	}
	// Responsive height: the smallest screen with a value is the base.
	$height = silver_responsive_base($atts, 'height') ?: $height;
	// Height: aspect-ratio frame (.image-cover--ratio, silver.css), as the
	// blog posts: a % of the width is a ratio, any other length a fixed height.
	if ($height) {
		$classes_inner[] = 'image-cover';
		$classes_inner[] = 'image-cover--ratio';
	}
	if ($depth) {
		$classes_inner[] = 'box-shadow-' . $depth;
	}
	if ($depth_hover) {
		$classes_inner[] = 'box-shadow-' . $depth_hover . '-hover';
	}

	// Add Parallax Attribute.
	if ($parallax) {
		$parallax = 'data-parallax-fade="true" data-parallax="' . esc_attr($parallax) . '"';
	}

	// Image frame: height (ratio) and margin.
	$inner_style = trim(silver_ratio_height_css($height, '--sv-image-h'));
	if ($margin) {
		$inner_style .= ($inner_style !== '' ? '; ' : '') . 'margin: ' . $margin;
	}

	$classes       = implode(" ", $classes);
	$classes_inner = implode(" ", $classes_inner);

	ob_start();
?>
	<div class="img has-hover <?php echo esc_attr($classes); ?>" id="<?php echo esc_attr($_id); ?>">
		<?php echo $link_start; ?>
		<?php if ($parallax) echo '<div ' . $parallax . '>'; ?>
		<?php if ($animate) echo '<div data-animate="' . esc_attr($animate) . '">'; ?>
		<div class="<?php echo esc_attr($classes_inner); ?> dark" <?php if ($inner_style !== '') echo 'style="' . esc_attr($inner_style) . '"'; ?>>
			<?php echo $image_id ? silver_get_image($image_id, $image_size, $caption, false, $image_title) : silver_image_author_initials($author_id, (bool) $height); ?>
			<?php if ($image_overlay) { ?>
				<div class="overlay" style="<?php echo esc_attr( silver_overlay_style( $image_overlay ) ); ?>"></div>
			<?php } ?>
			<?php if ($icon) { ?>
				<div class="absolute no-click x50 y50 md-x50 md-y50 xl-x50 xl-y50 text-shadow-2">
					<div class="overlay-icon">
						<?php echo get_silver_icon('icon-play'); ?>
					</div>
				</div>
			<?php } ?>

			<?php if ($caption) { ?>
				<div class="caption"><?php echo wp_kses_post($caption); ?></div>
			<?php } ?>
		</div>
		<?php if ($animate) echo '</div>'; ?>
		<?php if ($parallax) echo '</div>'; ?>
		<?php echo $link_end; ?>
		<?php
		$args = array(
			// A number is % (old slider values); a value with a unit is kept.
			'width' => array(
				'selector'  => '',
				'property'  => 'width',
				'unit'      => '%',
				'css_value' => true,
			),
			// Padding (top / right / bottom / left), per screen.
			'padding' => array(
				'selector' => '',
				'property' => 'padding',
			),
			// Background behind the image, per screen.
			'bg_color' => array(
				'selector' => '',
				'property' => 'background-color',
			),
			// Rounded corners: the element (background / padding) and the inner
			// box, which clips the image (overflow: hidden). Number = px.
			'radius' => array(
				'selector'  => ', .img-inner', // .img-inner can be inside a link / animation wrapper.
				'property'  => 'border-radius',
				'unit'      => 'px',
				'css_value' => true,
			),
			// Border (Border group), per screen. Style and color only print
			// with a width set on some screen.
			'border' => array(
				'selector' => '',
				'property' => 'border-width',
			),
			'border_style' => array(
				'selector' => '',
				'property' => 'border-style',
			),
			'border_color' => array(
				'selector' => '',
				'property' => 'border-color',
			),
		);
		$atts = is_array($atts) ? $atts : array();
		$border_keys = preg_grep('/^border(__(?:sm|md|ml|lg))?$/', array_keys(array_filter($atts, 'strlen')));
		if ($border_keys) {
			// Solid is the option default, which UX Builder does not save.
			if (! isset($atts['border_style']) || $atts['border_style'] === '') $atts['border_style'] = 'solid';
			// The style helper skips a rule without its base key (a value set
			// only for a larger screen).
			// A border set only for a larger screen: width 0 below it, else the solid style would draw a medium (3px) border there.
			if (! isset($atts['border']) || '' === (string) $atts['border']) $atts['border'] = '0';
			$atts += array('border_color' => '');
			foreach (preg_grep('/^border_style(__(?:sm|md|ml|lg))?$/', array_keys($atts)) as $key) {
				if (! in_array($atts[$key], array('solid', 'dashed', 'dotted', 'double'), true)) $atts[$key] = '';
			}
		} else {
			unset($args['border'], $args['border_style'], $args['border_color']);
		}
		if (! array_key_exists('radius', (array) $atts)) $atts['radius'] = '';
		if (! array_key_exists('padding', (array) $atts)) $atts['padding'] = '';
		if (! array_key_exists('bg_color', (array) $atts)) $atts['bg_color'] = '';
		echo ux_builder_element_style_tag($_id, $args, $atts);
		// Box Shadow on the image, like Depth.
		echo silver_builder_box_shadow_style($_id, $atts, '.img-inner');

		// Responsive height (larger screens): ratio or fixed height.
		echo silver_responsive_style_tag($_id, $atts, array(
			'height' => array(
				'selector'       => '.img-inner',
				'only_overrides' => true,
				'callback'       => function ($value) {
					return silver_ratio_height_css($value, '--sv-image-h');
				},
			),
		));
		?>
	</div>
<?php
	$content = ob_get_contents();
	ob_end_clean();

	return $content;
}

add_shortcode('ux_image', 'ux_image');
