<?php
/**
 * One set of rules for the options of every UX Builder element, applied to
 * the element data (ux_builder_shortcode_data) instead of each file:
 *
 * Before the option layout (priority 8):
 * - "order" of a query (ASC / DESC) and Advanced > Order (flex order) had the
 *   same attribute: the flex order becomes "flex_order" there.
 * - Product lists: one Order by / Order (the product filter), not two.
 * - ID / Class always in Advanced; Visibility and Box Shadow for the elements
 *   without them (printed by silver_builder_generic_visibility_tag() and
 *   silver_builder_box_shadow_tag()).
 *
 * After the option layout (priority 11): one heading per group and per option.
 */

/**
 * Elements that print Visibility through silver_builder_generic_visibility_tag()
 * (their shortcode has no visibility attribute of its own).
 *
 * @return string[]
 */
function silver_builder_generic_visibility_tags() {
	return array(
		'accordion', 'accordion-item', 'divider', 'tab', 'scroll_to', 'ux_countdown', 'video_button', 'bullet_item',
		'ux_product_flip', 'ux_content_taxonomy_posts', 'ux_content_post_type_posts',
		'products', 'featured_products', 'recent_products', 'sale_products', 'best_selling_products', 'top_rated_products',
	);
}

/**
 * Elements that get the Box Shadow group here (printed by
 * silver_builder_box_shadow_tag() or, for lists, on each item).
 *
 * @return string[]
 */
function silver_builder_added_shadow_tags() {
	return array( 'ux_banner_grid', 'ux_slider', 'title', 'text', 'search', 'ux_counter', 'ux_pages', 'ux_portfolio', 'ux_instagram_feed' );
}

/**
 * Default groups: declared once here and added to every element they fit
 * (also the elements made later). An element that already has the marker
 * option keeps its own.
 *
 * - marker:   option that shows the element has the group.
 * - tags:     base tags (without _inner), or '*' for every element.
 * - place:    'group' (top-level groups) or 'advanced' (options of Advanced).
 * - build:    callable( $tag ): the options to add ([] = none).
 * - replaces: callable( $tag ): own options of the element taken away first.
 *
 * Printed on the site by: silver_builder_generic_visibility_tag(),
 * silver_builder_box_shadow_tag(), silver_spacing_tag(), silver_frame_tag(),
 * silver_background_tag(),
 * silver_position_transform_tag(); Custom CSS (Advanced) is added for every
 * element by silver_builder_custom_css_field().
 *
 * @return array
 */
function silver_builder_default_groups() {
	$dir = __DIR__ . '/shortcodes/commons/';
	return apply_filters( 'silver_builder_default_groups', array(
		'visibility' => array(
			'marker' => 'visibility',
			'tags'   => silver_builder_generic_visibility_tags(),
			'place'  => 'advanced',
			'build'  => static function () use ( $dir ) {
				return array( 'visibility' => require $dir . 'visibility.php' );
			},
		),
		'shadow'     => array(
			'marker' => 'shadow',
			'tags'   => silver_builder_added_shadow_tags(),
			'place'  => 'group',
			'build'  => static function () use ( $dir ) {
				return array( 'shadow_options' => require $dir . 'box-shadow.php' );
			},
		),
		'spacing'    => array(
			'marker'   => 'silver_spacing_options',
			'tags'     => '*',
			'place'    => 'group',
			'build'    => 'silver_builder_spacing_options',
			'replaces' => 'silver_builder_spacing_replaced',
		),
		'background' => array(
			'marker' => 'bg_color',
			'tags'   => function_exists( 'silver_background_map' ) ? silver_background_map()['tags'] : array(),
			'place'  => 'group',
			// A loose option: the option layout puts it in Màu & Nền.
			'build'  => static function () use ( $dir ) {
				return array(
					'bg_color' => array(
						'type'       => 'colorpicker',
						'heading'    => __( 'Màu nền', 'silver' ),
						'gradient'   => true,
						'responsive' => true,
						'default'    => '',
						'format'     => 'rgb',
						'alpha'      => true,
						'position'   => 'bottom right',
						'helpers'    => require dirname( $dir ) . '/helpers/colors.php',
					),
				);
			},
		),
		'text_color' => array(
			'marker' => 'font_color',
			'tags'   => function_exists( 'silver_text_map' ) ? silver_text_map()['color'] : array(),
			'place'  => 'group',
			// A loose option: the option layout puts it in Màu & Nền.
			'build'  => static function () use ( $dir ) {
				return array(
					'font_color' => array(
						'type'       => 'colorpicker',
						'heading'    => __( 'Màu chữ', 'silver' ),
						'responsive' => true,
						'default'    => '',
						'format'     => 'rgb',
						'alpha'      => true,
						'position'   => 'bottom right',
						'helpers'    => require dirname( $dir ) . '/helpers/colors-text.php',
					),
				);
			},
		),
		'text_align' => array(
			'marker' => 'text_align',
			'tags'   => function_exists( 'silver_text_map' ) ? silver_text_map()['align'] : array(),
			'place'  => 'group',
			// A loose option: the option layout puts it in Bố cục.
			'build'  => static function () {
				return array(
					'text_align' => array(
						'type'       => 'radio-buttons',
						'heading'    => __( 'Căn chữ', 'silver' ),
						'responsive' => true,
						'default'    => '',
						'options'    => array(
							''        => array( 'title' => __( 'Mặc định', 'silver' ), 'icon' => 'dashicons-minus' ),
							'left'    => array( 'title' => __( 'Trái', 'silver' ), 'icon' => 'dashicons-editor-alignleft' ),
							'center'  => array( 'title' => __( 'Giữa', 'silver' ), 'icon' => 'dashicons-editor-aligncenter' ),
							'right'   => array( 'title' => __( 'Phải', 'silver' ), 'icon' => 'dashicons-editor-alignright' ),
							'justify' => array( 'title' => __( 'Đều hai bên', 'silver' ), 'icon' => 'dashicons-editor-justify' ),
						),
					),
				);
			},
		),
		'frame'      => array(
			'marker'   => 'silver_frame_options',
			'tags'     => '*',
			'place'    => 'group',
			'build'    => 'silver_builder_frame_options',
			'replaces' => 'silver_builder_frame_replaced',
		),
		'position'   => array(
			'marker' => 'pos_type',
			'tags'   => '*',
			'place'  => 'group',
			'build'  => static function () use ( $dir ) {
				return require $dir . 'position-transform.php';
			},
		),
	) );
}

