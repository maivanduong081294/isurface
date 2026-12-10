<?php
/**
 * Whether banner content already has layers (text box, hotspot, image,
 * Lottie, container). Old banners without them get their text wrapped in a
 * text_box. A container nested in another one is saved as
 * ux_container_inner / ux_container_inner_N.
 *
 * @param string $content Banner content.
 *
 * @return bool
 */
function silver_banner_has_layers( $content ) {
	return (bool) preg_match( '/\[(?:text_box|ux_hotspot|ux_image|ux_lottie|ux_container(?:_inner(?:_\d+)?)?)(?=[\s\]\/])/', (string) $content );
}

// [ux_banner]
function silver_ux_banner( $atts, $content = null ){
	$raw_atts = (array) $atts;

	extract( $atts = ux_builder_shortcode_atts( array(
		'_id'                => 'banner-' . rand(),
		'visibility'         => '',
		// Layout.
		'hover'              => '',
		'hover_alt'          => '',
		'alt'                => '',
		'class'              => '',
		'sticky'             => '',
		'height'             => '',
		'height__sm'         => '',
		'height__md'         => '',
		'min_height'         => '',
		'mob_height'         => '', // Deprecated.
		'tablet_height'      => '', // Deprecated.
		// Background.
		'bg'                 => '',
		'bg_visible'                 => 'show',
		'parallax'           => '',
		'parallax_style'     => '',
		'slide_effect'       => '',
		'bg_size'            => 'large',
		'bg_color'           => '',
		'bg_overlay'         => '',
		'bg_overlay__sm'     => '',
		'bg_overlay__md'     => '',
		'bg_pos'             => '',
		'effect'             => '',
		// Shape divider.
		'divider_top'            => '',
		'divider_top_height'     => '150px',
		'divider_top_height__sm' => null,
		'divider_top_height__md' => null,
		'divider_top_width'      => '100',
		'divider_top_width__sm'  => null,
		'divider_top_width__md'  => null,
		'divider_top_fill'       => '',
		'divider_top_flip'       => 'false',
		'divider_top_to_front'   => 'false',
		'divider'                => '',
		'divider_height'         => '150px',
		'divider_height__sm'     => null,
		'divider_height__md'     => null,
		'divider_width'          => '100',
		'divider_width__sm'      => null,
		'divider_width__md'      => null,
		'divider_fill'           => '',
		'divider_flip'           => 'false',
		'divider_to_front'       => 'false',
		// Video.
		'video_mp4'          => '',
		'video_ogg'          => '',
		'video_webm'         => '',
		'video_sound'        => 'false',
		'video_loop'         => 'true',
		'youtube'            => '',
		'video_visibility'   => 'hide-for-medium',
		// Border Control.
		'border'             => '',
		'border_color'       => '',
		'border_margin'      => '',
		'border_radius'      => '',
		'border_style'       => '',
		'border_hover'       => '',
		// Deprecated (This is added to Text Box shortcode).
		'animation'          => 'fadeIn',
		'animate'            => '',
		'loading'            => '',
		'animated'           => '',
		'animation_duration' => '',
		'text_width'         => '60%',
		'text_align'         => 'center',
		'text_color'         => 'light',
		'text_pos'           => 'center',
		'parallax_text'      => '',
		'text_bg'            => '',
		'padding'            => '',
		// Link.
		'link'               => '',
		'link_aria_label'    => '',
		'target'             => '',
		'rel'                => '',
	), $atts ) );

   // Stop if visibility is hidden.
   if($visibility == 'hidden') return;

   ob_start();

	$classes   = array( 'has-hover' );

   // Custom Class.
   if($class) $classes[] = $class;

   if($animate) {$animation = $animate;}
   if($animated) {$animation = $animated;}

   /* Hover Class */
   if($hover) $classes[] = 'bg-'.$hover;
   if($hover_alt) $classes[] = 'bg-'.$hover_alt;

   /* Has video */
   if($video_mp4 || $video_webm || $video_ogg) { $classes[] = 'has-video'; }

   /* Sticky */
   if($sticky) $classes[] = 'sticky-section';

   /* Banner Effects */
   if($effect) wp_enqueue_style( 'silver-effects');

    /* Old bg fallback */
    $atts['bg_color'] = $bg_color;
    if(strpos($bg,'#') !== false){
      $atts['bg_color'] = $bg;
      $bg = false;
    }

    /* Mute if video_sound is 0 (should stay to support old versions have checkbox option for video sound) */
    if ( $video_sound == '0' ) $video_sound = 'false';

    if($bg_overlay && strpos($bg_overlay,'#') !== false && ! silver_css_is_gradient($bg_overlay)){
      $atts['bg_overlay'] = silver_hex2rgba($bg_overlay,'0.15');
    }

   /* Full height banner */
   if(strpos($height, '100%') !== false) {
     $classes[] = 'is-full-height';
   }

   /* Slide Effects */
   if($slide_effect) $classes[] = 'has-slide-effect slide-'.$slide_effect;

   /* Visibility */
   if($visibility) $classes[] = $visibility;

	/* Links */
	$start_link = '';
	$end_link   = '';
	// The link covers the banner and has no text of its own: Label, then the
	// old "Aria label" of existing banners, then the linked item's name.
	$link_label = silver_get_link_label( $raw_atts );
	if ( '' === $link_label ) $link_label = trim( wp_strip_all_tags( (string) $link_aria_label ) );
	if ( '' === $link_label ) $link_label = silver_get_link_label( $raw_atts, true );
	$link_atts  = array(
		'class'      => 'fill',
		'href'       => esc_url( $link ),
		'aria-label' => esc_attr( $link_label ),
		'target'     => esc_attr( $target ),
		'rel'        => esc_attr( $rel ),
	);

	if ( $link ) {
		$start_link = sprintf( '<a %s>', silver_html_atts( $link_atts ) );
		$end_link   = '</a>';
	}

   /* Parallax  */
   if($parallax){
      $classes[] = 'has-parallax';
      $parallax = 'data-parallax="-' . esc_attr( $parallax ) . '" data-parallax-container=".banner" data-parallax-background';
   }

   $classes = implode(" ", $classes);

  ?>

  <div class="banner <?php echo esc_attr( $classes ); ?>" id="<?php echo esc_attr( $_id ); ?>">
     <?php if($loading) echo '<div class="loading-spin dark centered"></div>'; ?>
     <div class="banner-inner fill">
        <div class="banner-bg fill" <?php echo $parallax; ?>>
            <?php $bg_srcset = true; // The banner image covers the banner: srcset with sizes="100vw". ?>
            <?php require __DIR__ . '/commons/background-image.php'; ?>
            <?php require( __DIR__ . '/commons/video.php' ) ;?>
            <?php if(silver_responsive_values($atts, 'bg_overlay')) echo '<div class="overlay"></div>' ?>
            <?php require( __DIR__ . '/commons/border.php' ) ;?>
            <?php if($effect) echo '<div class="effect-' . esc_attr( $effect ) . ' bg-effect fill no-click"></div>'; ?>
        </div>
		<?php require __DIR__ . '/commons/shape-divider.php'; ?>
        <div class="banner-layers">
            <?php if ( $start_link ) { echo $start_link; ?><div class="fill banner-link"></div><?php echo $end_link; } ?>
            <?php
            // Get Layers
            if (!get_theme_mod('flatsome_fallback', 1) || silver_banner_has_layers( $content )) {
              echo do_shortcode( $content );
            } else {
              $x = '50'; $y = '50';
              if($text_pos !== 'center'){
                $values = explode(' ', $text_pos);
                if($values[0] == 'left' || $values[1] == 'left'){$x = '10';}
                if($values[0] == 'right' || $values[1] == 'right'){$x = '90';}
                if($values[0] == 'far-left' || $values[1] == 'far-left'){$x = '0';}
                if($values[0] == 'far-right' || $values[1] == 'far-right'){$x = '100';}
                if($values[0] == 'top' || $values[1] == 'top'){$y = '10';}
                if($values[0] == 'bottom' || $values[1] == 'bottom'){$y = '90';}
              }
              if($text_bg && !$padding) $padding = '30px 30px 30px 30px';
              $depth = '';
              if($text_bg) $depth = '1';
				echo silver_apply_shortcode( 'text_box', array(
					'text_align'  => $text_align,
					'parallax'    => $parallax_text,
					'animate'     => $animation,
					'depth'       => $depth,
					'padding'     => $padding,
					'bg'          => $text_bg,
					'text_color'  => $text_color,
					'width'       => intval( $text_width ),
					'width__sm'   => '60%',
					'position_y'  => $y,
					'position_x'  => $x,
				), $content );
            } ?>
        </div>
      </div>

      <?php
       // Add invisible image if height is not set.
      // Without a background image it would be an empty, zero-height box.
      if ( ! $height && $bg ) { ?>
        <div class="height-fix is-invisible"><?php if($bg) echo silver_get_image($bg, $bg_size, $alt, true); ?></div>
      <?php } ?>
      <?php
        // Get custom CSS
        // Height: silver_ux_banner_height_css() (aspect-ratio / height).
        $args = array(
          'bg_overlay' => array(
            'selector' => '.overlay',
            'property' => 'background-color',
          ),
          'bg_color' => array(
            'selector' => '',
            'property' => 'background-color',
          ),
          'bg_pos' => array(
            'selector' => '.banner-bg img',
            'property' => 'object-position',
          ),
        );

	  if ( $divider_top ) {
		  $args = array_merge( $args, array(
			  'divider_top_height' => array(
				  'selector' => '.ux-shape-divider--top svg',
				  'property' => 'height',
			  ),
			  'divider_top_width'  => array(
				  'selector' => '.ux-shape-divider--top svg',
				  'property' => '--divider-top-width',
				  'unit'     => '%',
			  ),
			  'divider_top_fill'   => array(
				  'selector' => '.ux-shape-divider--top .ux-shape-fill',
				  'property' => 'fill',
			  ),
		  ) );
	  }

	  if ( $divider ) {
		  $args = array_merge( $args, array(
			  'divider_height' => array(
				  'selector' => '.ux-shape-divider--bottom svg',
				  'property' => 'height',
			  ),
			  'divider_width'  => array(
				  'selector' => '.ux-shape-divider--bottom svg',
				  'property' => '--divider-width',
				  'unit'     => '%',
			  ),
			  'divider_fill'   => array(
				  'selector' => '.ux-shape-divider--bottom .ux-shape-fill',
				  'property' => 'fill',
			  ),
		  ) );
	  }
        echo ux_builder_element_style_tag($_id, $args, $atts);
        echo silver_responsive_style_tag($_id, $atts, array(
          'height' => array(
            'selector'  => '',
            'important' => false,
            'callback'  => 'silver_ux_banner_height_css',
          ),
          // A bare number = px. Beats the 550px of .is-full-height.
          'min_height' => array(
            'selector'  => '',
            'important' => false,
            'callback'  => static function ( $value ) {
              $min_height = silver_builder_css_value( $value, 'px' );
              return '' !== $min_height ? 'min-height: ' . $min_height : '';
            },
          ),
        ));
      ?>
  </div>

<?php
  $content = ob_get_contents();
  ob_end_clean();
  return $content;
}

/**
 * Banner height option as CSS (was padding-top):
 * - a percentage (16:9 = 56.25%, 1:1 = 99.99%...): the ratio of the banner,
 *   aspect-ratio: 100 / 56.25;
 * - 100% (Full): the screen height (with the is-full-height class);
 * - a length (500px, 60vh, 30rem; a bare number = px): a fixed height.
 * The other property is reset, so a breakpoint can switch between them.
 *
 * @param string $value Height option value of one breakpoint.
 * @return string Declarations.
 */
function silver_ux_banner_height_css( $value ) {
  $value = trim( (string) $value );

  if ( '100%' === $value ) {
    return 'aspect-ratio: auto; height: 100vh';
  }

  if ( preg_match( '/^(\d+(?:\.\d+)?)%$/', $value, $match ) && (float) $match[1] > 0 ) {
    return 'height: auto; aspect-ratio: 100 / ' . (float) $match[1];
  }

  $height = silver_builder_css_value( $value, 'px' );

  return '' !== $height ? 'aspect-ratio: auto; height: ' . $height : '';
}
add_shortcode('ux_banner', 'silver_ux_banner');
