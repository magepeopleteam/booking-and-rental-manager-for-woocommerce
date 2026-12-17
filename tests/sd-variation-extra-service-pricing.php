<?php
/**
 * Single Day variations + duration-aware extra services pricing & security checks.
 *
 * Run on a development site with WooCommerce and this plugin active:
 * wp eval-file wp-content/plugins/booking-and-rental-manager-for-woocommerce/tests/sd-variation-extra-service-pricing.php
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$checks = 0;
$assert = static function ( $condition, $message ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( 'FAIL ' . $message );
	}
	++$checks;
	WP_CLI::log( 'PASS ' . $message );
};
$near = static function ( $a, $b ) {
	return abs( (float) $a - (float) $b ) < 0.005;
};

$saved_rbfw      = $GLOBALS['rbfw'] ?? null;
$GLOBALS['rbfw'] = $saved_rbfw ?: ( new ReflectionClass( 'MageRBFWClass' ) )->newInstanceWithoutConstructor();
$builder         = new RBFW_Woocommerce( false );
$sd_helper       = new RBFW_BikeCarSd_Function();

$created_posts = array();
$created_users = array();
$date          = gmdate( 'Y-m-d', strtotime( '+10 days' ) );

$make_item = static function ( $meta ) use ( &$created_posts ) {
	$id = wp_insert_post(
		array(
			'post_type'   => 'rbfw_item',
			'post_status' => 'publish',
			'post_title'  => 'SD Pricing Regression Fixture',
		)
	);
	foreach ( $meta as $key => $value ) {
		update_post_meta( $id, $key, $value );
	}
	$created_posts[] = $id;
	return $id;
};

$sd_options = array(
	array( 'rent_type' => '1h de Reserva', 'short_desc' => '2 pessoas', 'price' => '50', 'qty' => '2', 'duration' => '1', 'd_type' => 'Hours' ),
	array( 'rent_type' => '2h de Reserva', 'short_desc' => '2 pessoas', 'price' => '80', 'qty' => '2', 'duration' => '2', 'd_type' => 'Hours' ),
	array( 'rent_type' => '3h de Reserva', 'short_desc' => '2 pessoas', 'price' => '110', 'qty' => '2', 'duration' => '3', 'd_type' => 'Hours' ),
	array( 'rent_type' => 'Braga Day (8h)', 'short_desc' => '2 pessoas', 'price' => '200', 'qty' => '2', 'duration' => '8', 'd_type' => 'Hours' ),
);

$variations = array(
	array(
		'field_label'    => 'Item Variation',
		'field_id'       => 'rbfw_variation_id_0',
		'selected_value' => '',
		'value'          => array(
			array(
				'name'     => '3 Pessoas',
				'quantity' => '2',
				'price'    => '',
				'prices'   => array(
					'1h de Reserva'  => '25',
					'2h de Reserva'  => '40',
					'3h de Reserva'  => '55',
					'Braga Day (8h)' => '100',
				),
			),
			array(
				'name'     => '4 Pessoas',
				'quantity' => '2',
				'price'    => '',
				'prices'   => array(
					'1h de Reserva'  => '50',
					'2h de Reserva'  => '80',
					'3h de Reserva'  => '110',
					'Braga Day (8h)' => '200',
				),
			),
		),
	),
);

$extra_services_per_option = array(
	array(
		'service_name'       => 'Motorista',
		'service_price'      => '20',
		'service_qty'        => '2',
		'service_price_type' => 'per_option',
		'service_prices'     => array(
			'1h de Reserva'  => '20',
			'2h de Reserva'  => '30',
			'3h de Reserva'  => '40',
			'Braga Day (8h)' => '80',
		),
	),
);

$extra_services_per_hour = array(
	array(
		'service_name'       => 'Motorista Hourly',
		'service_price'      => '20',
		'service_qty'        => '2',
		'service_price_type' => 'per_hour',
	),
	array(
		'service_name'       => 'Helmet Fixed',
		'service_price'      => '5',
		'service_qty'        => '2',
		'service_price_type' => 'fixed',
	),
);

try {
	/* ── 1. Helper unit checks ─────────────────────────────────────────── */
	$weights = rbfw_sd_variation_duration_units( array( '1h de Reserva' => 2 ) );
	$assert( 1 === count( $weights ) && $near( $weights['1h de Reserva'], 1.0 ), 'Single Day variation weights normalise 2 units of one option to 1.0' );

	$mixed_weights = rbfw_sd_variation_duration_units( array( '1h de Reserva' => 1, '2h de Reserva' => 1 ) );
	$assert( $near( $mixed_weights['1h de Reserva'], 0.5 ) && $near( $mixed_weights['2h de Reserva'], 0.5 ), 'Mixed Single Day options normalise to 0.5 / 0.5' );

	$timely_id = $make_item(
		array(
			'rbfw_item_type'                => 'bike_car_sd',
			'manage_inventory_as_timely'    => 'on',
			'enable_specific_duration'      => 'off',
			'rbfw_enable_time_picker'       => 'yes',
			'rbfw_item_stock_quantity_timely' => '2',
			'rbfw_bike_car_sd_data'         => $sd_options,
			'rbfw_enable_variations'        => 'yes',
			'rbfw_variations_data'          => $variations,
			'rbfw_extra_service_data'       => $extra_services_per_option,
			'rbfw_enable_security_deposit'  => 'yes',
			'rbfw_security_deposit_type'    => 'percentage',
			'rbfw_security_deposit_amount'  => '10',
		)
	);

	$assert( $near( rbfw_sd_option_hours( $timely_id, $sd_options[0] ), 1.0 ), '1h option resolves to 1 hour' );
	$assert( $near( rbfw_sd_option_hours( $timely_id, $sd_options[3] ), 8.0 ), '8h option resolves to 8 hours' );
	$assert( $near( rbfw_sd_option_hours( $timely_id, array( 'duration' => '2', 'd_type' => 'Days' ) ), 48.0 ), 'Days option converts to 48 hours' );

	/* ── 2. Braga Tuk-Tuk scenario: cart pricing matches booking page ── */
	$build_timely = static function ( $item_id, $option_name, $var_map, $svc_rows ) use ( $builder, $date ) {
		return $builder->rbfw_add_cart_item_func(
			array(),
			$item_id,
			array(
				'rbfw_bikecarsd_selected_date' => $date,
				'rbfw_start_time'              => '13:00',
				'service_type'                 => $option_name,
				'rbfw_item_quantity'           => (string) array_sum( $var_map ),
				'rbfw_variation_qty'           => array( 'rbfw_variation_id_0' => $var_map ),
				'rbfw_service_info'            => $svc_rows,
				'nonce'                        => wp_create_nonce( 'rbfw_ajax_action' ),
			)
		);
	};

	$c1 = $build_timely(
		$timely_id,
		'1h de Reserva',
		array( '3 Pessoas' => 1 ),
		array( array( 'service_name' => 'Motorista', 'service_price' => '0.01', 'service_qty' => '1' ) ) // tampered price ignored
	);
	$assert( is_array( $c1 ), '1h + 3 Pessoas x1 + Motorista x1 builds cleanly' );
	$assert( $near( $c1['rbfw_bikecarsd_duration_price'], 50.0 ), '1h duration cost is 50.00' );
	$assert( $near( $c1['rbfw_variation_surcharge'], 25.0 ), '1h 3 Pessoas x1 variation surcharge is 25.00' );
	$assert( $near( $c1['rbfw_bikecarsd_service_price'], 20.0 ), '1h Motorista per_option is 20.00 (tampered client price ignored)' );
	$assert( $near( $c1['rbfw_tp'], 95.0 ), '1h subtotal is 95.00' );
	$assert( $near( $c1['security_deposit_amount'], 9.5 ), '1h security deposit is 9.50 (10% of 95.00)' );

	// Qty 2 of the same variation must NOT multiply by qty twice (50 + 50, NOT 100 + 100)!
	$c2 = $build_timely(
		$timely_id,
		'1h de Reserva',
		array( '3 Pessoas' => 2 ),
		array( array( 'service_name' => 'Motorista', 'service_price' => '20', 'service_qty' => '1' ) )
	);
	$assert( $near( $c2['rbfw_bikecarsd_duration_price'], 100.0 ), '1h x2 duration cost is 100.00' );
	$assert( $near( $c2['rbfw_variation_surcharge'], 50.0 ), '1h x2 3 Pessoas variation surcharge is 50.00 (not quadratic 100.00)' );
	$assert( $near( $c2['rbfw_variation_info'][0]['price'], 25.0 ), 'Variation unit price stored as 25.00' );
	$assert( $near( $c2['rbfw_tp'], 170.0 ), '1h x2 + Motorista x1 subtotal is 170.00' );

	// Split variations (1 x 3 Pessoas @ +40, 1 x 4 Pessoas @ +80) on 2h de Reserva + Motorista x1 (30.00).
	$c3 = $build_timely(
		$timely_id,
		'2h de Reserva',
		array( '3 Pessoas' => 1, '4 Pessoas' => 1 ),
		array( array( 'service_name' => 'Motorista', 'service_price' => '20', 'service_qty' => '1' ) )
	);
	$assert( $near( $c3['rbfw_bikecarsd_duration_price'], 160.0 ), '2h x2 duration cost is 160.00' );
	$assert( $near( $c3['rbfw_variation_surcharge'], 120.0 ), '2h split variations = 40 + 80 = 120.00' );
	$assert( $near( $c3['rbfw_bikecarsd_service_price'], 30.0 ), '2h Motorista per_option resolves to 30.00' );
	$assert( $near( $c3['rbfw_tp'], 310.0 ), '2h split subtotal is 310.00' );

	// Braga Day (8h): Motorista per_option resolves to 80.00 x 2 qty = 160.00.
	$c8 = $build_timely(
		$timely_id,
		'Braga Day (8h)',
		array( '4 Pessoas' => 1 ),
		array( array( 'service_name' => 'Motorista', 'service_price' => '20', 'service_qty' => '2' ) )
	);
	$assert( $near( $c8['rbfw_bikecarsd_duration_price'], 200.0 ), '8h duration cost is 200.00' );
	$assert( $near( $c8['rbfw_variation_surcharge'], 200.0 ), '8h 4 Pessoas variation is 200.00' );
	$assert( $near( $c8['rbfw_bikecarsd_service_price'], 160.0 ), '8h Motorista per_option (80.00 x 2) is 160.00' );
	$assert( $near( $c8['rbfw_tp'], 560.0 ), '8h subtotal is 560.00' );

	/* ── 3. Per Hour extra service mode (including fixed start/end slots) ─ */
	$hourly_id = $make_item(
		array(
			'rbfw_item_type'                  => 'bike_car_sd',
			'manage_inventory_as_timely'      => 'on',
			'enable_specific_duration'        => 'off',
			'rbfw_enable_time_picker'         => 'yes',
			'rbfw_item_stock_quantity_timely' => '4',
			'rbfw_bike_car_sd_data'           => $sd_options,
			'rbfw_extra_service_data'         => $extra_services_per_hour,
		)
	);
	$h_3 = $builder->rbfw_add_cart_item_func(
		array(),
		$hourly_id,
		array(
			'rbfw_bikecarsd_selected_date' => $date,
			'rbfw_start_time'              => '10:00',
			'service_type'                 => '3h de Reserva',
			'rbfw_item_quantity'           => '1',
			'rbfw_service_info'            => array(
				array( 'service_name' => 'Motorista Hourly', 'service_price' => '1', 'service_qty' => '1' ),
				array( 'service_name' => 'Helmet Fixed', 'service_price' => '1', 'service_qty' => '2' ),
			),
			'nonce'                        => wp_create_nonce( 'rbfw_ajax_action' ),
		)
	);
	$assert( $near( $h_3['rbfw_bikecarsd_service_price'], 70.0 ), 'Per Hour (20 x 3h = 60) + Fixed (5 x 2 = 10) = 70.00' );

	// Fixed start/end slot (enable_specific_duration = on), including overnight slot.
	$slot_options = array(
		array( 'rent_type' => 'Morning', 'short_desc' => '', 'price' => '60', 'start_time' => '09:00', 'end_time' => '12:00' ),
		array( 'rent_type' => 'Night', 'short_desc' => '', 'price' => '90', 'start_time' => '22:00', 'end_time' => '02:00' ),
	);
	$slot_id = $make_item(
		array(
			'rbfw_item_type'                  => 'bike_car_sd',
			'manage_inventory_as_timely'      => 'on',
			'enable_specific_duration'        => 'on',
			'rbfw_item_stock_quantity_timely' => '4',
			'rbfw_bike_car_sd_data'           => $slot_options,
			'rbfw_extra_service_data'         => $extra_services_per_hour,
		)
	);
	$assert( $near( rbfw_sd_option_hours( $slot_id, $slot_options[0] ), 3.0 ), 'Specific slot 09:00-12:00 resolves to 3 hours' );
	$assert( $near( rbfw_sd_option_hours( $slot_id, $slot_options[1] ), 4.0 ), 'Overnight slot 22:00-02:00 resolves to 4 hours' );
	$slot_cart = $builder->rbfw_add_cart_item_func(
		array(),
		$slot_id,
		array(
			'rbfw_bikecarsd_selected_date' => $date,
			'rbfw_start_time'              => '22:00',
			'service_type'                 => 'Night',
			'rbfw_item_quantity'           => '1',
			'rbfw_service_info'            => array(
				array( 'service_name' => 'Motorista Hourly', 'service_qty' => '1' ),
			),
			'nonce'                        => wp_create_nonce( 'rbfw_ajax_action' ),
		)
	);
	$assert( $near( $slot_cart['rbfw_bikecarsd_service_price'], 80.0 ), 'Overnight 4h slot prices Per Hour service at 20 x 4 = 80.00' );

	/* ── 4. Non-timely Single Day (single_day_info.php payload) ─────────── */
	$rows_id = $make_item(
		array(
			'rbfw_item_type'             => 'bike_car_sd',
			'manage_inventory_as_timely' => 'off',
			'rbfw_enable_time_picker'    => 'yes',
			'rbfw_bike_car_sd_data'      => $sd_options,
			'rbfw_enable_variations'     => 'yes',
			'rbfw_variations_data'       => $variations,
			'rbfw_extra_service_data'    => $extra_services_per_option,
		)
	);
	$rows_cart = $builder->rbfw_add_cart_item_func(
		array(),
		$rows_id,
		array(
			'rbfw_bikecarsd_selected_date' => $date,
			'rbfw_start_time'              => '10:00',
			'rbfw_bikecarsd_info'          => array( array( 'rent_type' => '1h de Reserva', 'qty' => '2' ) ),
			'rbfw_variation_qty'           => array( 'rbfw_variation_id_0' => array( '3 Pessoas' => '2' ) ),
			'rbfw_service_info'            => array( array( 'service_name' => 'Motorista', 'service_qty' => '1' ) ),
			'nonce'                        => wp_create_nonce( 'rbfw_ajax_action' ),
		)
	);
	$assert( is_array( $rows_cart ) && $near( $rows_cart['rbfw_variation_surcharge'], 50.0 ), 'Non-timely qty 2 variation surcharge is 50.00 (not 100.00)' );
	$assert( $near( $rows_cart['rbfw_bikecarsd_service_price'], 20.0 ), 'Non-timely Motorista per_option is 20.00' );

	/* ── 5. Display helper parity (thank you / email / order meta) ─────── */
	$svc_display = $sd_helper->rbfw_get_bikecarsd_service_info( $timely_id, array( 'Motorista' => 1 ), array( '2h de Reserva' => 1 ) );
	$assert( isset( $svc_display['Motorista'] ) && false !== strpos( wp_strip_all_tags( $svc_display['Motorista'] ), '30' ), 'rbfw_get_bikecarsd_service_info displays resolved 2h rate (30)' );

	/* ── 6. Admin save, validation, reordering, and authorisation checks ─ */
	$admin_id = wp_insert_user(
		array(
			'user_login' => 'rbfw_test_admin_' . wp_rand( 1000, 9999 ),
			'user_pass'  => wp_generate_password(),
			'role'       => 'administrator',
		)
	);
	$sub_id = wp_insert_user(
		array(
			'user_login' => 'rbfw_test_sub_' . wp_rand( 1000, 9999 ),
			'user_pass'  => wp_generate_password(),
			'role'       => 'subscriber',
		)
	);
	$created_users[] = $admin_id;
	$created_users[] = $sub_id;

	// Build with row reordering + invalid types + negative prices + stale key preservation.
	$built_rows = RBFW_Extra_Service::build_extra_service_rows_from_input(
		array(
			'service_name'       => array( 'Helmet', 'Driver', '' ),
			'service_price'      => array( '-5', '', '99' ),
			'service_qty'        => array( '4', '2', '1' ),
			'service_price_type' => array( '<script>xss</script>', 'per_option', 'per_hour' ),
			'service_row_key'    => array( 'rk_1', 'rk_0', '__ROW_KEY__' ),
			'service_prices'     => array(
				'rk_0' => array( '1h de Reserva' => '20', '2h de Reserva' => '-10', 'Bad' => 'abc' ),
			),
		),
		$timely_id,
		'bike_car_sd'
	);
	$assert( 2 === count( $built_rows ), 'Empty template row is skipped on save' );
	$assert( '0' === $built_rows[0]['service_price'] && ! isset( $built_rows[0]['service_price_type'] ), 'Negative price clamps to 0 and invalid price_type normalizes to fixed' );
	$assert( 'per_option' === $built_rows[1]['service_price_type'] && '20' === $built_rows[1]['service_prices']['1h de Reserva'] && '0' === $built_rows[1]['service_prices']['2h de Reserva'], 'Reordered row_key resolves per_option prices cleanly' );
	$assert( ! isset( $built_rows[1]['service_prices']['Bad'] ), 'Non-numeric option price is dropped' );
	$assert( '0' === $built_rows[1]['service_price'], 'Fallback service_price uses min(option_prices) when flat input is blank' );

	// Subscriber cannot save extra services.
	$es_admin = new RBFW_Extra_Service();
	wp_set_current_user( $sub_id );
	$_POST = array(
		'rbfw_ticket_type_nonce' => wp_create_nonce( 'rbfw_ticket_type_nonce' ),
		'rbfw_item_type'         => 'bike_car_sd',
		'service_name'           => array( 'Hacked' ),
		'service_price'          => array( '1' ),
	);
	$es_admin->settings_save( $timely_id );
	$after_sub = get_post_meta( $timely_id, 'rbfw_extra_service_data', true );
	$assert( 'Motorista' === $after_sub[0]['service_name'], 'Subscriber cannot overwrite rbfw_extra_service_data' );

	// Invalid nonce cannot save.
	wp_set_current_user( $admin_id );
	$_POST['rbfw_ticket_type_nonce'] = 'invalid_nonce';
	$es_admin->settings_save( $timely_id );
	$after_bad_nonce = get_post_meta( $timely_id, 'rbfw_extra_service_data', true );
	$assert( 'Motorista' === $after_bad_nonce[0]['service_name'], 'Invalid nonce cannot overwrite rbfw_extra_service_data' );

	// Valid admin save stores per_hour + per_option.
	$_POST = array(
		'rbfw_ticket_type_nonce' => wp_create_nonce( 'rbfw_ticket_type_nonce' ),
		'rbfw_item_type'         => 'bike_car_sd',
		'service_name'           => array( 'Motorista' ),
		'service_price'          => array( '25' ),
		'service_qty'            => array( '3' ),
		'service_price_type'     => array( 'per_hour' ),
		'service_row_key'        => array( '0' ),
	);
	$es_admin->settings_save( $timely_id );
	$after_admin = get_post_meta( $timely_id, 'rbfw_extra_service_data', true );
	$assert( 'per_hour' === $after_admin[0]['service_price_type'] && '25' === $after_admin[0]['service_price'], 'Authorized admin save persists per_hour extra service' );

	/* ── 7. PRO Booking Edit integration (if PRO is active) ─────────────── */
	if ( class_exists( 'RBFW_Booking_Edit_Model' ) ) {
		update_post_meta( $timely_id, 'rbfw_extra_service_data', $extra_services_per_option );
		$calc = RBFW_Booking_Edit_Model::calculate(
			array(
				'item_id'      => $timely_id,
				'quantity'     => 1,
				'dates'        => array( 'start_date' => $date, 'end_date' => $date, 'start_time' => '13:00', 'end_time' => '15:00' ),
				'types'        => array( '2h de Reserva' => 1 ),
				'services'     => array( 'Motorista' => 1 ),
				'cat_services' => array(),
				'variations'   => array(),
				'money'        => array( 'management_price' => 0, 'discount' => 0 ),
			)
		);
		$assert( $near( $calc['service_cost'], 30.0 ) && $near( $calc['duration_cost'], 80.0 ), 'PRO Booking_Edit_Model::calculate() prices 2h Motorista at 30.00' );
	}

	WP_CLI::success( "All {$checks} checks passed." );
} finally {
	$_POST = array();
	wp_set_current_user( 0 );
	foreach ( $created_posts as $pid ) {
		$linked = (int) get_post_meta( $pid, 'link_wc_product', true );
		wp_delete_post( $pid, true );
		if ( $linked && $linked !== $pid ) {
			wp_delete_post( $linked, true );
		}
	}
	foreach ( $created_users as $uid ) {
		wp_delete_user( $uid );
	}
	if ( null !== $saved_rbfw ) {
		$GLOBALS['rbfw'] = $saved_rbfw;
	}
}