/**
 * Khoảng cách group of an element (silver_spacing_tag() prints it).
 *
 * @param string $tag Base tag.
 * @return array
 */
function silver_builder_spacing_options( $tag ) {
	if ( ! function_exists( 'silver_spacing_keys' ) ) {
		return array();
	}
	$keys = silver_spacing_keys( $tag );
	if ( ! $keys ) {
		return array();
	}
	$fields = array(
		'margin'  => array( 'heading' => __( 'Lề ngoài (margin)', 'silver' ), 'min' => -500 ),
		'padding' => array( 'heading' => __( 'Lề trong (padding)', 'silver' ), 'min' => 0 ),
	);
	$options = array();
	foreach ( $keys as $key ) {
		$options[ $key ] = array(
			'type'        => 'margins',
			'heading'     => $fields[ $key ]['heading'],
			'full_width'  => true,
			'responsive'  => true,
			'default'     => '',
			'unit'        => 'px',
			'min'         => $fields[ $key ]['min'],
			'max'         => 500,
			'step'        => 1,
			// Empty side = theme value (assets/js/builder/custom/option-spacing.js).
			'allow_empty' => true,
		);
	}
	$options[ end( $keys ) ]['description'] = __( 'Trên · Phải · Dưới · Trái. Ô để trống giữ theo theme (hoặc theo màn hình nhỏ hơn).', 'silver' );
	return array(
		'silver_spacing_options' => array(
			'type'    => 'group',
			'heading' => __( 'Khoảng cách', 'silver' ),
			'options' => $options,
		),
	);
}

/**
 * Khung group of an element (silver_frame_tag() prints it).
 *
 * @param string $tag Base tag.
 * @return array
 */
function silver_builder_frame_options( $tag ) {
	$keys = function_exists( 'silver_frame_keys' ) ? silver_frame_keys( $tag ) : array();
	if ( ! $keys ) {
		return array();
	}
	$all = array(
		'border'       => array(
			'type'        => 'margins',
			'heading'     => __( 'Độ dày viền', 'silver' ),
			'full_width'  => true,
			'responsive'  => true,
			'default'     => '',
			'unit'        => 'px',
			'min'         => 0,
			'max'         => 50,
			'step'        => 1,
			'allow_empty' => true,
			'description' => __( 'Trên · Phải · Dưới · Trái. Ô trống: 0.', 'silver' ),
		),
		'border_style' => array(
			'type'       => 'select',
			'heading'    => __( 'Kiểu viền', 'silver' ),
			'responsive' => true,
			'default'    => '',
			'options'    => array(
				''       => __( 'Mặc định (liền)', 'silver' ),
				'solid'  => __( 'Liền', 'silver' ),
				'dashed' => __( 'Gạch', 'silver' ),
				'dotted' => __( 'Chấm', 'silver' ),
				'double' => __( 'Đôi', 'silver' ),
				'none'   => __( 'Không viền', 'silver' ),
			),
		),
		'border_color' => array(
			'type'       => 'colorpicker',
			'heading'    => __( 'Màu viền', 'silver' ),
			'responsive' => true,
			'default'    => '',
			'format'     => 'rgb',
			'alpha'      => true,
			'position'   => 'bottom right',
			'helpers'    => require __DIR__ . '/shortcodes/helpers/colors.php',
		),
		'radius'       => array(
			'type'        => 'margins',
			'heading'     => __( 'Bo góc', 'silver' ),
			'full_width'  => true,
			'responsive'  => true,
			'default'     => '',
			'unit'        => 'px',
			'min'         => 0,
			'max'         => 500,
			'step'        => 1,
			'allow_empty' => true,
			'description' => __( 'Trên trái · Trên phải · Dưới phải · Dưới trái. Ô trống: theo theme.', 'silver' ),
		),
	);
	return array(
		'silver_frame_options' => array(
			'type'    => 'group',
			'heading' => __( 'Viền & bo góc', 'silver' ),
			'options' => array_intersect_key( $all, array_flip( $keys ) ),
		),
	);
}

/**
 * Own border / radius options of an element, replaced by the group (the
 * decorative border and the radius of a part stay).
 *
 * @param string $tag Base tag.
 * @return string[]
 */
function silver_builder_frame_replaced( $tag ) {
	if ( ! function_exists( 'silver_frame_keys' ) ) {
		return array();
	}
	// The Hộp group of Icon Box / Image Box: padding, border, radius of the element.
	return array_merge( silver_frame_keys( $tag ), array_keys( silver_frame_map()['aliases'][ $tag ] ?? array() ) );
}

