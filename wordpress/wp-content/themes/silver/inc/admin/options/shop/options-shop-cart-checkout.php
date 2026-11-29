<?php

// CART

Silver_Option::add_section( 'cart-checkout', array(
	'title'       => __( 'Cart & Checkout', 'silver' ),
	'panel' => 'woocommerce',
  'priority'    => 1000
) );

Silver_Option::add_field( 'option', array(
	'type'        => 'radio-buttonset',
	'settings'    => 'cart_checkout_flow',
	'label'       => __( 'Cart & checkout flow', 'silver' ),
	'description' => __( 'Two steps: separate cart and checkout pages. One page: cart items are edited on the checkout page and the cart page redirects to checkout.', 'silver' ),
	'section'     => 'cart-checkout',
	'default'     => '',
	'choices'     => array(
		''        => __( 'Two steps', 'silver' ),
		'onepage' => __( 'One page', 'silver' ),
	),
) );

// Options below only apply to the separate cart page (two steps flow).
$silver_cart_page_only = array(
	array(
		'setting'  => 'cart_checkout_flow',
		'operator' => '!=',
		'value'    => 'onepage',
	),
);

Silver_Option::add_field( 'option', array(
  'type'        => 'radio-buttonset',
  'settings'     => 'cart_layout',
  'label'       => __( 'Cart layout', 'silver' ),
  'section'     => 'cart-checkout',
  'default'     => '',
  'choices'     => array(
    '' => __( 'Default', 'silver' ),
    'simple' => __( 'Simple', 'silver' ),
    'focused' => __( 'Focused', 'silver' ),
  ),
  'active_callback' => $silver_cart_page_only,
));


Silver_Option::add_field( 'option',  array(
  'type'        => 'checkbox',
  'settings'     => 'cart_sticky_sidebar',
  'label'       => __( 'Sticky sidebar', 'silver' ),
  'section'     => 'cart-checkout',
  'default' => 0,
  'active_callback' => $silver_cart_page_only,
));

Silver_Option::add_field( 'option', array(
	'type'            => 'select',
	'settings'        => 'cart_sticky_sidebar_mode',
	'label'           => __( 'Sticky mode', 'silver' ),
	'section'         => 'cart-checkout',
	'default'         => '',
	'choices'         => array(
		''           => __( 'CSS (native)', 'silver' ),
		'javascript' => __( 'JavaScript (enhanced)', 'silver' ),
	),
	'active_callback' => array_merge( $silver_cart_page_only, array(
		array(
			'setting'  => 'cart_sticky_sidebar',
			'operator' => '==',
			'value'    => true,
		),
	) ),
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'checkbox',
	'settings'        => 'cart_auto_refresh',
	'label'           => __( 'Auto update on quantity change', 'silver' ),
	'section'         => 'cart-checkout',
	'default'         => 0,
	'active_callback' => $silver_cart_page_only,
) );


Silver_Option::add_field( 'option',  array(
  'type'        => 'checkbox',
  'settings'     => 'cart_boxed_shipping_labels',
  'label'       => __( 'Boxed Shipping labels', 'silver' ),
  'section'     => 'cart-checkout',
  'default' => 0
));


Silver_Option::add_field( 'option', array(
	'type'            => 'checkbox',
	'settings'        => 'cart_shipping',
	'label'           => esc_html__( 'Show free shipping', 'silver' ),
	'section'         => 'cart-checkout',
	'default'         => 0,
	'active_callback' => $silver_cart_page_only,
) );

Silver_Option::add_field( '', array(
	'type'     => 'custom',
	'settings' => 'cart_steps_title',
	'label'    => '',
	'section'  => 'cart-checkout',
	'default'  => '<div class="options-title-divider">Steps</div>',
) );

// One switch for the steps bar (Cart > Checkout > Order complete) on the
// cart, checkout and order received pages (woocommerce/checkout/header*.php).
Silver_Option::add_field( 'option', array(
	'type'     => 'checkbox',
	'settings' => 'cart_steps',
	'label'    => __( 'Show steps', 'silver' ),
	'help'     => __( 'Steps bar on the cart, checkout and order received pages.', 'silver' ),
	'section'  => 'cart-checkout',
	'default'  => 1,
) );

