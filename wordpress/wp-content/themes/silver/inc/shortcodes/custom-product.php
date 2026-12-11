<?php

add_shortcode( 'ux_product_gallery', function ( $atts ) {
	extract( ux_builder_shortcode_atts( array(
		'style'       => 'normal',
		'grid_layout' => '',
		'slider_type' => '',
	), $atts ) );

	if ( ! is_product() ) {
		return null;
	}

	add_filter( 'theme_mod_product_image_style', function () use ( $style ) {
		if ( ! in_array( $style, [ 'normal', 'vertical' ], true ) ) {
			return 'normal';
		}
		return $style;
	} );

	add_filter( 'theme_mod_product_layout', function () use ( $style ) {
		$layout = '';

		if ( $style === 'full-width' ) $layout = 'gallery-wide';
		if ( $style === 'stacked' ) $layout = 'stacked-right';

		return $layout;
	} );

	add_filter( 'theme_mod_product_gallery_grid_layout', function () use ( $grid_layout ) {
		if ( ! in_array( $grid_layout, [ '', '1-2', '2', '3-1-2' ], true ) ) {
			return '';
		}
		return $grid_layout;
	} );

	add_filter( 'theme_mod_product_gallery_slider_type', function () use ( $slider_type ) {
		if ( ! in_array( $slider_type, [ '', 'fade' ], true ) ) {
			return '';
		}
		return $slider_type;
	} );

	ob_start();
	wc_get_template_part( 'single-product/product-image' );

	return ob_get_clean();
} );

add_shortcode( 'ux_product_title', function ( $atts ) {
	extract( ux_builder_shortcode_atts( array(
		'size'      => false,
		'divider'   => '',
		'case'      => 'normal',
		'uppercase' => false,
	), $atts ) );

	if ( ! is_product() ) {
		return null;
	}

	// '' = as the default layout (no divider with the buy box); "true" / "false" = forced.
	$divider_filter = null;
	if ( in_array( $divider, array( 'true', 'false', true, false ), true ) ) {
		$show           = in_array( $divider, array( 'true', true ), true );
		$divider_filter = static function () use ( $show ) {
			return $show ? 1 : 0;
		};
		add_filter( 'theme_mod_product_title_divider', $divider_filter );
	}

	$classes = array( 'product-title-container' );
	if ( $size ) {
		$classes[] = 'is-' . $size;
	}
	if ( $uppercase ) {
		$classes[] = 'is-uppercase';
	}

	ob_start();
	echo '<div class="' . esc_attr( implode( ' ', $classes ) ) . '">';
	woocommerce_template_single_title();
	echo '</div>';
	if ( $divider_filter ) {
		remove_filter( 'theme_mod_product_title_divider', $divider_filter );
	}

	return ob_get_clean();
} );

add_shortcode( 'ux_product_rating', function ( $atts ) {
	extract( ux_builder_shortcode_atts( array(
		'size'  => 'normal',
		'count' => false,
		'style' => 'inline',
	), $atts ) );

	if ( ! is_product() ) {
		return null;
	}

	add_filter( 'theme_mod_product_info_review_count', function () use ( $count ) {
		return $count === 'true';
	} );

	add_filter( 'theme_mod_product_info_review_count_style', function () use ( $style ) {
		if ( ! in_array( $style, [ 'tooltip', 'stacked', 'inline' ], true ) ) {
			return 'inline';
		}
		return $style;
	} );

	ob_start();
	woocommerce_template_single_rating();

	return ob_get_clean();
} );

add_shortcode( 'ux_product_hook', function ( $atts ) {
	extract( ux_builder_shortcode_atts( array(
		'hook' => 'woocommerce_single_product_summary',
	), $atts ) );

	if ( ! is_product() ) {
		return null;
	}

	$hooks = array_keys( apply_filters( 'silver_custom_product_single_product_hooks', [
		'woocommerce_before_single_product_summary' => 'woocommerce_before_single_product_summary',
		'woocommerce_single_product_summary'        => 'woocommerce_single_product_summary',
		'woocommerce_after_single_product_summary'  => 'woocommerce_after_single_product_summary',
		'silver_custom_single_product_1'          => 'silver_custom_single_product_1',
		'silver_custom_single_product_2'          => 'silver_custom_single_product_2',
		'silver_custom_single_product_3'          => 'silver_custom_single_product_3',
	] ) );

	ob_start();

	if ( in_array( $hook, $hooks, true ) ) {
		do_action( $hook );
	}

	return ob_get_clean();
} );