/**
 * Own margin / padding options of an element, replaced by the group.
 *
 * @param string $tag Base tag.
 * @return string[]
 */
function silver_builder_spacing_replaced( $tag ) {
	$keys = function_exists( 'silver_spacing_keys' ) ? silver_spacing_keys( $tag ) : array();
	if ( 'title' === $tag ) {
		$keys = array_merge( $keys, array( 'margin_top', 'margin_bottom' ) );
	}
	return $keys;
}

/**
 * Old values in the 4-side form of the group field, when the builder opens
 * the content: one-value fields (Section padding "30px" = top and bottom),
 * Title margin top / bottom, CSS shorthand of 1 to 3 values.
 *
 * @param array  $options Shortcode attributes.
 * @param string $tag     Shortcode tag.
 * @return array
 */
function silver_builder_spacing_preprocess( $options, $tag ) {
	if ( ! is_array( $options ) || ! function_exists( 'silver_spacing_keys' ) ) {
		return $options;
	}
	// Depth -> Box Shadow (same levels), Tab group font size -> Font tiêu đề tab.
	$moves = 'ux_wp_menu' === silver_spacing_base_tag( $tag ) ? array() : array( 'depth' => 'shadow', 'depth_hover' => 'shadow_hover' );
	if ( 'tabgroup' === silver_spacing_base_tag( $tag ) ) {
		$moves['font_size'] = 'title_font_size';
	}
	foreach ( $options as $name => $value ) {
		if ( ! preg_match( '/^(depth_hover|depth|font_size)((?:__[a-z]+)?)$/', (string) $name, $found ) || ! isset( $moves[ $found[1] ] ) ) {
			continue;
		}
		$new   = $moves[ $found[1] ] . $found[2];
		$value = trim( (string) $value );
		$level = 'font_size' === $found[1] || in_array( $value, array( '1', '2', '3', '4', '5' ), true );
		if ( $level && '' !== $value && ( ! isset( $options[ $new ] ) || '' === trim( (string) $options[ $new ] ) ) ) {
			$options[ $new ] = $value;
		}
		unset( $options[ $name ] );
	}
	// Own radius fields (silver_builder_radius_keys()): 4-corner form.
	$radius = silver_builder_radius_keys( silver_spacing_base_tag( $tag ) );
	foreach ( $options as $name => $value ) {
		if ( preg_match( '/^([a-z_]+?)(?:__[a-z]+)?$/', (string) $name, $found ) && isset( $radius[ $found[1] ] ) && ( is_string( $value ) || is_numeric( $value ) ) ) {
			$options[ $name ] = silver_builder_radius_field_value( $value, $radius[ $found[1] ] );
		}
	}
	$keys = silver_spacing_keys( $tag );
	if ( ! $keys ) {
		return $options;
	}
	$base = silver_spacing_base_tag( $tag );
	$map  = silver_spacing_map();
	// Old attributes of the same thing (Hộp group): moved to the groups.
	$aliases = function_exists( 'silver_frame_map' ) ? ( silver_frame_map()['aliases'][ $base ] ?? array() ) : array();
	foreach ( $options as $name => $value ) {
		if ( ! preg_match( '/^([a-z_]+?)((?:__[a-z]+)?)$/', (string) $name, $found ) || ! isset( $aliases[ $found[1] ] ) ) {
			continue;
		}
		$new = $aliases[ $found[1] ] . $found[2];
		if ( ! isset( $options[ $new ] ) || '' === trim( (string) $options[ $new ] ) ) {
			$options[ $new ] = $value;
		}
		unset( $options[ $name ] );
	}
	if ( 'title' === $base && in_array( 'margin', $keys, true ) && ( ! isset( $options['margin'] ) || '' === trim( (string) $options['margin'] ) ) ) {
		$top    = trim( (string) ( $options['margin_top'] ?? '' ) );
		$bottom = trim( (string) ( $options['margin_bottom'] ?? '' ) );
		if ( '' !== $top || '' !== $bottom ) {
			$options['margin'] = ( '' === $top ? '-' : $top ) . ' - ' . ( '' === $bottom ? '-' : $bottom ) . ' -';
		}
	}
	if ( 'title' === $base ) {
		unset( $options['margin_top'], $options['margin_bottom'] );
	}
	// Khung: one value of an old field (Button radius 10, Container border 2px)
	// in the 4-side form; a radius 0 of an old field that meant the theme value.
	$frame = function_exists( 'silver_frame_keys' ) ? array_intersect( silver_frame_keys( $tag ), array( 'border', 'radius' ) ) : array();
	foreach ( $options as $name => $value ) {
		if ( ! preg_match( '/^(border|radius)(?:__[a-z]+)?$/', (string) $name, $found ) || ! in_array( $found[1], $frame, true ) || ! ( is_string( $value ) || is_numeric( $value ) ) ) {
			continue;
		}
		if ( '0' === trim( (string) $value ) && in_array( $found[1], silver_frame_map()['unset_zero'][ $base ] ?? array(), true ) ) {
			$options[ $name ] = '';
			continue;
		}
		$options[ $name ] = silver_spacing_field_value( $value );
	}
	foreach ( $options as $name => $value ) {
		if ( ! preg_match( '/^(margin|padding)(?:__[a-z]+)?$/', (string) $name, $found ) || ! in_array( $found[1], $keys, true ) ) {
			continue;
		}
		if ( is_string( $value ) || is_numeric( $value ) ) {
			$options[ $name ] = silver_spacing_field_value( $value, $map['legacy'][ $base ][ $found[1] ] ?? array() );
		}
	}
	return $options;
}
add_filter( 'ux_builder_preprocess_array_options', 'silver_builder_spacing_preprocess', 10, 2 );

