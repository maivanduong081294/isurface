<?php
// [tabgroup]
function ux_tabgroup( $params, $content = null, $tag = '' ) {
	$GLOBALS['tabs'] = array();
	$GLOBALS['tab_count'] = 0;
	$i = 1;

	extract(ux_builder_shortcode_atts(array(
		'_id' => '',
		'id' => 'panel-'.rand(),
		'title' => '',
		'style' => 'line',
		'align' => 'left',
		'class' => '',
		'visibility' => '',
		'type' => '', // horizontal, vertical
		'nav_style' => 'uppercase',
		'nav_size' => 'normal',
		'history' => 'false',
		'event' => '',
	), $params));

	if($tag == 'tabgroup_vertical'){
		$type = 'vertical';
	}

	$content = do_shortcode( $content );

	$wrapper_class[] = 'tabbed-content';
	if ( $class ) $wrapper_class[] = $class;
  if ( $visibility ) $wrapper_class[] = $visibility;

	$classes[] = 'nav';

	if($style) $classes[] = 'nav-'.$style;
	if($type == 'vertical') $classes[] = 'nav-vertical';
	if($nav_style) $classes[] = 'nav-'.$nav_style;
	if($nav_size) $classes[] = 'nav-size-'.$nav_size;
	if($align) $classes[] = 'nav-'.$align;
	if($event) $classes[] = 'active-on-' . $event;


	$classes = implode(' ', $classes);

	$return = '';

	if( is_array( $GLOBALS['tabs'] )){

		$tabs       = array();
		$panes      = array();
		$tabs_style = ''; // Icon sizes of the tabs, printed before the block.

		foreach( $GLOBALS['tabs'] as $key => $tab ){
			if ( ! empty( $tab['anchor'] ) ) {
				$id = silver_to_dashed( $tab['anchor'] );
				$anchor = rawurlencode( $tab['anchor'] );
			} else {
				$id = $tab['title'] ? silver_to_dashed( $tab['title'] ) : wp_rand();
				$anchor = "tab_$id";
			}
			$active = $key == 0 ? ' active' : ''; // Set first tab active by default.

			// Icon (Tab Panel > Icon), before or after the title as on Button.
			$icon       = ! empty( $tab['icon'] ) ? get_silver_icon( $tab['icon'] ) : '';
			$icon_left  = $icon && 'left' === $tab['icon_pos'];
			$icon_style = '';
			$icon_atts  = ! empty( $tab['atts'] ) ? array_keys( array_filter( $tab['atts'], 'strlen' ) ) : array();
			$icon_rules = array();
			if ( $icon && preg_grep( '/^icon_size(__(?:sm|md|ml|lg))?$/', $icon_atts ) ) {
				$icon_rules['icon_size'] = array(
					'selector'  => '> a > i',
					'important' => false,
					'callback'  => static function ( $value ) {
						$css = silver_builder_css_value( $value, 'px' );
						return $css !== '' ? 'font-size: ' . $css : '';
					},
				);
			}
			// Icon color, and on the active / hovered tab.
			$color = static function ( $value ) {
				$css = silver_css_color_value( $value );
				return $css !== '' ? 'color: ' . $css : '';
			};
			if ( $icon && preg_grep( '/^icon_color(__(?:sm|md|ml|lg))?$/', $icon_atts ) ) {
				$icon_rules['icon_color'] = array( 'selector' => '> a > i', 'callback' => $color );
			}
			if ( $icon && preg_grep( '/^icon_color_active(__(?:sm|md|ml|lg))?$/', $icon_atts ) ) {
				$icon_rules['icon_color_active'] = array( 'selector' => '&.active > a > i, > a:hover > i', 'callback' => $color );
			}
			if ( $icon_rules ) {
				// The id comes from the title: only letters, digits, "-" and "_"
				// make a valid #selector. Else the base size / color is set on the icon.
				if ( ! preg_match( '/^[\p{L}\p{N}_-]+$/u', (string) $id ) ) {
					$size   = silver_builder_css_value( isset( $tab['atts']['icon_size'] ) ? $tab['atts']['icon_size'] : '', 'px' );
					$inline = silver_css_color_value( isset( $tab['atts']['icon_color'] ) ? $tab['atts']['icon_color'] : '' );
					$icon   = get_silver_icon( $tab['icon'], $size !== '' ? $size : null, $inline !== '' ? array( 'style' => ( $size !== '' ? 'font-size:' . $size . ';' : '' ) . 'color:' . $inline . ';' ) : null );
				} else {
					$defaults   = array_fill_keys( array_keys( $icon_rules ), '' );
					$icon_style = silver_responsive_style_tag( 'tab-' . $id, $tab['atts'] + $defaults, $icon_rules );
				}
			}
			$label = '<span>' . wp_kses_post( $tab['title'] ) . '</span>';
			$label = $icon_left ? $icon . $label : $label . $icon;

			$tabs_style .= $icon_style;
			$tabs[] = '<li id="' . esc_attr( 'tab-' . $id ) . '" class="tab' . $active . ' has-icon" role="presentation"><a href="#' . esc_attr( $anchor ) . '"' . ( $key != 0 ? ' tabindex="-1"' : '' ) . ' role="tab" aria-selected="' . ( $key == 0 ? 'true' : 'false' ) . '" aria-controls="' . esc_attr( 'tab_' . $id ) . '">' . $label . '</a></li>';
			$panes[] = '<div id="' . esc_attr( 'tab_' . $id ) . '" class="panel' . $active . ' entry-content" role="tabpanel" aria-labelledby="' . esc_attr( 'tab-' . $id ) . '">' . do_shortcode( $tab['content'] ) . '</div>';
			$i++;
		}
			if($title) $title = '<h4 class="text-' . esc_attr( $align ) . '">' . wp_kses_post( $title ) . '</h4>';

			// Responsive tabs align (larger screens).
			$responsive_style = '';
			if ( silver_responsive_has_overrides( (array) $params, 'align' ) ) {
				if ( ! $_id ) $_id = 'tabs-' . wp_rand();
				$responsive_style = silver_responsive_style_tag( $_id, (array) $params, array(
					'align'       => array( 'selector' => '> .nav', 'only_overrides' => true, 'default' => 'left', 'map' => silver_responsive_map( 'nav_align' ) ),
					'align|title' => array( 'option' => 'align', 'selector' => '> h4', 'only_overrides' => true, 'default' => 'left', 'map' => silver_responsive_map( 'text_align' ) ),
				) );
			}

			// Tab gap (space between the tabs), per screen: a gap on the nav and
			// no side margins on the tabs. Empty: the margins of the style.
			if ( is_array( $params ) && preg_grep( '/^tab_gap(__(?:sm|md|ml|lg))?$/', array_keys( array_filter( $params, 'strlen' ) ) ) ) {
				if ( ! $_id ) $_id = 'tabs-' . wp_rand();
				$responsive_style .= silver_responsive_style_tag( $_id, $params + array( 'tab_gap' => '' ), array(
					'tab_gap' => array(
						'selector'  => '> .nav',
						'important' => false,
						'callback'  => static function ( $value ) {
							$css = silver_builder_css_value( $value, 'px' );
							return $css !== '' ? 'gap: ' . $css : '';
						},
					),
					'tab_gap|margin' => array(
						'option'   => 'tab_gap',
						'selector' => '> .nav > li',
						'callback' => static function ( $value ) {
							return silver_builder_css_value( $value, 'px' ) !== '' ? 'margin-left: 0; margin-right: 0' : '';
						},
					),
				) );
			}

			// Icon gap (space between the icon and the title), per screen.
			if ( is_array( $params ) && preg_grep( '/^icon_gap(__(?:sm|md|ml|lg))?$/', array_keys( array_filter( $params, 'strlen' ) ) ) ) {
				if ( ! $_id ) $_id = 'tabs-' . wp_rand();
				$responsive_style .= silver_responsive_style_tag( $_id, $params + array( 'icon_gap' => '' ), array(
					'icon_gap' => array(
						'selector'  => '&',
						'important' => false,
						'callback'  => static function ( $value ) {
							$css = silver_builder_css_value( $value, 'px' );
							return $css !== '' ? '--tabs-icon-gap: ' . $css : '';
						},
					),
				) );
			}

			// Font size of the tab titles, per screen.
			if ( is_array( $params ) && preg_grep( '/^font_size(__(?:sm|md|ml|lg))?$/', array_keys( array_filter( $params, 'strlen' ) ) ) ) {
				if ( ! $_id ) $_id = 'tabs-' . wp_rand();
				$responsive_style .= silver_responsive_style_tag( $_id, $params + array( 'font_size' => '' ), array(
					'font_size' => array(
						'selector'  => '> .nav > li > a',
						'important' => false,
						'callback'  => static function ( $value ) {
							$css = silver_builder_css_value( $value, 'px' );
							return $css !== '' ? 'font-size: ' . $css : '';
						},
					),
				) );
			}

			$return = $tabs_style . $responsive_style . '
		<div' . ( $_id ? ' id="' . esc_attr( $_id ) . '"' : '' ) . ' class="' . esc_attr( implode( ' ', $wrapper_class ) ) . '">
			'.$title.'
			<ul class="' . esc_attr( $classes ) . '" role="tablist">'.implode( "\n", $tabs ).'</ul><div class="tab-panels">'.implode( "\n", $panes ).'</div></div>';
	}


	return $return;
}

function ux_tab( $params, $content = null) {
	extract(ux_builder_shortcode_atts(array(
			'title'     => '',
			'anchor'    => '',
			'icon'      => '',
			'icon_pos'  => '',
			'icon_size' => '',
	), $params));

	$x = $GLOBALS['tab_count'];
	$GLOBALS['tabs'][ $x ] = array(
		'title'    => $title,
		'anchor'   => $anchor,
		'content'  => $content,
		'icon'     => $icon,
		'icon_pos' => $icon_pos,
		'atts'     => (array) $params, // Icon size per screen (icon_size__sm...).
	);
	$GLOBALS['tab_count']++;
}


add_shortcode('tabgroup', 'ux_tabgroup');
add_shortcode('tabgroup_vertical', 'ux_tabgroup');
add_shortcode('tab', 'ux_tab' );
