<?php
/**
 * Customizer control of the checkout fields: one row per field, drag to
 * order, eye to hide; a click on the row opens its settings: label,
 * required, and columns (of 12) on desktop, tablet landscape, tablet and mobile.
 *
 * Use it like any field:
 *   Silver_Option::add_field( 'option', array(
 *       'type'              => 'silver-checkout-fields',
 *       'settings'          => 'checkout_fields_layout',
 *       'group'             => 'billing', // or 'shipping' (no email, no order notes)
 *       'section'           => 'woocommerce_checkout',
 *       'default'           => '',
 *       'sanitize_callback' => 'silver_sanitize_checkout_fields_layout',
 *   ) );
 * The value is a JSON list or '' for the WooCommerce default; it is read by
 * inc/woocommerce/structure-wc-checkout-fields.php (format in
 * silver_sanitize_checkout_fields_layout()).
 *
 * @package Silver
 */

if ( class_exists( 'WP_Customize_Control' ) && ! class_exists( 'Silver_Customize_Checkout_Fields_Control' ) ) {

	/**
	 * Checkout fields control.
	 */
	class Silver_Customize_Checkout_Fields_Control extends WP_Customize_Control {

		/**
		 * Control type.
		 *
		 * @var string
		 */
		public $type = 'silver-checkout-fields';

		/**
		 * Fields group: billing|shipping.
		 *
		 * @var string
		 */
		public $group = 'billing';

		/**
		 * Sends the fields, the screens and the texts to the control script.
		 */
		public function to_json() {
			parent::to_json();

			$group    = 'shipping' === $this->group ? 'shipping' : 'billing';
			$choices  = function_exists( 'silver_checkout_fields_choices' ) ? silver_checkout_fields_choices( $group ) : array();
			$defaults = function_exists( 'silver_checkout_fields_default_widths' ) ? silver_checkout_fields_default_widths() : array();
			$locked   = function_exists( 'silver_checkout_fields_locked' ) ? silver_checkout_fields_locked( $group ) : array();
			$req_lock = function_exists( 'silver_checkout_fields_required_locked' ) ? silver_checkout_fields_required_locked() : array();
			$screens  = function_exists( 'silver_checkout_fields_screens' ) ? silver_checkout_fields_screens() : array();

			$this->json['fields'] = array();
			foreach ( $choices as $key => $label ) {
				$this->json['fields'][] = array(
					'k'      => $key,
					'label'  => wp_strip_all_tags( $label ),
					'w'      => isset( $defaults[ $key ] ) ? $defaults[ $key ] : 12,
					'locked'    => in_array( $key, $locked, true ),
					'reqLocked' => in_array( $key, $req_lock, true ),
				);
			}

			$this->json['screens'] = array();
			foreach ( $screens as $key => $label ) {
				$this->json['screens'][] = array(
					'k'     => $key,
					'label' => $label,
				);
			}

			$this->json['i18n'] = array(
				'hide'       => __( 'Ẩn trường', 'silver' ),
				'show'       => __( 'Hiện trường', 'silver' ),
				'locked'     => 'shipping' === $group
					? __( 'Chỉ ẩn được khi cửa hàng chỉ giao tới 1 quốc gia (WooCommerce > Cài đặt > Chung > Địa điểm giao hàng)', 'silver' )
					: __( 'Chỉ ẩn được khi cửa hàng chỉ bán cho 1 quốc gia (WooCommerce > Cài đặt > Chung > Địa điểm bán hàng)', 'silver' ),
				'settings'   => __( 'Cài đặt trường', 'silver' ),
				'label'      => __( 'Nhãn', 'silver' ),
				'labelHint'  => __( 'Trống = nhãn WooCommerce', 'silver' ),
				'required'   => __( 'Bắt buộc', 'silver' ),
				'reqDefault' => __( 'Mặc định (theo quốc gia)', 'silver' ),
				'reqYes'     => __( 'Bắt buộc', 'silver' ),
				'reqNo'      => __( 'Không bắt buộc', 'silver' ),
				'reqLocked'  => __( 'Luôn bắt buộc', 'silver' ),
				'columns'    => __( 'Số cột (trên 12)', 'silver' ),
				'inherit'    => __( 'Như trên', 'silver' ),
				'auto'       => __( 'Tự động', 'silver' ),
				'default'    => __( 'Đang dùng mặc định WooCommerce', 'silver' ),
			);
		}

		/**
		 * Renders the frame; the rows are built by assets/js/admin/customizer-checkout-fields.js.
		 */
		protected function render_content() {
			?>
			<?php if ( $this->label ) : ?>
				<span class="customize-control-title"><?php echo esc_html( $this->label ); ?></span>
			<?php endif; ?>
			<?php if ( $this->description ) : ?>
				<span class="description customize-control-description"><?php echo wp_kses_post( $this->description ); ?></span>
			<?php endif; ?>
			<ul class="silver-checkout-fields"></ul>
			<p class="silver-checkout-fields__foot">
				<span class="silver-checkout-fields__state"></span>
				<button type="button" class="button-link silver-checkout-fields__reset"><?php esc_html_e( 'Về mặc định WooCommerce', 'silver' ); ?></button>
			</p>
			<?php
		}
	}
}

/**
 * Lets Kirki fields use the "silver-checkout-fields" type.
 *
 * @param array $types Control type => class name.
 * @return array
 */