add_shortcode( 'ux_product_price', function ( $atts ) {
	extract( ux_builder_shortcode_atts( array(
		'size' => 'normal',
	), $atts ) );

	if ( ! is_product() ) {
		return null;
	}

	ob_start();
	echo '<div class="product-price-container is-' . esc_attr( $size ) . '">';
	woocommerce_template_single_price();
	echo '</div>';

	return ob_get_clean();
} );

add_shortcode( 'ux_product_excerpt', function ( $atts ) {
	extract( ux_builder_shortcode_atts( array(
		'type' => 'default',
	), $atts ) );

	if ( ! is_product() ) {
		return null;
	}

	ob_start();
	woocommerce_template_single_excerpt();

	return ob_get_clean();
} );

add_shortcode( 'ux_product_description', function ( $atts ) {
	$atts = silver_product_element_atts( array(
		'title'        => '',
		'toc'          => '',
		'toc_title'    => '',
		'toc_levels'   => '',
		'toc_min'      => '',
		'toc_collapse' => '',
		'toc_numbered' => '',
		'readmore'     => '',
		'readmore_height' => '',
		'more_text'    => '',
		'less_text'    => '',
		'_id'          => '',
		'class'        => '',
		'visibility'   => '',
	), $atts, 'ux_product_description' );

	if ( ! is_product() ) {
		return null;
	}

	ob_start();
	the_content();
	$html = trim( (string) ob_get_clean() );
	if ( '' === $html ) {
		return null;
	}

	// Table of contents as in the Description tab of the default layout
	// (silver_product_description_toc_tab()): after the introduction, from
	// 3 headings; the options of the element over it.
	if ( 'false' !== $atts['toc'] && function_exists( 'silver_content_toc' ) && function_exists( 'silver_toc_shortcode' ) && apply_filters( 'silver_product_description_toc', true ) ) {
		$toc = apply_filters( 'silver_product_description_toc_atts', array(
			'_id'    => 'product-description-toc',
			'levels' => preg_match( '/<h2[\s>]/i', $html ) ? 'h2,h3' : 'h3,h4',
		) );
		if ( in_array( $atts['toc_levels'], array( 'h2', 'h2,h3', 'h2,h3,h4', 'h3', 'h3,h4' ), true ) ) {
			$toc['levels'] = $atts['toc_levels'];
		}
		if ( '' !== trim( $atts['toc_title'] ) ) {
			$toc['title'] = trim( $atts['toc_title'] );
		}
		if ( in_array( $atts['toc_collapse'], array( 'open', 'closed', 'none' ), true ) ) {
			$toc['collapse'] = 'none' === $atts['toc_collapse'] ? '' : $atts['toc_collapse'];
		}
		if ( 'false' === $atts['toc_numbered'] ) {
			$toc['numbered'] = 'false';
		}
		$min  = absint( $atts['toc_min'] );
		$html = silver_content_toc( $html, $toc, $min ? $min : (int) apply_filters( 'silver_product_description_toc_min_headings', 3 ) );
	}

	// "Xem thêm" as in the product tabs (silver_product_tab_readmore()):
	// Customizer (Product Page > Xem thêm trong tab sản phẩm) or this element.
	$readmore = '' === $atts['readmore'] ? (bool) get_theme_mod( 'product_tabs_readmore', 1 ) : 'false' !== $atts['readmore'];
	if ( $readmore && function_exists( 'silver_readmore_shortcode' ) ) {
		$height   = absint( $atts['readmore_height'] );
		$readmore = array(
			'_id'    => 'product-description-readmore',
			'height' => $height ? $height : absint( get_theme_mod( 'product_tabs_readmore_height', 600 ) ),
		);
		foreach ( array( 'more_text', 'less_text' ) as $text ) {
			if ( '' !== trim( $atts[ $text ] ) ) {
				$readmore[ $text ] = trim( $atts[ $text ] );
			}
		}
		$html = silver_readmore_shortcode( $readmore, $html, 'ux_readmore' );
	}

	$title = '' !== trim( $atts['title'] ) ? '<h2 class="product-section-title product-description__title">' . esc_html( $atts['title'] ) . '</h2>' : '';

	return silver_product_element_wrap( '<div class="product-description entry-content">' . $title . $html . '</div>', $atts );
} );

