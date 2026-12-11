<?php
/**
 * Layout of the term pages of the taxonomies of the tool and of the blog
 * categories, per term.
 *
 * Which layout a term page uses, the first one set:
 * 1. Its own ("Bố cục trang mục" field of the term).
 * 2. The one of the closest parent term.
 * 3. The archive layout of the taxonomy in the tool ("UX Block riêng từng
 *    mục": the shared block); blog categories: none.
 * 4. The theme options.
 *
 * Terms choose a sidebar layout or a UX Block (full page or in #main), not
 * a page; with a sidebar layout, also the display style of the list.
 *
 * Block of a term: term meta SILVER_TERM_LAYOUT_BLOCK. Before this field, a
 * block without a layout was the own block of a term of a taxonomy with the
 * "UX Block riêng từng mục" layout: it still is, as "UX Block trong #main".
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

/** Term meta: archive layout of the term page. */
const SILVER_TERM_ARCHIVE_LAYOUT = 'silver_archive_layout';
/** Term meta: display style of the list (sidebar layouts). */
const SILVER_TERM_ARCHIVE_STYLE = 'silver_archive_style';

/**
 * Layouts a term can choose for its page.
 *
 * @return array layout => label.
 */
function silver_content_term_archive_choices() {
	$choices = array(
		'no-sidebar'    => __( 'Không có sidebar', 'silver' ),
		'left-sidebar'  => __( 'Sidebar trái', 'silver' ),
		'right-sidebar' => __( 'Sidebar phải', 'silver' ),
		'ux-block'      => __( 'Dùng UX Block toàn trang', 'silver' ),
		'ux-block-main' => __( 'Dùng UX Block trong #main', 'silver' ),
	);
	return array_filter( $choices, 'silver_content_layout_is_available', ARRAY_FILTER_USE_KEY );
}

/**
 * Settings of the taxonomies whose terms choose their layout: the ones of
 * the tool, and the blog categories (else the theme options).
 *
 * @param string $taxonomy Taxonomy.
 * @return array|null
 */
function silver_content_term_archive_settings( $taxonomy ) {
	$settings = silver_content_types_config()['taxonomies'][ $taxonomy ] ?? null;
	if ( null === $settings && 'category' === $taxonomy ) {
		// Blog categories: the UX Block of the theme options (Blog > Blog page).
		list( $layout, $block ) = silver_content_theme_block_layout( 'blog_archive_block', 'blog_archive_block_layout' );
		$settings = array( 'public' => true, 'archive_layout' => $layout, 'archive_block' => $block, 'archive_style' => '', 'native' => true );
	}
	return $settings;
}

/**
 * Display styles a term can choose for its list.
 *
 * @return array style => label.
 */
function silver_content_term_archive_styles() {
	$styles = silver_content_layout_options( false )['archive_style'][1] ?? array();
	unset( $styles[''] );
	return $styles;
}

/**
 * Taxonomies of the tool with term pages.
 *
 * @return string[]
 */
function silver_content_term_archive_taxonomies() {
	$taxonomies = array();
	foreach ( array_merge( array_keys( silver_content_types_config()['taxonomies'] ), array( 'category' ) ) as $key ) {
		if ( ! empty( silver_content_term_archive_settings( $key )['public'] ) && taxonomy_exists( $key ) ) {
			$taxonomies[] = $key;
		}
	}
	return array_values( array_unique( $taxonomies ) );
}

/**
 * Layout of a term page.
 *
 * @param WP_Term $term     Term.
 * @param bool    $skip_own Ignore the term's own choice (to show what "Mặc định" gives).
 * @return array|null null when the taxonomy is not one of the tool. Else:
 *                    layout ('' = theme), block (WP_Post|null), page
 *                    (WP_Post|null), source (term or taxonomy), term (term
 *                    ID, source term), per_term (the block belongs to terms:
 *                    paginated URLs of a block without posts redirect).
 */
