<?php
/**
 * Accordion Shortcode
 *
 * Accordion and Accordion Item Shortcode builder.
 *
 * @author UX Themes
 * @package Silver/Shortcodes/Accordion
 */

$silver_accordion_state = array();
$silver_accordion_faq_schema = array();

/**
 * Font parts of the Accordion (Font chung / tiêu đề / nội dung of every panel),
 * for its Font groups in the builder. Printed by ux_accordion() itself, not by
 * silver_shortcode_base_font_size(): its style goes before the panels, so the
 * font of one panel (Accordion Panel > Font, same specificity) still wins.
 */
add_filter( 'silver_font_size_parts', static function ( $parts, $tag ) {
	if ( 'accordion' === $tag ) {
		$parts = array(
			'title'   => array( '.accordion-title', __( 'Tiêu đề', 'silver' ) ),
			'content' => array( '.accordion-inner', __( 'Nội dung', 'silver' ) ),
		);
	}
	return $parts;
}, 10, 2 );

/**
 * Màu chữ (font_color) of an Accordion / a panel also on the panel content:
 * .accordion-inner has its own color (muted text of Modern UI), so it would not
 * inherit the color of the element. The heading keeps its own (Màu khi đóng / mở).
 */
add_filter( 'silver_responsive_color_map', static function ( $map, $tag ) {
	// :where(): the color of one panel (#panel > .accordion-inner) wins over the Accordion's.
	$inner = array( 'accordion' => ', > :where(.accordion-item > .accordion-inner)', 'accordion-item' => ', > .accordion-inner' );
	if ( isset( $inner[ $tag ], $map['font_color'] ) ) {
		$map['font_color'][0] = $inner[ $tag ];
	}
	return $map;
}, 10, 2 );

/**
 * Whether an option of an Accordion is set on any screen.
 *
 * @param array  $raw  Shortcode attributes (all screens).
 * @param string $name Option name.
 * @return bool
 */
