<?php
/**
 * Run on a development site with WooCommerce active:
 * wp eval-file wp-content/plugins/booking-and-rental-manager-for-woocommerce/tests/booking-range-limit.php
 *
 * Prices and stock are worked out day by day, and the public booking endpoints passed any
 * posted dates to that code. Expected: every public entry point refuses dates that are not
 * real dates, are out of order, or are further apart than rbfw_max_booking_range_days();
 * normal bookings, up to and including the limit, keep working.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}
if ( ! function_exists( 'WC' ) ) {
	WP_CLI::error( 'WooCommerce is not active.' );
}

$checks = 0;
$failed = 0;
$assert = static function ( $condition, $message ) use ( &$checks, &$failed ) {
	++$checks;
	if ( ! $condition ) {
		++$failed;
	}
	WP_CLI::log( ( $condition ? 'PASS ' : 'FAIL ' ) . $message );
};

$saved_rbfw      = $GLOBALS['rbfw'] ?? null;
$GLOBALS['rbfw'] = $saved_rbfw ?: ( new ReflectionClass( 'MageRBFWClass' ) )->newInstanceWithoutConstructor();
$mode_filter     = static function () {
	return array( RBFW_Function::MODE_KEY => 'woocommerce' );
};
add_filter( 'pre_option_' . RBFW_Function::MODE_OPTION, $mode_filter );
if ( ! WC()->cart ) {
	wc_load_cart();
}

// Admin-ajax without a web server: wp_die() becomes an exception, the output is returned.
$die = static function () {
	return static function () {
		throw new RuntimeException( 'wp_die' );
	};
};
add_filter( 'wp_doing_ajax', '__return_true' );
add_filter( 'wp_die_ajax_handler', $die );
add_filter( 'wp_die_handler', $die );
wp_set_current_user( 0 );

$ajax = static function ( $action, $nonce, $data ) {
	$saved    = array( $_POST, $_REQUEST );
	$_POST    = wp_slash( array_merge( array( 'action' => $action, 'nonce' => wp_create_nonce( $nonce ) ), $data ) );
	$_REQUEST = $_POST;
	$level    = ob_get_level();
	ob_start();
	try {
		do_action( 'wp_ajax_nopriv_' . $action );
		$error = '';
	} catch ( Throwable $e ) {
		$error = 'wp_die' === $e->getMessage() ? '' : get_class( $e ) . ': ' . $e->getMessage();
	}
	$body = '';
	while ( ob_get_level() > $level ) {
		$body = ob_get_clean() . $body;
	}
	list( $_POST, $_REQUEST ) = $saved;
	$json = json_decode( $body, true );

	return array(
		'body'    => $body,
		'json'    => is_array( $json ) ? $json : array(),
		'error'   => $error,
		// Refused with a message, not a crash and not an answer.
		'refused' => '' === $error && is_array( $json ) && isset( $json['success'], $json['data']['message'] ) && false === $json['success'],
	);
};

$posts = array();
$make  = static function ( $title, $meta ) use ( &$posts ) {
	$id      = wp_insert_post( array( 'post_type' => 'rbfw_item', 'post_status' => 'publish', 'post_title' => $title ) );
	$posts[] = $id;
	foreach ( $meta as $key => $value ) {
		update_post_meta( $id, $key, $value );
	}

	return $id;
};

try {
	$md = $make( 'RBFW range MD', array(
		'rbfw_item_type'              => 'bike_car_md',
		'rbfw_enable_daily_rate'      => 'yes',
		'rbfw_daily_rate'             => 10,
		'rbfw_item_stock_quantity'    => 5,
		'rbfw_enable_start_end_date'  => 'yes',
		'rbfw_enable_time_picker'     => 'no',
		'rbfw_service_category_price' => array( array( 'cat_title' => 'Extras', 'cat_services' => array( array( 'title' => 'Seat', 'price' => 3, 'service_price_type' => 'day_wise', 'stock_quantity' => 20 ) ) ) ),
		'rbfw_extra_service_data'     => array( array( 'service_name' => 'Lock', 'service_price' => 2, 'service_qty' => 4 ) ),
	) );
	$var = $make( 'RBFW range variations', array(
		'rbfw_item_type'             => 'bike_car_md',
		'rbfw_enable_daily_rate'     => 'yes',
		'rbfw_daily_rate'            => 10,
		'rbfw_enable_start_end_date' => 'yes',
		'rbfw_enable_time_picker'    => 'no',
		'rbfw_enable_variations'     => 'yes',
		'rbfw_variations_data'       => array( array( 'field_label' => 'Size', 'field_id' => 'size', 'value' => array( array( 'name' => 'Small', 'quantity' => 5, 'prices' => array( 'daily' => 2 ) ) ) ) ),
	) );
	$resort = $make( 'RBFW range resort', array(
		'rbfw_item_type'                  => 'resort',
		'rbfw_enable_resort_daylong_price' => 'yes',
		'rbfw_resort_room_data'           => array( array( 'room_type' => 'Deluxe', 'rbfw_room_daylong_rate' => 40, 'rbfw_room_daynight_rate' => 90, 'rbfw_room_available_qty' => 3, 'rbfw_room_image' => '', 'rbfw_room_desc' => '' ) ),
	) );
	$multi = $make( 'RBFW range multiple items', array(
		'rbfw_item_type'      => 'multiple_items',
		'pricing_types'       => array( 'daily' => 'on', 'monthly' => 'on' ),
		'multiple_items_info' => array( array( 'item_name' => 'Tent', 'daily_price' => 7, 'hourly_price' => 1, 'weekly_price' => 40, 'monthly_price' => 100, 'available_qty' => 6 ) ),
	) );
	$timely = $make( 'RBFW range timely', array(
		'rbfw_item_type'                  => 'bike_car_sd',
		'manage_inventory_as_timely'      => 'on',
		'rbfw_item_stock_quantity_timely' => 4,
		'rbfw_bike_car_sd_data'           => array( array( 'rent_type' => 'Hour', 'price' => 5, 'duration' => 1, 'd_type' => 'Hours' ) ),
	) );

	$limit = 1100;
	$day   = static function ( $n, $from = '2030-01-01' ) {
		return gmdate( 'Y-m-d', strtotime( $from . ' UTC' ) + $n * DAY_IN_SECONDS );
	};
	$start = '2030-01-01';
	$bad   = array(
		'one day over the limit' => array( $start, $day( $limit + 1 ) ),
		'ten years'              => array( $start, '2040-01-01' ),
		'reversed dates'         => array( '2040-01-01', $start ),
		'relative text'          => array( $start, $start . ' +2 day' ),
		'padded relative text'   => array( $start, $start . str_repeat( ' +0day', 50 ) ),
		'an impossible date'     => array( $start, '2030-02-31' ),
		'a missing end date'     => array( $start, '' ),
	);

	$ranged = array(
		'multi-day price'     => array( 'rbfw_bikecarmd_ajax_price_calculation', 'rbfw_bikecarmd_ajax_price_calculation_action', array( 'post_id' => $md, 'item_quantity' => 1 ), 'pickup_date', 'dropoff_date' ),
		'resort availability' => array( 'rbfw_check_resort_availibility', 'rbfw_check_resort_availibility_action', array( 'post_id' => $resort ), 'checkin_date', 'checkout_date' ),
		'resort room price'   => array( 'rbfw_room_price_calculation', 'rbfw_ajax_action', array( 'post_id' => $resort, 'room_price_arr' => array( array( 'data_qty' => 1, 'data_price' => 90 ) ) ), 'checkin_date', 'checkout_date' ),
		'resort day prices'   => array( 'rbfw_get_resort_sessional_day_wise_price', 'rbfw_get_resort_sessional_day_wise_price_action', array( 'post_id' => $resort, 'price' => 90, 'total_days' => 5, 'room_type' => 'Deluxe', 'active_tab' => 'daynight' ), 'checkin_date', 'checkout_date' ),
	);
	foreach ( $ranged as $name => $e ) {
		foreach ( $bad as $case => $dates ) {
			$r = $ajax( $e[0], $e[1], $e[2] + array( $e[3] => $dates[0], $e[4] => $dates[1] ) );
			$assert( $r['refused'], "$name refuses $case" . ( $r['error'] ? ' [' . $r['error'] . ']' : '' ) );
		}
		foreach ( array( 'a two-night booking' => 2, 'the longest allowed booking' => $limit, 'a same-day booking' => 0 ) as $case => $days ) {
			$r = $ajax( $e[0], $e[1], $e[2] + array( $e[3] => $start, $e[4] => $day( $days ) ) );
			$assert( '' === $r['error'] && ! $r['refused'] && strlen( $r['body'] ) > 100, "$name still answers $case" . ( $r['error'] ? ' [' . $r['error'] . ']' : '' ) );
		}
	}

	$md_price = static function ( $data ) use ( $ajax, $md ) {
		return $ajax( 'rbfw_bikecarmd_ajax_price_calculation', 'rbfw_bikecarmd_ajax_price_calculation_action', $data + array( 'post_id' => $md, 'item_quantity' => 1, 'pickup_date' => '2030-01-01', 'dropoff_date' => '2030-01-03' ) );
	};
	$plain = $md_price( array() )['json'];
	$assert( isset( $plain['duration_price'] ) && abs( $plain['duration_price'] - 30 ) < 0.01 && 5 === (int) $plain['max_available_qty']['remaining_stock'], 'multi-day price and stock are unchanged for a normal booking' );
	$moved = $md_price( array( 'dropoff_time' => '+20 year' ) )['json'];
	$assert( isset( $moved['duration_price'] ) && (float) $moved['duration_price'] === (float) $plain['duration_price'], 'a posted time cannot move the return date' );
	$timed = $md_price( array( 'pickup_time' => '10:00 am', 'dropoff_time' => '14:30' ) )['json'];
	$assert( isset( $timed['duration_price'] ) && $timed['duration_price'] > 0, 'clock times are still accepted' );

	// One value repeated under many field ids is priced once and still adds up.
	$runs    = 0;
	$counter = static function ( $info ) use ( &$runs ) {
		++$runs;
		return $info;
	};
	add_filter( 'rbfw_md_duration_price_info', $counter );
	$rows = array();
	for ( $i = 0; $i < 20; $i++ ) {
		$rows[ 'f' . $i ] = array( 'Small' => 1 );
	}
	$repeat = $ajax( 'rbfw_bikecarmd_ajax_price_calculation', 'rbfw_bikecarmd_ajax_price_calculation_action', array( 'post_id' => $var, 'item_quantity' => 1, 'pickup_date' => $start, 'dropoff_date' => $day( 2 ), 'rbfw_variation_qty' => $rows ) );
	remove_filter( 'rbfw_md_duration_price_info', $counter );
	$assert( $runs <= 2 && isset( $repeat['json']['variation_price'] ) && abs( $repeat['json']['variation_price'] - 120 ) < 0.01, "a repeated variation is priced once ($runs price runs)" );

	// Multiple Items posts the date as displayed.
	$mi = static function ( $data ) use ( $ajax, $multi ) {
		return $ajax( 'rbfw_multi_items_ajax_price_calculation', 'rbfw_multi_items_ajax_price_calculation_action', $data + array( 'post_id' => $multi, 'pickup_date' => 'January 1, 2030', 'durationType' => 'daily', 'durationQty' => '3', 'rbfw_duration_price' => '21' ) );
	};
	$ok = $mi( array() );
	$assert( 3 === (int) ( $ok['json']['total_days'] ?? 0 ) && 6 === (int) ( $ok['json']['max_available_qty']['extra_service_instock'][0] ?? 0 ), 'multiple items still prices a displayed date' );
	$assert( $mi( array( 'durationQty' => '1101' ) )['refused'], 'multiple items refuses a duration over the limit' );
	$assert( $mi( array( 'durationType' => 'monthly', 'durationQty' => '999' ) )['refused'], 'multiple items refuses 999 months' );
	$assert( $mi( array( 'pickup_date' => 'not a date' ) )['refused'], 'multiple items refuses an unreadable date' );
	$assert( $mi( array( 'pickup_date' => '2030-01-01' . str_repeat( ' +0day', 50 ) ) )['refused'], 'multiple items refuses padded date text' );

	// Date search.
	$search = static function ( $end, $action = 'rbfw_booking_search_results', $extra = array() ) use ( $ajax ) {
		return $ajax( $action, 'rbfw_booking_search_action', $extra + array( 'start' => '2030-01-01', 'end' => $end ) );
	};
	$assert( $search( '2040-01-01' )['refused'], 'date search refuses ten years' );
	$assert( true === ( $search( '2030-01-03' )['json']['success'] ?? null ), 'date search still answers a normal range' );
	$quick = $search( '2040-01-01', 'rbfw_booking_quick_add', array( 'item_id' => $md, 'qty' => 1 ) );
	$assert( $quick['refused'] && false !== strpos( $quick['json']['data']['message'], (string) $limit ), 'quick add refuses ten years' );

	// Location stock and the single-day endpoints.
	$long = '2030-01-01' . str_repeat( ' +0day', 50 );
	$assert( $ajax( 'rbfw_location_stock_info', 'rbfw_location_stock_info_action', array( 'post_id' => $md, 'start_date' => $start, 'end_date' => $long ) )['refused'], 'location stock refuses padded date text' );
	$assert( $ajax( 'rbfw_bikecarsd_sold_out_times', 'rbfw_bikecarsd_sold_out_times_action', array( 'post_id' => $timely, 'selected_date' => $long ) )['refused'], 'sold-out times refuses padded date text' );
	$assert( $ajax( 'rbfw_service_type_timely_stock', 'rbfw_service_type_timely_stock_action', array( 'post_id' => $timely, 'rbfw_bikecarsd_selected_date' => $long ) )['refused'], 'timely stock refuses padded date text' );
	$slots = array( '10:00', '10:00', '2:30 PM', '10:00 +1 day', 'x' );
	for ( $i = 0; $i < 600; $i++ ) {
		$slots[] = sprintf( '%02d:%02d:%02d', $i % 24, $i % 60, intdiv( $i, 60 ) );
	}
	$avail = $ajax( 'rbfw_sd_pickup_times_availability', 'rbfw_service_type_timely_stock_action', array( 'post_id' => $timely, 'selected_date' => $start, 'times' => $slots ) )['json']['data']['avail'] ?? array();
	$assert( count( $avail ) > 1 && count( $avail ) <= 288 && ! isset( $avail['x'], $avail['10:00 +1 day'] ) && 4 === ( $avail['10:00']['Hour'] ?? null ) && 4 === ( $avail['2:30 PM']['Hour'] ?? null ), 'slot availability checks real times only, at most a day of them (' . count( $avail ) . ')' );
	$list = $ajax( 'rbfw_timely_variation_price_calculation', 'rbfw_ajax_action', array( 'post_id' => $timely, 'service_price' => '5', 'rbfw_bikecarsd_selected_date' => $start, 'start_time' => '10:00', 'duration' => 1, 'd_type' => 'Hours', 'available_quantity' => 5000 ) );
	$assert( 4 === substr_count( $list['body'], '<option value="' ), 'the quantity list stops at the item stock (' . substr_count( $list['body'], '<option value="' ) . ' options)' );

	// The cart and the standalone checkout share this builder.
	$builder = new RBFW_Woocommerce( false );
	$cart    = static function ( $item, $data ) use ( $builder ) {
		$data['nonce'] = wp_create_nonce( 'rbfw_ajax_action' );
		$saved         = $_POST;
		$_POST         = wp_slash( $data );
		try {
			return $builder->rbfw_add_cart_item_func( array(), $item, $data );
		} catch ( Throwable $e ) {
			return $e;
		} finally {
			$_POST = $saved;
		}
	};
	$code = static function ( $result ) {
		return is_wp_error( $result ) ? $result->get_error_code() : ( is_array( $result ) ? 'priced' : ( is_object( $result ) ? get_class( $result ) . ' ' . $result->getMessage() : gettype( $result ) ) );
	};
	$md_line = array( 'rbfw_pickup_start_date' => $start, 'rbfw_pickup_end_date' => $day( 2 ), 'rbfw_item_quantity' => 1 );
	$rs_line = array( 'rbfw_start_datetime' => $start, 'rbfw_end_datetime' => $day( 2 ), 'rbfw_room_info' => array( array( 'room_type' => 'Deluxe', 'room_qty' => 1, 'room_price' => 90 ) ) );
	$mi_line = array( 'rbfw_pickup_start_date' => $start, 'durationType' => 'daily', 'durationQty' => 3, 'multiple_items_info' => array( array( 'item_name' => 'Tent', 'item_qty' => 1 ) ) );
	foreach ( array(
		'multi-day: normal'            => array( $md, $md_line, 'priced' ),
		'multi-day: ten years'         => array( $md, array( 'rbfw_pickup_end_date' => '2040-01-01' ) + $md_line, 'rbfw_booking_too_long' ),
		'multi-day: moved by the time' => array( $md, array( 'rbfw_pickup_end_time' => '+20 year' ) + $md_line, 'rbfw_booking_too_long' ),
		'multi-day: padded text'       => array( $md, array( 'rbfw_pickup_end_date' => $long ) + $md_line, 'rbfw_booking_too_long' ),
		'multi-day: reversed'          => array( $md, array( 'rbfw_pickup_end_date' => '2029-12-30' ) + $md_line, 'rbfw_invalid_dates' ),
		'resort: normal'               => array( $resort, $rs_line, 'priced' ),
		'resort: ten years'            => array( $resort, array( 'rbfw_end_datetime' => '2040-01-01' ) + $rs_line, 'rbfw_booking_too_long' ),
		'multiple items: normal'       => array( $multi, $mi_line, 'priced' ),
		'multiple items: 5000 days'    => array( $multi, array( 'durationQty' => 5000 ) + $mi_line, 'rbfw_booking_too_long' ),
		'multiple items: moved'        => array( $multi, array( 'rbfw_pickup_start_time' => '+20 year' ) + $mi_line, 'rbfw_booking_too_long' ),
	) as $name => $c ) {
		$got = $code( $cart( $c[0], $c[1] ) );
		$assert( $c[2] === $got, "cart $name => $got" );
	}

	// The shared functions protect themselves when another caller forgets to.
	$assert( 0 === ( rbfw_get_multiple_date_available_qty( $md, $start, '2040-01-01', '', $start, '2040-01-01' )['remaining_stock'] ?? null ), 'stock over the limit is zero' );
	$assert( array() === ( rbfw_get_multi_items_available_qty( $multi, $start, '2040-01-01' )['extra_service_instock'] ?? null ), 'multiple items stock over the limit is empty' );
	$assert( 0 === (int) rbfw_get_multiple_date_es_available_qty( $md, $start, '2040-01-01', 'Lock' ) && 4 === (int) rbfw_get_multiple_date_es_available_qty( $md, $start, '2030-01-03', 'Lock' ), 'add-on stock is zero over the limit, unchanged below it' );
	$assert( 0 === (int) rbfw_md_duration_price_calculation( $md, $start, '2040-01-01', $start, '2040-01-01', '', '', 'no' )['total_days'], 'the price engine does not walk ten years' );
	$assert( null === rbfw_resort_room_stay_price( $resort, 'Deluxe', 'daynight', $start, '2040-01-01' ), 'the resort stay price does not walk ten years' );
	$assert( 3653 === count( getAllDates( $start, '2040-01-01' ) ), 'ranges set by the shop (seasons, off dates) are not limited' );

	if ( function_exists( 'rbfw_max_booking_range_days' ) ) {
		$seven = static function () {
			return 7;
		};
		add_filter( 'rbfw_max_booking_range_days', $seven );
		$assert( $md_price( array( 'dropoff_date' => '2030-01-09' ) )['refused'] && ! $md_price( array( 'dropoff_date' => '2030-01-08' ) )['refused'], 'a site can change the limit with the filter' );
		remove_filter( 'rbfw_max_booking_range_days', $seven );
	} else {
		$assert( false, 'a site can change the limit with the filter' );
	}
} finally {
	foreach ( $posts as $id ) {
		$linked = (int) get_post_meta( $id, 'link_wc_product', true );
		if ( $linked && $linked !== $id && 'product' === get_post_type( $linked ) ) {
			wp_delete_post( $linked, true );
		}
		wp_delete_post( $id, true );
	}
	remove_filter( 'pre_option_' . RBFW_Function::MODE_OPTION, $mode_filter );
	remove_filter( 'wp_doing_ajax', '__return_true' );
	remove_filter( 'wp_die_ajax_handler', $die );
	remove_filter( 'wp_die_handler', $die );
	$GLOBALS['rbfw'] = $saved_rbfw;
}

if ( $failed ) {
	WP_CLI::error( "$failed of $checks checks failed." );
}
WP_CLI::success( "$checks checks passed." );
