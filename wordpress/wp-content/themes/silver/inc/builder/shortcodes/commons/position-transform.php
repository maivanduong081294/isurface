<?php
/**
 * Định vị and Biến đổi groups, added to every element by
 * inc/builder/option-normalize.php and printed by
 * silver_position_transform_tag() (inc/helpers/helpers-position.php).
 *
 * Every option is per screen, mobile first: an empty screen keeps the value
 * of the smaller one; "Mặc định" / "Bỏ" cancel it on a larger screen.
 *
 * @return array Two groups by key.
 */
return ( static function () {
	$reset  = static function ( $value = 'auto' ) {
		return array( 'value' => $value, 'label' => __( 'Bỏ', 'silver' ) );
	};
	$field  = static function ( $heading, $property, $unit, $placeholder, $presets, $conditions = '' ) {
		$option = array(
			'type'         => 'css-value',
			'heading'      => $heading,
			'responsive'   => true,
			'default'      => '',
			'css_property' => $property,
			'number_unit'  => $unit,
			'placeholder'  => $placeholder,
			'presets'      => $presets,
		);
		if ( $conditions ) {
			$option['conditions'] = $conditions;
		}
		return $option;
	};
	// Sides and z-index always show: a condition only reads the mobile value,
	// so a position set from tablet up (pos_type__md...) would hide them.
	$placed = '';

	return array(
		'silver_pos_options'       => array(
			'type'    => 'group',
			'heading' => __( 'Định vị', 'silver' ),
			'options' => array(
				'pos_type'   => array(
					'type'        => 'select',
					'heading'     => __( 'Kiểu', 'silver' ),
					'responsive'  => true,
					'default'     => '',
					'description' => __( 'Trống: như màn hình nhỏ hơn. Mặc định: bỏ định vị. Trên / Phải / Dưới / Trái / Lớp chồng chỉ có tác dụng khi Kiểu khác Mặc định.', 'silver' ),
					'options'     => array(
						''         => '—',
						'static'   => __( 'Mặc định', 'silver' ),
						'relative' => __( 'Relative (lệch khỏi chỗ cũ)', 'silver' ),
						'absolute' => __( 'Absolute (theo khối cha)', 'silver' ),
						'fixed'    => __( 'Fixed (theo màn hình)', 'silver' ),
						'sticky'   => __( 'Sticky (dính khi cuộn)', 'silver' ),
					),
				),
				'pos_top'    => $field( __( 'Trên', 'silver' ), 'top', 'px', 'auto', array( $reset(), array( 'value' => '0', 'label' => '0' ) ), $placed ),
				'pos_right'  => $field( __( 'Phải', 'silver' ), 'right', 'px', 'auto', array( $reset(), array( 'value' => '0', 'label' => '0' ) ), $placed ),
				'pos_bottom' => $field( __( 'Dưới', 'silver' ), 'bottom', 'px', 'auto', array( $reset(), array( 'value' => '0', 'label' => '0' ) ), $placed ),
				'pos_left'   => $field( __( 'Trái', 'silver' ), 'left', 'px', 'auto', array( $reset(), array( 'value' => '0', 'label' => '0' ) ), $placed ),
				'pos_z'      => $field( __( 'Lớp chồng', 'silver' ), 'z-index', '', __( 'auto (số lớn nằm trên)', 'silver' ), array( $reset(), array( 'value' => '10', 'label' => '10' ) ), $placed ),
			),
		),
		'silver_transform_options' => array(
			'type'    => 'group',
			'heading' => __( 'Biến đổi', 'silver' ),
			'options' => array(
				'tf_x'      => $field( __( 'Dịch ngang', 'silver' ), 'translate', 'px', __( '0 (âm: sang trái)', 'silver' ), array( $reset( '0' ) ) ),
				'tf_y'      => $field( __( 'Dịch dọc', 'silver' ), 'translate', 'px', __( '0 (âm: đi lên)', 'silver' ), array( $reset( '0' ) ) ),
				'tf_rotate' => $field( __( 'Xoay (độ)', 'silver' ), 'rotate', 'deg', '0', array( $reset( 'none' ), array( 'value' => '90', 'label' => '90°' ) ) ),
				'tf_scale'  => $field( __( 'Phóng to', 'silver' ), 'scale', '', __( '1 = cỡ gốc, 1.2 = to hơn 20%', 'silver' ), array( $reset( 'none' ) ) ),
				'tf_flip'   => array(
					'type'       => 'select',
					'heading'    => __( 'Lật', 'silver' ),
					'responsive' => true,
					'default'    => '',
					'options'    => array(
						''     => '—',
						'none' => __( 'Không lật', 'silver' ),
						'x'    => __( 'Lật ngang', 'silver' ),
						'y'    => __( 'Lật dọc', 'silver' ),
						'xy'   => __( 'Lật cả hai', 'silver' ),
					),
				),
				'tf_hover'  => array(
					'type'    => 'select',
					'heading' => __( 'Khi rê chuột', 'silver' ),
					'default' => '',
					'options' => array(
						''         => '—',
						'zoom-in'  => __( 'Phóng to nhẹ', 'silver' ),
						'zoom'     => __( 'Phóng to', 'silver' ),
						'zoom-out' => __( 'Thu nhỏ nhẹ', 'silver' ),
						'lift'     => __( 'Nhích lên', 'silver' ),
						'rotate'   => __( 'Xoay nhẹ', 'silver' ),
					),
				),
				'tf_origin' => array(
					'type'       => 'select',
					'heading'    => __( 'Tâm', 'silver' ),
					'responsive' => true,
					'default'    => '',
					'conditions' => 'tf_rotate || tf_scale || tf_flip || tf_hover',
					'options'    => array(
						''             => '—',
						'center'       => __( 'Giữa', 'silver' ),
						'top left'     => __( 'Trên trái', 'silver' ),
						'top'          => __( 'Trên', 'silver' ),
						'top right'    => __( 'Trên phải', 'silver' ),
						'left'         => __( 'Trái', 'silver' ),
						'right'        => __( 'Phải', 'silver' ),
						'bottom left'  => __( 'Dưới trái', 'silver' ),
						'bottom'       => __( 'Dưới', 'silver' ),
						'bottom right' => __( 'Dưới phải', 'silver' ),
					),
				),
			),
		),
	);
} )();