$silver_cart_steps_on = array(
	array(
		'setting'  => 'cart_steps',
		'operator' => '==',
		'value'    => true,
	),
);

Silver_Option::add_field( 'option', array(
	'type'            => 'radio-buttonset',
	'settings'        => 'cart_steps_size',
	'label'           => __( 'Steps size', 'silver' ),
	'section'         => 'cart-checkout',
	'default'         => 'h2',
	'choices'         => array(
		'h2' => __( 'Default', 'silver' ),
		'h3' => __( 'Small', 'silver' ),
		'h4' => __( 'Smaller', 'silver' ),
	),
	'active_callback' => $silver_cart_steps_on,
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'radio-buttonset',
	'settings'        => 'cart_steps_case',
	'label'           => esc_attr__( 'Steps letter case', 'silver' ),
	'section'         => 'cart-checkout',
	'default'         => 'uppercase',
	'choices'         => array(
		'uppercase' => 'UPPERCASE',
		'none'      => 'Normal',
	),
	'active_callback' => $silver_cart_steps_on,
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'checkbox',
	'settings'        => 'cart_steps_numbers',
	'label'           => __( 'Step numbers', 'silver' ),
	'section'         => 'cart-checkout',
	'default'         => 0,
	'active_callback' => $silver_cart_steps_on,
) );

Silver_Option::add_field( '', array(
	'type'     => 'custom',
	'settings' => 'cart_coupon_title',
	'label'    => '',
	'section'  => 'cart-checkout',
	'default'  => '<div class="options-title-divider">Coupon</div>',
	'active_callback' => $silver_cart_page_only,
) );

Silver_Option::add_field( 'option', array(
	'type'     => 'select',
	'settings' => 'cart_coupon_position',
	'label'    => esc_html__( 'Position', 'silver' ),
	'section'  => 'cart-checkout',
	'default'  => 'sidebar',
	'choices'  => array(
		'sidebar' => esc_html__( 'In Sidebar', 'silver' ),
		'bottom'  => esc_html__( 'Below products', 'silver' ),
	),
	'active_callback' => $silver_cart_page_only,
) );

Silver_Option::add_field( '', array(
	'type'            => 'custom',
	'settings'        => 'cart_continue_shopping_title',
	'label'           => '',
	'section'         => 'cart-checkout',
	'default'         => '<div class="options-title-divider">Continue Shopping</div>',
	'active_callback' => $silver_cart_page_only,
) );

// Link of the "Continue shopping" button (silver_continue_shopping_url() in structure-wc-cart.php).
Silver_Option::add_field( 'option', array(
	'type'              => 'text',
	'settings'          => 'cart_continue_shopping_url',
	'label'             => __( 'Continue shopping link', 'silver' ),
	'description'       => __( 'Empty: the category of the product last added to the cart, or the shop page.', 'silver' ),
	'section'           => 'cart-checkout',
	'default'           => '',
	'sanitize_callback' => 'esc_url_raw',
	'input_attrs'       => array(
		'placeholder' => 'https://',
	),
	'active_callback'   => $silver_cart_page_only,
) );

Silver_Option::add_field( '', array(
	'type'     => 'custom',
	'settings' => 'html_cart_title',
	'label'    => '',
	'section'  => 'cart-checkout',
	'default'  => '<div class="options-title-divider">Custom Content</div>',
	'active_callback' => $silver_cart_page_only,
) );

Silver_Option::add_field( 'option',  array(
	'type'        => 'textarea',
	'settings'     => 'html_cart_sidebar',
	'transport' => silver_customizer_transport(),
	'label'       => __( 'Cart Sidebar content', 'silver' ),
	'help'        => __( 'Enter HTML that will show on bottom of cart sidebar' ),
	'section'     => 'cart-checkout',
	'default'     => '',
	'active_callback' => $silver_cart_page_only,
));

