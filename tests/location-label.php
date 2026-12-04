<?php
/**
 * Regression tests: pickup / drop-off locations are displayed by name, not by slug.
 *
 * Both item editors store the location term's slug ("zz-east-bridgford"). The booking
 * form dropdowns, cart, order item meta and location filters printed that slug.
 * rbfw_get_location_label() maps it back to the term name while every submitted
 * value stays the slug, so validation, stock and search keep working.
 *
 * Run with:
 *   wp --path=/var/www/html/magepeople eval-file wp-content/plugins/booking-and-rental-manager-for-woocommerce/tests/location-label.php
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

// The plugin skips its taxonomies under WP-CLI; register the location taxonomy for this run only.
$registered_taxonomy = false;
if ( ! taxonomy_exists( 'rbfw_item_location' ) ) {
	register_taxonomy( 'rbfw_item_location', 'rbfw_item', array( 'public' => false ) );
	$registered_taxonomy = true;
}

try {
	$assert( function_exists( 'rbfw_get_location_label' ), 'rbfw_get_location_label() is defined' );

	$t1 = wp_insert_term( 'ZZ East Bridgford', 'rbfw_item_location', array( 'slug' => 'zz-east-bridgford' ) );
	if ( ! is_wp_error( $t1 ) ) {
		$terms[] = (int) $t1['term_id'];
	}
	$t2 = wp_insert_term( "ZZ St. Ann's & Co", 'rbfw_item_location', array( 'slug' => 'zz-st-anns-co' ) );
	if ( ! is_wp_error( $t2 ) ) {
		$terms[] = (int) $t2['term_id'];
	}
	$assert( ! is_wp_error( $t1 ) && ! is_wp_error( $t2 ), 'Test location terms created' );

	// 1. Helper.
	$assert( 'ZZ East Bridgford' === rbfw_get_location_label( 'zz-east-bridgford' ), 'Slug resolves to the term name' );
	$assert( 'ZZ East Bridgford' === rbfw_get_location_label( ' zz-east-bridgford ' ), 'Surrounding whitespace is ignored' );
	$assert( 'ZZ East Bridgford' === rbfw_get_location_label( 'ZZ East Bridgford' ), 'Legacy value saved as the name resolves to the name' );
	$assert( 'ZZ St. Ann\'s &amp; Co' === rbfw_get_location_label( 'zz-st-anns-co' ) || "ZZ St. Ann's & Co" === rbfw_get_location_label( 'zz-st-anns-co' ), 'Term name with punctuation is returned as stored by WordPress' );
	$assert( 'Old Depot' === rbfw_get_location_label( 'old-depot' ), 'Slug of a deleted/unknown term is shown readably' );
	$assert( 'Main Street 5, Unit B' === rbfw_get_location_label( 'Main Street 5, Unit B' ), 'Free-text legacy location is left unchanged' );
	$assert( '' === rbfw_get_location_label( '' ), 'Empty value returns empty string' );
	$assert( '' === rbfw_get_location_label( array( 'zz-east-bridgford' ) ), 'Non-scalar value returns empty string' );
	$assert( '' === rbfw_get_location_label( null ), 'Null returns empty string' );
	$xss = '<img src=x onerror=alert(1)>';
	$assert( false === strpos( esc_html( rbfw_get_location_label( $xss ) ), '<img' ), 'Markup in an unknown value is neutralised by esc_html on output' );

	// 2. Item with slug-based locations (as both editors save them).
	$item_id = wp_insert_post( array(
		'post_type'   => 'rbfw_item',
		'post_status' => 'publish',
		'post_title'  => 'Test Location Label Item',
	) );
	$posts[] = $item_id;
	update_post_meta( $item_id, 'rbfw_item_type', 'bike_car_sd' );
	update_post_meta( $item_id, 'rbfw_enable_pick_point', 'yes' );
	update_post_meta( $item_id, 'rbfw_pickup_data', array( array( 'loc_pickup_name' => 'zz-east-bridgford' ) ) );
	update_post_meta( $item_id, 'rbfw_dropoff_data', array( array( 'loc_dropoff_name' => 'zz-east-bridgford' ) ) );
	update_post_meta( $item_id, 'rbfw_bike_car_sd_data', array(
		array( 'rent_type' => 'Campervan', 'price' => 110, 'qty' => 2, 'short_desc' => '' ),
	) );

	// Validation still works on the slug (the submitted value is unchanged).
	$assert( 'zz-east-bridgford' === rbfw_validate_location_point( $item_id, 'zz-east-bridgford', 'pickup' ), 'Slug is still the accepted pickup value' );
	$assert( is_wp_error( rbfw_validate_location_point( $item_id, 'ZZ East Bridgford-x', 'pickup' ) ), 'Unconfigured pickup still rejected' );

	// 3. Search dropdown: label is the name, submitted value is unchanged.
	ob_start();
	$returned = rbfw_get_dropdown_new( 'rbfw_search_location', '', 'rbfw_test_select', 'location' );
	$dropdown = ob_get_clean() . (string) $returned;
	$assert( false !== strpos( $dropdown, '>ZZ East Bridgford</option>' ), 'Search location dropdown shows the location name' );
	$assert( 1 === preg_match( '/value=["\']Zz-east-bridgford["\']/', $dropdown ), 'Search location dropdown keeps its submitted value' );

	// 4. Order item meta shows the name.
	$order    = wc_create_order();
	$orders[] = $order->get_id();
	$item     = new WC_Order_Item_Product();
	$item->set_name( 'Test Location Label Item' );
	$item->set_quantity( 1 );
	$order->add_item( $item );
	$date = gmdate( 'Y-m-d', strtotime( '+5 days' ) );

	$wc = new RBFW_Woocommerce( false );
	$wc->rbfw_add_order_item_data( $item, 'test_key', array(
		'rbfw_id'                       => $item_id,
		'rbfw_start_datetime'           => $date,
		'rbfw_end_datetime'             => $date,
		'rbfw_start_time'               => '',
		'rbfw_end_time'                 => '',
		'rbfw_pickup_point'             => 'zz-east-bridgford',
		'rbfw_dropoff_point'            => 'zz-east-bridgford',
		'rbfw_ticket_info'              => array(),
		'rbfw_type_info'                => array( 'Campervan' => 1 ),
		'rbfw_service_info'             => array(),
		'rbfw_management_info'          => array(),
		'rbfw_management_price'         => 0,
		'rbfw_bikecarsd_duration_price' => 110,
		'rbfw_bikecarsd_service_price'  => 0,
		'rbfw_regf_info'                => array(),
	), $order );
	$order->save();
	$assert( 'ZZ East Bridgford' === $item->get_meta( 'Pickup Location' ), 'Order item Pickup Location shows the name' );
	$assert( 'ZZ East Bridgford' === $item->get_meta( 'Drop-off Location' ), 'Order item Drop-off Location shows the name' );

	// 5. Templates print the name as the label and keep the slug as the value.
	$plugin_dir = dirname( __DIR__ );
	foreach ( array( 'templates/forms/multi-day-registration.php', 'templates/forms/single-day-registration.php', 'templates/forms/multi-items-registration.php' ) as $tpl ) {
		$src = file_get_contents( $plugin_dir . '/' . $tpl );
		$assert( 2 === substr_count( $src, 'rbfw_get_location_label(' ), "$tpl labels both location dropdowns by name" );
		$assert( false !== strpos( $src, "value=\"<?php echo esc_attr(\$pickup['loc_pickup_name']); ?>\"" ), "$tpl keeps the slug as the pickup value" );
	}

	WP_CLI::success( sprintf( 'All %d location label checks passed.', $checks ) );
} finally {
	foreach ( $orders as $oid ) {
		$o = wc_get_order( $oid );
		if ( $o ) {
			$o->delete( true );
		}
	}
	foreach ( $posts as $pid ) {
		$linked = get_post_meta( $pid, 'link_wc_product', true );
		if ( $linked ) {
			wp_delete_post( (int) $linked, true );
		}
		wp_delete_post( $pid, true );
	}
	foreach ( $terms as $tid ) {
		wp_delete_term( $tid, 'rbfw_item_location' );
	}
	if ( $registered_taxonomy ) {
		unregister_taxonomy( 'rbfw_item_location' );
	}
	$GLOBALS['rbfw'] = $saved_rbfw;
}