add_shortcode( 'ux_product_add_to_cart', function ( $atts ) {
	extract( ux_builder_shortcode_atts( array(
		'style' => 'normal',
		'size'  => 'normal',
	), $atts ) );

	if ( ! is_product() ) {
		return null;
	}

	add_filter( 'theme_mod_product_info_form', function () use ( $style ) {
		if ( in_array( $style, [ '', 'flat', 'minimal' ], true ) ) {
			return $style;
		}
	} );

	ob_start();
	echo '<div class="add-to-cart-container form-' . esc_attr( $style ) . ' is-' . esc_attr( $size ) . '">';
	woocommerce_template_single_add_to_cart();
	echo '</div>';

	return ob_get_clean();
} );

add_shortcode( 'ux_product_meta', function ( $atts ) {
	extract( ux_builder_shortcode_atts( array(
		'type' => 'default',
	), $atts ) );

	if ( ! is_product() ) {
		return null;
	}

	// In the panel of the default layout (rows, chips), none when empty.
	ob_start();
	if ( function_exists( 'silver_product_details_open' ) ) {
		silver_product_details_open();
		woocommerce_template_single_meta();
		silver_product_details_close();
	} else {
		woocommerce_template_single_meta();
	}

	return ob_get_clean();
} );

add_shortcode( 'ux_product_tabs', function ( $atts ) {
	extract( ux_builder_shortcode_atts( array(
		'style' => 'tabs',
		'align' => 'left'
	), $atts ) );

	if ( ! is_product() ) {
		return null;
	}

	add_filter( 'theme_mod_product_display', function ( $input ) use ( $style ) {
		if ( in_array( $style, [ 'tabs', 'tabs_normal', 'line-grow', 'tabs_vertical', 'tabs_pills', 'tabs_outline', 'sections', 'accordian', 'accordian-collapsed' ], true ) ) {
			return $style;
		}
	} );

	add_filter( 'theme_mod_product_tabs_align', function ( $input ) use ( $align ) {
		if ( in_array( $align, [ 'left', 'center', 'right' ], true ) ) {
			return $align;
		}
	} );

	ob_start();
	wc_get_template_part( 'single-product/tabs/tabs' );
	$html = ob_get_clean();

	// Responsive tabs align (larger screens): wrap to scope the CSS.
	if ( silver_responsive_has_overrides( (array) $atts, 'align' ) ) {
		$id   = 'product-tabs-' . wp_rand();
		$html = '<div id="' . esc_attr( $id ) . '">' . $html . '</div>' . silver_responsive_style_tag( $id, (array) $atts, array(
			'align' => array( 'selector' => '.product-tabs', 'only_overrides' => true, 'default' => 'left', 'map' => silver_responsive_map( 'nav_align' ) ),
		) );
	}

	return $html;
} );


