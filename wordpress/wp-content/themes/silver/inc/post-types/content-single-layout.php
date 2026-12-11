<?php
/**
 * Layout of the single posts of the CPTs of the tool and of the blog posts,
 * per post and per term.
 *
 * Which layout a post uses, the first one set:
 * 1. Its own ("Mẫu hiển thị" box of the post).
 * 2. The one of its primary term in the primary taxonomy of its CPT (blog
 *    posts: category), else of the closest parent term ("Mẫu bài viết"
 *    field of the term).
 * 3. The single layout of the CPT in the tool (blog posts: none).
 * 4. The theme options.
 *
 * Posts and terms choose a sidebar layout, a UX Block (full page or in
 * #main) or the full width UX Builder layout (CPT with UX Builder access);
 * not a page.
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

/** Term meta, and post meta with a leading "_": layout. */
const SILVER_SINGLE_LAYOUT = 'silver_single_layout';
/** Term meta, and post meta with a leading "_": UX Block ID of a UX Block layout. */
const SILVER_SINGLE_LAYOUT_BLOCK = 'silver_single_layout_block';

/**
 * UX Block layout chosen in the theme options: a block select (slug, as
 * silver_customizer_blocks()) and the select of its display ("ux-block-main"
 * with the header and footer, "ux-block" the full page).
 *
 * @param string $block_mod  Theme mod of the block.
 * @param string $layout_mod Theme mod of the display.
 * @return array array( layout, block slug ); layout '' = no block (or an
 *               unpublished or empty one).
 */
function silver_content_theme_block_layout( $block_mod, $layout_mod ) {
	$slug = (string) get_theme_mod( $block_mod, '' );
	if ( '' === $slug || '0' === $slug || ! function_exists( 'silver_content_get_layout_block' ) || ! silver_content_get_layout_block( $slug ) ) {
		return array( '', '' );
	}
	$layout = 'ux-block' === get_theme_mod( $layout_mod, 'ux-block-main' ) ? 'ux-block' : 'ux-block-main';
	return array( $layout, $slug );
}

/**
 * Displays of a theme options UX Block, for its select.
 *
 * @return array layout => label.
 */
function silver_content_theme_block_displays() {
	return array(
		'ux-block-main' => __( 'Trong #main (có header, footer)', 'silver' ),
		'ux-block'      => __( 'Toàn trang (không header, footer)', 'silver' ),
	);
}

/**
 * Published UX Block by ID (its translation with Polylang), with content.
 *
 * @param mixed $block_id Block ID.
 * @return WP_Post|null
 */
function silver_content_layout_block_by_id( $block_id ) {
	$block_id = absint( $block_id );
	if ( ! $block_id || ! silver_content_layout_is_available( 'ux-block' ) ) {
		return null;
	}
	$localized_id = function_exists( 'silver_get_block_id' ) ? (int) silver_get_block_id( $block_id ) : 0;
	$block = get_post( $localized_id ?: $block_id );
	if ( ! $block || 'blocks' !== $block->post_type || 'publish' !== $block->post_status || '' !== $block->post_password || '' === trim( $block->post_content ) ) {
		return null;
	}
	return $block;
}

/**
 * Settings of the post types whose posts choose their layout: the CPTs of
 * the tool, and the blog posts (by category, else the theme options).
 *
 * @param string $post_type Post type.
 * @return array|null
 */
function silver_content_single_layout_type( $post_type ) {
	$type = silver_content_types_config()['post_types'][ $post_type ] ?? null;
	if ( null === $type && 'post' === $post_type ) {
		// Blog posts: the UX Block of the theme options (Blog > Single post).
		list( $layout, $block ) = silver_content_theme_block_layout( 'blog_single_block', 'blog_single_block_layout' );
		$type = array(
			'url_taxonomy'   => 'category',
			'builder_access' => function_exists( 'add_ux_builder_post_type' ) ? 'editors' : '',
			'single_layout'  => $layout,
			'single_block'   => $block,
			'native'         => true,
		);
	}
	return $type;
}

/**
 * Post types whose posts choose their layout.
 *
 * @return string[]
 */
function silver_content_single_layout_post_types() {
	$types = array_keys( silver_content_types_config()['post_types'] );
	$types[] = 'post';
	return array_values( array_filter( array_unique( $types ), 'post_type_exists' ) );
}

