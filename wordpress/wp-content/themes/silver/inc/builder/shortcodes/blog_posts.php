<?php

// Set defaults
$repeater_columns = '4';
$repeater_type = 'slider';
$repeater_post_type = 'post';
$repeater_col_spacing = 'normal';

$repeater_post_cat = 'category';
$default_text_align = 'left';

$post_styles = require( __DIR__ . '/commons/post-styles.php' );
$options = array(
'style_options' => $post_styles['style_options'],
'layout_options' => require( __DIR__ . '/commons/repeater-options.php' ),
'relay_options' => require( __DIR__ . '/commons/relay.php' ),
'layout_options_slider' => require( __DIR__ . '/commons/repeater-slider.php' ),
'post_options' => require( __DIR__ . '/commons/repeater-posts.php' ),
'post_title_options' => $post_styles['post_title_options'],
'read_more_button' => $post_styles['read_more_button'],
'post_meta_options' => $post_styles['post_meta_options'],
);


$box_styles = require( __DIR__ . '/commons/box-styles.php' );
$options = array_merge($options, $box_styles);


$options['shadow_options'] = require __DIR__ . '/commons/box-shadow.php';

/**
 * Defaults of Blog posts, and of Posts without a template, from the theme
 * options (silver_blog_item_default_atts()): the panel shows the value in use,
 * and a value that differs from it is saved on the element.
 */
if ( ! function_exists( 'silver_builder_blog_item_defaults' ) ) {
    function silver_builder_blog_item_defaults( $data, $tag ) {
        if ( ! in_array( $tag, array( 'blog_posts', 'ux_posts' ), true ) || empty( $data['options'] ) ) {
            return $data;
        }
        $defaults = silver_blog_item_default_atts();
        // Posts has its own column spacing, shared with its templates.
        if ( 'ux_posts' === $tag ) {
            unset( $defaults['col_spacing'] );
        }
        // Same value under another name in the builder.
        if ( isset( $defaults['comments'] ) && 'true' === $defaults['comments'] ) {
            $defaults['comments'] = 'visible';
        }
        $apply = static function ( $options ) use ( &$apply, $defaults ) {
            foreach ( $options as $name => $option ) {
                if ( ! is_array( $option ) ) {
                    continue;
                }
                if ( isset( $option['type'] ) && 'group' === $option['type'] && ! empty( $option['options'] ) ) {
                    $options[ $name ]['options'] = $apply( $option['options'] );
                } elseif ( isset( $defaults[ $name ] ) && ( empty( $option['options'] ) || isset( $option['options'][ $defaults[ $name ] ] ) ) ) {
                    $options[ $name ]['default'] = $defaults[ $name ];
                }
            }
            return $options;
        };
        $data['options'] = $apply( $data['options'] );
        return $data;
    }
    add_filter( 'ux_builder_shortcode_data', 'silver_builder_blog_item_defaults', 4, 2 );
}

add_ux_builder_shortcode( 'blog_posts', array(
    'name' => __( 'Blog posts' ),
    'category' => __( 'Content' ),
    'thumbnail' =>  silver_ux_builder_thumbnail( 'blog_posts' ),
    'scripts' => array(
        'silver-masonry-js' => get_template_directory_uri() .'/assets/libs/packery.pkgd.min.js',
    ),

    'presets' => array(
        array(
            'name' => __( 'Normal' ),
            'content' => '[blog_posts style="normal" columns__lg="3" columns__md="1" image_height="56.25%"]'
        ),
        array(
            'name' => __( 'Bounce' ),
            'content' => '[blog_posts style="bounce" badge_style="square" image_height="75%"]'
        ),
        array(
            'name' => __( 'Push' ),
            'content' => '[blog_posts style="push" columns__lg="3" columns__md="1" badge_style="circle-inside" image_height="75%"]'
        ),
        array(
            'name' => __( 'Vertical' ),
            'content' => '[blog_posts style="vertical" slider_nav_style="simple" slider_nav_position="outside" columns__lg="2" columns__md="1" depth="2" image_height="89%" image_width="43"]'
        ),
        array(
            'name' => __( 'Overlay' ),
            'content' => '[blog_posts style="overlay" depth="1" title_style="uppercase" show_date="text" image_height="144%" image_overlay="rgba(0, 0, 0, 0.17)" image_hover="zoom"]'
        ),
        array(
            'name' => __( 'Overlay - Grayscale' ),
            'content' => '[blog_posts style="overlay" depth="1" animate="fadeInLeft" title_style="uppercase" show_date="text" image_height="144%" image_overlay="rgba(0, 0, 0, 0.56)" image_hover="color" image_hover_alt="overlay-remove-50"]'
       ),
        array(
            'name' => __( 'Masonery' ),
            'content' => '[blog_posts type="masonry" columns__lg="3" depth="2" image_height="180px"]'
       ),
       array(
            'name' => __( 'Grid' ),
            'content' => '[blog_posts style="shade" type="grid" columns__lg="3" depth="1" posts="4" title_size="larger" title_style="uppercase" readmore="Read More" badge_style="circle-inside" image_height="180px"]'
       ),
       array(
            'name' => __( 'Full Slider' ),
            'content' => '[blog_posts style="shade" type="slider-full" grid="2" slider_nav_style="circle" columns__lg="1" title_size="larger" show_date="text" excerpt="false" show_category="label" comments="false" image_size="large" image_overlay="rgba(0, 0, 0, 0.09)" image_hover="overlay-remove" text_size="large" text_hover="bounce" text_padding="10% 0px 10% 0px"]'
        ),
),

    'options' => $options
) );
