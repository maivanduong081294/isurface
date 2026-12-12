<?php
/**
 * Same group layout for the settings of Builder elements:
 * Nội dung > Bố cục > Font > Màu & Nền > Liên kết > Hiệu ứng > Advanced.
 *
 * Only the panel changes: option keys are the shortcode attributes and stay
 * the same, so saved content keeps working. Elements listed in
 * silver_builder_option_layout_map() are regrouped when they register
 * (ux_builder_shortcode_data); the others keep their own layout.
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sections in panel order: key => heading.
 *
 * @return array
 */
function silver_builder_option_sections() {
	return array(
		'content'  => __( 'Nội dung', 'silver' ),
		'layout'   => __( 'Bố cục', 'silver' ),
		'font'     => __( 'Font', 'silver' ),
		'style'    => __( 'Màu & Nền', 'silver' ),
		'link'     => __( 'Liên kết', 'silver' ),
		'effects'  => __( 'Hiệu ứng', 'silver' ),
		'advanced' => __( 'Advanced', 'silver' ),
	);
}

/**
 * Section of each option, per element, in panel order. "@group" takes the
 * options of an existing group. Options and groups not listed go by
 * silver_builder_option_section_guess().
 *
 * @return array
 */
function silver_builder_option_layout_map() {
	return apply_filters( 'silver_builder_option_layout_map', array(
		'col'          => array(
			'content' => array( 'label', 'tooltip' ),
			'layout'  => array( 'span', 'width_mode', 'custom_width', 'max_width', 'force_first', 'fill_height', 'align', 'padding', 'margin', 'divider' ),
			'style'   => array( 'color', 'bg_color', 'bg_radius', 'text_depth', 'depth', 'depth_hover', '@border_options' ),
			'effects' => array( 'animate', 'hover', 'parallax', 'sticky', 'sticky_mode' ),
		),
		'featured_box' => array(
			'content' => array( 'title', 'title_tag', 'title_small', 'title_small_tag', 'icon_type', 'img', 'inline_svg', 'icon', 'tooltip' ),
			'layout'  => array( 'pos', 'box_align', 'img_width', 'icon_ratio', 'icon_gap', 'icon_padding', 'text_gap', 'margin' ),
			'font'    => array( 'font_size' ),
			// The Box group (Hộp) stays whole, like on the Image Box.
			'style'   => array( 'title_color', 'title_small_color', 'icon_color', 'icon_bg', 'icon_border', 'icon_radius' ),
		),
		'row'          => array(
			'content' => array( 'label' ),
			'layout'  => array( 'style', 'col_style', 'width', 'custom_width', 'v_align', 'h_align', 'flex_wrap', 'flex_reverse', 'row_gap', 'column_gap', 'padding' ),
			'style'   => array( 'col_bg', 'col_bg_radius', 'depth', 'depth_hover' ),
		),
		'button'       => array(
			'content' => array( 'text' ),
			'layout'  => array( 'style', 'size', 'padding', 'expand' ),
			'font'    => array( 'letter_case' ),
			'style'   => array( 'color', 'radius', 'depth', 'depth_hover' ),
			'effects' => array( 'animate' ),
		),
		'title'        => array(
			'content' => array( 'text_source', 'text', 'highlight_text', 'tag_name', 'icon' ),
			'layout'  => array( 'style', 'text_align', 'width', 'margin_top', 'margin_bottom' ),
			'font'    => array( 'size' ),
			'style'   => array( 'color', 'highlight_color' ),
		),
	) );
}

/**
 * Text colors added to elements that have a background color but no text
 * color: tag => option key => heading. Printed per screen by
 * silver_shortcode_responsive_colors().
 *
 * @return array
 */
