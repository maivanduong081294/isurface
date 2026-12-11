<?php

namespace UxBuilder\Ajax;

class DoShortcode {

  public function do_shortcode() {
    $post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
    $nonce   = isset( $_POST['security'] ) ? $_POST['security'] : '';

	define( 'UX_BUILDER_DOING_AJAX', true );

    if ( ! wp_verify_nonce( $nonce, 'ux-builder-' . $post_id ) || ( $post_id && ! apply_filters( 'ux_builder_can_edit_post', true, get_post( $post_id ) ) ) ) {
      echo '<div class="uxb-error">';
      echo __( 'Sorry, an error occurred while rendering this element.', 'silver' );
      echo '</div>';
      die;
    }

	define( 'UX_BUILDER_AJAX_REQUEST', true );

    // One JSON field (content.js): a big element (lists, many options) as
    // form fields passes max_input_vars (1000) and loses its last fields.
    $posted = array();
    if ( isset( $_POST['ux_builder_shortcode_json'] ) && is_string( $_POST['ux_builder_shortcode_json'] ) ) {
      $decoded = json_decode( wp_unslash( $_POST['ux_builder_shortcode_json'] ), true );
      $posted  = is_array( $decoded ) ? $decoded : array();
    } elseif ( isset( $_POST['ux_builder_shortcode'] ) && is_array( $_POST['ux_builder_shortcode'] ) ) {
      $posted = $_POST['ux_builder_shortcode'];
    }

    $shortcode = wp_parse_args( $posted, array(
      'tag' => '', '$id' => '', 'options' => array()
    ) );

    setup_postdata( get_the_ID() );

    // Get current shortcode data.
    $current_shortcode = ux_builder_shortcodes()->get( $shortcode['tag'] );

    // Set <content/> as shortcode content to allow nested
    // shortcodes if current shortcode is a container.
    if( $current_shortcode['type'] == 'container' ) {
        $shortcode['children'] = array( array(
            'tag' => 'text',
            'options' => array(),
            'content' => '<content></content>',
        ) );
    }

    // Render and return the shortcode markup.
    echo do_shortcode( ux_builder( 'to-string' )->transform( array( $shortcode ) ) );

    die;
  }
}