add_shortcode( 'ux_product_upsell', function ( $atts ) {
	$atts = silver_product_element_atts( array(
		'style'      => 'sidebar',
		'type'       => '',
		'title'      => '',
		'show_title' => '',
		'count'      => '',
		'columns'    => '',
		'columns_ml' => '',
		'columns_md' => '',
		'columns_sm' => '',
		'_id'        => '',
		'class'      => '',
		'visibility' => '',
	), $atts, 'ux_product_upsell' );

	if ( ! is_product() ) {
		return null;
	}

	// Heading: the one of WooCommerce ("Có thể bạn thích…"), another, or none.
	$heading = static function ( $heading ) use ( $atts ) {
		if ( 'false' === $atts['show_title'] ) {
			return '';
		}
		return '' !== trim( $atts['title'] ) ? trim( $atts['title'] ) : $heading;
	};
	$count = absint( $atts['count'] );
	$args  = static function ( $args ) use ( $count ) {
		$args['posts_per_page'] = $count;
		return $args;
	};
	add_filter( 'woocommerce_product_upsells_products_heading', $heading, 99 );
	if ( $count ) {
		add_filter( 'woocommerce_upsell_display_args', $args, 99 );
	}

	// List (as in the sidebar) or grid; the grid uses the slider / grid and
	// the columns of the related products (single-product/up-sells.php).
	$columns = static function ( $value ) {
		$value = absint( $value );
		return $value >= 1 && $value <= 8 ? $value : null;
	};
	$grid = 'sidebar' !== $atts['style'];
	$html = silver_product_element_render( array(
		'product_upsell'                           => $grid ? 'bottom' : 'sidebar',
		'related_products'                         => $grid && in_array( $atts['type'], array( 'slider', 'grid' ), true ) ? $atts['type'] : null,
		'related_products_pr_row'                  => $grid ? $columns( $atts['columns'] ) : null,
		'related_products_pr_row_tablet_landscape' => $grid ? $columns( $atts['columns_ml'] ) : null,
		'related_products_pr_row_tablet'           => $grid ? $columns( $atts['columns_md'] ) : null,
		'related_products_pr_row_mobile'           => $grid ? $columns( $atts['columns_sm'] ) : null,
	), 'woocommerce_upsell_display' );

	remove_filter( 'woocommerce_product_upsells_products_heading', $heading, 99 );
	remove_filter( 'woocommerce_upsell_display_args', $args, 99 );

	return silver_product_element_wrap( $html, $atts );
} );

add_shortcode( 'ux_product_related', function ( $atts ) {
	$atts = silver_product_element_atts( array(
		'style'      => 'slider',
		'title'      => '',
		'show_title' => '',
		'count'      => '',
		'columns'    => '',
		'columns_ml' => '',
		'columns_md' => '',
		'columns_sm' => '',
		'_id'        => '',
		'class'      => '',
		'visibility' => '',
	), $atts, 'ux_product_related' );

	if ( ! is_product() ) {
		return null;
	}

	// Heading: the one of WooCommerce ("Sản phẩm tương tự"), another, or none.
	$heading = static function ( $heading ) use ( $atts ) {
		if ( 'false' === $atts['show_title'] ) {
			return '';
		}
		return '' !== trim( $atts['title'] ) ? trim( $atts['title'] ) : $heading;
	};
	$count = absint( $atts['count'] );
	$args  = static function ( $args ) use ( $count ) {
		$args['posts_per_page'] = $count;
		return $args;
	};
	add_filter( 'woocommerce_product_related_products_heading', $heading, 99 );
	if ( $count ) {
		add_filter( 'woocommerce_output_related_products_args', $args, 99 );
	}

	$columns = static function ( $value ) {
		$value = absint( $value );
		return $value >= 1 && $value <= 8 ? $value : null;
	};
	$html = silver_product_element_render( array(
		'related_products'                         => in_array( $atts['style'], array( 'slider', 'grid' ), true ) ? $atts['style'] : null,
		'related_products_pr_row'                  => $columns( $atts['columns'] ),
		'related_products_pr_row_tablet_landscape' => $columns( $atts['columns_ml'] ),
		'related_products_pr_row_tablet'           => $columns( $atts['columns_md'] ),
		'related_products_pr_row_mobile'           => $columns( $atts['columns_sm'] ),
	), 'woocommerce_output_related_products' );

	remove_filter( 'woocommerce_product_related_products_heading', $heading, 99 );
	remove_filter( 'woocommerce_output_related_products_args', $args, 99 );

	return silver_product_element_wrap( $html, $atts );
} );

add_shortcode( 'ux_product_breadcrumbs', function ( $atts ) {
	extract( ux_builder_shortcode_atts( array(
		'size' => 'normal',
	), $atts ) );

	if ( ! is_product() ) {
		return null;
	}

	ob_start();
	echo '<div class="product-breadcrumb-container is-' . esc_attr( $size ) . '">';
	silver_breadcrumb();
	echo '</div>';

	return ob_get_clean();
} );

add_shortcode( 'ux_product_next_prev_nav', function ( $atts ) {
	$atts = ux_builder_shortcode_atts( array(
		'class' => '',
	), $atts, 'ux_product_next_prev_nav' );

	if ( ! is_product() ) {
		return null;
	}

	ob_start();
	silver_product_next_prev_nav( $atts['class'] );

	return ob_get_clean();
} );

