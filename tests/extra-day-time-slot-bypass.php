<?php
/**
 * Regression test: rbfw_enable_time_slot cannot be spoofed to bypass Count Extra Day.
 *
 * Run via:
 *   wp --path=/var/www/html/magepeople eval-file wp-content/plugins/booking-and-rental-manager-for-woocommerce/tests/extra-day-time-slot-bypass.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

$pass = 0;
$fail = 0;
$ids  = array();

$assert = static function ( $cond, $label ) use ( &$pass, &$fail ) {
	if ( $cond ) {
		$pass++;
		echo "[PASS] {$label}\n";
	} else {
		$fail++;
		echo "[FAIL] {$label}\n";
	}
};

$make_item = static function ( $time_picker, $with_variations = false ) use ( &$ids ) {
	$id = wp_insert_post( array(
		'post_type'   => 'rbfw_item',
		'post_status' => 'publish',
		'post_title'  => 'Extra Day Bypass Test Item',
	) );
	$meta = array(
		'rbfw_item_type'           => 'bike_car_md',
		'rbfw_enable_daily_rate'   => 'yes',
		'rbfw_daily_rate'          => 100,
		'rbfw_enable_hourly_rate'  => 'no',
		'rbfw_enable_time_picker'  => $time_picker,
		'rbfw_item_stock_quantity' => 10,
	);
	if ( $with_variations ) {
		$meta['rbfw_enable_variations'] = 'yes';
		$meta['rbfw_variations_data']   = array(
			array(
				'field_label'    => 'Rack',
				'field_id'       => 'rbfw_variation_id_0',
				'selected_value' => '',
				'value'          => array(
					array(
						'name'     => 'Roof Rack',
						'quantity' => '5',
						'prices'   => array( 'daily' => '10' ),
					),
				),
			),
		);
	}
	foreach ( $meta as $k => $v ) {
		update_post_meta( $id, $k, $v );
	}
	$ids[] = $id;
	return $id;
};

if ( ! class_exists( 'RBFW_Woocommerce' ) ) {
	require_once WP_PLUGIN_DIR . '/booking-and-rental-manager-for-woocommerce/Frontend/RBFW_Woocommerse.php';
}

$saved_rbfw      = $GLOBALS['rbfw'] ?? null;
$GLOBALS['rbfw'] = $saved_rbfw ?: ( new ReflectionClass( 'MageRBFWClass' ) )->newInstanceWithoutConstructor();
$builder         = new RBFW_Woocommerce( false );
$ajax            = new RBFW_BikeCarMd_Function();

$start = '2026-12-10';
$end   = '2026-12-13';

try {
	$date_only_item = $make_item( 'no', false );
	$var_item       = $make_item( 'no', true );
	$timed_item     = $make_item( 'yes', false );

	$base_post = static function ( $id, $extra = array() ) use ( $start, $end ) {
		return array_merge( array(
			'rbfw_post_id'           => $id,
			'rbfw_pickup_start_date' => $start,
			'rbfw_pickup_end_date'   => $end,
			'rbfw_pickup_start_time' => '10:00',
			'rbfw_pickup_end_time'   => '10:00',
			'rbfw_item_quantity'     => '1',
			'nonce'                  => wp_create_nonce( 'rbfw_ajax_action' ),
		), $extra );
	};

	// 1. Control: rbfw_enable_time_slot = 'no' -> 4 days = $400.
	$c_no = $builder->rbfw_add_cart_item_func( array(), $date_only_item, $base_post( $date_only_item, array( 'rbfw_enable_time_slot' => 'no' ) ) );
	$assert( is_array( $c_no ) && abs( (float) $c_no['rbfw_tp'] - 400.0 ) < 0.01, 'date-only item with rbfw_enable_time_slot=no bills $400' );

	// 2. Attack: rbfw_enable_time_slot = 'yes' on date-only item -> still $400.
	$c_yes = $builder->rbfw_add_cart_item_func( array(), $date_only_item, $base_post( $date_only_item, array( 'rbfw_enable_time_slot' => 'yes' ) ) );
	$assert( is_array( $c_yes ) && abs( (float) $c_yes['rbfw_tp'] - 400.0 ) < 0.01, 'date-only item ignores tampered rbfw_enable_time_slot=yes and bills $400' );

	// 3. Attack: rbfw_enable_time_slot omitted -> still $400.
	$c_omit = $builder->rbfw_add_cart_item_func( array(), $date_only_item, $base_post( $date_only_item ) );
	$assert( is_array( $c_omit ) && abs( (float) $c_omit['rbfw_tp'] - 400.0 ) < 0.01, 'date-only item with omitted rbfw_enable_time_slot bills $400' );

	// 4. Attack: rbfw_enable_time_slot = 'off' -> still $400.
	$c_off = $builder->rbfw_add_cart_item_func( array(), $date_only_item, $base_post( $date_only_item, array( 'rbfw_enable_time_slot' => 'off' ) ) );
	$assert( is_array( $c_off ) && abs( (float) $c_off['rbfw_tp'] - 400.0 ) < 0.01, 'date-only item with rbfw_enable_time_slot=off bills $400' );

	// 5. Variation surcharge on date-only item with tampered rbfw_enable_time_slot=yes -> 4 days * $10 = $40 surcharge ($440 total).
	$c_var = $builder->rbfw_add_cart_item_func( array(), $var_item, $base_post( $var_item, array(
		'rbfw_enable_time_slot' => 'yes',
		'rbfw_variation_qty'    => array( 'rbfw_variation_id_0' => array( 'Roof Rack' => '1' ) ),
	) ) );
	$assert( is_array( $c_var ) && abs( (float) $c_var['rbfw_variation_surcharge'] - 40.0 ) < 0.01 && abs( (float) $c_var['rbfw_tp'] - 440.0 ) < 0.01, 'variation surcharge bills 4 days ($40) even with tampered rbfw_enable_time_slot=yes' );

	// 6. Legitimate timed item with rbfw_enable_time_slot = 'yes' -> 3 days = $300.
	$t_yes = $builder->rbfw_add_cart_item_func( array(), $timed_item, $base_post( $timed_item, array( 'rbfw_enable_time_slot' => 'yes' ) ) );
	$assert( is_array( $t_yes ) && abs( (float) $t_yes['rbfw_tp'] - 300.0 ) < 0.01, 'timed item with rbfw_enable_time_slot=yes bills 3 days ($300)' );

	// 7. Timed item via date-only search quick-add (rbfw_enable_time_slot = 'no') -> 4 days = $400.
	$t_no = $builder->rbfw_add_cart_item_func( array(), $timed_item, $base_post( $timed_item, array( 'rbfw_enable_time_slot' => 'no' ) ) );
	$assert( is_array( $t_no ) && abs( (float) $t_no['rbfw_tp'] - 400.0 ) < 0.01, 'timed item with search quick-add rbfw_enable_time_slot=no bills 4 days ($400)' );

	// 8. Live AJAX price calculator with tampered rbfw_enable_time_slot=yes -> quotes $400.
	$_POST = array(
		'nonce'                 => wp_create_nonce( 'rbfw_bikecarmd_ajax_price_calculation_action' ),
		'post_id'               => $date_only_item,
		'pickup_date'           => $start,
		'dropoff_date'          => $end,
		'pickup_time'           => '',
		'dropoff_time'          => '',
		'rbfw_enable_time_slot' => 'yes',
		'item_quantity'         => 1,
	);
	$_REQUEST = $_POST;
	$die = static function () {
		return static function () {
			throw new RuntimeException( 'ajax-die' );
		};
	};
	add_filter( 'wp_die_ajax_handler', $die );
	add_filter( 'wp_doing_ajax', '__return_true' );
	ob_start();
	try {
		$ajax->rbfw_md_duration_price_calculation_ajax();
	} catch ( RuntimeException $e ) {
		// expected
	}
	$ajax_out = ob_get_clean();
	remove_filter( 'wp_die_ajax_handler', $die );
	$ajax_json = json_decode( $ajax_out, true );
	$assert( is_array( $ajax_json ) && isset( $ajax_json['total_price'] ) && abs( (float) $ajax_json['total_price'] - 400.0 ) < 0.01, 'live AJAX price calculator ignores tampered rbfw_enable_time_slot=yes ($400)' );

	// 9. Native Quote path with tampered rbfw_enable_time_slot=yes -> quotes $400.
	if ( class_exists( 'RBFW_Native_Quote' ) ) {
		$quote = RBFW_Native_Quote::build( $date_only_item, $base_post( $date_only_item, array( 'rbfw_enable_time_slot' => 'yes' ) ) );
		$assert( ! is_wp_error( $quote ) && isset( $quote['subtotal'] ) && abs( (float) $quote['subtotal'] - 400.0 ) < 0.01, 'Native Quote ignores tampered rbfw_enable_time_slot=yes ($400)' );
	}
} finally {
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
}

echo "\nSummary: {$pass} passed, {$fail} failed\n";
if ( $fail > 0 ) {
	exit( 1 );
}