function silver_content_term_archive_layout( $term, $skip_own = false ) {
	$settings = $term instanceof WP_Term ? silver_content_term_archive_settings( $term->taxonomy ) : null;
	if ( null === $settings ) {
		return null;
	}
	$choices = silver_content_term_archive_choices();
	$per_term = 'term-block' === ( $settings['archive_layout'] ?? '' );

	$chain = array_merge( array( (int) $term->term_id ), array_map( 'intval', get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) );
	if ( $skip_own ) {
		array_shift( $chain );
	}
	foreach ( $chain as $term_id ) {
		$layout = (string) get_term_meta( $term_id, SILVER_TERM_ARCHIVE_LAYOUT, true );
		// Own block of "UX Block riêng từng mục", set before the layout field.
		if ( '' === $layout && $per_term && silver_content_layout_is_available( 'term-block' ) ) {
			$layout = 'ux-block-main';
		}
		if ( ! isset( $choices[ $layout ] ) ) {
			continue;
		}
		$block = null;
		if ( silver_content_single_layout_uses_block( $layout ) ) {
			$block = silver_content_layout_block_by_id( get_term_meta( $term_id, SILVER_TERM_LAYOUT_BLOCK, true ) );
			// A deleted or emptied block: the next level decides.
			if ( ! $block ) {
				continue;
			}
		}
		return array( 'layout' => $layout, 'block' => $block, 'page' => null, 'source' => 'term', 'term' => $term_id, 'per_term' => null !== $block );
	}

	$layout = $settings['archive_layout'] ?? '';
	// Blog categories: "taxonomy" is the theme options.
	$result = array( 'layout' => $layout, 'block' => null, 'page' => null, 'source' => 'taxonomy', 'term' => 0, 'per_term' => false, 'theme' => ! empty( $settings['native'] ) );
	if ( 'term-block' === $layout ) {
		// Shared block of the terms without their own.
		$result['layout'] = 'ux-block-main';
		$result['block'] = silver_content_layout_is_available( 'term-block' ) ? silver_content_get_layout_block( $settings['archive_block'] ?? '' ) : null;
		$result['per_term'] = true;
	} elseif ( silver_content_single_layout_uses_block( $layout ) ) {
		$result['block'] = silver_content_get_layout_block( $settings['archive_block'] ?? '' );
	} elseif ( 'page' === $layout ) {
		$result['page'] = silver_content_get_layout_page( $settings['archive_page'] ?? '' );
	}
	return $result;
}

/**
 * Display style of the list of a term page: its own, else of the closest
 * parent, else of the taxonomy.
 *
 * @param WP_Term $term     Term.
 * @param bool    $skip_own Ignore the term's own choice.
 * @return string '' = theme.
 */
function silver_content_term_archive_style( $term, $skip_own = false ) {
	$settings = silver_content_term_archive_settings( $term->taxonomy ) ?? array();
	$styles = silver_content_term_archive_styles();
	$chain = array_merge( array( (int) $term->term_id ), array_map( 'intval', get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) );
	if ( $skip_own ) {
		array_shift( $chain );
	}
	foreach ( $chain as $term_id ) {
		$style = (string) get_term_meta( $term_id, SILVER_TERM_ARCHIVE_STYLE, true );
		if ( isset( $styles[ $style ] ) ) {
			return $style;
		}
	}
	return (string) ( $settings['archive_style'] ?? '' );
}

/**
 * Critical CSS set of a term page with its own or its parent's layout
 * ("tax-{taxonomy}-lay-{layout}[-b{block ID}]"); '' for the taxonomy layout.
 *
 * @param WP_Term $term Term.
 * @return string
 */
function silver_content_term_archive_group( $term ) {
	$resolved = $term instanceof WP_Term ? silver_content_term_archive_layout( $term ) : null;
	if ( ! $resolved || 'term' !== $resolved['source'] ) {
		return '';
	}
	return sanitize_key( 'tax-' . $term->taxonomy . '-lay-' . $resolved['layout'] . ( $resolved['block'] ? '-b' . $resolved['block']->ID : '' ) );
}

/**
 * Sample term pages of the layouts chosen by terms: one per critical CSS set.
 *
 * @param string $taxonomy Taxonomy.
 * @return array set => term link.
 */
