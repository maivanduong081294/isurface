<?php

// Remove Default links
remove_action( 'woocommerce_before_shop_loop_item','woocommerce_template_loop_product_link_open', 10);
remove_action( 'woocommerce_after_shop_loop_item','woocommerce_template_loop_product_link_close', 5);


/* Move Sale Flash */
remove_action( 'woocommerce_before_shop_loop_item_title', 'woocommerce_show_product_loop_sale_flash', 10);
add_action( 'woocommerce_before_shop_loop_item', 'woocommerce_show_product_loop_sale_flash', 10);


/**
 * Gets products per page count from theme settings.
 */
function silver_product_pr_page() {
	return get_theme_mod( 'products_pr_page', 12 );
}
add_filter( 'loop_shop_per_page', 'silver_product_pr_page', 20 );

/**
 * Gets base desktop row count from theme settings.
 */
function silver_category_row_count() {
	return get_theme_mod( 'category_row_count', 3 );
}
add_filter( 'loop_shop_columns', 'silver_category_row_count', 20 );


/* Set WooCommerce product loop classes */
function silver_product_row_classes($cols = null){
    $classes = array('row','row-small');

	$category_grid_style = get_theme_mod( 'category_grid_style', 'grid' );

    if($category_grid_style == 'masonry'){
      wp_enqueue_script('silver-masonry-js');
      $classes[] = 'row-masonry has-packery';
    }

    if(get_theme_mod('category_grid_style') == 'list'){
        $classes[] = 'has-box-vertical';
    }

	$columns = get_theme_mod( 'category_row_count', 3 );

    if($cols) $columns = $cols;
	if ( is_cart() ) $columns = apply_filters( 'woocommerce_cross_sells_columns', 4 );

	// Desktop >= 1200px, Tablet landscape 850-1199px (only when set, 0 = the
	// Tablet portrait value carries on), Tablet portrait 550-849px, Mobile.
    $classes[] = 'xlarge-columns-'.$columns;
	$landscape = (int) get_theme_mod( 'category_row_count_tablet_landscape', 0 );
	if ( $landscape > 0 ) $classes[] = 'large-columns-' . $landscape;
	$classes[] = 'medium-columns-' . get_theme_mod( 'category_row_count_tablet', 3 );
	$classes[] = 'small-columns-' . get_theme_mod( 'category_row_count_mobile', 2 );

	$shadow       = get_theme_mod( 'category_shadow', 0 );
	$shadow_hover = get_theme_mod( 'category_shadow_hover', 0 );

    if($shadow || $shadow_hover) $classes[] = 'has-shadow';
    if($shadow) $classes[] = 'row-box-shadow-'.$shadow;
    if($shadow_hover) $classes[] = 'row-box-shadow-'.$shadow_hover.'-hover';

    // Custom heights
    if('' !== silver_product_image_ratio()) {
      $classes[] = 'has-equal-box-heights';
    }

	if ( get_theme_mod( 'equalize_product_box', 1 ) ) {
		$classes[] = 'equalize-box';
	}

    return implode(' ', $classes);
}

function silver_products_footer_content(){
    if(is_product_category() || is_product_tag()){
      $queried_object = get_queried_object();
      $content = get_term_meta($queried_object->term_id, 'cat_meta');
        if(!empty($content[0]['cat_footer'])){
            echo '<hr/>';
            echo do_shortcode($content[0]['cat_footer']);
        }
    }
}
add_action('silver_products_after','silver_products_footer_content');