function silver_builder_added_text_colors() {
	return array(
		'ux_container' => array( 'text_color' => __( 'Màu chữ', 'silver' ) ),
		'ux_banner'    => array( 'text_color' => __( 'Màu chữ', 'silver' ) ),
		'ux_hotspot'   => array( 'text_color' => __( 'Màu chữ', 'silver' ) ),
		'search'       => array( 'text_color' => __( 'Màu chữ ô tìm kiếm', 'silver' ) ),
		'map'          => array( 'content_color' => __( 'Màu chữ khung nội dung', 'silver' ) ),
		'row'          => array( 'col_color' => __( 'Màu chữ cột', 'silver' ) ),
	) + array_fill_keys( array_keys( silver_builder_legacy_text_schemes() ), array( 'font_color' => __( 'Màu chữ', 'silver' ) ) );
}

/**
 * Elements whose Light / Dark text option gives way to a color (Màu chữ,
 * font_color): tag => array( option key, default ). The old option is only
 * shown while a value other than its default is set (blocks made before keep
 * their class "dark" / "light").
 *
 * @return array
 */
function silver_builder_legacy_text_schemes() {
	$box = array( 'text_color', 'light' );
	return array(
		'section'               => array( 'dark', 'false' ),
		'col'                   => array( 'color', 'dark' ),
		'text_box'              => array( 'text_color', 'light' ),
		'message_box'           => array( 'text_color', 'dark' ),
		'page_header'           => array( 'text_color', 'light' ),
		'ux_price_table'        => array( 'color', 'light' ),
		'ux_countdown'          => array( 'color', 'dark' ),
		// Box styles (text of the items of the grids).
		'blog_posts'            => $box,
		'team_member'           => $box,
		'ux_gallery'            => $box,
		'ux_image_box'          => $box,
		'ux_pages'              => $box,
		'ux_portfolio'          => $box,
		'ux_products'           => $box,
		'ux_product_categories' => $box,
		'ux_posts'              => $box, // Without a template (Blog posts layout).
	);
}

/**
 * Hides the old Light / Dark option (in groups too) unless it holds a value
 * other than its default; its heading says it is the old one.
 *
 * @param array  $options Options.
 * @param string $key     Option key.
 * @param string $default Default value.
 * @return array
 */
function silver_builder_hide_legacy_scheme( $options, $key, $default ) {
	foreach ( $options as $name => $option ) {
		if ( 'group' === ( $option['type'] ?? '' ) && ! empty( $option['options'] ) ) {
			$options[ $name ]['options'] = silver_builder_hide_legacy_scheme( $option['options'], $key, $default );
		} elseif ( $name === $key && 'radio-buttons' === ( $option['type'] ?? '' ) ) {
			$condition = $key . ' !== "' . $default . '"';
			$current   = empty( $option['conditions'] ) ? '' : (string) $option['conditions'];
			if ( '' !== $current ) {
				// Brackets only when needed (|| in the condition).
				$condition = ( false !== strpos( $current, '||' ) ? '(' . $current . ')' : $current ) . ' && ' . $condition;
			}
			$options[ $name ]['conditions'] = $condition;
			$options[ $name ]['heading']    = ( is_string( $option['heading'] ?? null ) ? $option['heading'] : 'Color' ) . ' (cũ, dùng Màu chữ)';
		}
	}
	return $options;
}

/**
 * Color options per screen: adds the missing text colors and makes the
 * colors of silver_responsive_color_map() responsive.
 *
 * @param array  $data Element data.
 * @param string $tag  Shortcode tag.
 * @return array
 */
