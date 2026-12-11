<?php
/**
 * Layouts of products and product categories, per product and per category.
 *
 * Product page, the first one set:
 * 1. The product's own ("Bố cục sản phẩm" in Product data > Product layout;
 *    the UX Block layouts use its "Custom product layout" block: in #main,
 *    or the full page without the header and footer).
 * 2. The one of its primary category (Rank Math, else the deepest one), else
 *    of the closest parent ("Bố cục sản phẩm" of the category; the UX Block
 *    layouts use its "Custom product layout" block).
 * 3. The "Custom product layout" block of its other categories (as before).
 * 4. The theme options (Product Page).
 * A product or category with a "Custom product layout" block and no layout
 * keeps that block ("UX Block trong #main"), as before this field.
 *
 * Category page: its own sidebar layout and list style, else of the closest
 * parent, else the theme options (Product Catalog).
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

/** Term meta and product field (_silver_product_layout): layout of the product page. */
const SILVER_PRODUCT_LAYOUT = 'silver_product_layout';
/** Term meta: sidebar layout of the category page. */
const SILVER_CATEGORY_SIDEBAR = 'silver_category_sidebar';
/** Term meta: list style of the category page. */
const SILVER_CATEGORY_GRID = 'silver_category_grid_style';

/**
 * Layouts of the product page (theme option product_layout).
 *
 * @return array layout => label.
 */
function silver_product_layout_choices() {
	return array(
		'no-sidebar'          => __( 'Không có sidebar', 'silver' ),
		'left-sidebar'        => __( 'Sidebar trái', 'silver' ),
		'left-sidebar-small'  => __( 'Sidebar trái (nhỏ)', 'silver' ),
		'left-sidebar-full'   => __( 'Sidebar trái (toàn chiều rộng)', 'silver' ),
		'right-sidebar'       => __( 'Sidebar phải', 'silver' ),
		'right-sidebar-small' => __( 'Sidebar phải (nhỏ)', 'silver' ),
		'right-sidebar-full'  => __( 'Sidebar phải (toàn chiều rộng)', 'silver' ),
		'gallery-wide'        => __( 'Gallery rộng', 'silver' ),
		'stacked-right'       => __( 'Ảnh xếp chồng', 'silver' ),
		'custom'              => __( 'UX Block trong #main (chọn ở "Custom product layout")', 'silver' ),
		'custom-full'         => __( 'UX Block toàn trang (chọn ở "Custom product layout")', 'silver' ),
	);
}

/**
 * Whether a product layout is laid out with a UX Block.
 */
function silver_product_layout_uses_block( $layout ) {
	return in_array( $layout, array( 'custom', 'custom-full' ), true );
}

/**
 * Sidebar layouts of the category page (theme option category_sidebar).
 *
 * @return array
 */
function silver_category_sidebar_choices() {
	return array(
		'none'          => __( 'Không có sidebar', 'silver' ),
		'left-sidebar'  => __( 'Sidebar trái', 'silver' ),
		'right-sidebar' => __( 'Sidebar phải', 'silver' ),
		'off-canvas'    => __( 'Sidebar off-canvas', 'silver' ),
	);
}

/**
 * List styles of the category page (theme option category_grid_style).
 *
 * @return array
 */
function silver_category_grid_choices() {
	return array(
		'grid'    => __( 'Lưới', 'silver' ),
		'list'    => __( 'Danh sách', 'silver' ),
		'masonry' => __( 'Masonry', 'silver' ),
	);
}

/**
 * Whether an ID is a published UX Block.
 */
function silver_product_layout_block_ok( $block_id ) {
	return $block_id > 0 && 'blocks' === get_post_type( $block_id ) && 'publish' === get_post_status( $block_id );
}

/**
 * "Custom product layout" block of a category.
 */
function silver_product_layout_cat_block( $term_id ) {
	$meta = get_term_meta( $term_id, 'cat_meta', true );
	return is_array( $meta ) ? absint( $meta['cat_product_block'] ?? 0 ) : 0;
}