function silver_content_term_archive_samples( $taxonomy ) {
	if ( ! in_array( $taxonomy, silver_content_term_archive_taxonomies(), true ) ) {
		return array();
	}
	$terms = get_terms( array(
		'taxonomy'   => $taxonomy,
		'hide_empty' => false,
		'number'     => max( 1, (int) apply_filters( 'silver_critical_max_terms', 20 ) ),
		'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
			'relation' => 'OR',
			array( 'key' => SILVER_TERM_ARCHIVE_LAYOUT, 'compare' => 'EXISTS' ),
			array( 'key' => SILVER_TERM_LAYOUT_BLOCK, 'compare' => 'EXISTS' ),
		),
	) );
	$samples = array();
	foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
		$group = silver_content_term_archive_group( $term );
		$link = get_term_link( $term );
		if ( '' !== $group && ! isset( $samples[ $group ] ) && ! is_wp_error( $link ) ) {
			$samples[ $group ] = $link;
		}
	}
	return $samples;
}

/* --------------------------------------------------------------- Admin */

/**
 * Text of a resolved term layout, for the "Mặc định" choice.
 *
 * @param array|null $resolved silver_content_term_archive_layout().
 * @return string
 */
function silver_content_term_archive_describe( $resolved ) {
	if ( ! $resolved || '' === $resolved['layout'] ) {
		return __( 'theo cài đặt theme', 'silver' );
	}
	$labels = silver_content_layout_options( false )['archive_layout'][1] ?? array();
	$text = $labels[ $resolved['layout'] ] ?? $resolved['layout'];
	if ( $resolved['block'] ) {
		$text .= ': ' . get_the_title( $resolved['block'] );
	} elseif ( $resolved['page'] ) {
		$text .= ': ' . get_the_title( $resolved['page'] );
	}
	if ( 'term' === $resolved['source'] ) {
		$term = get_term( $resolved['term'] );
		/* translators: 1: layout, 2: term name. */
		return $term instanceof WP_Term ? sprintf( __( '%1$s (từ mục cha “%2$s”)', 'silver' ), $text, $term->name ) : $text;
	}
	if ( ! empty( $resolved['theme'] ) ) {
		/* translators: %s: layout. */
		return sprintf( __( '%s (cài đặt theme)', 'silver' ), $text );
	}
	/* translators: %s: layout. */
	return sprintf( __( '%s (từ taxonomy)', 'silver' ), $text );
}

/**
 * "Bố cục trang mục" fields of a term (Add screen: div; Edit screen: tr).
 *
 * @param WP_Term|string $term Term being edited, or the taxonomy on the Add screen.
 */