function silver_builder_responsive_colors( $data, $tag ) {
	$tag = preg_replace( '/_inner(?:_\d+)?$/', '', $tag );
	if ( empty( $data['options'] ) || ! is_array( $data['options'] ) || ! function_exists( 'silver_responsive_color_map' ) ) {
		return $data;
	}
	foreach ( silver_builder_added_text_colors()[ $tag ] ?? array() as $key => $heading ) {
		$data['options'][ $key ] = array(
			'type'       => 'colorpicker',
			'heading'    => $heading,
			'responsive' => true,
			'alpha'      => true,
			'format'     => 'rgb',
			'position'   => 'bottom right',
			'helpers'    => require __DIR__ . '/shortcodes/helpers/colors-text.php',
		);
		// Posts: the box text only exists without a UX Block template.
		if ( 'ux_posts' === $tag ) {
			$data['options'][ $key ]['conditions'] = '!template';
		}
	}
	$legacy = silver_builder_legacy_text_schemes()[ $tag ] ?? null;
	if ( $legacy ) {
		$data['options'] = silver_builder_hide_legacy_scheme( $data['options'], $legacy[0], $legacy[1] );
	}
	// Colors the element already prints per screen, without the option saying so.
	$native = array(
		'map'           => array( 'content_bg' ),
		'ux_mega_menu'  => array( 'trigger_bg', 'trigger_color' ),
		'ux_quick_cart' => array( 'count_bg', 'count_color' ),
		'ux_gallery'    => array( 'image_overlay' ),
		'row'           => array( 'col_bg' ),
		'section'       => array( 'divider_top_fill', 'divider_fill' ),
		'ux_banner'     => array( 'divider_top_fill', 'divider_fill' ),
		'ux_image'      => array( 'bg_color', 'border_color' ),
		'featured_box'  => array( 'box_bg', 'box_border_color' ),
	);
	$map = silver_responsive_color_map( $tag ) + array_fill_keys( $native[ $tag ] ?? array(), true );
	if ( $map ) {
		$data['options'] = silver_builder_mark_responsive( $data['options'], $map );
	}
	return $data;
}
add_filter( 'ux_builder_shortcode_data', 'silver_builder_responsive_colors', 5, 2 );

/**
 * Sets "responsive" on the color options listed in $map, in groups too.
 *
 * @param array $options Options.
 * @param array $map     Option key => data.
 * @return array
 */
function silver_builder_mark_responsive( $options, $map ) {
	foreach ( $options as $key => $option ) {
		if ( 'group' === ( $option['type'] ?? '' ) && ! empty( $option['options'] ) ) {
			$options[ $key ]['options'] = silver_builder_mark_responsive( $option['options'], $map );
		} elseif ( isset( $map[ $key ] ) && 'colorpicker' === ( $option['type'] ?? '' ) ) {
			$options[ $key ]['responsive'] = true;
		}
	}
	return $options;
}

/**
 * Elements that keep their own layout (very few options, or a layout of
 * their own that the sections would not improve).
 *
 * @return string[]
 */
function silver_builder_option_layout_skip() {
	return apply_filters( 'silver_builder_option_layout_skip', array() );
}

/**
 * What happens to an existing group of an element:
 * - a section key: its options join that section as they are (Liên kết, Font, Advanced);
 * - "split": a layout-like group (Bố cục, Layout, Style, Nền, Viền,
 *   Typography...): each option goes to its own section;
 * - '': a group about one feature (Query, Slider, Hình ảnh, Social Icons...)
 *   stays whole, after Bố cục.
 *
 * @param string $key   Group key.
 * @param array  $group Group option.
 * @return string
 */
function silver_builder_group_section( $key, $group ) {
	if ( preg_match( '/^link_(options|group)$/', $key ) ) {
		return 'link';
	}
	if ( 'font_options' === $key ) {
		return 'font';
	}
	if ( 'advanced_options' === $key ) {
		return 'advanced';
	}
	$heading = is_string( $group['heading'] ?? null ) ? mb_strtolower( trim( $group['heading'] ) ) : '';
	$split   = array( 'nội dung', 'content', 'bố cục', 'layout', 'style', 'kiểu', 'màu & nền', 'background', 'nền', 'viền', 'border', 'typography' );
	if ( in_array( $heading, $split, true ) || preg_match( '/^(layout|layout_box|style|background|bg|border|typography|content)_options$/', $key ) ) {
		return 'split';
	}
	return '';
}