/**
 * Categories a product takes its layout from: its primary category, then
 * its parents (closest first).
 *
 * @param int $product_id Product ID.
 * @return int[]
 */
function silver_product_layout_terms( $product_id ) {
	$terms = get_the_terms( $product_id, 'product_cat' );
	if ( ! is_array( $terms ) || ! $terms ) {
		return array();
	}
	// The primary one (Rank Math), else the deepest one (the oldest of them).
	$primary = (int) get_post_meta( $product_id, 'rank_math_primary_product_cat', true );
	$main = null;
	$main_ancestors = array();
	foreach ( $terms as $term ) {
		$ancestors = array_map( 'intval', get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) );
		if ( (int) $term->term_id === $primary ) {
			$main = $term;
			$main_ancestors = $ancestors;
			break;
		}
		if ( null === $main || count( $ancestors ) > count( $main_ancestors ) || ( count( $ancestors ) === count( $main_ancestors ) && $term->term_id < $main->term_id ) ) {
			$main = $term;
			$main_ancestors = $ancestors;
		}
	}
	return array_merge( array( (int) $main->term_id ), $main_ancestors );
}

/**
 * Layout of a product page chosen by the product or its categories.
 *
 * @param int  $product_id Product ID.
 * @param bool $skip_own   Ignore the product's own choice (to show what "Mặc định" gives).
 * @return array|null null = theme options (and the blocks of the other
 *                    categories). Else: layout, block (ID, "custom"),
 *                    scope (single or category), term (term ID, category).
 */
function silver_product_layout_resolve( $product_id, $skip_own = false ) {
	global $wc_cpdf;
	static $cache = array();
	$product_id = (int) $product_id;
	$key = $product_id . ( $skip_own ? '-skip' : '' );
	if ( array_key_exists( $key, $cache ) ) {
		return $cache[ $key ];
	}

	$choices = silver_product_layout_choices();
	$pick = static function ( $layout, $block_id, $scope, $term_id = 0 ) use ( $choices ) {
		$layout = is_string( $layout ) ? $layout : '';
		// A block without a layout: the "Custom product layout" of before.
		if ( '' === $layout || silver_product_layout_uses_block( $layout ) ) {
			return silver_product_layout_block_ok( $block_id ) ? array( 'layout' => '' === $layout ? 'custom' : $layout, 'block' => $block_id, 'scope' => $scope, 'term' => $term_id ) : null;
		}
		return isset( $choices[ $layout ] ) ? array( 'layout' => $layout, 'block' => 0, 'scope' => $scope, 'term' => $term_id ) : null;
	};

	$found = null;
	if ( ! $skip_own && is_object( $wc_cpdf ) ) {
		$found = $pick( $wc_cpdf->get_value( $product_id, '_' . SILVER_PRODUCT_LAYOUT ), absint( $wc_cpdf->get_value( $product_id, '_product_block' ) ), 'single' );
	}
	if ( null === $found ) {
		foreach ( silver_product_layout_terms( $product_id ) as $term_id ) {
			$found = $pick( get_term_meta( $term_id, SILVER_PRODUCT_LAYOUT, true ), silver_product_layout_cat_block( $term_id ), 'category', $term_id );
			if ( $found ) {
				break;
			}
		}
	}
	return $cache[ $key ] = $found;
}

/**
 * Block of the product page: the one of the resolved layout, none with
 * another layout of the product or its categories.
 *
 * @param int|false  $block   Block ID found by silver_product_block().
 * @param WC_Product $product Product.
 * @return int|false
 */
function silver_product_layout_block_filter( $block, $product ) {
	$resolved = $product instanceof WC_Product ? silver_product_layout_resolve( $product->get_id() ) : null;
	if ( null === $resolved ) {
		return $block;
	}
	return silver_product_layout_uses_block( $resolved['layout'] ) ? $resolved['block'] : false;
}
add_filter( 'silver_product_block', 'silver_product_layout_block_filter', 5, 2 );