/**
 * Layouts a post or a term can choose for posts of a CPT.
 *
 * @param array|null $type CPT settings; null = any CPT (the term screens).
 * @return array layout => label.
 */
function silver_content_single_layout_choices( $type = null ) {
	$choices = array(
		'no-sidebar'    => __( 'Không có sidebar', 'silver' ),
		'left-sidebar'  => __( 'Sidebar trái', 'silver' ),
		'right-sidebar' => __( 'Sidebar phải', 'silver' ),
		'ux-block'      => __( 'Dùng UX Block toàn trang', 'silver' ),
		'ux-block-main' => __( 'Dùng UX Block trong #main', 'silver' ),
		'builder'       => __( 'Toàn chiều rộng cho UX Builder', 'silver' ),
	);
	// The builder layout needs UX Builder access on the CPT.
	if ( null !== $type && empty( $type['builder_access'] ) ) {
		unset( $choices['builder'] );
	}
	return array_filter( $choices, 'silver_content_layout_is_available', ARRAY_FILTER_USE_KEY );
}

/**
 * Whether a layout is laid out with a UX Block.
 */
function silver_content_single_layout_uses_block( $layout ) {
	return in_array( $layout, array( 'ux-block', 'ux-block-main' ), true );
}

/**
 * Taxonomies whose terms choose the layout of posts: the primary taxonomies
 * of the CPTs of the tool.
 *
 * @return array taxonomy => CPT keys.
 */
function silver_content_single_layout_taxonomies() {
	$taxonomies = array();
	foreach ( silver_content_single_layout_post_types() as $key ) {
		$taxonomy = silver_content_primary_taxonomy( silver_content_single_layout_type( $key ) );
		if ( '' !== $taxonomy ) {
			$taxonomies[ $taxonomy ][] = $key;
		}
	}
	return $taxonomies;
}

/**
 * Terms a post takes its layout from: its primary term in the primary
 * taxonomy of its CPT, then the parents of that term (closest first).
 *
 * @param WP_Post $post Post.
 * @param array   $type CPT settings.
 * @return int[]
 */
function silver_content_single_layout_terms( $post, $type ) {
	$taxonomy = silver_content_primary_taxonomy( $type );
	if ( '' === $taxonomy ) {
		return array();
	}
	$term = silver_content_url_term( $post->ID, $taxonomy );
	if ( ! $term instanceof WP_Term ) {
		return array();
	}
	return array_merge( array( (int) $term->term_id ), array_map( 'intval', get_ancestors( $term->term_id, $taxonomy, 'taxonomy' ) ) );
}

/**
 * Layout of a single post of a CPT of the tool.
 *
 * @param int|WP_Post $post     Post.
 * @param bool        $skip_own Ignore the post's own choice (to show what "Mặc định" gives).
 * @return array|null null when the post type is not one of the tool. Else:
 *                    layout ('' = theme), block (WP_Post|null), page
 *                    (WP_Post|null), source (post, term or type), term (term ID, source term).
 */
function silver_content_single_layout( $post, $skip_own = false ) {
	$post = get_post( $post );
	$type = $post ? silver_content_single_layout_type( $post->post_type ) : null;
	if ( null === $type ) {
		return null;
	}

	$choices = silver_content_single_layout_choices( $type );
	$pick = static function ( $layout, $block_id, $source, $term_id = 0 ) use ( $choices ) {
		if ( ! is_string( $layout ) || ! isset( $choices[ $layout ] ) ) {
			return null;
		}
		$block = null;
		if ( silver_content_single_layout_uses_block( $layout ) ) {
			$block = silver_content_layout_block_by_id( $block_id );
			// A deleted or emptied block: the next level decides.
			if ( ! $block ) {
				return null;
			}
		}
		return array( 'layout' => $layout, 'block' => $block, 'page' => null, 'source' => $source, 'term' => $term_id );
	};

	if ( ! $skip_own ) {
		$own = $pick( get_post_meta( $post->ID, '_' . SILVER_SINGLE_LAYOUT, true ), get_post_meta( $post->ID, '_' . SILVER_SINGLE_LAYOUT_BLOCK, true ), 'post' );
		if ( $own ) {
			return $own;
		}
	}
	foreach ( silver_content_single_layout_terms( $post, $type ) as $term_id ) {
		$found = $pick( get_term_meta( $term_id, SILVER_SINGLE_LAYOUT, true ), get_term_meta( $term_id, SILVER_SINGLE_LAYOUT_BLOCK, true ), 'term', $term_id );
		if ( $found ) {
			return $found;
		}
	}

	$layout = $type['single_layout'] ?? '';
	// Blog posts: "type" is the theme options.
	$result = array( 'layout' => $layout, 'block' => null, 'page' => null, 'source' => 'type', 'term' => 0, 'theme' => ! empty( $type['native'] ) );
	if ( silver_content_single_layout_uses_block( $layout ) ) {
		$result['block'] = silver_content_get_layout_block( $type['single_block'] ?? '' );
	} elseif ( 'page' === $layout ) {
		$result['page'] = silver_content_get_layout_page( $type['single_page'] ?? '' );
	}
	return $result;
}