/**
 * Whether a feature group holds the data of the element (which posts, terms,
 * template...): shown right after Nội dung.
 *
 * @param string $key   Group key.
 * @param array  $group Group option.
 * @return bool
 */
function silver_builder_is_data_group( $key, $group ) {
	$text = mb_strtolower( $key . ' ' . ( is_string( $group['heading'] ?? null ) ? $group['heading'] : '' ) );
	return (bool) preg_match( '/template|query|bài viết|post_options|posts|bao gồm|include|lọc|filter|terms|hashtag|^options|texts/u', $text );
}

/**
 * Section of an option that the element map does not list, from its key.
 *
 * @param string $key Option key.
 * @return string
 */
function silver_builder_option_section_guess( $key ) {
	$patterns = array(
		'effects' => '/^(animate|(image_)?hover|parallax|sticky|effect)/',
		'font'    => '/^(font_size|font_weight|font_style|line_height|letter_case|text_size|title_size|title_style|title_case|uppercase|text_transform)$/',
		'style'   => '/(color|_bg$|^bg$|^bg_|border|radius|depth|shadow|opacity|overlay|saturation|^dark$|^mask$)/',
		'layout'  => '/(width|height|padding|margin|align|gap|spacing|pos$|position|span|columns?$|^col_style$|^flex_|^size$|^scale$|^rotate$|^expand$|^type$|^grid$|^layout$|direction|^wrap$|justify|^grid_rows$|_divided$|distribute)/',
	);
	foreach ( $patterns as $section => $pattern ) {
		if ( preg_match( $pattern, $key ) ) {
			return $section;
		}
	}
	return 'content';
}

/**
 * Options of a group, with the group conditions and requirement passed down
 * (UX Builder applies them to the options of a group).
 *
 * @param array $group Group option.
 * @return array
 */
function silver_builder_group_children( $group ) {
	$children = array();
	foreach ( (array) ( $group['options'] ?? array() ) as $key => $option ) {
		if ( ! empty( $group['conditions'] ) ) {
			$option['conditions'] = ! empty( $option['conditions'] )
				? '(' . $option['conditions'] . ') && (' . $group['conditions'] . ')'
				: $group['conditions'];
		}
		if ( ! empty( $group['require'] ) && empty( $option['require'] ) ) {
			$option['require'] = $group['require'];
		}
		$children[ $key ] = $option;
	}
	return $children;
}

/**
 * Regroups the options of an element.
 *
 * @param array  $data Element data.
 * @param string $tag  Shortcode tag.
 * @return array
 */