/**
 * Value of a category field: its own, else of the closest parent.
 *
 * @param WP_Term $term     Category.
 * @param string  $key      Term meta.
 * @param array   $choices  Valid values.
 * @param bool    $skip_own Ignore the category's own value.
 * @return array array( value, term ID ); value '' = theme options.
 */
function silver_category_layout_value( $term, $key, $choices, $skip_own = false ) {
	$chain = array_merge( array( (int) $term->term_id ), array_map( 'intval', get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) );
	if ( $skip_own ) {
		array_shift( $chain );
	}
	foreach ( $chain as $term_id ) {
		$value = (string) get_term_meta( $term_id, $key, true );
		if ( isset( $choices[ $value ] ) ) {
			return array( $value, $term_id );
		}
	}
	return array( '', 0 );
}

/**
 * Applies the layouts on the product and category pages.
 */
function silver_product_layouts_apply() {
	$mods = array();
	if ( is_product() ) {
		$resolved = silver_product_layout_resolve( get_queried_object_id() );
		if ( $resolved ) {
			// Both UX Block layouts are the theme's "custom" layout.
			$mods['product_layout'] = silver_product_layout_uses_block( $resolved['layout'] ) ? 'custom' : $resolved['layout'];
			if ( 'custom-full' === $resolved['layout'] ) {
				add_filter( 'template_include', 'silver_product_layout_full_template', 99 );
			}
		}
	} elseif ( is_product_category() ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			$mods['category_sidebar'] = silver_category_layout_value( $term, SILVER_CATEGORY_SIDEBAR, silver_category_sidebar_choices() )[0];
			$mods['category_grid_style'] = silver_category_layout_value( $term, SILVER_CATEGORY_GRID, silver_category_grid_choices() )[0];
		}
	}
	foreach ( array_filter( $mods ) as $mod => $value ) {
		add_filter( 'theme_mod_' . $mod, static function () use ( $value ) {
			return $value;
		} );
	}
}
add_action( 'wp', 'silver_product_layouts_apply' );

/**
 * Template of the "UX Block toàn trang" layout: the custom product page
 * without the header and the footer.
 *
 * @param string $template Template.
 * @return string
 */
function silver_product_layout_full_template( $template ) {
	return is_product() ? ( locate_template( 'woocommerce/single-product-full.php' ) ?: $template ) : $template;
}

/**
 * Critical CSS set of a product with the layout of the product or its
 * category ("single-product-lay-{layout}[-b{block ID}]"); '' otherwise.
 *
 * @param int|WP_Post $post Product.
 * @return string
 */
function silver_product_layout_group( $post ) {
	$post = get_post( $post );
	$resolved = $post && 'product' === $post->post_type ? silver_product_layout_resolve( $post->ID ) : null;
	return $resolved ? sanitize_key( 'single-product-lay-' . $resolved['layout'] . ( $resolved['block'] ? '-b' . $resolved['block'] : '' ) ) : '';
}

/**
 * Critical CSS set of a category page with its own or its parent's layout
 * ("tax-product_cat-lay-{sidebar}-{style}"); '' otherwise.
 *
 * @param WP_Term $term Category.
 * @return string
 */
function silver_category_layout_group( $term ) {
	if ( ! $term instanceof WP_Term || 'product_cat' !== $term->taxonomy ) {
		return '';
	}
	$sidebar = silver_category_layout_value( $term, SILVER_CATEGORY_SIDEBAR, silver_category_sidebar_choices() );
	$grid = silver_category_layout_value( $term, SILVER_CATEGORY_GRID, silver_category_grid_choices() );
	if ( ! $sidebar[1] && ! $grid[1] ) {
		return '';
	}
	return sanitize_key( 'tax-product_cat-lay-' . ( $sidebar[0] ?: 'theme' ) . '-' . ( $grid[0] ?: 'theme' ) );
}

/**
 * Sample pages of the layouts chosen by categories: products of the
 * categories with a product layout, and the category pages with their own
 * one; one per critical CSS set.
 *
 * @return array array( set => URL ).
 */
