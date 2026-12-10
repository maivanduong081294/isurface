<?php

add_ux_builder_shortcode( 'tab', array(
    'type' => 'container',
    'name' => __( 'Tab Panel' ),
    'template' => silver_ux_builder_template( 'tab.html' ),
    'info' => '{{ title }}',
    'require' => array( 'tabgroup' ),
    'hidden' => true,
    'wrap' => false,

    'options' => array(

        'title' => array(
            'type' => 'textfield',
            'heading' => __( 'Title' ),
            'default' => __( 'Tab Title' ),
            'auto_focus' => true,
        ),

        'anchor' => array(
            'type' => 'textfield',
            'heading' => __( 'Anchor' ),
            'default' => '',
            'description' => __( 'Automatically generated if left blank.' ),
        ),

        // Icon before or after the title, as on Button.
        'icon_options' => array(
            'type'    => 'group',
            'heading' => 'Icon',
            'options' => array(
                'icon'      => array(
                    'type'    => 'icon',
                    'heading' => 'Icon',
                ),
                'icon_pos'  => array(
                    'conditions' => 'icon',
                    'type'       => 'select',
                    'heading'    => 'Position',
                    'options'    => array(
                        ''     => 'Right',
                        'left' => 'Left',
                    ),
                ),
                // Size of the icon, per screen: a number is px, or a unit / CSS
                // function (1.2em, 20px, clamp(...)). Empty: the theme size.
                'icon_color'        => silver_ux_builder_icon_color_option(),
                'icon_color_active' => silver_ux_builder_icon_color_option( __( 'Icon color (active / hover)', 'silver' ) ),
                'icon_size' => array(
                    'conditions'  => 'icon',
                    'type'        => 'textfield',
                    'heading'     => __( 'Font size', 'silver' ),
                    'responsive'  => true,
                    'default'     => '',
                    'placeholder' => '1.2em, 20px',
                ),
            ),
        ),
    ),
) );
