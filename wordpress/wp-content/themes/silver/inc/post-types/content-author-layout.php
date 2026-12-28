<?php
/**
 * Layout of the author pages (/author/...), per author.
 *
 * Which layout an author page uses, the first one set:
 * 1. Its own ("Bố cục trang tác giả" field of the user profile).
 * 2. The one of the author pages in the theme options (Blog > Blog Layout).
 * 3. The UX Block of the blog listings in the theme options.
 * 4. The sidebar layout of the blog.
 *
 * Same choices as the term pages (content-term-layout.php): a sidebar layout
 * or a UX Block, full page or in #main. A block that is deleted, unpublished
 * or empty is skipped: the next level decides.
 *
 * @package Silver
 */

defined( 'ABSPATH' ) || exit;

/** User meta: layout of the author page. */
const SILVER_AUTHOR_LAYOUT = 'silver_author_layout';
/** User meta: UX Block ID of a UX Block layout. */
const SILVER_AUTHOR_LAYOUT_BLOCK = 'silver_author_layout_block';
/** User meta: attachment ID of the author photo, used instead of Gravatar. */
const SILVER_AUTHOR_PHOTO = 'silver_author_photo';
/** User meta: job title, shown in the author box of the posts. */
const SILVER_AUTHOR_JOB = 'silver_author_job';

/**
 * Author of an author archive query, also before it runs (pre_get_posts).
 *
 * @param WP_Query $query Query.
 * @return int User ID, 0 = none.
 */
function silver_content_author_query_id( $query ) {
	$author = absint( $query->get( 'author' ) );
	if ( ! $author && '' !== (string) $query->get( 'author_name' ) ) {
		$user = get_user_by( 'slug', sanitize_title_for_query( $query->get( 'author_name' ) ) );
		$author = $user ? (int) $user->ID : 0;
	}
	return $author;
}

/**
 * Layout of an author page.
 *
 * @param int  $user_id  User ID.
 * @param bool $skip_own Ignore the author's own choice (to show what "Mặc định" gives).
 * @return array layout ('' = sidebar layout of the blog), block (WP_Post|null),
 *               source (author, authors or blog).
 */
function silver_content_author_layout( $user_id, $skip_own = false ) {
	$choices = silver_content_term_archive_choices();

	$layout = $user_id && ! $skip_own ? (string) get_user_meta( $user_id, SILVER_AUTHOR_LAYOUT, true ) : '';
	if ( isset( $choices[ $layout ] ) ) {
		$uses_block = silver_content_single_layout_uses_block( $layout );
		$block = $uses_block ? silver_content_layout_block_by_id( get_user_meta( $user_id, SILVER_AUTHOR_LAYOUT_BLOCK, true ) ) : null;
		if ( $block || ! $uses_block ) {
			return array( 'layout' => $layout, 'block' => $block, 'source' => 'author' );
		}
	}

	$layout = (string) get_theme_mod( 'blog_author_layout', '' );
	if ( isset( $choices[ $layout ] ) ) {
		$uses_block = silver_content_single_layout_uses_block( $layout );
		$slug = (string) get_theme_mod( 'blog_author_block', '' );
		$block = $uses_block && '' !== $slug && '0' !== $slug ? silver_content_get_layout_block( $slug ) : null;
		if ( $block || ! $uses_block ) {
			return array( 'layout' => $layout, 'block' => $block, 'source' => 'authors' );
		}
	}

	list( $layout, $slug ) = silver_content_theme_block_layout( 'blog_archive_block', 'blog_archive_block_layout' );
	return array( 'layout' => $layout, 'block' => '' !== $layout ? silver_content_get_layout_block( $slug ) : null, 'source' => 'blog' );
}

/**
 * Critical CSS set of an author page with its own layout
 * ("author-lay-{layout}[-b{block ID}]"); '' for the layout of all authors.
 *
 * @param int $user_id User ID.
 * @return string
 */
function silver_content_author_group( $user_id ) {
	$resolved = silver_content_author_layout( $user_id );
	if ( 'author' !== $resolved['source'] ) {
		return '';
	}
	return sanitize_key( 'author-lay-' . $resolved['layout'] . ( $resolved['block'] ? '-b' . $resolved['block']->ID : '' ) );
}

/**
 * Sample author pages for the critical CSS: "author" (an author without a
 * layout of their own) and one per layout chosen by an author.
 *
 * @return array set => author link.
 */