/**
 * Whether an option key exists in the options (groups too).
 *
 * @param array  $options Options.
 * @param string $key     Key.
 * @param string $skip    Group key not searched.
 * @return bool
 */
function silver_builder_has_option( $options, $key, $skip = '' ) {
	foreach ( (array) $options as $name => $option ) {
		if ( ! is_array( $option ) ) {
			continue;
		}
		if ( 'group' === ( $option['type'] ?? '' ) ) {
			if ( $name !== $skip && silver_builder_has_option( $option['options'] ?? array(), $key ) ) {
				return true;
			}
		} elseif ( $name === $key ) {
			return true;
		}
	}
	return false;
}

/**
 * Removes options (groups too) and returns them.
 *
 * @param array    $options Options, changed.
 * @param string[] $keys    Keys.
 * @param string   $skip    Group key left as it is.
 * @return array Removed options by key.
 */
function silver_builder_take_options( &$options, $keys, $skip = '' ) {
	$taken = array();
	foreach ( $options as $name => &$option ) {
		if ( ! is_array( $option ) ) {
			continue;
		}
		if ( 'group' === ( $option['type'] ?? '' ) ) {
			if ( $name !== $skip && ! empty( $option['options'] ) ) {
				$taken += silver_builder_take_options( $option['options'], $keys );
			}
		} elseif ( in_array( $name, $keys, true ) ) {
			$taken[ $name ] = $option;
			unset( $options[ $name ] );
		}
	}
	unset( $option );
	return $taken;
}

/**
 * Background color fields: every one takes a gradient (printed as
 * background-image: silver_css_background_declarations(), get_shortcode_inline_css(),
 * silver_overlay_style(), or a "background" CSS variable); Shape divider
 * fills become an SVG gradient (silver_css_gradient_to_svg()).
 *
 * @return string[]
 */
function silver_builder_gradient_background_keys() {
	return array(
		'bg', 'bg_color', 'bg_overlay', 'image_overlay', 'text_bg', 'box_bg', 'icon_bg', 'image_bg',
		'content_bg', 'col_bg', 'initials_bg', 'trigger_bg', 'attrs_bg', 'count_bg', 'divider_fill', 'divider_top_fill',
	);
}

/**
 * Turns on the gradient of the background color fields (groups too).
 *
 * @param array $options Options, changed.
 */
function silver_builder_gradient_backgrounds( &$options ) {
	if ( ! is_array( $options ) ) {
		return;
	}
	foreach ( $options as $key => &$option ) {
		if ( ! is_array( $option ) ) {
			continue;
		}
		if ( 'group' === ( $option['type'] ?? '' ) ) {
			silver_builder_gradient_backgrounds( $option['options'] );
		} elseif ( 'colorpicker' === ( $option['type'] ?? '' ) && in_array( (string) $key, silver_builder_gradient_background_keys(), true ) ) {
			$option['gradient'] = true;
		}
	}
	unset( $option );
}

/**
 * Own radius fields of the elements (one value before): 4 corners, in the
 * order Trên trái · Trên phải · Dưới phải · Dưới trái (silver_css_radius_corners()).
 *
 * @param string $base Base tag.
 * @return string[] Key => unit of a number.
 */
function silver_builder_radius_keys( $base ) {
	$keys = array(
		'bg_radius'     => 'px',
		'border_radius' => 'px',
		'col_bg_radius' => 'px',
		'icon_radius'   => 'px',
		// Box styles: a number is % (old slider values); Terms: px.
		'image_radius'  => 'ux_terms' === $base ? 'px' : '%',
	);
	// Search: its own field (not in the Viền & bo góc group).
	if ( 'search' === $base ) {
		$keys['radius'] = 'px';
	}
	return $keys;
}

/**
 * Radius fields (groups too) as a 4-corner field.
 *
 * @param array  $options Options, changed.
 * @param string $base    Base tag.
 */
function silver_builder_radius_fields( &$options, $base ) {
	if ( ! is_array( $options ) ) {
		return;
	}
	$keys = silver_builder_radius_keys( $base );
	foreach ( $options as $key => &$option ) {
		if ( ! is_array( $option ) ) {
			continue;
		}
		if ( 'group' === ( $option['type'] ?? '' ) ) {
			silver_builder_radius_fields( $option['options'], $base );
			continue;
		}
		if ( ! isset( $keys[ (string) $key ] ) || 'margins' === ( $option['type'] ?? '' ) ) {
			continue;
		}
		$unit   = $keys[ (string) $key ];
		$field  = array(
			'type'        => 'margins',
			'heading'     => $option['heading'] ?? __( 'Bo góc', 'silver' ),
			'full_width'  => true,
			'responsive'  => ! empty( $option['responsive'] ),
			'default'     => '',
			'unit'        => $unit,
			'min'         => 0,
			'max'         => '%' === $unit ? 100 : max( 100, (int) ( $option['max'] ?? 0 ) ),
			'step'        => 1,
			'allow_empty' => true,
			'description' => __( 'Trên trái · Trên phải · Dưới phải · Dưới trái. Ô trống: theo theme.', 'silver' ) . ( '%' === $unit ? ' ' . __( 'Số = %, hoặc ghi đơn vị: 12px.', 'silver' ) : '' ),
		);
		foreach ( array( 'conditions', 'silver_tab' ) as $keep ) {
			if ( isset( $option[ $keep ] ) ) {
				$field[ $keep ] = $option[ $keep ];
			}
		}
		$option = $field;
	}
	unset( $option );
}

