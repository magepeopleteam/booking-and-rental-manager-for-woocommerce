<?php
/**
 * Security regression tests for:
 * - Pickup / Drop-off location allowlist validation (Patchstack 41923)
 * - Order item meta XSS hardening (Pickup/Drop-off Location, Customer Information, data_sanitize)
 *
 * Run with:
 *   wp --path=/var/www/html/magepeople eval-file wp-content/plugins/booking-and-rental-manager-for-woocommerce/tests/location-and-meta-xss.php
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$checks = 0;
$assert = static function ( $condition, $message ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( 'FAIL: ' . $message );
	}
	++$checks;
	WP_CLI::log( 'PASS: ' . $message );
};

$posts  = array();
$orders = array();
$terms  = array();

$saved_rbfw      = $GLOBALS['rbfw'] ?? null;
$GLOBALS['rbfw'] = $saved_rbfw ?: new MageRBFWClass();

try {
	$payload = '< div id="tagsdiv-post_tag">< /div>< div class="tagsdiv" id="x&quot;&gt;&lt;img src=x onerror=alert(document.domain)&gt;">< textarea class="the-tags">a< /textarea>< ul class="tagchecklist">< /ul>< /div>';

	// 1. data_sanitize() neutralizes angle brackets so wp_kses_post() cannot rebuild tags.
	$sanitized_payload = RBFW_Function::data_sanitize( $payload );
	$assert( false === strpos( $sanitized_payload, '<' ) && false === strpos( $sanitized_payload, '>' ), 'data_sanitize encodes < and >' );
	$assert( false === strpos( wp_kses_post( $sanitized_payload ), '<div' ), 'wp_kses_post cannot rebuild <div> from data_sanitize output' );
	$assert( 'user@example.com' === RBFW_Function::data_sanitize( 'user@example.com' ), 'data_sanitize preserves valid email' );
	$assert( 'https://example.com/path?a=1' === RBFW_Function::data_sanitize( 'https://example.com/path?a=1' ), 'data_sanitize preserves valid URL' );

	// 2. Create Single Day item with configured pickup/dropoff locations.
	$sd_id = wp_insert_post( array(
		'post_type'   => 'rbfw_item',
		'post_status' => 'publish',
		'post_title'  => 'Test SD Location Item',
	) );
	$posts[] = $sd_id;
	update_post_meta( $sd_id, 'rbfw_item_type', 'bike_car_sd' );
	update_post_meta( $sd_id, 'rbfw_enable_pick_point', 'yes' );
	update_post_meta( $sd_id, 'rbfw_pickup_data', array(
		array( 'loc_pickup_name' => 'Downtown Hub' ),
		array( 'loc_pickup_name' => 'Airport Terminal' ),
	) );
	update_post_meta( $sd_id, 'rbfw_dropoff_data', array(
		array( 'loc_dropoff_name' => 'Central Station' ),
	) );
	update_post_meta( $sd_id, 'rbfw_bike_car_sd_data', array(
		array( 'rent_type' => 'City Bike', 'price' => 25, 'qty' => 5, 'short_desc' => 'Standard bike' ),
	) );

	// 3. Helper validation checks.
	$assert( 'Downtown Hub' === rbfw_validate_location_point( $sd_id, 'Downtown Hub', 'pickup' ), 'Valid configured pickup location accepted' );
	$assert( 'Central Station' === rbfw_validate_location_point( $sd_id, 'Central Station', 'dropoff' ), 'Valid configured drop-off location accepted' );
	$assert( '' === rbfw_validate_location_point( $sd_id, '', 'pickup' ), 'Empty pickup location returns empty string' );
	$assert( is_wp_error( rbfw_validate_location_point( $sd_id, $payload, 'pickup' ) ), 'XSS payload in pickup location rejected' );
	$assert( is_wp_error( rbfw_validate_location_point( $sd_id, $payload, 'dropoff' ) ), 'XSS payload in drop-off location rejected' );
	$assert( is_wp_error( rbfw_validate_location_point( $sd_id, 'Random Place', 'pickup' ) ), 'Unconfigured pickup location rejected' );
	$assert( is_wp_error( rbfw_validate_location_point( $sd_id, 'Airport Terminal', 'dropoff' ) ), 'Pickup-only location rejected as drop-off' );

	// 4. Item with pick point disabled rejects any non-empty pickup/dropoff.
	$no_loc_id = wp_insert_post( array(
		'post_type'   => 'rbfw_item',
		'post_status' => 'publish',
		'post_title'  => 'Test No Location Item',
	) );
	$posts[] = $no_loc_id;
	update_post_meta( $no_loc_id, 'rbfw_item_type', 'bike_car_sd' );
	update_post_meta( $no_loc_id, 'rbfw_enable_pick_point', 'no' );
	$assert( is_wp_error( rbfw_validate_location_point( $no_loc_id, 'Downtown Hub', 'pickup' ) ), 'Pickup rejected when rbfw_enable_pick_point is no' );
	$assert( is_wp_error( rbfw_validate_location_point( $no_loc_id, 'Central Station', 'dropoff' ) ), 'Drop-off rejected when rbfw_enable_pick_point is no' );

	// 5. Location Inventory item: pickup accepts configured slug, drop-off still validated against rbfw_dropoff_data.
	$term = wp_insert_term( 'North Depot Test', 'rbfw_item_location', array( 'slug' => 'north-depot-test' ) );
	if ( ! is_wp_error( $term ) ) {
		$terms[] = (int) $term['term_id'];
	}
	$inv_id = wp_insert_post( array(
		'post_type'   => 'rbfw_item',
		'post_status' => 'publish',
		'post_title'  => 'Test Loc Inv Item',
	) );
	$posts[] = $inv_id;
	update_post_meta( $inv_id, 'rbfw_item_type', 'bike_car_md' );
	update_post_meta( $inv_id, 'rbfw_enable_location_inventory', 'on' );
	update_post_meta( $inv_id, 'rbfw_location_inventory', array(
		'north-depot-test' => array( 'stock' => 3, 'price' => 0 ),
	) );
	$assert( 'north-depot-test' === rbfw_validate_location_point( $inv_id, 'north-depot-test', 'pickup' ), 'Location Inventory slug accepted for pickup' );
	$assert( is_wp_error( rbfw_validate_location_point( $inv_id, $payload, 'dropoff' ) ), 'Location Inventory item still rejects unconfigured drop-off XSS payload' );

	// 6. Cart builder rejects invalid pickup/dropoff and accepts valid ones across SD and MD.
	$wc    = new RBFW_Woocommerce( false );
	$nonce = wp_create_nonce( 'rbfw_ajax_action' );
	$date  = gmdate( 'Y-m-d', strtotime( '+5 days' ) );

	$bad_sd_pickup = $wc->rbfw_add_cart_item_func( array(), $sd_id, array(
		'nonce'                        => $nonce,
		'rbfw_bikecarsd_selected_date' => $date,
		'rbfw_pickup_point'            => $payload,
		'rbfw_dropoff_point'           => 'Central Station',
		'rbfw_bikecarsd_info'          => array( array( 'rent_type' => 'City Bike', 'qty' => '1' ) ),
	) );
	$assert( is_wp_error( $bad_sd_pickup ) && 'rbfw_invalid_pickup_point' === $bad_sd_pickup->get_error_code(), 'SD cart build rejects XSS pickup point' );

	$bad_sd_dropoff = $wc->rbfw_add_cart_item_func( array(), $sd_id, array(
		'nonce'                        => $nonce,
		'rbfw_bikecarsd_selected_date' => $date,
		'rbfw_pickup_point'            => 'Downtown Hub',
		'rbfw_dropoff_point'           => $payload,
		'rbfw_bikecarsd_info'          => array( array( 'rent_type' => 'City Bike', 'qty' => '1' ) ),
	) );
	$assert( is_wp_error( $bad_sd_dropoff ) && 'rbfw_invalid_dropoff_point' === $bad_sd_dropoff->get_error_code(), 'SD cart build rejects XSS drop-off point' );

	$good_sd = $wc->rbfw_add_cart_item_func( array(), $sd_id, array(
		'nonce'                        => $nonce,
		'rbfw_bikecarsd_selected_date' => $date,
		'rbfw_pickup_point'            => 'Downtown Hub',
		'rbfw_dropoff_point'           => 'Central Station',
		'rbfw_bikecarsd_info'          => array( array( 'rent_type' => 'City Bike', 'qty' => '1' ) ),
	) );
	$assert( is_array( $good_sd ) && 'Downtown Hub' === $good_sd['rbfw_pickup_point'] && 'Central Station' === $good_sd['rbfw_dropoff_point'], 'SD cart build accepts valid pickup and drop-off locations' );

	// 7. Order item meta defense-in-depth & Customer Information escaping.
	$order    = wc_create_order();
	$orders[] = $order->get_id();
	$item     = new WC_Order_Item_Product();
	$item->set_name( 'Test SD Location Item' );
	$item->set_quantity( 1 );
	$order->add_item( $item );

	$cart_values = array(
		'rbfw_id'                      => $sd_id,
		'rbfw_start_datetime'          => $date,
		'rbfw_end_datetime'            => $date,
		'rbfw_start_time'              => '',
		'rbfw_end_time'                => '',
		'rbfw_pickup_point'            => 'Downtown Hub',
		'rbfw_dropoff_point'           => $payload, // tampered cart value
		'rbfw_ticket_info'             => array(),
		'rbfw_type_info'               => array( 'City Bike' => 1 ),
		'rbfw_service_info'            => array(),
		'rbfw_management_info'         => array(),
		'rbfw_management_price'        => 0,
		'rbfw_bikecarsd_duration_price'=> 25,
		'rbfw_bikecarsd_service_price' => 0,
		'rbfw_regf_info'               => array(
			'customer_note' => array(
				'label' => 'Notes',
				'value' => $payload,
			),
		),
	);

	$wc->rbfw_add_order_item_data( $item, 'test_key', $cart_values, $order );
	$order->save();

	$pickup_meta   = $item->get_meta( 'Pickup Location' );
	$dropoff_meta  = $item->get_meta( 'Drop-off Location' );
	$customer_meta = $item->get_meta( 'Customer Information' );

	$assert( 'Downtown Hub' === $pickup_meta, 'Order item meta writes valid Pickup Location' );
	$assert( '' === $dropoff_meta, 'Order item meta refuses unconfigured/tampered Drop-off Location' );
	$assert( false === strpos( wp_kses_post( $customer_meta ), 'tagsdiv' ) || false === strpos( wp_kses_post( $customer_meta ), '<div' ), 'Customer Information escapes free-text payload so wp_kses_post cannot create <div>' );

	WP_CLI::success( sprintf( 'All %d location & meta XSS checks passed.', $checks ) );
} finally {
	foreach ( $orders as $oid ) {
		wp_delete_post( $oid, true );
	}
	foreach ( $posts as $pid ) {
		wp_delete_post( $pid, true );
	}
	foreach ( $terms as $tid ) {
		wp_delete_term( $tid, 'rbfw_item_location' );
	}
}