/* Add Custom Meta to Category */
if(is_admin()){
    if(function_exists('get_term_meta')){
    function top_text_taxonomy_edit_meta_field($term) {
        // put the term ID into a variable
        $t_id = $term->term_id;
        // retrieve the existing value(s) for this meta field. This returns an array
        $term_meta = get_term_meta($t_id,'cat_meta');
        if(!$term_meta){$term_meta = add_term_meta($t_id, 'cat_meta', '');}
         ?>
        <tr class="form-field">
        <th scope="row" valign="top"><label for="term_meta[cat_header]"><?php _e( 'Top Content', 'silver' ); ?></label></th>
            <td>
                    <?php
                    $content = esc_attr( isset($term_meta[0]['cat_header']) ) ? esc_attr( $term_meta[0]['cat_header'] ) : '';
                    echo '<textarea id="term_meta[cat_header]" name="term_meta[cat_header]">'.$content.'</textarea>'; ?>
                <p class="description"><?php _e( 'Enter a value for this field. Shortcodes are allowed. This will be displayed at top of the category.','silver' ); ?></p>
            </td>
        </tr>
    <?php
    }
    add_action( 'product_cat_edit_form_fields', 'top_text_taxonomy_edit_meta_field', 10, 2 );
    add_action( 'product_tag_edit_form_fields', 'top_text_taxonomy_edit_meta_field', 10, 2 );

    /* ADD CUSTOM META BOX TO CATEGORY PAGES */
    function bottom_text_taxonomy_edit_meta_field($term) {
      // put the term ID into a variable
      $t_id = $term->term_id;
      // retrieve the existing value(s) for this meta field. This returns an array
      $term_meta = get_term_meta($t_id,'cat_meta');
      if(!$term_meta){$term_meta = add_term_meta($t_id, 'cat_meta', '');}
       ?>
      <tr class="form-field">
      <th scope="row" valign="top"><label for="term_meta[cat_footer]"><?php _e( 'Bottom Content', 'silver' ); ?></label></th>
        <td>
            <?php
            $content = isset($term_meta[0]['cat_footer']) ? esc_attr( $term_meta[0]['cat_footer'] ) : '';
            echo '<textarea id="term_meta[cat_footer]" name="term_meta[cat_footer]">'.$content.'</textarea>'; ?>
          <p class="description"><?php _e( 'Enter a value for this field. Shortcodes are allowed. This will be displayed at bottom of the category.','silver' ); ?></p>
        </td>
      </tr>
    <?php
    }
    add_action( 'product_cat_edit_form_fields', 'bottom_text_taxonomy_edit_meta_field', 10, 2 );
    add_action( 'product_tag_edit_form_fields', 'bottom_text_taxonomy_edit_meta_field', 10, 2 );

	    function silver_custom_product_page_taxonomy_edit_meta_field( $term ) {
		    $t_id = $term->term_id;
		    // retrieve the existing value(s) for this meta field. This returns an array
		    $term_meta = get_term_meta( $t_id, 'cat_meta' );
		    if ( ! $term_meta ) {
			    $term_meta = add_term_meta( $t_id, 'cat_meta', '' );
		    }
		    ?>
		    <tr class="form-field">
			    <th scope="row" valign="top"><label for="term_meta[cat_product_block]"><?php _e( 'Custom product layout', 'silver' ); ?></label></th>
			    <td>
				    <?php
				    $selected = esc_attr( isset( $term_meta[0]['cat_product_block'] ) ) ? esc_attr( $term_meta[0]['cat_product_block'] ) : 0;
				    wp_dropdown_pages( array(
					    'id'               => 'term_meta[cat_product_block]',
					    'name'             => 'term_meta[cat_product_block]',
					    'post_type'        => 'blocks',
					    'show_option_none' => '-- None --',
					    'selected'         => $selected,
				    ) ); ?>
				    <p class="description"><?php _e( 'Choose a custom product block layout for this category.', 'silver' ); ?></p>
			    </td>
		    </tr>
		    <?php

	    }

	    // The block is now chosen under "Bố cục sản phẩm" (structure-wc-layouts.php).
	    // add_action( 'product_cat_edit_form_fields', 'silver_custom_product_page_taxonomy_edit_meta_field', 10 );

    /* SAVE CUSTOM META*/
    function fl_save_taxonomy_custom_meta( $term_id ) {
        // Only the Edit term form (its nonce), by a user who can edit the term.
        if ( ! isset( $_POST['term_meta'], $_POST['_wpnonce'] ) || ! is_array( $_POST['term_meta'] )
            || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ), 'update-tag_' . $term_id )
            || ! current_user_can( 'edit_term', $term_id ) ) {
            return;
        }
        $input     = wp_unslash( $_POST['term_meta'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per key below.
        $term_meta = get_term_meta( $term_id, 'cat_meta', true );
        $term_meta = is_array( $term_meta ) ? $term_meta : array();

        // Known keys only. Top / bottom content: HTML and shortcodes, without
        // scripts for the users who cannot post unfiltered HTML.
        foreach ( array( 'cat_header', 'cat_footer' ) as $key ) {
            if ( isset( $input[ $key ] ) && is_string( $input[ $key ] ) ) {
                $term_meta[ $key ] = current_user_can( 'unfiltered_html' ) ? $input[ $key ] : wp_kses_post( $input[ $key ] );
            }
        }
        if ( isset( $input['cat_product_block'] ) && is_scalar( $input['cat_product_block'] ) ) {
            $block_id = absint( $input['cat_product_block'] );
            $term_meta['cat_product_block'] = $block_id && 'blocks' === get_post_type( $block_id ) ? (string) $block_id : '';
        }
        // Save the option array (update_term_meta() unslashes it).
        update_term_meta( $term_id, 'cat_meta', wp_slash( $term_meta ) );
    }
    add_action( 'edited_product_cat', 'fl_save_taxonomy_custom_meta', 10, 2 );
    add_action( 'edited_product_tag', 'fl_save_taxonomy_custom_meta', 10, 2 );

    }
} // is_admin