/**
 * An old radius value in the 4-corner form ("10" -> "10px 10px 10px 10px",
 * "-" = empty corner); an old 0 (slider default) = the theme value.
 *
 * @param mixed  $value Value.
 * @param string $unit  Unit of a number.
 * @return string
 */
function silver_builder_radius_field_value( $value, $unit ) {
	$value = trim( (string) $value );
	if ( '' === $value || '0' === $value || ! function_exists( 'silver_css_radius_corners' ) ) {
		return '0' === $value ? '' : $value;
	}
	$corners = silver_css_radius_corners( $value, $unit );
	if ( ! $corners ) {
		return '';
	}
	$parts = array();
	foreach ( array( 'top-left', 'top-right', 'bottom-right', 'bottom-left' ) as $corner ) {
		$parts[] = $corners[ $corner ] ?? '-';
	}
	return implode( ' ', $parts );
}

/**
 * Structure rules, before the option layout.
 *
 * @param array  $data Element data.
 * @param string $tag  Shortcode tag.
 * @return array
 */
function silver_builder_normalize_structure( $data, $tag ) {
	if ( empty( $data['options'] ) || ! is_array( $data['options'] ) ) {
		return $data;
	}
	$base     = preg_replace( '/_inner(?:_\d+)?$/', '', $tag );
	$options  = &$data['options'];
	$advanced = isset( $options['advanced_options']['options'] ) && is_array( $options['advanced_options']['options'] );

	// Query order and flex order: the flex one becomes flex_order.
	if ( $advanced && isset( $options['advanced_options']['options']['order'] ) && silver_builder_has_option( $options, 'order', 'advanced_options' ) ) {
		$group = array();
		foreach ( $options['advanced_options']['options'] as $key => $option ) {
			$group[ 'order' === $key ? 'flex_order' : $key ] = $option;
		}
		$options['advanced_options']['options'] = $group;
	}

	// Product lists: the product filter (Normal, Sales, Price...) only.
	if ( isset( $options['filter_posts']['options']['orderby'], $options['post_options']['options'] ) ) {
		unset( $options['post_options']['options']['orderby'], $options['post_options']['options']['order'] );
	}

	// ID / Class in Advanced (accordion had them in its content).
	$moved = silver_builder_take_options( $options, array( '_id', 'class' ), 'advanced_options' );
	if ( $moved ) {
		if ( ! $advanced ) {
			$options['advanced_options'] = array( 'type' => 'group', 'heading' => 'Advanced', 'options' => array() );
			$advanced = true;
		}
		$options['advanced_options']['options'] = $moved + $options['advanced_options']['options'];
	}

	// Default groups (silver_builder_default_groups()).
	foreach ( silver_builder_default_groups() as $group ) {
		if ( '*' !== $group['tags'] && ! in_array( $base, (array) $group['tags'], true ) ) {
			continue;
		}
		if ( silver_builder_has_option( $options, $group['marker'] ) ) {
			continue;
		}
		// The own options it replaces.
		if ( ! empty( $group['replaces'] ) ) {
			silver_builder_take_options( $options, (array) call_user_func( $group['replaces'], $base ) );
		}
		$added = (array) call_user_func( $group['build'], $base );
		if ( ! $added ) {
			continue;
		}
		if ( 'advanced' === $group['place'] ) {
			if ( ! isset( $options['advanced_options']['options'] ) ) {
				$options['advanced_options'] = array( 'type' => 'group', 'heading' => 'Advanced', 'options' => array() );
			}
			$options['advanced_options']['options'] += $added;
		} else {
			$options += $added;
		}
	}

	// Depth (old shadow levels 1-5): replaced by the Box Shadow group, same
	// levels (silver_builder_spacing_preprocess() moves the values). The menu
	// "depth" is its number of levels.
	if ( 'ux_wp_menu' !== $base && silver_builder_has_option( $options, 'shadow' ) ) {
		silver_builder_take_options( $options, array( 'depth', 'depth_hover' ) );
	}
	// Tab group "Font size" (tab titles): the Cỡ chữ of Font tiêu đề tab.
	if ( 'tabgroup' === $base ) {
		silver_builder_take_options( $options, array( 'font_size' ) );
	}

	// Background colors: a gradient too.
	silver_builder_gradient_backgrounds( $options );

	// Radius fields: 4 corners, like Bo góc of the Viền & bo góc group.
	silver_builder_radius_fields( $options, $base );

	unset( $options );
	return $data;
}
add_filter( 'ux_builder_shortcode_data', 'silver_builder_normalize_structure', 8, 2 );

/**
 * One heading per group: by its current heading.
 *
 * @param string $tag Shortcode tag (without _inner).
 * @return array
 */