function silver_content_term_archive_field( $term ) {
	$is_term = $term instanceof WP_Term;
	$taxonomy = $is_term ? $term->taxonomy : (string) $term;
	$settings = silver_content_term_archive_settings( $taxonomy ) ?? array();

	$layout = $is_term ? (string) get_term_meta( $term->term_id, SILVER_TERM_ARCHIVE_LAYOUT, true ) : '';
	$block_id = $is_term ? (int) get_term_meta( $term->term_id, SILVER_TERM_LAYOUT_BLOCK, true ) : 0;
	// Own block of "UX Block riêng từng mục", set before the layout field.
	if ( '' === $layout && $block_id && 'term-block' === ( $settings['archive_layout'] ?? '' ) ) {
		$layout = 'ux-block-main';
	}
	$style = $is_term ? (string) get_term_meta( $term->term_id, SILVER_TERM_ARCHIVE_STYLE, true ) : '';

	if ( $is_term ) {
		$default = silver_content_term_archive_describe( silver_content_term_archive_layout( $term, true ) );
		$style_default = silver_content_term_archive_style( $term, true );
	} else {
		$taxonomy_layout = $settings['archive_layout'] ?? '';
		$default = silver_content_term_archive_describe( array(
			'layout' => 'term-block' === $taxonomy_layout ? 'ux-block-main' : $taxonomy_layout,
			'block'  => silver_content_single_layout_uses_block( $taxonomy_layout ) ? silver_content_get_layout_block( $settings['archive_block'] ?? '' ) : null,
			'page'   => null,
			'source' => 'taxonomy',
			'term'   => 0,
			'theme'  => ! empty( $settings['native'] ),
		) );
		$style_default = (string) ( $settings['archive_style'] ?? '' );
	}
	$styles = silver_content_term_archive_styles();

	list( $layout_select, $block_select ) = silver_content_single_layout_selects(
		silver_content_term_archive_choices(),
		/* translators: %s: layout used by default. */
		sprintf( __( 'Mặc định — %s', 'silver' ), $default ),
		$layout,
		$block_id
	);
	// Own names and ids: the "Mẫu bài viết" field uses the same selects.
	$layout_select = str_replace( array( 'name="silver_single_layout"', 'id="silver-single-layout"', 'class="silver-single-layout"' ), array( 'name="silver_archive_layout"', 'id="silver-archive-layout"', 'class="silver-archive-layout"' ), $layout_select );
	$block_select = str_replace( array( 'name="silver_single_layout_block"', 'id="silver-single-layout-block"', 'class="silver-single-layout-block-select"' ), array( 'name="silver_archive_layout_block"', 'id="silver-archive-layout-block"', 'class="silver-archive-layout-block-select"' ), $block_select );

	$style_select = '<select name="silver_archive_style" id="silver-archive-style">';
	/* translators: %s: style used by default. */
	$style_select .= '<option value="">' . esc_html( sprintf( __( 'Mặc định — %s', 'silver' ), $styles[ $style_default ] ?? __( 'theo cài đặt theme', 'silver' ) ) ) . '</option>';
	foreach ( $styles as $value => $label ) {
		$style_select .= '<option value="' . esc_attr( $value ) . '"' . selected( $style, $value, false ) . '>' . esc_html( $label ) . '</option>';
	}
	$style_select .= '</select>';

	$uses_block = silver_content_single_layout_uses_block( $layout );
	$block_hidden = $uses_block ? '' : ' style="display:none"';
	$style_hidden = $uses_block ? ' style="display:none"' : '';
	$nonce = wp_nonce_field( 'silver_term_archive_layout', 'silver_term_archive_layout_nonce', true, false );
	$help = empty( $settings['native'] )
		? __( 'Áp dụng cho trang của mục này và các mục con chưa chọn bố cục. Mặc định: bố cục của mục cha, sau đó theo cấu hình taxonomy.', 'silver' )
		: __( 'Áp dụng cho trang của mục này và các mục con chưa chọn bố cục. Mặc định: bố cục của mục cha, sau đó theo cài đặt theme (Blog).', 'silver' );
	$block_help = __( 'Dựng bằng UX Builder; đặt phần tử "Bài theo danh mục" nếu cần danh sách bài và phân trang (block không có danh sách bài thì /page/2/… chuyển 301 về trang 1).', 'silver' );
	$links = '';
	if ( $uses_block && $block_id && function_exists( 'ux_builder_edit_url' ) && current_user_can( 'edit_post', $block_id ) ) {
		$links = ' <a href="' . esc_url( ux_builder_edit_url( $block_id ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Sửa với UX Builder', 'silver' ) . '</a>';
	}
	$rows = array(
		array( '', '', 'silver-archive-layout', __( 'Bố cục trang mục', 'silver' ), $nonce . $layout_select, esc_html( $help ) ),
		array( 'silver-archive-layout-block', $block_hidden, 'silver-archive-layout-block', __( 'UX Block trang mục', 'silver' ), $block_select, esc_html( $block_help ) . $links ),
		array( 'silver-archive-layout-style', $style_hidden, 'silver-archive-style', __( 'Kiểu hiển thị danh sách', 'silver' ), $style_select, '' ),
	);

	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	foreach ( $rows as list( $class, $hidden, $for, $label, $field, $description ) ) {
		$label = '<label for="' . esc_attr( $for ) . '">' . esc_html( $label ) . '</label>';
		$open = ' class="form-field' . ( '' !== $class ? ' ' . $class : '' ) . '"' . $hidden;
		if ( $is_term ) {
			echo '<tr' . $open . '><th scope="row">' . $label . '</th><td>' . $field . ( '' !== $description ? '<p class="description">' . $description . '</p>' : '' ) . '</td></tr>';
		} else {
			echo '<div' . $open . '>' . $label . $field . ( '' !== $description ? '<p>' . $description . '</p>' : '' ) . '</div>';
		}
	}
	// phpcs:enable
}

/**
 * Saves the "Bố cục trang mục" fields of a term.
 *
 * @param int $term_id Term ID.
 */
function silver_content_term_archive_save( $term_id ) {
	if ( ! isset( $_POST['silver_term_archive_layout_nonce'], $_POST['silver_archive_layout'] )
		|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['silver_term_archive_layout_nonce'] ) ), 'silver_term_archive_layout' )
		|| ! current_user_can( 'edit_term', $term_id ) ) {
		return;
	}
	$layout = sanitize_key( wp_unslash( $_POST['silver_archive_layout'] ) );
	if ( ! isset( silver_content_term_archive_choices()[ $layout ] ) ) {
		$layout = '';
	}
	$block_id = 0;
	if ( silver_content_single_layout_uses_block( $layout ) ) {
		$block_id = isset( $_POST['silver_archive_layout_block'] ) ? absint( wp_unslash( $_POST['silver_archive_layout_block'] ) ) : 0;
		// A UX Block layout without a block: back to default.
		if ( ! $block_id || 'blocks' !== get_post_type( $block_id ) ) {
			$layout = '';
			$block_id = 0;
		}
	}
	$style = isset( $_POST['silver_archive_style'] ) ? sanitize_key( wp_unslash( $_POST['silver_archive_style'] ) ) : '';
	// The style goes with the sidebar layouts (and the default one).
	if ( silver_content_single_layout_uses_block( $layout ) || ! isset( silver_content_term_archive_styles()[ $style ] ) ) {
		$style = '';
	}

	foreach ( array( SILVER_TERM_ARCHIVE_LAYOUT => $layout, SILVER_TERM_LAYOUT_BLOCK => $block_id, SILVER_TERM_ARCHIVE_STYLE => $style ) as $key => $value ) {
		if ( $value ) {
			update_term_meta( $term_id, $key, $value );
		} else {
			delete_term_meta( $term_id, $key );
		}
	}
	if ( function_exists( 'silver_page_cache_clear' ) ) {
		silver_page_cache_clear();
	}
}

