<?php
/**
 * [ux_readmore]...[/ux_readmore] — Long content cut to a height, with a
 * "Read more" / "Read less" button (expand / collapse).
 *
 * The content is cut only when it is taller than height + 80px (no button for
 * a few lines), and only by the script: without JS it is shown in full. The
 * end of the cut content fades out with a mask, so it works on any background.
 *
 * assets/js/src/silver-readmore.js, assets/css/src/silver-readmore.css; both
 * merged into silver.js / silver.css by build/build.mjs.
 */

/**
 * Style of the button options (Nút Xem thêm / Màu nút groups).
 *
 * @param string $id  Element ID.
 * @param array  $raw Shortcode attributes (all screens).
 * @return string Style tag, '' when no option is set.
 */
function silver_readmore_button_style( $id, $raw ) {
	$raw = (array) $raw;
	$has = static function ( $name ) use ( $raw ) {
		foreach ( $raw as $key => $value ) {
			if ( preg_match( '/^' . preg_quote( $name, '/' ) . '(__(?:sm|md|ml|lg))?$/', (string) $key ) && '' !== trim( (string) $value ) ) {
				return true;
			}
		}
		return false;
	};

	$color      = static function ( $property ) {
		return static function ( $value ) use ( $property ) {
			$value = silver_css_color_value( $value );
			return '' !== $value ? $property . ': ' . $value : '';
		};
	};
	$length     = static function ( $template ) {
		return static function ( $value ) use ( $template ) {
			$value = silver_builder_css_value( $value, 'px' );
			return '' !== $value ? str_replace( '%s', $value, $template ) : '';
		};
	};
	$background = static function ( $value ) {
		$value = trim( (string) $value );
		if ( function_exists( 'silver_css_is_gradient' ) && silver_css_is_gradient( $value ) ) {
			return 'background-image: ' . $value;
		}
		$value = silver_css_color_value( $value );
		return '' !== $value ? 'background-color: ' . $value . '; background-image: none' : '';
	};
	$padding    = static function ( $value ) {
		$out = array();
		foreach ( function_exists( 'silver_spacing_sides' ) ? silver_spacing_sides( $value ) : array() as $side => $size ) {
			$out[] = 'padding-' . $side . ': ' . $size;
		}
		return implode( '; ', $out );
	};
	$shadow     = static function ( $value ) {
		$value = function_exists( 'silver_builder_box_shadow_value' ) ? silver_builder_box_shadow_value( $value ) : '';
		return '' !== $value ? 'box-shadow: ' . $value : '';
	};

	$button = '> .ux-readmore__actions > .ux-readmore__toggle';
	$hover  = $button . ':hover';
	$rules  = array(
		'button_gap'                => array( 'selector' => '> .ux-readmore__actions', 'callback' => $length( 'margin-top: %s' ) ),
		'button_font_size'          => array( 'selector' => $button, 'callback' => $length( 'font-size: %s' ) ),
		'button_font_weight'        => array( 'selector' => $button, 'callback' => static function ( $value ) {
			return preg_match( '/^[1-9]00$/', $value ) ? 'font-weight: ' . $value : '';
		} ),
		'button_height'             => array( 'selector' => $button, 'callback' => $length( 'min-height: %s' ) ),
		'button_padding'            => array( 'selector' => $button, 'callback' => $padding ),
		'button_border'             => array( 'selector' => $button, 'callback' => $length( 'border-width: %s; border-style: solid' ) ),
		'button_radius'             => array( 'selector' => $button, 'property' => 'border-radius' ),
		'button_icon_size'          => array( 'selector' => $button . ' .ux-readmore__icon', 'callback' => $length( 'width: %s; height: %s; font-size: %s' ) ),
		'button_color'              => array( 'selector' => $button, 'callback' => $color( 'color' ) ),
		'button_bg'                 => array( 'selector' => $button, 'callback' => $background ),
		'button_border_color'       => array( 'selector' => $button, 'callback' => $color( 'border-color' ) ),
		'button_shadow'             => array( 'selector' => $button, 'callback' => $shadow ),
		'button_color_hover'        => array( 'selector' => $hover, 'callback' => $color( 'color' ) ),
		'button_bg_hover'           => array( 'selector' => $hover, 'callback' => $background ),
		'button_border_color_hover' => array( 'selector' => $hover, 'callback' => $color( 'border-color' ) ),
	);
	foreach ( $rules as $name => $rule ) {
		if ( ! $has( $name ) ) {
			unset( $rules[ $name ] );
		} else {
			// Over the theme rules by the ID; :hover keeps working.
			$rules[ $name ]['important'] = false;
		}
	}

	return $rules ? silver_responsive_style_tag( $id, $raw, $rules ) : '';
}