function silver_builder_group_headings( $tag ) {
	$product = in_array( $tag, array( 'ux_products', 'ux_product_flip', 'ux_products_list' ), true );
	return array(
		'box'               => __( 'Hộp', 'silver' ),
		'icon'              => __( 'Biểu tượng', 'silver' ),
		'options'           => __( 'Tùy chọn', 'silver' ),
		'texts'             => __( 'Văn bản', 'silver' ),
		'texts plural'      => __( 'Văn bản (số nhiều)', 'silver' ),
		'controls'          => __( 'Điều khiển', 'silver' ),
		'behavior'          => __( 'Hành vi', 'silver' ),
		'navigation style'  => __( 'Điều hướng', 'silver' ),
		'scroll offset'     => __( 'Khoảng lệch khi cuộn', 'silver' ),
		'structured data'   => __( 'Dữ liệu cấu trúc', 'silver' ),
		'template'          => __( 'Mẫu', 'silver' ),
		'query'             => __( 'Truy vấn', 'silver' ),
		'posts'             => $product ? __( 'Sản phẩm', 'silver' ) : __( 'Bài viết', 'silver' ),
		'bài viết'          => $product ? __( 'Sản phẩm', 'silver' ) : __( 'Bài viết', 'silver' ),
		'filter posts'      => $product ? __( 'Lọc sản phẩm', 'silver' ) : __( 'Lọc bài viết', 'silver' ),
		'terms'             => __( 'Danh mục', 'silver' ),
		'social icons'      => __( 'Mạng xã hội', 'silver' ),
		'follow icons'      => __( 'Mạng xã hội', 'silver' ),
		'pagination'        => __( 'Phân trang', 'silver' ),
		'read more'         => __( 'Xem thêm', 'silver' ),
		'shape divider'     => __( 'Đường phân cách', 'silver' ),
		'thumbnail slider'  => __( 'Slider ảnh nhỏ', 'silver' ),
		'auto slide'        => __( 'Tự chạy', 'silver' ),
		'cài đặt'           => __( 'Tùy chọn', 'silver' ),
	);
}

/**
 * One heading per option: by key (only keys with one meaning everywhere),
 * then by heading for the same words written differently.
 *
 * @return array array( by key, by heading )
 */
function silver_builder_option_headings() {
	$by_key = array(
		'align'           => __( 'Căn lề', 'silver' ),
		'text_align'      => __( 'Căn chữ', 'silver' ),
		'v_align'         => __( 'Căn dọc', 'silver' ),
		'auto_slide'      => __( 'Tự chạy', 'silver' ),
		'bg_color'        => __( 'Màu nền', 'silver' ),
		'bg_overlay'      => __( 'Lớp phủ', 'silver' ),
		'border'          => __( 'Độ dày viền', 'silver' ),
		'border_color'    => __( 'Màu viền', 'silver' ),
		'border_style'    => __( 'Kiểu viền', 'silver' ),
		'radius'          => __( 'Bo góc', 'silver' ),
		'class'           => 'Class',
		'columns'         => __( 'Cột', 'silver' ),
		'custom_width'    => __( 'Chiều rộng tùy chỉnh', 'silver' ),
		'font_size'       => __( 'Cỡ chữ', 'silver' ),
		'icon_color'      => __( 'Màu biểu tượng', 'silver' ),
		'icon_gap'        => __( 'Khoảng cách biểu tượng', 'silver' ),
		'icon_pos'        => __( 'Vị trí biểu tượng', 'silver' ),
		'icon_size'       => __( 'Cỡ biểu tượng', 'silver' ),
		'image_height'    => __( 'Chiều cao', 'silver' ),
		'image_width'     => __( 'Chiều rộng', 'silver' ),
		'image_radius'    => __( 'Bo góc ảnh', 'silver' ),
		'col_bg_radius'   => __( 'Bo góc cột', 'silver' ),
		'icon_radius'     => __( 'Bo góc biểu tượng', 'silver' ),
		'image_size'      => __( 'Kích thước ảnh', 'silver' ),
		'image_hover'     => 'Hover',
		'image_hover_alt' => 'Hover Alt',
		'image_overlay'   => __( 'Lớp phủ', 'silver' ),
		'lightbox'        => 'Lightbox',
		'orderby'         => __( 'Sắp xếp theo', 'silver' ),
		'text_padding'    => 'Padding',
		'position_x'      => __( 'Ngang', 'silver' ),
		'position_y'      => __( 'Dọc', 'silver' ),
		'sticky'          => __( 'Dính khi cuộn', 'silver' ),
		'thumb_role'      => 'Thumbnail Role',
		'title_tag'       => __( 'Thẻ tiêu đề', 'silver' ),
		'tooltip'         => 'Tooltip',
		'youtube'         => 'YouTube',
		'nav_style'       => __( 'Kiểu điều hướng', 'silver' ),
		'flex_order'      => 'Order',
		'show_count'      => __( 'Hiện số lượng', 'silver' ),
		'title_size'      => __( 'Cỡ tiêu đề', 'silver' ),
		'number'          => __( 'Số lượng', 'silver' ),
	);
	$by_heading = array(
		'height'     => __( 'Chiều cao', 'silver' ),
		'cao'        => __( 'Chiều cao', 'silver' ),
		'width'      => __( 'Chiều rộng', 'silver' ),
		'rộng'       => __( 'Chiều rộng', 'silver' ),
		'size'       => __( 'Kích thước', 'silver' ),
		'style'      => __( 'Kiểu', 'silver' ),
		'color'      => __( 'Màu', 'silver' ),
		'columns'    => __( 'Cột', 'silver' ),
		'title'      => __( 'Tiêu đề', 'silver' ),
		'text'       => __( 'Văn bản', 'silver' ),
		'link'       => __( 'Liên kết', 'silver' ),
		'offset'     => __( 'Bỏ qua (offset)', 'silver' ),
		'bỏ qua'     => __( 'Bỏ qua (offset)', 'silver' ),
		'effects'    => __( 'Hiệu ứng', 'silver' ),
		'hover'      => 'Hover',
		'display'    => __( 'Hiển thị', 'silver' ),
		'type'       => __( 'Loại', 'silver' ),
		'icon'       => __( 'Biểu tượng', 'silver' ),
		'label'      => __( 'Nhãn', 'silver' ),
		'admin label' => __( 'Nhãn', 'silver' ),
		'depth hover' => 'Depth :hover',
		'hover depth' => 'Depth :hover',
	);
	return array( $by_key, $by_heading );
}