/*
 * Parts of the default product summary as elements (same code as the
 * default layout, so they look and work the same). Options left on their
 * default follow Customizer (Shop > Product Page); the others override it
 * for the element only.
 */

/**
 * Prints an element with some theme mods overridden (only while it prints).
 *
 * @param array    $mods     Theme mod => value; null = Customizer.
 * @param callable $callback Prints the element.
 * @return string
 */
function silver_product_element_render( $mods, $callback ) {
	$filters = array();
	foreach ( $mods as $mod => $value ) {
		if ( null === $value ) {
			continue;
		}
		$filters[ 'theme_mod_' . $mod ] = static function () use ( $value ) {
			return $value;
		};
		add_filter( 'theme_mod_' . $mod, $filters[ 'theme_mod_' . $mod ], 99 );
	}

	ob_start();
	call_user_func( $callback );
	$html = (string) ob_get_clean();

	foreach ( $filters as $hook => $filter ) {
		remove_filter( $hook, $filter, 99 );
	}

	return $html;
}

/**
 * Attributes of an element: its options, plus the ones of the common
 * groups (Box, Margin, Font) as they were saved.
 *
 * @param array        $defaults Options of the element.
 * @param array|string $atts     Saved attributes.
 * @param string       $tag      Shortcode.
 * @return array
 */
function silver_product_element_atts( $defaults, $atts, $tag ) {
	return array_merge( is_array( $atts ) ? $atts : array(), ux_builder_shortcode_atts( $defaults, $atts, $tag ) );
}

/**
 * Advanced options (ID, Class, Visibility) and the Font group of an
 * element: a wrapper only when one is set, so the markup stays the one of
 * the default layout. Font and Order go on the first tag
 * (silver_shortcode_base_font_size(), silver_shortcode_order()): the wrapper
 * when there is one. Khoảng cách, Viền & bo góc and Màu & Nền are the groups
 * of every element (silver_product_element_style_maps()).
 *
 * @param string $html Element.
 * @param array  $atts Attributes (silver_product_element_atts()).
 * @return string|null
 */
function silver_product_element_wrap( $html, $atts ) {
	if ( '' === trim( (string) $html ) ) {
		return null;
	}
	$set = array();
	foreach ( $atts as $key => $value ) {
		if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
			$set[ $key ] = (string) $value;
		}
	}
	$font  = preg_grep( '/^base_(font_size|line_height|font_weight|font_style)(__(?:sm|md|ml|lg))?$/', array_keys( $set ) );
	$id    = isset( $set['_id'] ) ? trim( $set['_id'] ) : '';
	$class = trim( ( isset( $set['class'] ) ? $set['class'] : '' ) . ' ' . ( isset( $set['visibility'] ) ? $set['visibility'] : '' ) );
	if ( '' === $id && '' === $class && ! $font ) {
		return $html;
	}

	return '<div' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . ( '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>' . $html . '</div>';
}

/**
 * Product Page elements: the ones of the theme (wrapped by
 * silver_product_element_wrap_old()) and the ones that wrap themselves.
 *
 * @param bool $own_only Only the ones that wrap themselves.
 * @return string[]
 */
function silver_product_element_tags( $own_only = false ) {
	$own = array( 'ux_product_specs', 'ux_product_buy_box', 'ux_product_summary', 'ux_product_siblings', 'ux_product_brands', 'ux_product_share', 'ux_product_reviews', 'ux_product_description', 'ux_product_related', 'ux_product_upsell' );
	return $own_only ? $own : array_merge( array( 'ux_product_gallery', 'ux_product_title', 'ux_product_rating', 'ux_product_hook', 'ux_product_price', 'ux_product_excerpt', 'ux_product_add_to_cart', 'ux_product_meta', 'ux_product_tabs', 'ux_product_breadcrumbs', 'ux_product_next_prev_nav' ), $own );
}

/**
 * Advanced and Font groups of the Product Page elements of the theme, on
 * what they print.
 *
 * @param string       $output Element.
 * @param string       $tag    Shortcode.
 * @param array|string $atts   Attributes.
 * @return string
 */
