<?php
function ux_image_box( $atts, $content = null ) {
	extract( ux_builder_shortcode_atts( array(
		'_id'             => null,
		'class'						=> '',
		'visibility'			=> '',
		'img'             => '',
		'style'           => '',
		'depth'           => '',
		'depth_hover'     => '',
		'link'            => '',
		'link_label'      => '',
		'target'          => '_self',
		'rel'             => '',
		// Box styles
		'animate'         => '',
		'text_pos'        => 'bottom',
		'text_padding'    => '',
		'text_bg'         => '',
		'text_color'      => '',
		'text_hover'      => '',
		'text_align'      => 'center',
		'text_size'       => '',
		'image_size'      => '',
		'image_width'     => '',
		'image_height'    => '',
		'image_hover'     => '',
		'image_radius'    => '',
		'image_hover_alt' => '',
		'image_overlay'   => '',
	), $atts ) );

	ob_start();

	 // Set Classes.
	$classes_box = array();
	$classes_text = array();
	$classes_image = array();

	$classes_box[] =  $class;
	$classes_box[] =  $visibility;

	// Set box style.
	$classes_box[] = 'has-hover';
	if ( $depth ) $classes_box[] = 'box-shadow-' . $depth;
	if ( $depth_hover ) $classes_box[] = 'box-shadow-' . $depth_hover . '-hover';

	$link_atts = array(
		'target' => $target,
		'rel'    => array( $rel ),
	);

	// Stretched link (as ux_container): covers the whole box, image and text,
	// without wrapping the content in an <a>. Accessible name: the Label
	// option, else the post title / term name of the Link Type.
	if ( $link ) {
		$link_label    = silver_get_link_label( (array) $atts, true );
		$classes_box[] = 'image-box-has-link';
	}
	$link_html = '<a class="image-box-link" href="' . esc_url( $link ) . '"' . silver_parse_target_rel( $link_atts ) . silver_link_label_attr( $link_label ) . ' style="position:absolute;top:0;right:0;bottom:0;left:0;z-index:2"></a>';

	if ( $style ) $classes_box[] = 'box-' . $style;
	if ( $style == 'overlay' ) $classes_box[] = 'dark';
	if ( $style == 'shade' ) $classes_box[] = 'dark';
	if ( $style == 'badge' ) $classes_box[] = 'hover-dark';
	if ( $text_pos ) $classes_box[] = 'box-text-' . $text_pos;
	if ( $style == 'overlay' && ! $image_overlay ) $image_overlay = true;

	if ( $image_hover ) $classes_image[] = 'image-' . $image_hover;
	if ( $image_hover_alt ) $classes_image[] = 'image-' . $image_hover_alt;

	// Responsive Box styles: base value + CSS for larger screens.
	$atts = (array) $atts;
	$atts['text_align'] = $atts['text_align'] ?? $text_align;
	// Vertical (side by side on every screen): half the box unless Width is set.
	if ( 'vertical' === $style && '' === trim( (string) $image_width ) ) {
		$image_width = $atts['image_width'] = '50';
	}
	$image_height = silver_responsive_base( $atts, 'image_height' ) ?: $image_height;
	list( $_id, $responsive_style ) = silver_responsive_single_box( $_id, $atts, 'image-box-' );
	// Box (.box): background, padding, border and rounded corners, per screen,
	// like the Icon Box. Border without a color: the theme control border.
	$box_atts = is_array( $atts ) ? array_filter( $atts, 'strlen' ) : array();
	if ( preg_grep( '/^box_(bg|padding|border|radius)(__(?:sm|md|ml|lg))?$/', array_keys( $box_atts ) ) ) {
		if ( ! $_id ) $_id = 'image-box-' . wp_rand();
		// Rounded corners clip the image too.
		$responsive_style .= silver_builder_box_style( $_id, $box_atts, 'var(--sv-control-border, #ececec)', true );
	}
	if ( silver_builder_has_box_shadow( $atts ) ) {
		if ( ! $_id ) $_id = 'image-box-' . wp_rand();
		$responsive_style .= silver_builder_box_shadow_style( $_id, $atts );
	}

	// Image padding (top / right / bottom / left) and background, per screen.
	if ( ! array_key_exists( 'image_padding', $atts ) ) $atts['image_padding'] = '';
	if ( ! array_key_exists( 'image_bg', $atts ) ) $atts['image_bg'] = '';
	$has_image_style = false;
	foreach ( $atts as $key => $value ) {
		if ( preg_match( '/^image_(padding|bg)(__|$)/', $key ) && trim( (string) $value ) !== '' ) $has_image_style = true;
	}
	if ( $has_image_style ) {
		if ( ! $_id ) $_id = 'image-box-' . wp_rand();
		$responsive_style .= ux_builder_element_style_tag( $_id, array(
			'image_padding' => array(
				'selector' => '.box-image',
				'property' => 'padding',
			),
			'image_bg'      => array(
				'selector' => '.box-image',
				'property' => 'background-color',
			),
		), $atts );
	}

	// Layouts where the text sits outside the image: a flex box (silver.css
	// .image-box-flex, a column, a row for Vertical from 550px) and the
	// Image–Text Gap is its gap. Empty = the theme row gap (--fs-row-gap, in the CSS).
	if ( ! in_array( $style, array( 'none', 'overlay', 'shade', 'badge', 'label', 'push' ), true ) ) {
		$classes_box[] = 'image-box-flex';
		$gap_values = array_map( static function ( $value ) {
			return silver_builder_css_value( (string) $value, 'px' );
		}, silver_responsive_values( $atts, 'image_text_gap', '' ) );
		if ( implode( '', $gap_values ) !== '' ) {
			if ( ! $_id ) $_id = 'image-box-' . wp_rand();
			$responsive_style .= silver_responsive_style_tag( $_id, $atts, array(
				'image_text_gap' => array(
					'selector'  => '&',
					'property'  => 'gap',
					'values'    => $gap_values,
					'important' => false,
				),
			) );
		}
	}

	if ( $image_height ) $classes_image[] = 'image-cover';

	// Text classes
	if ( $text_hover ) $classes_text[] = 'show-on-hover hover-' . $text_hover;
	if ( $text_align ) $classes_text[] = 'text-' . $text_align;
	if ( $text_size ) $classes_text[] = 'is-' . $text_size;
	if ( $text_color == 'dark' ) $classes_text[] = 'dark';

	if ( $animate ) $animate = 'data-animate="' . esc_attr( $animate ) . '"';

	$css_args = array(
		array( 'attribute' => 'background-color', 'value' => $text_bg ),
		array( 'attribute' => 'padding-top', 'value' => '0px' ),
		array( 'attribute' => 'padding-bottom', 'value' => '0px' ),
		array( 'attribute' => 'padding', 'value' => $text_padding ),
	);

	$css_image = array(
		array( 'attribute' => 'border-radius', 'value' => $image_radius, 'unit' => '%' ),
		array( 'attribute' => 'width', 'value' => $image_width, 'unit' => '%' ),
	);

	$css_image_height = array(
		array( 'attribute' => 'padding-top', 'value' => $image_height ),
	);

	?>
	<?php echo $responsive_style; // phpcs:ignore WordPress.Security.EscapeOutput ?>
	<div<?php echo $_id ? ' id="' . esc_attr( $_id ) . '"' : ''; ?> class="box has-hover <?php echo esc_attr( implode( ' ', $classes_box ) ); ?>"<?php echo $link ? ' style="position:relative"' : ''; ?> <?php echo $animate; ?>>
		<?php if ( $link ) echo $link_html; // phpcs:ignore WordPress.Security.EscapeOutput ?>

		<div class="box-image" <?php echo get_shortcode_inline_css( $css_image ); ?>>
			<div class="<?php echo esc_attr( implode( ' ', $classes_image ) ); ?>" <?php echo get_shortcode_inline_css( $css_image_height ); ?>>
				<?php echo silver_get_image( $img, $image_size ); ?>
				<?php if ( $image_overlay ) { ?><div class="overlay" style="<?php echo esc_attr( silver_overlay_style( $image_overlay ) ); ?>"></div><?php } ?>
				<?php if ( $style == 'shade' ) { ?><div class="shade"></div><?php } ?>
			</div>
		</div>

		<div class="box-text <?php echo esc_attr( implode( ' ', $classes_text ) ); ?>" <?php echo get_shortcode_inline_css( $css_args ); ?>>
			<div class="box-text-inner">
				<?php echo do_shortcode( $content ); ?>
			</div>
		</div>
	</div>
	<?php
	$content = ob_get_contents();
	ob_end_clean();

	return $content;
};
add_shortcode( 'ux_image_box', 'ux_image_box' );