/**
 * Headings, in groups too.
 *
 * @param array  $options Options.
 * @param string $tag     Shortcode tag (without _inner).
 * @return array
 */
function silver_builder_normalize_option_headings( $options, $tag ) {
	static $maps = null;
	if ( null === $maps ) {
		$maps = silver_builder_option_headings();
	}
	list( $by_key, $by_heading ) = $maps;
	$groups = silver_builder_group_headings( $tag );

	foreach ( $options as $key => $option ) {
		if ( ! is_array( $option ) ) {
			continue;
		}
		$heading = is_string( $option['heading'] ?? null ) ? $option['heading'] : '';
		$lower   = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $heading ) ) : strtolower( trim( $heading ) );
		if ( 'group' === ( $option['type'] ?? '' ) ) {
			if ( isset( $groups[ $lower ] ) ) {
				$options[ $key ]['heading'] = $groups[ $lower ];
			}
			if ( ! empty( $option['options'] ) && is_array( $option['options'] ) ) {
				$options[ $key ]['options'] = silver_builder_normalize_option_headings( $option['options'], $tag );
			}
			continue;
		}
		// Old options keep the heading saying so.
		if ( false !== strpos( $heading, 'cũ' ) ) {
			continue;
		}
		// Query order (a choice), not Advanced > Order (a number).
		if ( 'order' === $key && in_array( $option['type'] ?? '', array( 'select', 'radio-buttons' ), true ) ) {
			$options[ $key ]['heading'] = __( 'Thứ tự', 'silver' );
		} elseif ( isset( $by_key[ $key ] ) ) {
			$options[ $key ]['heading'] = $by_key[ $key ];
		} elseif ( isset( $by_heading[ $lower ] ) ) {
			$options[ $key ]['heading'] = $by_heading[ $lower ];
		}
	}
	return $options;
}

/**
 * Headings, after the option layout.
 *
 * @param array  $data Element data.
 * @param string $tag  Shortcode tag.
 * @return array
 */
function silver_builder_normalize_headings( $data, $tag ) {
	if ( empty( $data['options'] ) || ! is_array( $data['options'] ) ) {
		return $data;
	}
	$data['options'] = silver_builder_normalize_option_headings( $data['options'], preg_replace( '/_inner(?:_\d+)?$/', '', $tag ) );
	return $data;
}
add_filter( 'ux_builder_shortcode_data', 'silver_builder_normalize_headings', 11, 2 );

/**
 * Decorative border (Section, Col, Text box, Banner, Testimonial: a frame
 * drawn over the element, with an offset and a hover effect) and the other
 * corner options of the element (Container clip, Col background radius) in
 * the Viền & bo góc group, after the headings (priority 11).
 *
 * @param array  $data Element data.
 * @param string $tag  Shortcode tag.
 * @return array
 */