function silver_accordion_has_option( $raw, $name ) {
	foreach ( (array) $raw as $key => $value ) {
		if ( preg_match( '/^' . preg_quote( $name, '/' ) . '(__(?:sm|md|ml|lg))?$/', (string) $key ) && '' !== trim( (string) $value ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Style of the shared groups (commons/accordion-panel.php: Biểu tượng, Item,
 * Màu khi đóng / mở) of an Accordion (every panel) or of one Accordion Panel.
 *
 * Same specificity on both sides, the panel's style printed after: the value
 * of a panel wins over the Accordion's. The frame of every panel (Item group)
 * uses :where(), so the own Viền & bo góc / Màu nền of a panel wins too.
 *
 * @param string $id    Element ID.
 * @param array  $raw   Shortcode attributes (all screens).
 * @param string $scope 'accordion' or 'item'.
 * @return string Style tags.
 */
function silver_accordion_style( $id, $raw, $scope ) {
	$raw  = (array) $raw;
	$set  = array_keys( array_filter( $raw, static function ( $value ) {
		return '' !== trim( (string) $value );
	} ) );
	$has  = static function ( $name ) use ( $set ) {
		return (bool) preg_grep( '/^' . preg_quote( $name, '/' ) . '(__(?:sm|md|ml|lg))?$/', $set );
	};
	$attr = static function ( $name ) use ( $raw ) {
		return isset( $raw[ $name ] ) ? trim( (string) $raw[ $name ] ) : '';
	};

	if ( 'item' === $scope ) {
		$root      = '&.accordion-item';
		$panel     = $root . ' > .accordion-title';
		$item      = $root;
		$item_open = $root . ':has(> .accordion-title.active)';
		$inner     = $root . ' > .accordion-inner';
	} else {
		// Only this accordion's panels, not the ones of an accordion inside.
		$root      = '&';
		$panel     = '> .accordion-item > .accordion-title';
		$item      = '> :where(.accordion-item)';
		$item_open = '> :where(.accordion-item:has(> .accordion-title.active))';
		$inner     = '> .accordion-item > .accordion-inner';
	}
	$divided = $item . ' > .accordion-title.active + .accordion-inner';
	$full    = static function ( $selector ) use ( $id ) {
		return 0 === strpos( $selector, '&' ) ? '#' . $id . substr( $selector, 1 ) : '#' . $id . ' ' . $selector;
	};

	// Fixed parts, printed when their option is set.
	$css = '';
	if ( $attr( 'toggle_icon_active' ) ) {
		// Own collapse icon: shown on an open panel in place of the turned arrow.
		$css .= $full( $panel . ' > .toggle .accordion-toggle-collapse' ) . ',' . $full( $panel . '.active > .toggle .accordion-toggle-expand' ) . '{display:none}'
			. $full( $panel . '.active > .toggle .accordion-toggle-collapse' ) . '{display:inline-block}'
			. $full( $panel . '.active > .toggle' ) . '{transform:none}';
	}
	if ( $attr( 'title_icon' ) ) {
		$css .= $full( $panel . ' > .accordion-title-text' ) . '{display:inline-flex;align-items:center;gap:var(--accordion-icon-gap,.5em)}'
			. $full( $panel . ' > .accordion-title-text > .accordion-title-icon' ) . '{flex:none}';
	}
	// Position of a panel: its own, else the Accordion's (passed by
	// ux_accordion_item() as _toggle_position).
	$position = $attr( 'toggle_position' );
	if ( '' === $position && $has( 'title_padding' ) ) {
		$position = $attr( '_toggle_position' );
	}
	if ( '' === $position && $has( 'title_padding' ) ) {
		// Own heading padding: the theme's toggle (absolute, over the padding
		// the theme keeps for it) would cover the text. Same side as the
		// theme: the end with Modern UI, the start without.
		$position = get_theme_mod( 'silver_modern_ui', 1 ) ? 'end' : 'start';
	}
	$orders = array(
		'left'  => 'order:-1',
		'start' => 'order:-1',
		'right' => 'order:2;margin-inline-start:auto',
		'end'   => 'order:2;margin-inline-start:auto',
	);
	if ( isset( $orders[ $position ] ) ) {
		// Toggle in the flow of the heading, before or after the text, instead
		// of over its padding: a long title wraps beside it, no overlap.
		$css .= $full( $panel ) . '{display:flex;align-items:center;gap:.75em}'
			. $full( $panel . ' > :not(.toggle)' ) . '{flex:1 1 auto;min-width:0}'
			. $full( $panel . ' > .toggle' ) . '{position:static;translate:none;flex:none;margin:0;' . $orders[ $position ] . '}';
	}
	$divider = $attr( 'item_divider' );
	if ( 'true' === $divider ) {
		// Line between the heading and the content of an open panel; space
		// under it unless the content padding is set (it decides).
		$css .= $full( $divided ) . '{border-top:1px solid var(--sv-border,#ececec)' . ( $has( 'content_padding' ) ? '' : ';padding-top:1em' ) . '}';
	} elseif ( 'false' === $divider && 'item' === $scope ) {
		$css .= $full( $divided ) . '{border-top:0}';
	}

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
	$frame      = static function ( $key ) {
		return static function ( $value ) use ( $key ) {
			return function_exists( 'silver_frame_css' ) ? silver_frame_css( $key, $value ) : '';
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
		$value = function_exists( 'silver_builder_box_shadow_value' ) && 'custom' !== $value ? silver_builder_box_shadow_value( $value ) : '';
		return '' !== $value ? 'box-shadow: ' . $value : '';
	};
	$soft       = static function ( $rule ) {
		return $rule + array( 'important' => false );
	};
	$title_icon = $panel . ' .accordion-title-icon';

	$rules = array(
		// Heading, toggle and heading icon colors of a closed / open panel.
		'title_color'              => array( 'selector' => $panel . ':not(.active)', 'callback' => $color( 'color' ) ),
		'title_color_active'       => array( 'selector' => $panel . '.active', 'callback' => $color( 'color' ) ),
		'toggle_color'             => array( 'selector' => $panel . ':not(.active) > .toggle', 'callback' => $color( 'color' ) ),
		'toggle_color_active'      => array( 'selector' => $panel . '.active > .toggle', 'callback' => $color( 'color' ) ),
		'toggle_bg'                => array( 'selector' => $panel . ':not(.active) > .toggle', 'callback' => $color( 'background-color' ) ),
		'toggle_bg_active'         => array( 'selector' => $panel . '.active > .toggle', 'callback' => $color( 'background-color' ) ),
		'title_icon_color'         => array( 'selector' => $panel . ':not(.active) .accordion-title-icon', 'callback' => $color( 'color' ) ),
		'title_icon_color_active'  => array( 'selector' => $panel . '.active .accordion-title-icon', 'callback' => $color( 'color' ) ),
		'title_icon_bg'            => array( 'selector' => $panel . ':not(.active) .accordion-title-icon', 'callback' => $color( 'background-color' ) ),
		'title_icon_bg_active'     => array( 'selector' => $panel . '.active .accordion-title-icon', 'callback' => $color( 'background-color' ) ),
		// Toggle: size of the icon, round box behind it, its corners.
		'toggle_size'              => $soft( array( 'selector' => $panel . ' > .toggle > i', 'callback' => $length( 'font-size: %s' ) ) ),
		'toggle_box'               => $soft( array( 'selector' => $panel . ' > .toggle', 'callback' => $length( 'width: %s; height: %s; min-height: 0; border-radius: 50%' ) ) ),
		'toggle_radius'            => $soft( array( 'selector' => $panel . ' > .toggle', 'callback' => $frame( 'radius' ) ) ),
		// Heading icon: size, box (the Lucide SVG keeps the icon size), corners, gap.
		'title_icon_size'          => $soft( array( 'selector' => $title_icon, 'callback' => $length( 'font-size: %s' ) ) ),
		'title_icon_box'           => $soft( array( 'selector' => $title_icon, 'callback' => $length( 'display: inline-flex; align-items: center; justify-content: center; width: %s; height: %s; border-radius: 50%' ) ) ),
		'title_icon_box_svg'       => $soft( array( 'option' => 'title_icon_box', 'selector' => $title_icon . ' > svg', 'callback' => $length( 'width: 1em; height: 1em' ) ) ),
		'title_icon_radius'        => $soft( array( 'selector' => $title_icon, 'callback' => $frame( 'radius' ) ) ),
		'title_icon_gap'           => $soft( array( 'selector' => $root, 'callback' => $length( '--accordion-icon-gap: %s' ) ) ),
		// Panel: frame (Accordion only), background / border / shadow per state.
		'item_gap'                 => $soft( array( 'selector' => '&', 'callback' => $length( 'display: flex; flex-direction: column; gap: %s' ) ) ),
		'item_border'              => array( 'selector' => $item, 'callback' => $frame( 'border' ) ),
		// A width without a style: solid (else no border without Modern UI).
		'item_border_style'        => array( 'selector' => $item, 'callback' => $frame( 'border_style' ), 'default' => $has( 'item_border' ) ? 'solid' : null ),
		'item_radius'              => array( 'selector' => $item, 'callback' => $frame( 'radius' ) ),
		'item_clip'                => array( 'option' => 'item_radius', 'selector' => $item, 'callback' => static function ( $value ) {
			return '' !== trim( (string) $value ) ? 'overflow: hidden' : '';
		} ),
		'item_bg'                  => array( 'selector' => $item, 'callback' => $background ),
		'item_border_color'        => array( 'selector' => $item, 'callback' => $frame( 'border_color' ) ),
		'item_shadow'              => array( 'selector' => $item, 'callback' => $shadow ),
		'item_bg_active'           => array( 'selector' => $item_open, 'callback' => $background ),
		'item_border_color_active' => array( 'selector' => $item_open, 'callback' => $frame( 'border_color' ) ),
		'item_shadow_active'       => array( 'selector' => $item_open, 'callback' => $shadow ),
		// Padding of the heading / content (empty side: theme), line color.
		'title_padding'            => $soft( array( 'selector' => $panel, 'callback' => $padding ) ),
		'content_padding'          => $soft( array( 'selector' => $inner, 'callback' => $padding ) ),
		'item_divider_color'       => array( 'selector' => $divided, 'callback' => $color( 'border-top-color' ) ),
	);
	if ( 'item' === $scope ) {
		// The frame of one panel is its own Viền & bo góc / Màu nền group.
		unset( $rules['item_gap'], $rules['item_border'], $rules['item_border_style'], $rules['item_radius'], $rules['item_clip'], $rules['item_bg'], $rules['item_border_color'] );
	}
	if ( 'false' === $divider ) {
		unset( $rules['item_divider_color'] );
	}
	// Only the rules of options that are set.
	foreach ( $rules as $name => $rule ) {
		if ( ! $has( $rule['option'] ?? $name ) && empty( $rule['default'] ) ) {
			unset( $rules[ $name ] );
		}
	}

	return ( '' !== $css ? '<style>' . $css . '</style>' : '' ) . ( $rules ? silver_responsive_style_tag( $id, $raw, $rules ) : '' );
}

/**
 * Output the accordion shortcode.
 *
 * @param array  $atts Shortcode attributes.
 * @param string $content Accordion content.
 *
 * @return string.
 */
function ux_accordion( $atts, $content = null ) {
	global $silver_accordion_state;

	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		$silver_accordion_state = array();
	}

	$raw_atts = (array) $atts;
	extract( ux_builder_shortcode_atts( array(
		'auto_open'          => '',
		'open'               => '',
		'title'              => '',
		'class'              => '',
		'faq_schema'         => '',
		'toggle_icon'        => '',
		'toggle_icon_active' => '',
		'item_divider'       => '',
		'open_mode'          => '',
		'toggle_position'    => '',
		'title_icon'         => '',
	), $atts ) );

	if ($auto_open) $open = 1;

	$id = wp_unique_id( 'accordion-wrap-' );

	// Icons of the panels (Biểu tượng group): a panel may set its own
	// (ux_accordion_item()).
	array_push( $silver_accordion_state, array(
		'open'       => (int) $open,
		'current'    => 1,
		'faq_schema' => filter_var( $faq_schema, FILTER_VALIDATE_BOOLEAN ),
		// Side of the toggle of the panels: a panel with its own padding keeps it.
		'position'   => in_array( $toggle_position, array( 'left', 'right' ), true ) ? $toggle_position : ( silver_accordion_has_option( $raw_atts, 'title_padding' ) ? ( get_theme_mod( 'silver_modern_ui', 1 ) ? 'end' : 'start' ) : '' ),
		'icons'      => array(
			'toggle_icon'        => $toggle_icon,
			'toggle_icon_active' => $toggle_icon_active,
			'title_icon'         => $title_icon,
		),
	) );

	$classes                 = array( 'accordion' );
	if ( $class ) $classes[] = $class;

	if ($title) $title = '<h3 class="accordion_title">' . $title . '</h3>';

	$style = silver_accordion_style( $id, $raw_atts, 'accordion' );

	// Fonts of every panel (Font chung / tiêu đề / nội dung groups).
	$font_rules  = array();
	$font_values = array();
	foreach ( array( 'base' => '&' ) + wp_list_pluck( silver_font_size_parts( 'accordion' ), 0 ) as $part => $selector ) {
		foreach ( silver_font_properties() as $suffix => list( $property, $check ) ) {
			$name = $part . '_' . $suffix;
			foreach ( $raw_atts as $key => $value ) {
				if ( preg_replace( '/__(?:sm|md|ml|lg)$/', '', (string) $key ) === $name && '' !== $check( $value ) ) {
					$font_values[ $key ]  = $check( $value );
					$font_values         += array( $name => '' );
					$font_rules[ $name ]  = array( 'selector' => $selector, 'property' => $property );
				}
			}
		}
	}
	if ( $font_rules ) {
		$style .= silver_screen_style_tag( $id, $font_rules, $font_values );
	}

	// Chế độ mở > Nhiều item: the panels open / close on their own (assets/js/src/silver.js).
	$multiple = 'multiple' === $open_mode ? ' data-multiple' : '';

	$result = wp_kses_post( $title ) . '<div id="' . esc_attr( $id ) . '" class="' . esc_attr( implode( ' ', $classes ) ) . '"' . $multiple . '>' . $style . do_shortcode( $content ) . '</div>';

	array_pop( $silver_accordion_state );

	return $result;
}
add_shortcode( 'accordion', 'ux_accordion' );


/**
 * Output the accordion-item shortcode.
 *
 * @param array  $atts    Shortcode attributes.
 * @param string $content Accordion content.
 * @param string $tag     The name of the shortcode, provided for context to enable filtering.
 *
 * @return string.
 */
function ux_accordion_item( $atts, $content = null, $tag = '' ) {
	global $silver_accordion_state, $silver_accordion_faq_schema;

	$current = count( $silver_accordion_state ) - 1;
	$state   = isset( $silver_accordion_state[ $current ] )
		? $silver_accordion_state[ $current ]
		: null;

	$raw_atts = (array) $atts;
	$atts     = ux_builder_shortcode_atts(
		array(
			'id'     => 'accordion-' . wp_rand(),
			'title'  => 'Accordion Panel',
			'anchor' => '',
			'class'  => '',
		),
		$atts,
		$tag
	);

	$is_open       = false;
	$classes       = array( 'accordion-item' );
	$title_classes = array( 'accordion-title', 'plain' );

	if ( is_array( $state ) && $state['current'] === $state['open'] ) {
		$is_open         = true;
		$title_classes[] = 'active';
	}

	if ( ! empty( $atts['class'] ) ) $classes[] = $atts['class'];

	if ( isset( $silver_accordion_state[ $current ]['current'] ) ) {
		$silver_accordion_state[ $current ]['current'] ++;
	}

	if ( isset( $silver_accordion_state[ $current ]['faq_schema'] ) && $silver_accordion_state[ $current ]['faq_schema'] ) {
		$question = wp_strip_all_tags( $atts['title'] );
		$answer   = $content;

		$answer = do_shortcode( $answer );
		$answer = shortcode_unautop( $answer );
		$answer = wptexturize( $answer );

		if ( $GLOBALS['wp_embed'] instanceof \WP_Embed ) {
			$answer = $GLOBALS['wp_embed']->autoembed( $answer );
		}

		$silver_accordion_faq_schema[] = array(
			'question' => $question,
			'answer'   => $answer,
		);
	}

	$link_atts = array(
		'id'            => esc_attr( $atts['id'] ) . '-label',
		'class'         => esc_attr( implode( ' ', $title_classes ) ),
		'href'          => ! empty( $atts['anchor'] )
			? '#' . rawurlencode( $atts['anchor'] )
			: esc_url( '#accordion-item-' . silver_to_dashed( $atts['title'] ) ),
		'aria-expanded' => $is_open ? 'true' : 'false',
		'aria-controls' => esc_attr( $atts['id'] ) . '-content',
	);

	$accordion_inner_atts = array(
		'id'              => esc_attr( $atts['id'] ) . '-content',
		'class'           => 'accordion-inner',
		'style'           => $is_open ? 'display: block;' : null,
		'aria-labelledby' => esc_attr( $atts['id'] ) . '-label',

	);

	// Icons: the panel's own, else the Accordion's (Biểu tượng group).
	$icons = array();
	foreach ( array( 'toggle_icon', 'toggle_icon_active', 'title_icon' ) as $name ) {
		$own            = isset( $raw_atts[ $name ] ) ? trim( (string) $raw_atts[ $name ] ) : '';
		$icons[ $name ] = '' !== $own ? $own : (string) ( $state['icons'][ $name ] ?? '' );
	}
	$toggle = get_silver_icon( $icons['toggle_icon'] ? $icons['toggle_icon'] : 'icon-angle-down', null, array( 'class' => array( 'accordion-toggle-expand' ) ) );
	if ( $icons['toggle_icon_active'] ) {
		$toggle .= get_silver_icon( $icons['toggle_icon_active'], null, array( 'class' => array( 'accordion-toggle-collapse' ) ) );
	}
	$title_icon = $icons['title_icon'] ? get_silver_icon( $icons['title_icon'], null, array( 'class' => array( 'accordion-title-icon' ) ) ) : '';

	// Settings of this panel only (same groups as the Accordion).
	$style = function_exists( 'silver_accordion_style' ) ? silver_accordion_style( $atts['id'], (array) $raw_atts + array( '_toggle_position' => (string) ( $state['position'] ?? '' ) ), 'item' ) : '';

	ob_start();

	?>
	<div id="<?php echo esc_attr( $atts['id'] ); ?>" class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"><?php echo $style; // phpcs:ignore WordPress.Security.EscapeOutput -- built from checked values. ?>
		<a <?php echo silver_html_atts( $link_atts ); ?>>
			<button class="toggle" aria-label="<?php esc_attr_e( 'Toggle', 'silver' ); ?>"><?php echo $toggle; // phpcs:ignore WordPress.Security.EscapeOutput -- get_silver_icon() escapes. ?></button>
			<?php if ( $title_icon ) : ?>
			<span class="accordion-title-text"><?php echo $title_icon; // phpcs:ignore WordPress.Security.EscapeOutput -- get_silver_icon() escapes. ?><span><?php echo wp_kses_post( $atts['title'] ); ?></span></span>
			<?php else : ?>
			<span><?php echo wp_kses_post( $atts['title'] ); ?></span>
			<?php endif; ?>
		</a>
		<div <?php echo silver_html_atts( $accordion_inner_atts ); ?>>
			<?php echo do_shortcode( $content ); ?>
		</div>
	</div>
	<?php

	return ob_get_clean();
}
add_shortcode( 'accordion-item', 'ux_accordion_item' );

/**
 * Printing FAQ Schema.
 *
 * @return void
 */
function silver_print_faq_schema() {
	global $silver_accordion_faq_schema;

	if ( empty( $silver_accordion_faq_schema ) ) {
		return;
	}

	$json = array(
		'@context'   => 'https://schema.org',
		'@type'      => 'FAQPage',
		'mainEntity' => array(),
	);

	foreach ( $silver_accordion_faq_schema as $faq ) {
		$json['mainEntity'][] = array(
			'@type'          => 'Question',
			'name'           => wp_strip_all_tags( $faq['question'] ),
			'acceptedAnswer' => array(
				'@type' => 'Answer',
				'text'  => wp_kses_post( $faq['answer'] ),
			),
		);
	}

	echo '<script type="application/ld+json">' . wp_json_encode( $json ) . '</script>';
}

add_action( 'wp_footer', 'silver_print_faq_schema' );