function silver_content_author_samples() {
	$samples = array();
	$default = get_users( array(
		'has_published_posts' => array( 'post' ),
		'number'              => 1,
		'fields'              => 'ID',
		'meta_query'          => array( array( 'key' => SILVER_AUTHOR_LAYOUT, 'compare' => 'NOT EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
	) );
	if ( $default ) {
		$samples['author'] = get_author_posts_url( (int) $default[0] );
	}
	$own = get_users( array(
		'number'     => max( 1, (int) apply_filters( 'silver_critical_max_terms', 20 ) ),
		'fields'     => 'ID',
		'meta_query' => array( array( 'key' => SILVER_AUTHOR_LAYOUT, 'compare' => 'EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
	) );
	foreach ( $own as $user_id ) {
		$group = silver_content_author_group( (int) $user_id );
		if ( '' !== $group && ! isset( $samples[ $group ] ) ) {
			$samples[ $group ] = get_author_posts_url( (int) $user_id );
		}
	}
	return $samples;
}

/* -------------------------------------------------------- Photo, initials */

/**
 * Avatar of a user with an author photo: the photo instead of Gravatar.
 *
 * @param array $args        get_avatar_data() arguments.
 * @param mixed $id_or_email User ID, email, WP_User, WP_Post or WP_Comment.
 * @return array
 */
function silver_content_author_photo( $args, $id_or_email ) {
	if ( ! empty( $args['force_default'] ) ) {
		return $args;
	}
	$user_id = 0;
	if ( is_numeric( $id_or_email ) ) {
		$user_id = (int) $id_or_email;
	} elseif ( $id_or_email instanceof WP_User ) {
		$user_id = (int) $id_or_email->ID;
	} elseif ( $id_or_email instanceof WP_Post ) {
		$user_id = (int) $id_or_email->post_author;
	} elseif ( $id_or_email instanceof WP_Comment ) {
		$user_id = (int) $id_or_email->user_id;
	}
	$photo = $user_id ? (int) get_user_meta( $user_id, SILVER_AUTHOR_PHOTO, true ) : 0;
	$size  = max( 1, (int) $args['size'] );
	$url   = $photo ? wp_get_attachment_image_url( $photo, array( $size, $size ) ) : '';
	if ( $url ) {
		$args['url']          = $url;
		$args['found_avatar'] = true;
	}
	return $args;
}
add_filter( 'pre_get_avatar_data', 'silver_content_author_photo', 10, 2 );

/**
 * Initials of an author: first letter of the first and of the last word.
 *
 * @param int $user_id User ID.
 * @return string
 */
function silver_author_initials( $user_id ) {
	$words    = preg_split( '/\s+/u', trim( (string) get_the_author_meta( 'display_name', $user_id ) ), -1, PREG_SPLIT_NO_EMPTY );
	$initials = $words ? mb_substr( $words[0], 0, 1 ) . ( count( $words ) > 1 ? mb_substr( end( $words ), 0, 1 ) : '' ) : '';
	return mb_strtoupper( $initials );
}

/**
 * Avatar of an author with their initials in data-initials, for the style to
 * show when there is no photo.
 *
 * @param int    $user_id User ID.
 * @param int    $size    Size in pixels.
 * @param string $class   Class of the image.
 * @return string
 */
function silver_author_avatar( $user_id, $size, $class = '' ) {
	return sprintf(
		'<span class="author-avatar" data-initials="%s">%s</span>',
		esc_attr( silver_author_initials( $user_id ) ),
		get_avatar(
			$user_id,
			$size,
			/** Default Gravatar image ("blank": the initials show through). */
			apply_filters( 'silver_author_avatar_default', '' ),
			'',
			array( 'class' => $class )
		)
	);
}

/* --------------------------------------------------------------- Admin */

/**
 * Whether the current user can choose the layout of an author page: an
 * author cannot change the layout of their own page.
 *
 * @param int $user_id User ID.
 * @return bool
 */
function silver_content_author_layout_can_edit( $user_id ) {
	return current_user_can( 'edit_others_posts' ) && current_user_can( 'edit_user', $user_id );
}

/**
 * Text of what "Mặc định" gives.
 *
 * @param array $resolved silver_content_author_layout().
 * @return string
 */
function silver_content_author_layout_describe( $resolved ) {
	if ( '' === $resolved['layout'] ) {
		return __( 'theo trang blog', 'silver' );
	}
	$text = silver_content_term_archive_choices()[ $resolved['layout'] ] ?? $resolved['layout'];
	if ( $resolved['block'] ) {
		$text .= ': ' . get_the_title( $resolved['block'] );
	}
	return 'blog' === $resolved['source']
		/* translators: %s: layout. */
		? sprintf( __( '%s (theo trang blog)', 'silver' ), $text )
		/* translators: %s: layout. */
		: sprintf( __( '%s (chung cho tác giả)', 'silver' ), $text );
}

/**
 * "Trang tác giả" fields of the user profile, for the users who can write.
 *
 * @param WP_User $user User being edited.
 */
function silver_content_author_layout_field( $user ) {
	if ( ! silver_content_author_layout_can_edit( $user->ID ) || ! user_can( $user, 'edit_posts' ) ) {
		return;
	}
	$layout = (string) get_user_meta( $user->ID, SILVER_AUTHOR_LAYOUT, true );
	$block_id = (int) get_user_meta( $user->ID, SILVER_AUTHOR_LAYOUT_BLOCK, true );
	list( $layout_select, $block_select ) = silver_content_single_layout_selects(
		silver_content_term_archive_choices(),
		/* translators: %s: layout used by default. */
		sprintf( __( 'Mặc định — %s', 'silver' ), silver_content_author_layout_describe( silver_content_author_layout( $user->ID, true ) ) ),
		$layout,
		$block_id
	);
	// Own names and ids for the shared selects.
	$rename = array( '"silver_single_layout' => '"silver_author_layout', '"silver-single-layout' => '"silver-author-layout' );
	$uses_block = silver_content_single_layout_uses_block( $layout );
	?>
	<h2><?php esc_html_e( 'Trang tác giả', 'silver' ); ?></h2>
	<?php wp_nonce_field( 'silver_author_layout_' . $user->ID, 'silver_author_layout_nonce', false ); ?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="silver-author-layout"><?php esc_html_e( 'Bố cục trang tác giả', 'silver' ); ?></label></th>
			<td>
				<?php echo strtr( $layout_select, $rename ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the function. ?>
				<p class="description">
					<?php esc_html_e( 'Chỉ áp dụng cho trang của tác giả này. Bố cục mặc định của mọi tác giả: Tùy biến > Blog > Blog Layout.', 'silver' ); ?>
					<a href="<?php echo esc_url( get_author_posts_url( $user->ID ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Xem trang tác giả', 'silver' ); ?></a>
				</p>
			</td>
		</tr>
		<tr class="silver-author-layout-block-row"<?php echo $uses_block ? '' : ' style="display:none"'; ?>>
			<th scope="row"><label for="silver-author-layout-block"><?php esc_html_e( 'UX Block trang tác giả', 'silver' ); ?></label></th>
			<td>
				<?php echo strtr( $block_select, $rename ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the function. ?>
				<p class="description">
					<?php esc_html_e( 'Dựng bằng UX Builder. Để có danh sách bài và phân trang, đặt phần tử Posts với "Query hiện tại" (block không có danh sách này thì /page/2/… chuyển 301 về trang 1).', 'silver' ); ?>
					<?php if ( $uses_block && $block_id && function_exists( 'ux_builder_edit_url' ) && current_user_can( 'edit_post', $block_id ) ) : ?>
						<a href="<?php echo esc_url( ux_builder_edit_url( $block_id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Sửa với UX Builder', 'silver' ); ?></a>
					<?php endif; ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="silver-author-job"><?php esc_html_e( 'Chức danh', 'silver' ); ?></label></th>
			<td>
				<input type="text" class="regular-text" id="silver-author-job" name="silver_author_job" value="<?php echo esc_attr( get_user_meta( $user->ID, SILVER_AUTHOR_JOB, true ) ); ?>">
				<p class="description"><?php esc_html_e( 'Hiện dưới tên trong hộp tác giả ở cuối bài viết. Phần giới thiệu lấy từ ô "Tiểu sử".', 'silver' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Ảnh tác giả', 'silver' ); ?></th>
			<td class="silver-author-photo">
				<?php $photo = (int) get_user_meta( $user->ID, SILVER_AUTHOR_PHOTO, true ); ?>
				<input type="hidden" name="silver_author_photo" value="<?php echo esc_attr( $photo ? $photo : '' ); ?>">
				<div class="silver-author-photo__preview" style="margin-bottom:8px"><?php echo $photo ? wp_get_attachment_image( $photo, array( 96, 96 ), false, array( 'style' => 'width:96px;height:96px;object-fit:cover;border-radius:8px' ) ) : ''; ?></div>
				<button type="button" class="button silver-author-photo__pick"><?php esc_html_e( 'Chọn ảnh', 'silver' ); ?></button>
				<button type="button" class="button-link button-link-delete silver-author-photo__remove"<?php echo $photo ? '' : ' style="display:none"'; ?>><?php esc_html_e( 'Bỏ ảnh', 'silver' ); ?></button>
				<p class="description"><?php esc_html_e( 'Ảnh chân dung vuông, từ 300×300. Dùng thay Gravatar ở mọi nơi; để trống thì dùng Gravatar.', 'silver' ); ?></p>
			</td>
		</tr>
	</table>
	<?php
}
add_action( 'show_user_profile', 'silver_content_author_layout_field', 5 );
add_action( 'edit_user_profile', 'silver_content_author_layout_field', 5 );

/**
 * Saves the "Trang tác giả" fields of a user.
 *
 * @param int $user_id User ID.
 */
function silver_content_author_layout_save( $user_id ) {
	if ( ! isset( $_POST['silver_author_layout_nonce'], $_POST['silver_author_layout'] )
		|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['silver_author_layout_nonce'] ) ), 'silver_author_layout_' . $user_id )
		|| ! silver_content_author_layout_can_edit( $user_id ) ) {
		return;
	}
	$layout = sanitize_key( wp_unslash( $_POST['silver_author_layout'] ) );
	if ( ! isset( silver_content_term_archive_choices()[ $layout ] ) ) {
		$layout = '';
	}
	$block_id = 0;
	if ( silver_content_single_layout_uses_block( $layout ) ) {
		$block_id = isset( $_POST['silver_author_layout_block'] ) ? absint( wp_unslash( $_POST['silver_author_layout_block'] ) ) : 0;
		// A UX Block layout without a block: back to default.
		if ( ! $block_id || 'blocks' !== get_post_type( $block_id ) ) {
			$layout = '';
			$block_id = 0;
		}
	}
	$values = array( SILVER_AUTHOR_LAYOUT => $layout, SILVER_AUTHOR_LAYOUT_BLOCK => $block_id );
	if ( isset( $_POST['silver_author_job'] ) ) {
		$values[ SILVER_AUTHOR_JOB ] = sanitize_text_field( wp_unslash( $_POST['silver_author_job'] ) );
	}
	if ( isset( $_POST['silver_author_photo'] ) ) {
		$photo = absint( wp_unslash( $_POST['silver_author_photo'] ) );
		$values[ SILVER_AUTHOR_PHOTO ] = $photo && wp_attachment_is_image( $photo ) ? $photo : 0;
	}
	foreach ( $values as $key => $value ) {
		if ( $value ) {
			update_user_meta( $user_id, $key, $value );
		} else {
			delete_user_meta( $user_id, $key );
		}
	}
	if ( function_exists( 'silver_page_cache_clear' ) ) {
		silver_page_cache_clear();
	}
}
add_action( 'personal_options_update', 'silver_content_author_layout_save' );
add_action( 'edit_user_profile_update', 'silver_content_author_layout_save' );

/**
 * Shows the UX Block select with a UX Block layout; searchable (selectWoo)
 * when available.
 *
 * @param string $hook Admin page.
 */
function silver_content_author_layout_admin_scripts( $hook ) {
	if ( ! in_array( $hook, array( 'profile.php', 'user-edit.php' ), true ) || ! current_user_can( 'edit_others_posts' ) ) {
		return;
	}
	$deps = array( 'jquery' );
	if ( wp_script_is( 'selectWoo', 'registered' ) ) {
		$deps[] = 'selectWoo';
		wp_enqueue_style( 'woocommerce_admin_styles' );
	}
	wp_enqueue_media();
	wp_register_script( 'silver-author-layout', false, $deps, wp_get_theme()->get( 'Version' ), true );
	wp_enqueue_script( 'silver-author-layout' );
	wp_add_inline_script(
		'silver-author-layout',
		'jQuery( function ( $ ) {
			function sync() {
				var show = -1 !== [ "ux-block", "ux-block-main" ].indexOf( $( "#silver-author-layout" ).val() );
				$( ".silver-author-layout-block-row" ).css( "display", show ? "" : "none" );
				var $block = $( "#silver-author-layout-block" );
				if ( show && $.fn.selectWoo && ! $block.hasClass( "select2-hidden-accessible" ) ) {
					$block.selectWoo( { width: "25em" } );
				}
			}
			$( document ).on( "change", "#silver-author-layout", sync );
			sync();

			var $photo = $( ".silver-author-photo" ), frame;
			function setPhoto( id, url ) {
				$photo.find( "input" ).val( id ).trigger( "change" );
				$photo.find( ".silver-author-photo__preview" ).empty().append( url ? $( "<img>", { src: url, alt: "" } ).css( { width: 96, height: 96, objectFit: "cover", borderRadius: 8 } ) : "" );
				$photo.find( ".silver-author-photo__remove" ).toggle( !! id );
			}
			$photo.on( "click", ".silver-author-photo__pick", function () {
				frame = frame || wp.media( { library: { type: "image" }, multiple: false } ).on( "select", function () {
					var image = frame.state().get( "selection" ).first().toJSON();
					setPhoto( image.id, ( image.sizes && image.sizes.thumbnail || image ).url );
				} );
				frame.open();
			} ).on( "click", ".silver-author-photo__remove", function () {
				setPhoto( "", "" );
			} );
		} );'
	);
}
add_action( 'admin_enqueue_scripts', 'silver_content_author_layout_admin_scripts', 20 );