function silver_product_layout_samples() {
	$terms = get_terms( array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => true,
		'number'     => max( 1, (int) apply_filters( 'silver_critical_max_terms', 20 ) ),
		'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
			'relation' => 'OR',
			array( 'key' => SILVER_PRODUCT_LAYOUT, 'compare' => 'EXISTS' ),
			array( 'key' => SILVER_CATEGORY_SIDEBAR, 'compare' => 'EXISTS' ),
			array( 'key' => SILVER_CATEGORY_GRID, 'compare' => 'EXISTS' ),
		),
	) );
	$samples = array();
	foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
		$group = silver_category_layout_group( $term );
		$link = get_term_link( $term );
		if ( '' !== $group && ! isset( $samples[ $group ] ) && ! is_wp_error( $link ) ) {
			$samples[ $group ] = $link;
		}
		$product = get_posts( array(
			'post_type'   => 'product',
			'numberposts' => 1,
			'post_status' => 'publish',
			'fields'      => 'ids',
			'tax_query'   => array( array( 'taxonomy' => 'product_cat', 'terms' => $term->term_id, 'include_children' => false ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		) );
		$group = $product ? silver_product_layout_group( $product[0] ) : '';
		if ( '' !== $group && ! isset( $samples[ $group ] ) ) {
			$samples[ $group ] = get_permalink( $product[0] );
		}
	}
	return $samples;
}

/* --------------------------------------------------------------- Admin */

/**
 * A select of a category field.
 *
 * @param string $name     Field name (and id with dashes).
 * @param array  $choices  value => label.
 * @param string $default  Label of the empty choice.
 * @param string $selected Stored value.
 * @return string
 */
function silver_category_layout_select( $name, $choices, $default, $selected ) {
	$html = '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( str_replace( '_', '-', $name ) ) . '">';
	$html .= '<option value="">' . esc_html( $default ) . '</option>';
	foreach ( $choices as $value => $label ) {
		$html .= '<option value="' . esc_attr( $value ) . '"' . selected( $selected, $value, false ) . '>' . esc_html( $label ) . '</option>';
	}
	return $html . '</select>';
}

/**
 * UX Block select of a product category (stored in cat_meta, as the
 * "Custom product layout" of before).
 *
 * @param int $selected Block ID.
 * @return string
 */
function silver_category_layout_block_select( $selected ) {
	$blocks = get_posts( array(
		'post_type'      => 'blocks',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'orderby'        => 'title',
		'order'          => 'ASC',
		'fields'         => 'ids',
	) );
	if ( $selected && ! in_array( $selected, $blocks, true ) && 'blocks' === get_post_type( $selected ) ) {
		$blocks[] = $selected;
	}
	$html = '<select name="silver_product_layout_block" id="silver-product-layout-block">';
	$html .= '<option value="">' . esc_html__( '— Không chọn (dùng bố cục của mục cha / theme) —', 'silver' ) . '</option>';
	foreach ( $blocks as $block_id ) {
		$status = 'publish' === get_post_status( $block_id ) ? '' : ' (' . __( 'chưa xuất bản', 'silver' ) . ')';
		$html .= '<option value="' . (int) $block_id . '"' . selected( $selected, $block_id, false ) . '>' . esc_html( sprintf( '%s (#%d)%s', get_the_title( $block_id ), $block_id, $status ) ) . '</option>';
	}
	return $html . '</select>';
}

/**
 * "Mặc định — …" label of a category field.
 *
 * @param array  $value   silver_category_layout_value() of the parents.
 * @param array  $choices value => label.
 * @param string $theme   Label of the theme option.
 * @return string
 */
function silver_category_layout_default( $value, $choices, $theme ) {
	if ( '' === $value[0] ) {
		/* translators: %s: theme option value. */
		return sprintf( __( 'Mặc định — %s (cài đặt theme)', 'silver' ), $theme );
	}
	$parent = get_term( $value[1] );
	/* translators: 1: value, 2: parent category. */
	return sprintf( __( 'Mặc định — %1$s (từ mục cha “%2$s”)', 'silver' ), $choices[ $value[0] ], $parent instanceof WP_Term ? $parent->name : '' );
}

