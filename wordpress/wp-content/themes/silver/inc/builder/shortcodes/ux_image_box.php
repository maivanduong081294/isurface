<?php

// Match the shortcode default so an explicit Left selection is saved.
$default_text_align = 'center';

add_ux_builder_shortcode( 'ux_image_box', array(
    'name' => __( 'Image Box' ),
    'category' => __( 'Content' ),
    'type' => 'container',
    'thumbnail' =>  silver_ux_builder_thumbnail( 'image_box' ),
    'wrap' => false,
    'presets' => array(
        array(
            'name' => __( 'Blank' ),
            'content' => '[ux_image_box]<h4>A title</h4><p>Image Box text</p>[/ux_image_box]',
        ),
    ),
    'options' => array_merge_recursive( array(
        'style' => array(
            'type' => 'select',
            'heading' => __( 'Style' ),
            'default' => 'normal',
            'options' => require( __DIR__ . '/values/box-layouts.php' ),
        ),
        'image_options' => array(
            'options' => array(
                'img' => array(
                    'type' => 'image',
                    'heading' => 'Image',
                    'group' => 'background',
                    'param_name' => 'img',
                ),
                // Space around the image (top / right / bottom / left), per screen.
                'image_padding' => array(
                    'type' => 'margins',
                    'heading' => __( 'Image padding' ),
                    'full_width' => true,
                    'responsive' => true,
                    'min' => 0,
                    'max' => 200,
                    'step' => 1,
                ),
                // Background behind the image (seen through the padding or a
                // transparent image), per screen.
                'image_bg' => array(
                    'type' => 'colorpicker',
                    'heading' => __( 'Image background' ),
                    'responsive' => true,
                    'alpha' => true,
                    'format' => 'rgb',
                    'position' => 'bottom right',
                    'helpers' => require( __DIR__ . '/helpers/colors.php' ),
                ),
            ),
        ),
        'image_text_gap' => array(
            'type' => 'textfield',
            'heading' => __( 'Image–Text Gap', 'silver' ),
            'description' => __( 'Space between the image and the text. Leave empty to use the theme row gap (--fs-row-gap). A number is in pixels.', 'silver' ),
            'conditions' => 'style !== "none" && style !== "overlay" && style !== "shade" && style !== "badge" && style !== "label" && style !== "push"',
            'responsive' => true,
            'default' => '',
            'placeholder' => 'var(--fs-row-gap)',
        ),
        'depth' => array(
            'type' => 'slider',
            'heading' => __( 'Depth' ),
            'default' => '0',
            'max' => '5',
            'min' => '0',
            'on_change' => array(
                'class' => 'box-shadow-{{ value }}'
            )
        ),
        'depth_hover' => array(
            'type' => 'slider',
            'heading' => __( 'Depth :hover' ),
            'default' => '0',
            'max' => '5',
            'min' => '0',
            'on_change' => array(
                'class' => 'box-shadow-{{ value }}-hover'
            )
        ),
        'box_options' => require __DIR__ . '/commons/box-frame.php',
        'shadow_options' => require __DIR__ . '/commons/box-shadow.php',
        'link_group' => require( __DIR__ . '/commons/links.php' ),
        'font_options' => silver_ux_builder_font_size_group( 'ux_image_box' ),
    ),
    require( __DIR__ . '/commons/box-styles.php' ) ),
) );