function silver_product_element_wrap_old( $output, $tag, $atts ) {
	if ( ! is_array( $atts ) || '' === trim( (string) $output ) || in_array( $tag, silver_product_element_tags( true ), true ) || ! in_array( $tag, silver_product_element_tags(), true ) ) {
		return $output;
	}
	// Product Next/Prev gives its class to the navigation itself.
	if ( 'ux_product_next_prev_nav' === $tag ) {
		unset( $atts['class'] );
	}
	$html = silver_product_element_wrap( $output, $atts );

	return null === $html ? $output : $html;
}
add_filter( 'do_shortcode_tag', 'silver_product_element_wrap_old', 15, 3 );

/**
 * Khoảng cách (margin, padding), Viền & bo góc, Màu & Nền (background,
 * text color) and Căn chữ: the groups every UX Builder element gets
 * (inc/builder/option-normalize.php), printed on the element by
 * silver_spacing_tag(), silver_frame_tag(), silver_background_tag() and
 * the text color / align of silver_text_map().
 */
function silver_product_element_style_maps() {
	$add = static function ( $map, $keys ) {
		foreach ( $keys as $key ) {
			$map[ $key ] = array_values( array_unique( array_merge( isset( $map[ $key ] ) ? (array) $map[ $key ] : array(), silver_product_element_tags() ) ) );
		}
		return $map;
	};
	add_filter( 'silver_spacing_map', static function ( $map ) use ( $add ) {
		return $add( $map, array( 'tags' ) );
	} );
	add_filter( 'silver_background_map', static function ( $map ) use ( $add ) {
		return $add( $map, array( 'tags' ) );
	} );
	add_filter( 'silver_text_map', static function ( $map ) use ( $add ) {
		return $add( $map, array( 'color', 'align' ) );
	} );
}
silver_product_element_style_maps();

/**
 * The Font group (base_font_size…) on the elements below.
 *
 * @param string[] $tags Elements with the group.
 * @return string[]
 */
function silver_product_element_font_tags( $tags ) {
	return array_merge( $tags, silver_product_element_tags() );
}
add_filter( 'silver_base_font_size_tags', 'silver_product_element_font_tags' );

/**
 * "true" / "false" of a select (default: Customizer) as a theme mod value.
 *
 * @param string $value Option value.
 * @return int|null
 */
function silver_product_element_toggle( $value ) {
	if ( in_array( $value, array( 'true', true, '1', 1 ), true ) ) {
		return 1;
	}
	return in_array( $value, array( 'false', false, '0', 0 ), true ) ? 0 : null;
}

/** Advanced options of the elements below. */
function silver_product_element_advanced_atts() {
	return array(
		'_id'        => '',
		'class'      => '',
		'visibility' => '',
	);
}

// Specifications: the spec groups of the product ("Thông số kỹ thuật" tab),
// else the attributes of WooCommerce.
add_shortcode( 'ux_product_specs', function ( $atts ) {
	$atts = silver_product_element_atts( array(
		'title'    => '',
		'fallback' => 'attributes',
	) + silver_product_element_advanced_atts(), $atts, 'ux_product_specs' );

	global $product;
	if ( ! is_product() || ! $product instanceof WC_Product ) {
		return null;
	}

	ob_start();
	if ( function_exists( 'silver_spec_groups_rows' ) && silver_spec_groups_rows( $product ) ) {
		silver_spec_groups_tab();
	} elseif ( 'attributes' === $atts['fallback'] ) {
		wc_display_product_attributes( $product );
	}
	$html = trim( (string) ob_get_clean() );
	if ( '' === $html ) {
		return null;
	}

	$title = '' !== trim( $atts['title'] ) ? '<h3 class="product-specs__title">' . esc_html( $atts['title'] ) . '</h3>' : '';

	return silver_product_element_wrap( '<div class="product-specs">' . $title . $html . '</div>', $atts );
} );