/**
 * Layout fields of a product category (Add screen: div; Edit screen: tr).
 *
 * @param WP_Term|string $term Category being edited, or the taxonomy on the Add screen.
 */
function silver_category_layout_fields( $term ) {
	$is_term = $term instanceof WP_Term;
	$product_choices = silver_product_layout_choices();
	$sidebar_choices = silver_category_sidebar_choices();
	$grid_choices = silver_category_grid_choices();
	$get = static function ( $key ) use ( $is_term, $term ) {
		return $is_term ? (string) get_term_meta( $term->term_id, $key, true ) : '';
	};

	$theme_product = get_theme_mod( 'product_layout', 'right-sidebar-small' );
	$theme_sidebar = get_theme_mod( 'category_sidebar', 'left-sidebar' );
	$theme_grid = get_theme_mod( 'category_grid_style', 'grid' );
	$theme_product_label = 'custom' === $theme_product ? __( 'UX Block trong #main', 'silver' ) : ( $product_choices[ $theme_product ] ?? $theme_product );

	$product_default = array( '', 0 );
	if ( $is_term ) {
		// Parents: their layout, or their "Custom product layout" block.
		foreach ( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) as $parent_id ) {
			$layout = (string) get_term_meta( $parent_id, SILVER_PRODUCT_LAYOUT, true );
			if ( ( '' === $layout || silver_product_layout_uses_block( $layout ) ) && silver_product_layout_block_ok( silver_product_layout_cat_block( $parent_id ) ) ) {
				$product_default = array( '' === $layout ? 'custom' : $layout, (int) $parent_id );
				break;
			}
			if ( isset( $product_choices[ $layout ] ) && ! silver_product_layout_uses_block( $layout ) ) {
				$product_default = array( $layout, (int) $parent_id );
				break;
			}
		}
	}
	$product_labels = array( 'custom' => __( 'UX Block trong #main', 'silver' ), 'custom-full' => __( 'UX Block toàn trang', 'silver' ) ) + $product_choices;

	$fields = array(
		array(
			'silver-product-layout',
			__( 'Bố cục sản phẩm', 'silver' ),
			silver_category_layout_select( SILVER_PRODUCT_LAYOUT, $product_choices, silver_category_layout_default( $product_default, $product_labels, $theme_product_label ), $get( SILVER_PRODUCT_LAYOUT ) ),
			__( 'Áp dụng cho trang chi tiết các sản phẩm có mục này là danh mục chính (và sản phẩm của các mục con chưa chọn), trừ sản phẩm đã chọn bố cục riêng. UX Block toàn trang: không có header, footer.', 'silver' ),
		),
		array(
			'silver-product-layout-block',
			__( 'UX Block sản phẩm', 'silver' ),
			silver_category_layout_block_select( $is_term ? silver_product_layout_cat_block( $term->term_id ) : 0 ),
			__( 'Block chung cho trang chi tiết các sản phẩm thuộc mục này khi Bố cục sản phẩm là UX Block. Block cần phần tử của trang sản phẩm (ảnh, giá, nút mua…). Không chọn block thì sản phẩm dùng bố cục của mục cha hoặc theme. Có block mà Bố cục sản phẩm để Mặc định thì dùng block trong #main (như ô "Custom product layout" trước đây).', 'silver' ),
		),
		array(
			'silver-category-sidebar',
			__( 'Bố cục trang mục', 'silver' ),
			silver_category_layout_select( SILVER_CATEGORY_SIDEBAR, $sidebar_choices, silver_category_layout_default( $is_term ? silver_category_layout_value( $term, SILVER_CATEGORY_SIDEBAR, $sidebar_choices, true ) : array( '', 0 ), $sidebar_choices, $sidebar_choices[ $theme_sidebar ] ?? $theme_sidebar ), $get( SILVER_CATEGORY_SIDEBAR ) ),
			__( 'Áp dụng cho trang của mục này và các mục con chưa chọn.', 'silver' ),
		),
		array(
			'silver-category-grid-style',
			__( 'Kiểu danh sách sản phẩm', 'silver' ),
			silver_category_layout_select( SILVER_CATEGORY_GRID, $grid_choices, silver_category_layout_default( $is_term ? silver_category_layout_value( $term, SILVER_CATEGORY_GRID, $grid_choices, true ) : array( '', 0 ), $grid_choices, $grid_choices[ $theme_grid ] ?? $theme_grid ), $get( SILVER_CATEGORY_GRID ) ),
			'',
		),
	);

	$nonce = wp_nonce_field( 'silver_category_layout', 'silver_category_layout_nonce', true, false );
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	foreach ( $fields as $index => list( $id, $label, $select, $help ) ) {
		$label = '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		$field = ( 0 === $index ? $nonce : '' ) . $select;
		$class = 'form-field ' . $id . '-wrap';
		if ( $is_term ) {
			echo '<tr class="' . esc_attr( $class ) . '"><th scope="row">' . $label . '</th><td>' . $field . ( '' !== $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ) . '</td></tr>';
		} else {
			echo '<div class="' . esc_attr( $class ) . '">' . $label . $field . ( '' !== $help ? '<p>' . esc_html( $help ) . '</p>' : '' ) . '</div>';
		}
	}
	// phpcs:enable
	?>
	<script>
	( function () {
		var layout = document.getElementById( 'silver-product-layout' ),
			block = document.getElementById( 'silver-product-layout-block' ),
			row = block && block.closest( '.silver-product-layout-block-wrap' );
		if ( ! layout || ! row ) {
			return;
		}
		function toggle() {
			// UX Block layouts, or "Mặc định" with a block (the old Custom product layout).
			row.style.display = ( 'custom' === layout.value || 'custom-full' === layout.value || ( '' === layout.value && '' !== block.value ) ) ? '' : 'none';
		}
		layout.addEventListener( 'change', toggle );
		toggle();
	}() );
	</script>
	<?php
}
add_action( 'product_cat_add_form_fields', 'silver_category_layout_fields', 5 );
add_action( 'product_cat_edit_form_fields', 'silver_category_layout_fields', 5 );