function silver_builder_option_layout( $data, $tag ) {
	$tag = preg_replace( '/_inner(?:_\d+)?$/', '', $tag );
	if ( empty( $data['options'] ) || ! is_array( $data['options'] ) || in_array( $tag, silver_builder_option_layout_skip(), true ) ) {
		return $data;
	}
	// Elements without a map: every option by silver_builder_option_section_guess().
	$map = silver_builder_option_layout_map()[ $tag ] ?? array();

	// Pool of options: layout-like groups are opened, others stay whole.
	$pool  = array();
	$whole = array(); // Group key => section ('' = feature group).
	foreach ( $data['options'] as $key => $option ) {
		if ( 'group' !== ( $option['type'] ?? '' ) ) {
			$pool[ $key ] = $option;
			continue;
		}
		$section = silver_builder_group_section( $key, $option );
		if ( 'split' === $section ) {
			$pool += silver_builder_group_children( $option );
		} else {
			$pool[ $key ]  = $option;
			$whole[ $key ] = $section;
		}
	}

	$sections = array_fill_keys( array_keys( silver_builder_option_sections() ), array() );
	$features = array();
	$placed   = array();

	// Listed options first, in the order of the map ("@group": its options).
	foreach ( $map as $section => $keys ) {
		foreach ( $keys as $key ) {
			$open = '@' === $key[0];
			$key  = ltrim( $key, '@' );
			if ( ! isset( $pool[ $key ] ) ) {
				continue;
			}
			$sections[ $section ] += $open ? silver_builder_group_children( $pool[ $key ] ) : array( $key => $pool[ $key ] );
			$placed[ $key ]        = true;
		}
	}

	// Then the others, in their own order.
	foreach ( $pool as $key => $option ) {
		if ( isset( $placed[ $key ] ) ) {
			continue;
		}
		if ( isset( $whole[ $key ] ) ) {
			if ( '' === $whole[ $key ] ) {
				$features[ $key ] = $option;
			} else {
				$sections[ $whole[ $key ] ] += silver_builder_group_children( $option );
			}
			continue;
		}
		$sections[ silver_builder_option_section_guess( $key ) ][ $key ] = $option;
	}

	// Small elements (5 options or less, counting the options of groups)
	// keep their own layout.
	$count = 0;
	foreach ( $pool as $option ) {
		$count += 'group' === ( $option['type'] ?? '' ) ? count( (array) ( $option['options'] ?? array() ) ) : 1;
	}
	if ( ! $features && $count <= 5 ) {
		// Options outside groups next to groups (Advanced): in a Nội dung group.
		$loose = array_filter( $data['options'], static function ( $option ) {
			return is_array( $option ) && 'group' !== ( $option['type'] ?? '' );
		} );
		if ( $loose && count( $loose ) < count( $data['options'] ) ) {
			$data['options'] = array(
				'silver_content_options' => array(
					'type'    => 'group',
					'heading' => silver_builder_option_sections()['content'],
					'options' => $loose,
				),
			) + array_diff_key( $data['options'], $loose );
		}
		return $data;
	}

	// Same place in every element: the Box (Hộp) and Box Shadow groups after
	// the other feature groups; Định vị and Biến đổi right before Advanced.
	foreach ( array( 'silver_spacing_options', 'silver_frame_options', 'box_options', 'shadow_options' ) as $last ) {
		if ( isset( $features[ $last ] ) ) {
			$group = $features[ $last ];
			unset( $features[ $last ] );
			$features[ $last ] = $group;
		}
	}
	$tail = array_intersect_key( $features, array_flip( array( 'silver_pos_options', 'silver_transform_options' ) ) );
	$features = array_diff_key( $features, $tail );

	$options = array();
	foreach ( silver_builder_option_sections() as $section => $heading ) {
		if ( 'advanced' === $section ) {
			$options += $tail;
		}
		if ( 'font' === $section && $sections[ $section ] ) {
			// One group per text part: Font chung, Font tiêu đề...
			$options += silver_builder_font_groups( $tag, $sections[ $section ] );
		} elseif ( $sections[ $section ] ) {
			$options[ 'silver_' . $section . '_options' ] = array(
				'type'    => 'group',
				'heading' => $heading,
				'options' => $sections[ $section ],
			);
		}
		// Data groups (Template, Query, Lọc...) right after Nội dung, other
		// feature groups (Slider, Hình ảnh...) right after Bố cục.
		if ( 'content' === $section || 'layout' === $section ) {
			$options += array_filter( $features, static function ( $group, $key ) use ( $section ) {
				return ( 'content' === $section ) === silver_builder_is_data_group( $key, $group );
			}, ARRAY_FILTER_USE_BOTH );
		}
	}
	$data['options'] = silver_builder_option_tabs( $options + $tail );

	return $data;
}
add_filter( 'ux_builder_shortcode_data', 'silver_builder_option_layout', 10, 2 );

/**
 * Tab of each group of the panel (assets/js/builder/custom/option-tabs.js):
 * "content" (what the element shows and how it is laid out), "style" (how it
 * looks) or "advanced" (effects, position, transform, Advanced).
 *
 * @param string $key Group key.
 * @return string
 */