function silver_builder_decorative_border( $data, $tag ) {
	$options = &$data['options'];
	if ( ! isset( $options['silver_frame_options']['options'] ) || ! is_array( $options['silver_frame_options']['options'] ) ) {
		return $data;
	}
	$fields = array(
		'border'        => array( __( 'Viền trang trí', 'silver' ), __( 'Khung vẽ đè lên element, có khoảng lệch và hiệu ứng hover.', 'silver' ) ),
		'border_margin' => array( __( 'Khoảng lệch viền', 'silver' ), '' ),
		'border_style'  => array( __( 'Kiểu viền trang trí', 'silver' ), '' ),
		'border_radius' => array( __( 'Bo góc viền trang trí', 'silver' ), '' ),
		'border_color'  => array( __( 'Màu viền trang trí', 'silver' ), '' ),
		'border_hover'  => array( __( 'Hiệu ứng hover', 'silver' ), '' ),
	);
	foreach ( $options as $key => &$group ) {
		if ( 'silver_frame_options' === $key || 'group' !== ( $group['type'] ?? '' ) || ! isset( $group['options']['border_margin'] ) ) {
			continue;
		}
		foreach ( $fields as $name => $text ) {
			if ( ! isset( $group['options'][ $name ] ) ) {
				continue;
			}
			$option            = $group['options'][ $name ];
			$option['heading'] = $text[0];
			// Shown like the other options of the group (not only with a width).
			unset( $option['conditions'] );
			if ( '' !== $text[1] ) {
				$option['description'] = $text[1];
			}
			$options['silver_frame_options']['options'][ $name ] = $option;
			unset( $group['options'][ $name ] );
		}
		if ( empty( $group['options'] ) ) {
			unset( $options[ $key ] );
		}
		break;
	}
	unset( $group );

	// Other corner options of the element itself.
	$corners = array(
		'radius_clip' => __( 'Cắt nội dung theo bo góc', 'silver' ),
		'bg_radius'   => __( 'Bo góc nền', 'silver' ),
	);
	foreach ( $options as $key => &$group ) {
		if ( 'silver_frame_options' === $key || 'group' !== ( $group['type'] ?? '' ) || empty( $group['options'] ) || ! is_array( $group['options'] ) ) {
			continue;
		}
		foreach ( $corners as $name => $heading ) {
			if ( isset( $group['options'][ $name ] ) ) {
				$option            = $group['options'][ $name ];
				$option['heading'] = $heading;
				// Right after Bo góc.
				$frame = array();
				foreach ( $options['silver_frame_options']['options'] as $field => $value ) {
					$frame[ $field ] = $value;
					if ( 'radius' === $field ) {
						$frame[ $name ] = $option;
					}
				}
				$options['silver_frame_options']['options'] = $frame + array( $name => $option );
				unset( $group['options'][ $name ] );
			}
		}
	}
	unset( $group );

	// Headings that were the same as another option of the group.
	$base     = preg_replace( '/_inner(?:_\d+)?$/', '', $tag );
	$headings = array(
		'featured_box' => array( 'img' => __( 'Ảnh biểu tượng', 'silver' ), 'font_size' => __( 'Cỡ chữ có sẵn', 'silver' ) ),
		'testimonial'  => array( 'font_size' => __( 'Cỡ chữ có sẵn', 'silver' ) ),
		'ux_toc'       => array( 'levels' => __( 'Cấp tiêu đề', 'silver' ) ),
	);
	foreach ( array( 'section', 'ux_banner' ) as $divider_tag ) {
		foreach ( array( 'top' => __( 'trên', 'silver' ), '' => __( 'dưới', 'silver' ) ) as $side => $label ) {
			$prefix = 'divider' . ( $side ? '_' . $side : '' );
			$headings[ $divider_tag ] = ( $headings[ $divider_tag ] ?? array() ) + array(
				$prefix . '_height'   => sprintf( __( 'Chiều cao (%s)', 'silver' ), $label ),
				$prefix . '_width'    => sprintf( __( 'Chiều rộng (%s)', 'silver' ), $label ),
				$prefix . '_fill'     => sprintf( __( 'Màu tô (%s)', 'silver' ), $label ),
				$prefix . '_flip'     => sprintf( __( 'Lật (%s)', 'silver' ), $label ),
				$prefix . '_to_front' => sprintf( __( 'Nằm trên nội dung (%s)', 'silver' ), $label ),
			);
		}
	}
	if ( isset( $headings[ $base ] ) ) {
		foreach ( $options as &$group ) {
			if ( 'group' !== ( $group['type'] ?? '' ) || empty( $group['options'] ) || ! is_array( $group['options'] ) ) {
				continue;
			}
			foreach ( $headings[ $base ] as $name => $heading ) {
				if ( isset( $group['options'][ $name ] ) ) {
					$group['options'][ $name ]['heading'] = $heading;
				}
			}
		}
		unset( $group );
	}

	// Hộp group left with its background only (Icon Box / Image Box): in Màu & Nền.
	if ( isset( $options['box_options']['options'] ) && array( 'box_bg' ) === array_keys( (array) $options['box_options']['options'] ) ) {
		$bg = $options['box_options']['options']['box_bg'];
		$bg['heading'] = __( 'Màu nền', 'silver' );
		if ( isset( $options['silver_style_options']['options'] ) ) {
			$options['silver_style_options']['options'] = array( 'box_bg' => $bg ) + $options['silver_style_options']['options'];
			unset( $options['box_options'] );
		} else {
			// No Màu & Nền group: the Hộp group becomes it, in place.
			$group = array(
				'type'       => 'group',
				'heading'    => __( 'Màu & Nền', 'silver' ),
				'options'    => array( 'box_bg' => $bg ),
				'silver_tab' => 'style',
			);
			$renamed = array();
			foreach ( $options as $key => $value ) {
				$renamed[ 'box_options' === $key ? 'silver_style_options' : $key ] = 'box_options' === $key ? $group : $value;
			}
			$options = $renamed;
		}
	}
	unset( $options );
	return $data;
}
add_filter( 'ux_builder_shortcode_data', 'silver_builder_decorative_border', 12, 2 );

/**
 * Every border color option of every element (border_color, item_border_color,
 * line_color, item_divider_color, button_border_color_hover, ...): the theme
 * swatches with the default border color of the theme
 * (shortcodes/helpers/colors-border.php).
 *
 * @param array  $data Element data.
 * @param string $tag  Shortcode tag.
 * @return array
 */
function silver_builder_border_color_helpers( $data, $tag ) {
	static $helpers = null;
	if ( empty( $data['options'] ) || ! is_array( $data['options'] ) ) {
		return $data;
	}
	if ( null === $helpers ) {
		$helpers = require __DIR__ . '/shortcodes/helpers/colors-border.php';
	}
	$walk = static function ( array $options ) use ( &$walk, $helpers ) {
		foreach ( $options as $name => $option ) {
			if ( ! is_array( $option ) ) {
				continue;
			}
			if ( ! empty( $option['options'] ) && is_array( $option['options'] ) && 'group' === ( $option['type'] ?? '' ) ) {
				$options[ $name ]['options'] = $walk( $option['options'] );
			} elseif ( 'colorpicker' === ( $option['type'] ?? '' ) && preg_match( '/(border|divider|(^|_)line).*color|_border$/', (string) $name ) ) {
				$options[ $name ]['helpers'] = $helpers;
			}
		}
		return $options;
	};
	$data['options'] = $walk( $data['options'] );
	return $data;
}
add_filter( 'ux_builder_shortcode_data', 'silver_builder_border_color_helpers', 13, 2 );