Silver_Option::add_field( 'option',  array(
	'type'        => 'textarea',
	'settings'     => 'html_cart_footer',
	'transport' => silver_customizer_transport(),
	'label'       => __( 'After Cart content', 'silver' ),
	'help'        => __( 'Enter HTML or Shortcodes that will show after cart here.' ),
	'section'     => 'cart-checkout',
	'default'     => '',
	'active_callback' => $silver_cart_page_only,
));


// CHECKOUT

Silver_Option::add_field( 'option', array(
  'type'        => 'radio-buttonset',
  'settings'     => 'checkout_layout',
  'priority' => 1,
  'label'       => __( 'Checkout layout', 'silver' ),
  'section'     => 'woocommerce_checkout',
  'default'     => '',
  'choices'     => array(
    '' => __( 'Default', 'silver' ),
    'simple' => __( 'Simple', 'silver' ),
    'focused' => __( 'Focused', 'silver' ),
  ),
));


if ( is_nextend_facebook_login() || is_nextend_google_login() ) {
	Silver_Option::add_field( 'option',  array(
		'type'        => 'checkbox',
		'settings'     => 'facebook_login_checkout',
		'label'       => __( 'Social Login Buttons', 'silver' ),
		'section'     => 'woocommerce_checkout',
		'default' => 0
	));
}

Silver_Option::add_field( 'option', array(
	'type'     => 'radio-buttonset',
	'settings' => 'checkout_terms_and_conditions',
	'label'    => __( 'Terms and conditions link style', 'silver' ),
	'section'  => 'woocommerce_checkout',
	'default'  => '',
	'choices'  => array(
		''         => __( 'Default', 'silver' ),
		'tab'      => __( 'New Tab', 'silver' ),
		'lightbox' => __( 'Lightbox', 'silver' ),
	),
) );

Silver_Option::add_field( 'option', array(
	'type'            => 'checkbox',
	'settings'        => 'terms_and_conditions_lightbox_buttons',
	'transport'       => silver_customizer_transport(),
	'label'           => __( 'Terms and conditions "Agree" button', 'silver' ),
	'section'         => 'woocommerce_checkout',
	'default'         => 1,
	'active_callback' => array(
		array(
			'setting'  => 'checkout_terms_and_conditions',
			'operator' => '==',
			'value'    => 'lightbox',
		),
	),
) );

Silver_Option::add_field( 'option',  array(
  'type'        => 'checkbox',
  'settings'     => 'checkout_floating_labels',
  'label'       => __( 'Floating field labels', 'silver' ),
  'section'     => 'woocommerce_checkout',
  'default' => 0
));

