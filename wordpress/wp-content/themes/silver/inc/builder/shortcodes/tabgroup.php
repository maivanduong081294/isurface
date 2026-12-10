<?php

add_ux_builder_shortcode( 'tabgroup', array(
    'type' => 'container',
    'name' => __( 'Tabs' ),
    'image' => '',
    'category' => __( 'Content' ),
    'thumbnail' =>  silver_ux_builder_thumbnail( 'tabs' ),
    'template' => silver_ux_builder_template( 'tabgroup.html' ),
    'tools' => 'shortcodes/tabgroup/tabgroup.tools.html',
    'info' => '{{ title }}',
    'allow' => array( 'tab' ),

    'children' => array(
        'draggable' => false,
        'addable_spots' => array( 'center' ),
    ),

    'toolbar' => array(
        'show_children_selector' => true,
        'show_on_child_active' => true,
    ),

    'presets' => array(
        array(
            'name' => __( 'Default' ),
            'content' => '
                [tabgroup title="Tab Title"]
                    [tab title="Tab 1 Title"][/tab]
                    [tab title="Tab 2 Title"][/tab]
                    [tab title="Tab 3 Title"][/tab]
                [/tabgroup]
            '
        ),
    ),

    'options' => array(

        'title' => array(
            'type' => 'textfield',
            'heading' => __( 'Title' ),
            'default' => __( '' ),
        ),

        'style' => array(
            'type' => 'select',
            'heading' => __( 'Style' ),
            'default' => 'line',
            'options' => require( __DIR__ . '/values/nav-styles.php' ),
        ),

        'type' => array(
            'type' => 'select',
            'heading' => __( 'Type' ),
            'default' => 'horizontal',
            'options' => array(
                'horizontal' => 'Horizontal',
                'vertical' => 'Vertical',
            )
        ),

        'nav_style' => array(
          'type' => 'radio-buttons',
          'heading' => 'Nav Style',
          'default' => 'uppercase',
          'options' => require( __DIR__ . '/values/nav-types-radio.php' ),
        ),

        'nav_size' => array(
            'type' => 'radio-buttons',
            'heading' => __( 'Size' ),
            'default' => 'medium',
            'options' => require( __DIR__ . '/values/text-sizes.php' ),
        ),
        // Font size of the tab titles, per screen: a number is px, or a unit /
        // CSS function. Empty: the Size above.
        'font_size' => array(
            'type'        => 'textfield',
            'heading'     => __( 'Font size', 'silver' ),
            'responsive'  => true,
            'default'     => '',
            'placeholder' => '16px, 1em',
        ),

        'align' => array(
            'responsive' => true,
            'type' => 'radio-buttons',
            'heading' => 'Tabs Align',
            'default' => 'left',
            'options' => require( __DIR__ . '/values/align-radios.php' ),
        ),
        // Space between the tabs, per screen: a number is px, or a unit / CSS
        // function. Empty: the margins of the style (7px each side...).
        'tab_gap' => array(
            'type'        => 'textfield',
            'heading'     => __( 'Tab gap', 'silver' ),
            'responsive'  => true,
            'default'     => '',
            'placeholder' => '14px',
        ),
        // Space between the icon and the title of the tabs (Tab Panel > Icon),
        // per screen: a number is px, or a unit / CSS function. Empty: 5px.
        'icon_gap' => array(
            'type'        => 'textfield',
            'heading'     => __( 'Icon gap', 'silver' ),
            'responsive'  => true,
            'default'     => '',
            'placeholder' => '5px',
        ),
        'bahavior_group' => array(
	        'type' => 'group',
	        'heading' => __( 'Behavior' ),
	        'options' => array(
		        'event' => array(
			        'type'    => 'radio-buttons',
			        'heading' => __( 'Activate' ),
			        'description' => 'On hover takes effect in non-edit mode.',
			        'default' => '',
			        'options' => array(
				        ''      => array( 'title' => 'On click' ),
				        'hover' => array( 'title' => 'On hover' ),
			        ),
		        ),
	        ),
        ),
        'font_options' => silver_ux_builder_font_size_group( 'tabgroup' ),
        'shadow_options' => require __DIR__ . '/commons/box-shadow.php',
        'advanced_options' => require( __DIR__ . '/commons/advanced.php'),
    ),
) );
