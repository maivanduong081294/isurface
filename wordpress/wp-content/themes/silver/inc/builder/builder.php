<?php

require_once __DIR__ . '/core/ux-builder.php';
require_once __DIR__ . '/actions.php';
require_once __DIR__ . '/icon-picker.php';
require_once __DIR__ . '/css-value.php';
require_once __DIR__ . '/quick-view.php';
require_once __DIR__ . '/theme-colors.php';
require_once __DIR__ . '/filters.php';
require_once __DIR__ . '/option-layout.php';
require_once __DIR__ . '/custom-css.php';
require_once __DIR__ . '/option-normalize.php';

// Templates
add_action( 'ux_builder_setup', function () {
  require_once __DIR__ . '/helpers.php';
  require_once __DIR__ . '/shortcodes.php';
  require_once __DIR__ . '/templates/templates.php';
} );