/**
 * Saves the layout fields of a product category.
 *
 * @param int $term_id Term ID.
 */
function silver_category_layout_save( $term_id ) {
	if ( ! isset( $_POST['silver_category_layout_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['silver_category_layout_nonce'] ) ), 'silver_category_layout' )
		|| ! current_user_can( 'edit_term', $term_id ) ) {
		return;
	}
	foreach ( array(
		SILVER_PRODUCT_LAYOUT   => silver_product_layout_choices(),
		SILVER_CATEGORY_SIDEBAR => silver_category_sidebar_choices(),
		SILVER_CATEGORY_GRID    => silver_category_grid_choices(),
	) as $key => $choices ) {
		$value = isset( $_POST[ $key ] ) ? sanitize_key( wp_unslash( $_POST[ $key ] ) ) : '';
		if ( isset( $choices[ $value ] ) ) {
			update_term_meta( $term_id, $key, $value );
		} else {
			delete_term_meta( $term_id, $key );
		}
	}
	// UX Block: in cat_meta, where the products read it.
	if ( isset( $_POST['silver_product_layout_block'] ) ) {
		$block_id = absint( wp_unslash( $_POST['silver_product_layout_block'] ) );
		$cat_meta = get_term_meta( $term_id, 'cat_meta', true );
		$cat_meta = is_array( $cat_meta ) ? $cat_meta : array();
		$cat_meta['cat_product_block'] = $block_id && 'blocks' === get_post_type( $block_id ) ? (string) $block_id : '';
		update_term_meta( $term_id, 'cat_meta', wp_slash( $cat_meta ) );
	}
	if ( function_exists( 'silver_page_cache_clear' ) ) {
		silver_page_cache_clear();
	}
}
add_action( 'created_product_cat', 'silver_category_layout_save' );
add_action( 'edited_product_cat', 'silver_category_layout_save' );