add_action( 'init', static function () {
	foreach ( silver_content_term_archive_taxonomies() as $taxonomy ) {
		add_action( "{$taxonomy}_add_form_fields", 'silver_content_term_archive_field', 5 );
		add_action( "{$taxonomy}_edit_form_fields", 'silver_content_term_archive_field', 5 );
		add_action( "created_{$taxonomy}", 'silver_content_term_archive_save' );
		add_action( "edited_{$taxonomy}", 'silver_content_term_archive_save' );
	}
}, 25 );

/**
 * Shows the UX Block select with a UX Block layout, the style select with
 * the other layouts; searchable block select (selectWoo) when available.
 */
function silver_content_term_archive_admin_scripts() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || ! in_array( $screen->base, array( 'edit-tags', 'term' ), true ) || ! in_array( $screen->taxonomy, silver_content_term_archive_taxonomies(), true ) ) {
		return;
	}
	$deps = array( 'jquery' );
	if ( wp_script_is( 'selectWoo', 'registered' ) ) {
		$deps[] = 'selectWoo';
		wp_enqueue_style( 'woocommerce_admin_styles' );
	}
	wp_register_script( 'silver-term-archive-layout', false, $deps, wp_get_theme()->get( 'Version' ), true );
	wp_enqueue_script( 'silver-term-archive-layout' );
	wp_add_inline_script(
		'silver-term-archive-layout',
		'jQuery( function ( $ ) {
			var blockLayouts = [ "ux-block", "ux-block-main" ];
			function sync() {
				var show = -1 !== blockLayouts.indexOf( $( "#silver-archive-layout" ).val() );
				$( ".silver-archive-layout-block" ).css( "display", show ? "" : "none" );
				$( ".silver-archive-layout-style" ).css( "display", show ? "none" : "" );
				var $block = $( "#silver-archive-layout-block" );
				if ( show && $.fn.selectWoo && ! $block.hasClass( "select2-hidden-accessible" ) ) {
					$block.selectWoo( { width: "100%" } );
				}
			}
			$( document ).on( "change", "#silver-archive-layout", sync );
			sync();
			// Add term screen: the form is reset after each new term.
			$( document ).ajaxComplete( function ( event, xhr, settings ) {
				if ( settings && "string" === typeof settings.data && -1 !== settings.data.indexOf( "action=add-tag" ) ) {
					$( "#silver-archive-layout, #silver-archive-style" ).val( "" );
					$( "#silver-archive-layout-block" ).val( "" ).trigger( "change" );
					sync();
				}
			} );
		} );'
	);
}
add_action( 'admin_enqueue_scripts', 'silver_content_term_archive_admin_scripts', 20 );