// Buy box: price, attributes as buttons, add to cart and "Call now" in the
// card of the default layout; the price follows the chosen variation.
add_shortcode( 'ux_product_buy_box', function ( $atts ) {
	$atts = silver_product_element_atts( array(
		'quantity' => '',
		'call'     => '',
		'phone'    => '',
		'buy_now'  => '',
		'form'     => '',
	) + silver_product_element_advanced_atts(), $atts, 'ux_product_buy_box' );

	if ( ! is_product() || ! function_exists( 'silver_product_buy_box_open' ) ) {
		return null;
	}

	// Also when the buy box is turned off in Customizer (Product Page).
	add_filter( 'silver_product_buy_box', '__return_true' );
	if ( ! has_filter( 'woocommerce_dropdown_variation_attribute_options_html', 'silver_product_variation_pills' ) ) {
		add_filter( 'woocommerce_dropdown_variation_attribute_options_html', 'silver_product_variation_pills', 20, 2 );
		add_filter( 'woocommerce_reset_variations_link', 'silver_product_reset_variations_link' );
	}
	$call = ! has_action( 'woocommerce_after_add_to_cart_button', 'silver_product_call_button' );
	if ( $call ) {
		add_action( 'woocommerce_after_add_to_cart_button', 'silver_product_call_button' );
	}

	// "Call now": hidden, or another number.
	$phone = trim( (string) $atts['phone'] );
	$phone_filter = null;
	if ( 'hide' === $atts['call'] || '' !== $phone ) {
		$phone_filter = static function () use ( $atts, $phone ) {
			return 'hide' === $atts['call'] ? '' : $phone;
		};
		add_filter( 'silver_product_call_phone', $phone_filter, 99 );
	}
	// "Buy now" (turned on in Customizer): hidden in this element.
	if ( 'hide' === $atts['buy_now'] ) {
		add_filter( 'silver_show_buy_now_button', '__return_false', 99 );
	}

	$html = silver_product_element_render( array(
		'product_buy_box_quantity' => silver_product_element_toggle( $atts['quantity'] ),
	), static function () {
		// As woocommerce_single_product_summary prints them: the "HTML before
		// Add to Cart" (20) above the card; in it the price (26), add to cart,
		// "HTML after Add to Cart" and the catalog mode text (30).
		$summary = 'woocommerce_single_product_summary';
		if ( has_action( $summary, 'silver_before_add_to_cart_html' ) ) {
			silver_before_add_to_cart_html();
		}
		silver_product_buy_box_open();
		woocommerce_template_single_price(); // Empty with catalog mode prices.
		woocommerce_template_single_add_to_cart();
		foreach ( array( 'silver_after_add_to_cart_html', 'silver_catalog_mode_product' ) as $callback ) {
			if ( function_exists( $callback ) && has_action( $summary, $callback ) ) {
				call_user_func( $callback );
			}
		}
		silver_product_buy_box_close();
	} );

	if ( 'hide' === $atts['buy_now'] ) {
		remove_filter( 'silver_show_buy_now_button', '__return_false', 99 );
	}
	if ( $phone_filter ) {
		remove_filter( 'silver_product_call_phone', $phone_filter, 99 );
	}
	if ( $call ) {
		remove_action( 'woocommerce_after_add_to_cart_button', 'silver_product_call_button' );
	}
	remove_filter( 'silver_product_buy_box', '__return_true' );

	// Form style: the class the summary column has in the default layout
	// (silver_product_summary_classes()), Customizer or this element.
	$form = in_array( $atts['form'], array( 'default', 'flat', 'minimal' ), true ) ? $atts['form'] : (string) get_theme_mod( 'product_info_form', '' );
	if ( in_array( $form, array( 'flat', 'minimal' ), true ) && '' !== trim( $html ) ) {
		$html = '<div class="form-' . esc_attr( $form ) . '">' . $html . '</div>';
	}

	return silver_product_element_wrap( $html, $atts );
} );