function silver_customizer_checkout_fields_control_type( $types ) {
	$types['silver-checkout-fields'] = 'Silver_Customize_Checkout_Fields_Control';

	return $types;
}
add_filter( 'kirki_control_types', 'silver_customizer_checkout_fields_control_type' );

/**
 * Removes WooCommerce's "Company name / Address line 2 / Phone field"
 * (Hidden, Optional, Required) controls of the Checkout section: the eye and
 * "Required" of each row of the checkout fields control do the same. Their
 * saved values still apply. A control set to "Hidden" stays: WooCommerce
 * removes that field before the theme settings, so it is the only way to
 * bring the field back.
 *
 * @param WP_Customize_Manager $wp_customize Customizer.
 */
function silver_customizer_checkout_fields_remove_wc_controls( $wp_customize ) {
	foreach ( array( 'company', 'address_2', 'phone' ) as $field ) {
		$id = 'woocommerce_checkout_' . $field . '_field';
		if ( 'hidden' !== get_option( $id ) && $wp_customize->get_control( $id ) ) {
			$wp_customize->remove_control( $id );
		}
	}
}
add_action( 'customize_register', 'silver_customizer_checkout_fields_remove_wc_controls', 100 );

/**
 * Loads the control script in the Customizer.
 */
function silver_customizer_checkout_fields_control_enqueue() {
	silver_enqueue_asset( 'silver-customizer-checkout-fields', 'admin/customizer-checkout-fields', array( 'customize-controls', 'jquery-ui-sortable' ) );
}
add_action( 'customize_controls_enqueue_scripts', 'silver_customizer_checkout_fields_control_enqueue' );

/**
 * Rows of the control, in the look of the theme's sortable lists (blue rows),
 * and the settings panel under an open row.
 */
function silver_customizer_checkout_fields_control_styles() {
	?>
	<style id="silver-checkout-fields-control">
		.silver-checkout-fields { margin: 8px 0 0; }
		.silver-checkout-fields > li { background: #3498db; border-radius: 3px; color: #fff; margin: 0 0 4px; }
		.silver-checkout-fields > li.ui-sortable-helper { box-shadow: 0 2px 6px rgba(0,0,0,.25); }
		.silver-checkout-fields > li.ui-sortable-placeholder { background: transparent; border: 1px dashed #3498db; visibility: visible !important; }
		.silver-checkout-fields__row { align-items: center; cursor: move; display: flex; gap: 4px; min-height: 32px; padding: 0 4px; }
		.silver-checkout-fields__eye, .silver-checkout-fields__toggle { align-items: center; background: none; border: 0; border-radius: 50%; color: #fff; cursor: pointer; display: inline-flex; flex: none; height: 26px; justify-content: center; padding: 0; position: relative; width: 26px; }
		.silver-checkout-fields__eye:hover, .silver-checkout-fields__eye:focus-visible, .silver-checkout-fields__toggle:hover, .silver-checkout-fields__toggle:focus-visible { background: rgba(255,255,255,.2); outline: none; }
		.silver-checkout-fields__eye[disabled] { cursor: default; opacity: .45; }
		.silver-checkout-fields__eye[disabled]:hover { background: none; }
		.silver-checkout-fields__label { cursor: pointer; flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
		.silver-checkout-fields__label small { opacity: .8; }
		.silver-checkout-fields__cols { background: rgba(255,255,255,.2); border-radius: 3px; flex: none; font-size: 11px; line-height: 18px; padding: 0 5px; }
		.silver-checkout-fields__toggle .dashicons { transition: transform .15s; }
		.silver-checkout-fields > li.is-open .silver-checkout-fields__toggle .dashicons { transform: rotate(180deg); }
		.silver-checkout-fields .dashicons-menu { opacity: .85; }
		.silver-checkout-fields > li.is-hidden .silver-checkout-fields__row { opacity: .6; }
		.silver-checkout-fields > li.is-hidden .silver-checkout-fields__label { text-decoration: line-through; }
		.silver-checkout-fields > li.is-hidden .silver-checkout-fields__eye::after { border-top: 2px solid #fff; content: ""; left: 4px; position: absolute; right: 4px; top: 50%; transform: rotate(-45deg); }
		.silver-checkout-fields__panel { background: #fff; border: 1px solid #3498db; border-radius: 0 0 3px 3px; color: #1d2327; cursor: default; display: none; padding: 10px; }
		.silver-checkout-fields > li.is-open .silver-checkout-fields__panel { display: block; }
		.silver-checkout-fields__panel label { display: block; font-size: 12px; font-weight: 600; margin: 0 0 3px; }
		.silver-checkout-fields__panel .silver-checkout-fields__group + .silver-checkout-fields__group { margin-top: 10px; }
		#customize-controls .silver-checkout-fields__panel input[type=text], #customize-controls .silver-checkout-fields__panel select { font-size: 12px; min-height: 28px; width: 100%; }
		.silver-checkout-fields__screens { display: grid; gap: 6px 8px; grid-template-columns: 1fr 1fr; }
		.silver-checkout-fields__screens label { font-weight: 400; }
		.silver-checkout-fields__foot { align-items: center; display: flex; justify-content: space-between; margin: 6px 0 0; }
		.silver-checkout-fields__state { color: #999; font-size: 85%; }
	</style>
	<?php
}
add_action( 'customize_controls_print_styles', 'silver_customizer_checkout_fields_control_styles', 20 );
