<?php

add_ux_builder_shortcode( 'accordion-item', array(
    'type' => 'container',
    'name' => __( 'Accordion Panel' ),
    'template' => silver_ux_builder_template( 'accordion_item.html' ),
    'info' => '{{ title }}',
    'require' => array( 'accordion' ),
    'wrap' => false,
    'hidden' => true,
    'options' => array(
        'title' => array(
            'type' => 'textfield',
            'heading' => __( 'Title' ),
            'default' => __( 'Accordion Panel Title' ),
            'auto_focus' => true,
        ),
        'anchor' => array(
            'type' => 'textfield',
            'heading' => __( 'Anchor' ),
            'description' => __( 'Automatically generated if left blank.' ),
            'default' => '',
        ),
    // This panel only: icons, padding, colors of the closed / open state (empty
    // = the Accordion's value, commons/accordion-panel.php).
    ) + ( require __DIR__ . '/commons/accordion-panel.php' )( true ) + array(
        'font_options' => silver_ux_builder_font_size_group( 'accordion-item' ),
        'class' => array(
            'type' => 'textfield',
            'heading' => 'Custom Class',
            'full_width' => true,
            'placeholder' => 'class-name',
            'default' => '',
        ),
    ),
) );