function silver_builder_option_tab( $key ) {
	if ( in_array( $key, array( 'silver_effects_options', 'silver_pos_options', 'silver_transform_options', 'silver_advanced_options', 'advanced_options' ), true ) ) {
		return 'advanced';
	}
	if ( 0 === strpos( $key, 'silver_font_' ) || in_array( $key, array( 'silver_style_options', 'silver_spacing_options', 'silver_frame_options', 'box_options', 'shadow_options' ), true ) ) {
		return 'style';
	}
	return 'content';
}

/**
 * Sets the tab ("silver_tab") of the top-level groups.
 *
 * @param array $options Options of the element.
 * @return array
 */
function silver_builder_option_tabs( $options ) {
	foreach ( $options as $key => $option ) {
		if ( is_array( $option ) && 'group' === ( $option['type'] ?? '' ) ) {
			// A feature group may name its tab (Table: Hàng tiêu đề... in Kiểu).
			$options[ $key ]['silver_tab'] = in_array( $option['silver_tab'] ?? '', array( 'content', 'style', 'advanced' ), true )
				? $option['silver_tab']
				: silver_builder_option_tab( (string) $key );
		}
	}
	return $options;
}

/**
 * The Font section split by text part (silver_font_size_parts()): "Font
 * chung" (common font, plus the element's own font options), then "Font
 * tiêu đề", "Font phụ đề"... Each group has the 4 fields of its part, without
 * the "Tiêu đề: " prefix of the single group. An element without text parts
 * keeps one "Font" group.
 *
 * @param string $tag     Shortcode tag.
 * @param array  $options Options of the Font section.
 * @return array Groups, keyed silver_font_{part}_options.
 */
function silver_builder_font_groups( $tag, $options ) {
	$parts = function_exists( 'silver_font_size_parts' ) ? silver_font_size_parts( $tag ) : array();
	if ( ! $parts ) {
		return array(
			'silver_font_options' => array(
				'type'    => 'group',
				'heading' => __( 'Font', 'silver' ),
				'options' => $options,
			),
		);
	}

	$suffix = '_(?:font_size|line_height|font_weight|font_style)(?:__(?:sm|md|ml|lg))?$';
	$groups = array( 'base' => array() );
	foreach ( array_keys( $parts ) as $part ) {
		$groups[ $part ] = array();
	}
	foreach ( $options as $key => $option ) {
		$part = 'base';
		foreach ( array_keys( $parts ) as $name ) {
			if ( preg_match( '/^' . preg_quote( $name, '/' ) . $suffix . '/', $key ) ) {
				$part = $name;
				break;
			}
		}
		// "Tiêu đề: Font size" -> "Font size": the group says which part it is.
		if ( 'base' !== $part || preg_match( '/^base' . $suffix . '/', $key ) ) {
			$option['heading'] = preg_replace( '/^[^:]+:\s*/u', '', (string) ( $option['heading'] ?? '' ) );
		}
		$groups[ $part ][ $key ] = $option;
	}

	$result = array();
	foreach ( $groups as $part => $fields ) {
		if ( ! $fields ) {
			continue;
		}
		$result[ 'silver_font_' . $part . '_options' ] = array(
			'type'    => 'group',
			/* translators: %s: text part, e.g. "tiêu đề". */
			'heading' => 'base' === $part ? __( 'Font chung', 'silver' ) : sprintf( __( 'Font %s', 'silver' ), mb_strtolower( $parts[ $part ][1] ) ),
			'options' => $fields,
		);
	}
	return $result;
}

/**
 * Tabs of the element panel (Nội dung / Kiểu / Nâng cao) and empty sides of
 * the Khoảng cách fields, in the editor.
 */
add_action( 'ux_builder_enqueue_scripts', function ( $context ) {
	if ( 'editor' !== $context ) {
		return;
	}
	foreach ( array( 'option-tabs', 'option-spacing' ) as $name ) {
		$file = '/assets/js/builder/custom/' . $name . '.js';
		wp_enqueue_script( 'silver-builder-' . $name, get_template_directory_uri() . $file,
			array( 'ux-builder-core' ), filemtime( get_template_directory() . $file ), true );
	}
}, 20 );