/**
 * Critical CSS set of a post with its own or its term's layout
 * ("single-{type}-lay-{layout}[-b{block ID}]"); '' for the CPT layout.
 *
 * @param int|WP_Post $post Post.
 * @return string
 */
function silver_content_single_layout_group( $post ) {
	$post = get_post( $post );
	$resolved = $post ? silver_content_single_layout( $post ) : null;
	if ( ! $resolved || 'type' === $resolved['source'] ) {
		return '';
	}
	return sanitize_key( 'single-' . $post->post_type . '-lay-' . $resolved['layout'] . ( $resolved['block'] ? '-b' . $resolved['block']->ID : '' ) );
}

/**
 * Sample posts of the layouts chosen by posts and terms of a CPT: one per
 * critical CSS set.
 *
 * @param string $post_type Post type.
 * @return array set => post ID.
 */
function silver_content_single_layout_samples( $post_type ) {
	global $wpdb;

	$type = silver_content_single_layout_type( $post_type );
	if ( null === $type ) {
		return array();
	}
	$limit = max( 1, (int) apply_filters( 'silver_critical_max_terms', 20 ) );

	// Posts with their own layout: one per layout and block.
	$ids = $wpdb->get_col( $wpdb->prepare(
		"SELECT MIN(p.ID) FROM {$wpdb->posts} p
		INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
		LEFT JOIN {$wpdb->postmeta} pb ON pb.post_id = p.ID AND pb.meta_key = %s
		WHERE p.post_type = %s AND p.post_status = 'publish'
		GROUP BY pm.meta_value, pb.meta_value LIMIT %d",
		'_' . SILVER_SINGLE_LAYOUT,
		'_' . SILVER_SINGLE_LAYOUT_BLOCK,
		$post_type,
		$limit
	) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	// Terms with a layout: a post of each.
	$taxonomy = silver_content_primary_taxonomy( $type );
	if ( '' !== $taxonomy ) {
		$terms = get_terms( array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => true,
			'number'     => $limit,
			'fields'     => 'ids',
			'meta_query' => array( array( 'key' => SILVER_SINGLE_LAYOUT, 'compare' => 'EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		) );
		foreach ( is_wp_error( $terms ) ? array() : $terms as $term_id ) {
			$ids = array_merge( $ids, get_posts( array(
				'post_type'   => $post_type,
				'numberposts' => 1,
				'post_status' => 'publish',
				'fields'      => 'ids',
				'tax_query'   => array( array( 'taxonomy' => $taxonomy, 'terms' => (int) $term_id, 'include_children' => false ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			) ) );
		}
	}

	$samples = array();
	foreach ( $ids as $id ) {
		$group = silver_content_single_layout_group( (int) $id );
		if ( '' !== $group && ! isset( $samples[ $group ] ) ) {
			$samples[ $group ] = (int) $id;
		}
	}
	return $samples;
}

/* --------------------------------------------------------------- Admin */

/**
 * Layout select and UX Block select of a post or a term.
 *
 * @param array  $choices  layout => label.
 * @param string $default  Label of the empty choice.
 * @param string $layout   Stored layout.
 * @param int    $block_id Stored block ID.
 * @return string[] Layout select, block select.
 */
function silver_content_single_layout_selects( $choices, $default, $layout, $block_id ) {
	$layout_select = '<select name="silver_single_layout" id="silver-single-layout" class="silver-single-layout">';
	$layout_select .= '<option value="">' . esc_html( $default ) . '</option>';
	foreach ( $choices as $value => $label ) {
		$layout_select .= '<option value="' . esc_attr( $value ) . '"' . selected( $layout, $value, false ) . '>' . esc_html( $label ) . '</option>';
	}
	$layout_select .= '</select>';

	$blocks = get_posts( array(
		'post_type'      => 'blocks',
		'post_status'    => 'publish',
		'has_password'   => false,
		'posts_per_page' => -1,
		'orderby'        => 'title',
		'order'          => 'ASC',
		'no_found_rows'  => true,
	) );
	$block_select = '<select name="silver_single_layout_block" id="silver-single-layout-block" class="silver-single-layout-block-select">';
	$block_select .= '<option value="">' . esc_html__( 'Chọn UX Block', 'silver' ) . '</option>';
	foreach ( $blocks as $block ) {
		$title = '' !== $block->post_title ? $block->post_title : '#' . $block->ID;
		$block_select .= '<option value="' . esc_attr( $block->ID ) . '"' . selected( (int) $block_id, $block->ID, false ) . '>' . esc_html( $title ) . '</option>';
	}
	$block_select .= '</select>';

	return array( $layout_select, $block_select );
}

/**
 * Validated layout and block from the submitted form.
 *
 * @param array $choices layout => label.
 * @return array|null array( layout, block ID ); array( '', 0 ) = default; null = not submitted.
 */
function silver_content_single_layout_input( $choices ) {
	if ( ! isset( $_POST['silver_single_layout_nonce'], $_POST['silver_single_layout'] )
		|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['silver_single_layout_nonce'] ) ), 'silver_single_layout' ) ) {
		return null;
	}
	$layout = sanitize_key( wp_unslash( $_POST['silver_single_layout'] ) );
	if ( ! isset( $choices[ $layout ] ) ) {
		return array( '', 0 );
	}
	$block_id = 0;
	if ( silver_content_single_layout_uses_block( $layout ) ) {
		$block_id = isset( $_POST['silver_single_layout_block'] ) ? absint( wp_unslash( $_POST['silver_single_layout_block'] ) ) : 0;
		// A UX Block layout without a block: back to default.
		if ( ! $block_id || 'blocks' !== get_post_type( $block_id ) ) {
			return array( '', 0 );
		}
	}
	return array( $layout, $block_id );
}

/**
 * Stores a layout as post or term meta.
 *
 * @param string $meta_type post or term.
 * @param int    $object_id Object ID.
 * @param string $prefix    "_" for posts.
 * @param array  $value     array( layout, block ID ).
 */
function silver_content_single_layout_store( $meta_type, $object_id, $prefix, $value ) {
	list( $layout, $block_id ) = $value;
	if ( '' === $layout ) {
		delete_metadata( $meta_type, $object_id, $prefix . SILVER_SINGLE_LAYOUT );
	} else {
		update_metadata( $meta_type, $object_id, $prefix . SILVER_SINGLE_LAYOUT, $layout );
	}
	if ( $block_id ) {
		update_metadata( $meta_type, $object_id, $prefix . SILVER_SINGLE_LAYOUT_BLOCK, $block_id );
	} else {
		delete_metadata( $meta_type, $object_id, $prefix . SILVER_SINGLE_LAYOUT_BLOCK );
	}
	if ( function_exists( 'silver_page_cache_clear' ) ) {
		silver_page_cache_clear();
	}
}

/**
 * Text of a resolved layout, for the "Mặc định" choice.
 *
 * @param array|null $resolved silver_content_single_layout().
 * @return string
 */
function silver_content_single_layout_describe( $resolved ) {
	if ( ! $resolved || '' === $resolved['layout'] ) {
		return __( 'theo cài đặt theme', 'silver' );
	}
	$labels = silver_content_layout_options( true )['single_layout'][1] ?? array();
	$text = $labels[ $resolved['layout'] ] ?? $resolved['layout'];
	if ( $resolved['block'] ) {
		$text .= ': ' . get_the_title( $resolved['block'] );
	} elseif ( $resolved['page'] ) {
		$text .= ': ' . get_the_title( $resolved['page'] );
	}
	if ( 'term' === $resolved['source'] ) {
		$term = get_term( $resolved['term'] );
		/* translators: 1: layout, 2: term name. */
		return $term instanceof WP_Term ? sprintf( __( '%1$s (từ mục “%2$s”)', 'silver' ), $text, $term->name ) : $text;
	}
	if ( ! empty( $resolved['theme'] ) ) {
		/* translators: %s: layout. */
		return sprintf( __( '%s (cài đặt theme)', 'silver' ), $text );
	}
	/* translators: %s: layout. */
	return sprintf( __( '%s (từ loại nội dung)', 'silver' ), $text );
}

/**
 * "Mẫu hiển thị" box of the posts of the CPTs of the tool.
 */
function silver_content_single_layout_meta_box() {
	$types = silver_content_single_layout_post_types();
	if ( $types ) {
		add_meta_box( 'silver-single-layout-box', __( 'Mẫu hiển thị', 'silver' ), 'silver_content_single_layout_meta_box_html', $types, 'side', 'default' );
	}
}
add_action( 'add_meta_boxes', 'silver_content_single_layout_meta_box' );

/**
 * Content of the "Mẫu hiển thị" box.
 *
 * @param WP_Post $post Post.
 */
function silver_content_single_layout_meta_box_html( $post ) {
	$type = silver_content_single_layout_type( $post->post_type ) ?? array();
	$default = silver_content_single_layout_describe( silver_content_single_layout( $post, true ) );
	list( $layout_select, $block_select ) = silver_content_single_layout_selects(
		silver_content_single_layout_choices( $type ),
		/* translators: %s: layout used by default. */
		sprintf( __( 'Mặc định — %s', 'silver' ), $default ),
		(string) get_post_meta( $post->ID, '_' . SILVER_SINGLE_LAYOUT, true ),
		(int) get_post_meta( $post->ID, '_' . SILVER_SINGLE_LAYOUT_BLOCK, true )
	);
	$hidden = silver_content_single_layout_uses_block( (string) get_post_meta( $post->ID, '_' . SILVER_SINGLE_LAYOUT, true ) ) ? '' : ' style="display:none"';
	wp_nonce_field( 'silver_single_layout', 'silver_single_layout_nonce' );
	echo '<p><label for="silver-single-layout"><strong>' . esc_html__( 'Bố cục bài', 'silver' ) . '</strong></label></p>' . $layout_select; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the function.
	echo '<div class="silver-single-layout-block"' . $hidden . '><p><label for="silver-single-layout-block"><strong>' . esc_html__( 'UX Block', 'silver' ) . '</strong></label></p>' . $block_select . '<p class="description">' . esc_html__( 'Block cần phần tử Post Content.', 'silver' ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the function.
	echo '<p class="description">' . esc_html( empty( $type['native'] )
		? __( 'Mặc định: mẫu của danh mục chính (hoặc danh mục cha), sau đó theo cấu hình loại nội dung.', 'silver' )
		: __( 'Mặc định: mẫu của danh mục chính (hoặc danh mục cha), sau đó theo cài đặt theme (Blog).', 'silver' ) ) . '</p>';
}

/**
 * Saves the "Mẫu hiển thị" box.
 *
 * @param int $post_id Post ID.
 */
function silver_content_single_layout_save_post( $post_id ) {
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$type = silver_content_single_layout_type( (string) get_post_type( $post_id ) );
	if ( null === $type ) {
		return;
	}
	$value = silver_content_single_layout_input( silver_content_single_layout_choices( $type ) );
	if ( null !== $value ) {
		silver_content_single_layout_store( 'post', $post_id, '_', $value );
	}
}
add_action( 'save_post', 'silver_content_single_layout_save_post' );

/**
 * "Mẫu bài viết" field of a term (Add screen: div; Edit screen: tr).
 *
 * @param WP_Term|string $term Term being edited, or the taxonomy on the Add screen.
 */
function silver_content_single_layout_term_field( $term ) {
	$is_term = $term instanceof WP_Term;
	$layout = $is_term ? (string) get_term_meta( $term->term_id, SILVER_SINGLE_LAYOUT, true ) : '';
	$hidden = silver_content_single_layout_uses_block( $layout ) ? '' : ' style="display:none"';
	list( $layout_select, $block_select ) = silver_content_single_layout_selects(
		silver_content_single_layout_choices(),
		__( '— Mặc định: mục cha, rồi loại nội dung —', 'silver' ),
		$layout,
		$is_term ? (int) get_term_meta( $term->term_id, SILVER_SINGLE_LAYOUT_BLOCK, true ) : 0
	);
	$nonce = wp_nonce_field( 'silver_single_layout', 'silver_single_layout_nonce', true, false );
	$help = __( 'Áp dụng cho các bài có mục này là danh mục chính (và bài của các mục con chưa chọn mẫu), trừ bài đã chọn mẫu riêng. "Toàn chiều rộng cho UX Builder" chỉ dùng được với loại nội dung đã bật UX Builder. UX Block cần phần tử Post Content.', 'silver' );
	$label = esc_html__( 'Mẫu bài viết', 'silver' );
	$block_label = esc_html__( 'UX Block của bài', 'silver' );

	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	if ( $is_term ) {
		echo '<tr class="form-field"><th scope="row"><label for="silver-single-layout">' . $label . '</label></th><td>' . $nonce . $layout_select . '<p class="description">' . esc_html( $help ) . '</p></td></tr>';
		echo '<tr class="form-field silver-single-layout-block"' . $hidden . '><th scope="row"><label for="silver-single-layout-block">' . $block_label . '</label></th><td>' . $block_select . '</td></tr>';
	} else {
		echo '<div class="form-field"><label for="silver-single-layout">' . $label . '</label>' . $nonce . $layout_select . '<p>' . esc_html( $help ) . '</p></div>';
		echo '<div class="form-field silver-single-layout-block"' . $hidden . '><label for="silver-single-layout-block">' . $block_label . '</label>' . $block_select . '</div>';
	}
	// phpcs:enable
}

/**
 * Saves the "Mẫu bài viết" field of a term.
 *
 * @param int $term_id Term ID.
 */
function silver_content_single_layout_save_term( $term_id ) {
	if ( ! current_user_can( 'edit_term', $term_id ) ) {
		return;
	}
	$value = silver_content_single_layout_input( silver_content_single_layout_choices() );
	if ( null !== $value ) {
		silver_content_single_layout_store( 'term', $term_id, '', $value );
	}
}

add_action( 'init', static function () {
	foreach ( array_keys( silver_content_single_layout_taxonomies() ) as $taxonomy ) {
		add_action( "{$taxonomy}_add_form_fields", 'silver_content_single_layout_term_field', 6 );
		add_action( "{$taxonomy}_edit_form_fields", 'silver_content_single_layout_term_field', 6 );
		add_action( "created_{$taxonomy}", 'silver_content_single_layout_save_term' );
		add_action( "edited_{$taxonomy}", 'silver_content_single_layout_save_term' );
	}
}, 25 );

/**
 * Shows the UX Block select only with a UX Block layout; searchable block
 * select (selectWoo) when WooCommerce provides it.
 */
function silver_content_single_layout_admin_scripts() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen ) {
		return;
	}
	$is_term = in_array( $screen->base, array( 'edit-tags', 'term' ), true ) && isset( silver_content_single_layout_taxonomies()[ $screen->taxonomy ] );
	$is_post = 'post' === $screen->base && in_array( $screen->post_type, silver_content_single_layout_post_types(), true );
	if ( ! $is_term && ! $is_post ) {
		return;
	}
	$deps = array( 'jquery' );
	if ( wp_script_is( 'selectWoo', 'registered' ) ) {
		$deps[] = 'selectWoo';
		wp_enqueue_style( 'woocommerce_admin_styles' );
	}
	wp_register_script( 'silver-single-layout', false, $deps, wp_get_theme()->get( 'Version' ), true );
	wp_enqueue_script( 'silver-single-layout' );
	wp_add_inline_script(
		'silver-single-layout',
		'jQuery( function ( $ ) {
			var blockLayouts = [ "ux-block", "ux-block-main" ];
			function sync() {
				var show = -1 !== blockLayouts.indexOf( $( "#silver-single-layout" ).val() );
				$( ".silver-single-layout-block" ).css( "display", show ? "" : "none" );
				var $block = $( "#silver-single-layout-block" );
				if ( show && $.fn.selectWoo && ! $block.hasClass( "select2-hidden-accessible" ) ) {
					$block.selectWoo( { width: "100%" } );
				}
			}
			// Delegated: the block editor moves the meta boxes after load.
			$( document ).on( "change input select2:select", "#silver-single-layout", sync );
			sync();
			// Add term screen: the form is reset after each new term.
			$( document ).ajaxComplete( function ( event, xhr, settings ) {
				if ( settings && "string" === typeof settings.data && -1 !== settings.data.indexOf( "action=add-tag" ) ) {
					$( "#silver-single-layout" ).val( "" );
					$( "#silver-single-layout-block" ).val( "" ).trigger( "change" );
					sync();
				}
			} );
		} );'
	);
}
add_action( 'admin_enqueue_scripts', 'silver_content_single_layout_admin_scripts', 20 );