// Checkout fields: order, visibility, label, required, columns per screen
// (structure-wc-checkout-fields.php).
if ( function_exists( 'silver_sanitize_checkout_fields_layout' ) ) {
	Silver_Option::add_field( '', array(
		'type'     => 'custom',
		'settings' => 'checkout_fields_title',
		'label'    => '',
		'section'  => 'woocommerce_checkout',
		'default'  => '<div class="options-title-divider">' . esc_html__( 'Các trường thanh toán', 'silver' ) . '</div>',
	) );

	Silver_Option::add_field( 'option', array(
		'type'        => 'checkbox',
		'settings'    => 'checkout_fields_full_name',
		'label'       => __( 'Gộp Họ và Tên thành "Họ và tên"', 'silver' ),
		'description' => __( 'Một ô cho cả họ tên (lưu vào First name, Last name để trống). Áp dụng cho địa chỉ thanh toán và giao hàng.', 'silver' ),
		'section'     => 'woocommerce_checkout',
		'default'     => 0,
	) );

	Silver_Option::add_field( 'option', array(
		'type'              => 'silver-checkout-fields',
		'settings'          => 'checkout_fields_layout',
		'group'             => 'billing',
		'label'             => __( 'Thông tin thanh toán', 'silver' ),
		'description'       => __( 'Kéo để sắp xếp, bấm con mắt để ẩn/hiện, bấm vào trường để đổi nhãn, bắt buộc và số cột (trên 12) theo từng màn hình: 6/12 + 6/12 = hai trường trên một hàng. Trường bị ẩn không còn bắt buộc. Cùng một thứ tự cho mọi quốc gia; áp dụng cả cho trang Tài khoản.', 'silver' ),
		'section'           => 'woocommerce_checkout',
		'default'           => '',
		'sanitize_callback' => 'silver_sanitize_checkout_fields_layout',
	) );

	// "Ship to a different address?": WooCommerce's own option (WooCommerce >
	// Settings > Shipping > Shipping options > Shipping destination), edited
	// here next to the fields; both places show the same value.
	Silver_Option::add_field( 'option', array(
		'type'              => 'radio',
		'settings'          => 'woocommerce_ship_to_destination',
		'option_type'       => 'option',
		'option_name'       => '',
		'label'             => __( 'Giao tới địa chỉ khác', 'silver' ),
		'description'       => __( 'Ô "Ship to a different address?" dưới thông tin thanh toán. Cùng cài đặt với WooCommerce > Cài đặt > Giao hàng > Điểm đến giao hàng.', 'silver' ),
		'section'           => 'woocommerce_checkout',
		'default'           => 'billing',
		'choices'           => array(
			'billing'      => __( 'Hiện, mặc định không tích (giao tới địa chỉ thanh toán)', 'silver' ),
			'shipping'     => __( 'Hiện, mặc định đã tích (nhập địa chỉ giao hàng riêng)', 'silver' ),
			'billing_only' => __( 'Tắt: luôn giao tới địa chỉ thanh toán', 'silver' ),
		),
		'sanitize_callback' => 'silver_sanitize_ship_to_destination',
		'active_callback'   => 'silver_checkout_shipping_enabled',
	) );

	Silver_Option::add_field( 'option', array(
		'type'            => 'checkbox',
		'settings'        => 'checkout_fields_shipping_custom',
		'label'           => __( 'Cài đặt riêng cho "Giao tới địa chỉ khác"', 'silver' ),
		'description'     => __( 'Tắt: các trường địa chỉ giao hàng dùng cài đặt của Thông tin thanh toán.', 'silver' ),
		'section'         => 'woocommerce_checkout',
		'default'         => 0,
		'active_callback' => 'silver_checkout_shipping_address_enabled',
	) );

	Silver_Option::add_field( 'option', array(
		'type'              => 'silver-checkout-fields',
		'settings'          => 'checkout_fields_shipping_layout',
		'group'             => 'shipping',
		'label'             => __( 'Địa chỉ giao hàng', 'silver' ),
		'section'           => 'woocommerce_checkout',
		'default'           => '',
		'sanitize_callback' => 'silver_sanitize_checkout_fields_layout',
		'active_callback'   => 'silver_checkout_shipping_fields_custom_enabled',
	) );
}

Silver_Option::add_field( 'option',  array(
  'type'        => 'checkbox',
  'settings'     => 'checkout_sticky_sidebar',
  'label'       => __( 'Sticky sidebar', 'silver' ),
  'section'     => 'woocommerce_checkout',
  'default' => 0
));

Silver_Option::add_field( 'option', array(
	'type'            => 'select',
	'settings'        => 'checkout_sticky_sidebar_mode',
	'label'           => __( 'Sticky mode', 'silver' ),
	'section'         => 'woocommerce_checkout',
	'default'         => '',
	'choices'         => array(
		''           => __( 'CSS (native)', 'silver' ),
		'javascript' => __( 'JavaScript (enhanced)', 'silver' ),
	),
	'active_callback' => array(
		array(
			'setting'  => 'checkout_sticky_sidebar',
			'operator' => '==',
			'value'    => true,
		),
	),
) );

Silver_Option::add_field( 'option', array(
	'type'     => 'checkbox',
	'settings' => 'checkout_shipping',
	'label'    => esc_html__( 'Show free shipping', 'silver' ),
	'section'  => 'woocommerce_checkout',
	'default'  => 0,
) );

Silver_Option::add_field( 'option',  array(
	'type'        => 'textarea',
	'settings'     => 'html_checkout_sidebar',
	'transport' => silver_customizer_transport(),
	'label'       => __( 'Checkout Sidebar content', 'silver' ),
	'help'        => __( 'Enter HTML that will show on bottom of checkout sidebar' ),
	'section'     => 'woocommerce_checkout',
	'default'     => '',
));

