<?php
/**
 * "Font size" option of content and layout elements (attribute base_font_size).
 *
 * Responsive (4 screens), any CSS length or clamp() / calc() / min() / max() /
 * var(); a bare number is rem. Printed on the root element of the element by
 * silver_shortcode_base_font_size(): the theme sizes text in em, so the
 * headings, paragraphs and buttons inside scale with it.
 *
 * @package Silver
 */

return array(
	'type'         => 'css-value',
	'heading'      => __( 'Font size', 'silver' ),
	'description'  => __( 'Cỡ chữ gốc: chữ bên trong to/nhỏ theo.', 'silver' ),
	'responsive'   => true,
	'default'      => '',
	'css_property' => 'font-size',
	'placeholder'  => '16px, 1rem, clamp(1rem, 2vw, 1.5rem)',
);
