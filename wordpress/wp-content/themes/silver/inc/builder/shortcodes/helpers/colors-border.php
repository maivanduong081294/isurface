<?php

// Swatches of a border color option: the theme colors (colors.php) with the
// default border color of the theme after "None". It is saved as the variable
// (silver.css / silver-modern.css, --sv-control-border), so the border follows
// the theme. Added to every border color option by
// silver_builder_border_color_helpers() (inc/builder/option-normalize.php).
return ( function () {
	$colors = require __DIR__ . '/colors.php';
	array_splice( $colors, 1, 0, array(
		array(
			'title' => 'Border',
			'value' => 'var(--sv-control-border)',
		),
	) );
	return $colors;
} )();