// Order received page (woocommerce/checkout/thankyou.php, structure-wc-thankyou.php).
if ( function_exists( 'silver_sanitize_thankyou_support_link' ) ) {
	Silver_Option::add_field( '', array(
		'type'     => 'custom',
		'settings' => 'thankyou_title',
		'label'    => '',
		'section'  => 'woocommerce_checkout',
		'default'  => '<div class="options-title-divider">' . esc_html__( 'Trang cảm ơn', 'silver' ) . '</div>',
	) );

	Silver_Option::add_field( 'option', array(
		'type'              => 'text',
		'settings'          => 'thankyou_support_link',
		'label'             => __( 'Liên kết hỗ trợ', 'silver' ),
		'description'       => __( 'Link của "Liên hệ …" dưới các nút: số điện thoại (thành link gọi), hoặc URL (Zalo, Messenger, trang liên hệ). Trống: số điện thoại liên hệ của theme.', 'silver' ),
		'section'           => 'woocommerce_checkout',
		'default'           => '',
		'sanitize_callback' => 'silver_sanitize_thankyou_support_link',
		'input_attrs'       => array(
			'placeholder' => '0987 654 321 / https://zalo.me/…',
		),
	) );
}

// QR code image per bank account of "Direct bank transfer" (structure-wc-bacs-qr.php).
if ( function_exists( 'silver_bacs_qr_accounts' ) ) {
	Silver_Option::add_field( 'option', array(
		'type'              => 'text',
		'settings'          => 'bacs_transfer_content',
		'label'             => __( 'Nội dung chuyển khoản', 'silver' ),
		'description'       => __( 'Mẫu nội dung khách ghi khi chuyển khoản: {site} = tên website (viết hoa, không dấu), {order} = mã đơn. Trống: {site}{order}, ví dụ ISURFACE517.', 'silver' ),
		'section'           => 'woocommerce_checkout',
		'default'           => '',
		'sanitize_callback' => 'sanitize_text_field',
		'input_attrs'       => array(
			'placeholder' => '{site}{order}',
		),
	) );

	$silver_bacs_accounts = silver_bacs_qr_accounts();

	if ( ! $silver_bacs_accounts ) {
		Silver_Option::add_field( '', array(
			'type'     => 'custom',
			'settings' => 'bacs_qr_none',
			'label'    => __( 'Mã QR chuyển khoản', 'silver' ),
			'section'  => 'woocommerce_checkout',
			'default'  => '<p class="description">' . esc_html__( 'Chưa có tài khoản ngân hàng. Thêm tài khoản ở WooCommerce > Cài đặt > Thanh toán > Chuyển khoản ngân hàng trực tiếp, rồi tải lại Customizer để thêm mã QR.', 'silver' ) . '</p>',
		) );
	}

	foreach ( $silver_bacs_accounts as $silver_i => $silver_bacs ) {
		$silver_bacs_label = trim( ( isset( $silver_bacs['bank_name'] ) ? $silver_bacs['bank_name'] : '' ) . ' – ' . $silver_bacs['account_number'], ' –' );

		Silver_Option::add_field( 'option', array(
			'type'        => 'image',
			'settings'    => silver_bacs_qr_setting( $silver_bacs['account_number'] ),
			/* translators: %s: bank name and account number */
			'label'       => sprintf( __( 'Mã QR: %s', 'silver' ), $silver_bacs_label ),
			'description' => 0 === $silver_i ? __( 'Ảnh QR chuyển khoản của từng tài khoản (WooCommerce > Cài đặt > Thanh toán > Chuyển khoản ngân hàng trực tiếp). Hiện cạnh thông tin tài khoản ở trang cảm ơn và trong email gửi khách.', 'silver' ) : '',
			'section'     => 'woocommerce_checkout',
			'default'     => '',
			'choices'     => array(
				'save_as' => 'id',
			),
		) );
	}
}