// The whole summary column of the default layout: same box and classes
// (Customizer: align, form style), parts in the order of Product info
// elements. Once per page (its parts are unhooked once printed).
add_shortcode( 'ux_product_summary', function ( $atts ) {
	static $done = false;
	$atts = silver_product_element_atts( array(
		'align' => '',
		'form'  => '',
	) + silver_product_element_advanced_atts(), $atts, 'ux_product_summary' );

	if ( $done || ! is_product() ) {
		return null;
	}
	$done = true;

	$align = in_array( $atts['align'], array( 'left', 'center', 'right' ), true ) ? $atts['align'] : null;
	$form  = in_array( $atts['form'], array( 'default', 'flat', 'minimal' ), true ) ? ( 'default' === $atts['form'] ? '' : $atts['form'] ) : null;

	$html = silver_product_element_render( array(
		'product_info_align' => $align,
		'product_info_form'  => $form,
	), static function () use ( $atts ) {
		ob_start();
		silver_product_summary_classes();
		$classes = 'product-info summary entry-summary ' . trim( ob_get_clean() );

		// The ID and classes of the element go on the column itself.
		$id      = trim( (string) $atts['_id'] );
		$classes = trim( $classes . ' ' . $atts['class'] . ' ' . $atts['visibility'] );
		echo '<div' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . ' class="' . esc_attr( $classes ) . '">';
		do_action( 'woocommerce_single_product_summary' );
		echo '</div>';
	} );

	// Box and Margin: around the column (its ID and classes stay on it).
	return silver_product_element_wrap( $html, array_diff_key( $atts, array_flip( array( '_id', 'class', 'visibility' ) ) ) );
} );

// Products of the same group (Product siblings).
add_shortcode( 'ux_product_siblings', function ( $atts ) {
	$atts = silver_product_element_atts( silver_product_element_advanced_atts(), $atts, 'ux_product_siblings' );

	if ( ! is_product() || ! function_exists( 'silver_product_siblings_html' ) ) {
		return null;
	}

	ob_start();
	silver_product_siblings_html();

	return silver_product_element_wrap( ob_get_clean(), $atts );
} );

// Brands of the product (logo / name).
add_shortcode( 'ux_product_brands', function ( $atts ) {
	$atts = silver_product_element_atts( silver_product_element_advanced_atts(), $atts, 'ux_product_brands' );

	if ( ! is_product() || ! shortcode_exists( 'product_brand' ) ) {
		return null;
	}

	$html = silver_apply_shortcode( 'product_brand', array( 'class' => '' ) );

	return '' !== trim( (string) $html ) ? silver_product_element_wrap( '<div class="ux-product-brands">' . $html . '</div>', $atts ) : null;
} );

// Share icons (woocommerce_share, as the default layout).
add_shortcode( 'ux_product_share', function ( $atts ) {
	$atts = silver_product_element_atts( array(
		'style'   => '',
		'tooltip' => '',
	) + silver_product_element_advanced_atts(), $atts, 'ux_product_share' );

	if ( ! is_product() ) {
		return null;
	}

	$styles = array( 'small', 'outline', 'fill', 'fill-round', 'outline-round' );

	return silver_product_element_wrap( silver_product_element_render( array(
		'social_icons_style'   => in_array( $atts['style'], $styles, true ) ? $atts['style'] : null,
		'social_icons_tooltip' => silver_product_element_toggle( $atts['tooltip'] ),
	), 'woocommerce_template_single_sharing' ), $atts );
} );

// Reviews: the list and the form of the "Reviews" tab, on their own. The
// tab is then left out of Product Tabs (one #reviews on the page).
add_shortcode( 'ux_product_reviews', function ( $atts ) {
	$atts = silver_product_element_atts( silver_product_element_advanced_atts(), $atts, 'ux_product_reviews' );

	if ( ! is_product() || ! wc_reviews_enabled() || ! comments_open() ) {
		return null;
	}

	ob_start();
	comments_template();

	return silver_product_element_wrap( '<div class="product-reviews-container">' . ob_get_clean() . '</div>', $atts );
} );

/**
 * Removes the "Reviews" tab when the product layout block has the Product
 * Reviews element.
 *
 * @param array $tabs Product tabs.
 * @return array
 */
function silver_product_reviews_element_tabs( $tabs ) {
	if ( ! isset( $tabs['reviews'] ) || ! is_product() || ! function_exists( 'silver_product_block' ) ) {
		return $tabs;
	}
	$layout = silver_product_block( get_the_ID() );
	$block  = is_array( $layout ) && ! empty( $layout['id'] ) ? get_post( absint( $layout['id'] ) ) : null;
	if ( $block && has_shortcode( $block->post_content, 'ux_product_reviews' ) ) {
		unset( $tabs['reviews'] );
	}
	return $tabs;
}
add_filter( 'woocommerce_product_tabs', 'silver_product_reviews_element_tabs', 99 );