// [ux_readmore]...[/ux_readmore]
function silver_readmore_shortcode( $atts, $content = null, $tag = 'ux_readmore' ) {
	$raw_atts = (array) $atts;
	$atts     = ux_builder_shortcode_atts( array(
		'_id'              => '',
		'class'            => '',
		'visibility'       => '',
		'height'           => '400',
		'more_text'        => __( 'Read more', 'silver' ),
		'less_text'        => __( 'Read less', 'silver' ),
		'align'            => 'center',
		// Length of the faded end of the cut content ('' = 120px, 0 = none).
		'fade'             => '',
		// Button: '' (outline), 'solid', 'link'.
		'button_style'     => '',
		'button_full'      => '',
		'button_icon'      => '',
		'button_icon_less' => '',
		// '' (after the label), 'left', 'none'.
		'button_icon_pos'  => '',
	), $atts, $tag );

	if ( 'hidden' === $atts['visibility'] ) {
		return '';
	}

	// In the classic editor, wpautop leaves "</p>" / "<p>" at the edges of
	// the wrapped content.
	$html = do_shortcode( preg_replace( '#^\s*</p>|<p>\s*$#i', '', (string) $content ) );
	if ( '' === trim( $html ) ) {
		return '';
	}

	$id      = $atts['_id'] ? sanitize_html_class( $atts['_id'] ) : 'ux-readmore-' . wp_rand();
	$height  = max( 80, absint( $atts['height'] ) );
	$align   = in_array( $atts['align'], array( 'left', 'center', 'right' ), true ) ? $atts['align'] : 'center';
	$more    = trim( wp_strip_all_tags( $atts['more_text'] ) );
	$less    = trim( wp_strip_all_tags( $atts['less_text'] ) );
	$more    = '' !== $more ? $more : __( 'Read more', 'silver' );
	$less    = '' !== $less ? $less : __( 'Read less', 'silver' );
	$classes = array( 'ux-readmore', 'ux-readmore--' . $align );

	if ( in_array( $atts['button_style'], array( 'solid', 'link' ), true ) ) {
		$classes[] = 'ux-readmore--btn-' . $atts['button_style'];
	}
	if ( 'true' === $atts['button_full'] ) {
		$classes[] = 'ux-readmore--btn-full';
	}
	if ( in_array( $atts['button_icon_pos'], array( 'left', 'none' ), true ) ) {
		$classes[] = 'ux-readmore--icon-' . $atts['button_icon_pos'];
	}
	if ( $atts['class'] ) {
		$classes[] = $atts['class'];
	}
	if ( $atts['visibility'] ) {
		$classes[] = $atts['visibility'];
	}

	$vars = '--ux-readmore-height: ' . $height . 'px;';
	$fade = function_exists( 'silver_builder_css_value' ) ? silver_builder_css_value( $atts['fade'], 'px' ) : '';
	if ( '' !== $fade ) {
		$vars .= ' --ux-readmore-fade: ' . $fade . ';';
	}

	// Icons: own "Read more" icon (else the arrow) and own "Read less" icon
	// (else the first one turned).
	$icon = '';
	if ( 'none' !== $atts['button_icon_pos'] ) {
		$icon = $atts['button_icon']
			? get_silver_icon( $atts['button_icon'], null, array( 'class' => array( 'ux-readmore__icon', 'ux-readmore__icon--more' ) ) )
			: '<svg class="ux-readmore__icon ux-readmore__icon--more" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M6 9l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		if ( $atts['button_icon_less'] ) {
			$classes[] = 'has-less-icon';
			$icon     .= get_silver_icon( $atts['button_icon_less'], null, array( 'class' => array( 'ux-readmore__icon', 'ux-readmore__icon--less' ) ) );
		}
	}

	ob_start();
	?>
	<div id="<?php echo esc_attr( $id ); ?>" class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-height="<?php echo esc_attr( $height ); ?>" style="<?php echo esc_attr( $vars ); ?>">
		<?php echo silver_readmore_button_style( $id, $raw_atts ); // phpcs:ignore WordPress.Security.EscapeOutput -- sanitized CSS. ?>
		<div class="ux-readmore__content" id="<?php echo esc_attr( $id ); ?>-content">
			<?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- rendered content. ?>
		</div>
		<div class="ux-readmore__actions">
			<button type="button" class="ux-readmore__toggle" aria-expanded="false" aria-controls="<?php echo esc_attr( $id ); ?>-content" data-more="<?php echo esc_attr( $more ); ?>" data-less="<?php echo esc_attr( $less ); ?>">
				<span class="ux-readmore__label"><?php echo esc_html( $more ); ?></span>
				<?php echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput -- icon markup. ?>
			</button>
		</div>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'ux_readmore', 'silver_readmore_shortcode' );
