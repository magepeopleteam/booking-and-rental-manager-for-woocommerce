<?php
/**
 * Resort bookings always carry the fees the shop marked Required.
 *
 * Run on a development site:
 *   wp eval-file wp-content/plugins/booking-and-rental-manager-for-woocommerce/tests/resort-required-fees.php
 *
 * The booking form posts each fee as rbfw_management_info[n][label|is_checked]. A request that
 * leaves those rows out (or unticks a required one) must still be charged every required fee,
 * on the cart line price (rbfw_tp), the stored ticket total and the order record.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}
$checks   = 0;
$failures = 0;
$assert   = static function ( $condition, $message ) use ( &$checks, &$failures ) {
	++$checks;
	if ( $condition ) {
		WP_CLI::log( 'PASS ' . $message );
	} else {
		++$failures;
		WP_CLI::log( 'FAIL ' . $message );
	}
};
$near = static function ( $a, $b ) {
	return null !== $a && null !== $b && abs( (float) $a - (float) $b ) < 0.01;
};

$saved_rbfw      = $GLOBALS['rbfw'] ?? null;
$GLOBALS['rbfw'] = $saved_rbfw ?: ( new ReflectionClass( 'MageRBFWClass' ) )->newInstanceWithoutConstructor();
$builder         = new RBFW_Woocommerce( false );
$build           = static function ( $id, $payload ) use ( $builder ) {
	$payload['nonce'] = wp_create_nonce( 'rbfw_ajax_action' );
	$data             = $builder->rbfw_add_cart_item_func( array(), $id, $payload );
	if ( ! is_array( $data ) ) {
		return array( 'rejected' => true, 'data' => array(), 'tp' => null );
	}
	return array( 'rejected' => false, 'data' => $data, 'tp' => isset( $data['rbfw_tp'] ) ? (float) $data['rbfw_tp'] : null );
};

$start = gmdate( 'Y-m-d', strtotime( '+30 days' ) );
$end   = gmdate( 'Y-m-d', strtotime( '+33 days' ) );
$ids   = array();
$fees  = array(
	array( 'label' => 'Cleaning fee', 'description' => '', 'calculation_type' => 'fixed', 'amount' => 75, 'frequency' => 'one-time', 'apply_on' => 'all-days', 'priority' => 'required', 'refundable' => 'no', 'color' => 'security' ),
	array( 'label' => 'Towels', 'description' => '', 'calculation_type' => 'fixed', 'amount' => 10, 'frequency' => 'one-time', 'apply_on' => 'all-days', 'priority' => 'optional', 'refundable' => 'no', 'color' => 'security' ),
	array( 'label' => 'Resort service', 'description' => '', 'calculation_type' => 'percentage', 'amount' => 10, 'frequency' => 'one-time', 'apply_on' => 'all-days', 'priority' => 'required', 'refundable' => 'no', 'color' => 'security' ),
);

try {
	$rs = wp_insert_post( array( 'post_type' => 'rbfw_item', 'post_status' => 'publish', 'post_title' => 'Required fee fixture resort' ) );
	$ids[] = $rs;
	update_post_meta( $rs, 'rbfw_item_type', 'resort' );
	update_post_meta( $rs, 'rbfw_resort_room_data', array( array( 'room_type' => 'Deluxe', 'rbfw_room_daynight_rate' => 100, 'rbfw_room_daylong_rate' => 80, 'rbfw_room_available_qty' => 10, 'rbfw_room_desc' => '' ) ) );
	update_post_meta( $rs, 'rbfw_enable_fee_management', 'on' );
	update_post_meta( $rs, 'rbfw_fee_data', $fees );

	// What the booking form posts: every fee row, required ones pre-ticked (resort_info.php).
	$fee_rows = static function ( $ticked ) use ( $fees ) {
		$rows = array();
		foreach ( $fees as $i => $fee ) {
			$rows[ $i ] = array(
				'label'      => $fee['label'],
				'is_checked' => in_array( $fee['label'], $ticked, true ) ? 'yes' : '',
			);
		}
		return $rows;
	};
	$form = static function ( $extra = array() ) use ( $rs, $start, $end ) {
		return array_merge(
			array(
				'rbfw_post_id'             => $rs,
				'rbfw_rent_type'           => 'resort',
				'rbfw_start_datetime'      => $start,
				'rbfw_end_datetime'        => $end,
				'rbfw_room_price_category' => 'daynight',
				'rbfw_room_info'           => array( array( 'room_type' => 'Deluxe', 'room_price' => '0', 'room_qty' => '1' ) ),
			),
			$extra
		);
	};

	// 1. The normal booking (form as rendered) is the reference price.
	$normal = $build( $rs, $form( array( 'rbfw_management_info' => $fee_rows( array( 'Cleaning fee', 'Resort service' ) ) ) ) );
	$room   = isset( $normal['data']['rbfw_room_duration_price'] ) ? (float) $normal['data']['rbfw_room_duration_price'] : 0;
	$expect = $room + 75 + 0.10 * $room;
	$assert( ! $normal['rejected'] && $room > 0, 'normal booking prices the room (' . $room . ')' );
	$assert( $near( $normal['tp'], $expect ), 'normal booking: room + 75 + 10% = ' . $expect . ' (got ' . $normal['tp'] . ')' );

	// 2. The reported attack: no fee rows at all.
	$omitted = $build( $rs, $form() );
	$assert( ! $omitted['rejected'], 'booking without fee rows is still accepted' );
	$assert( $near( $omitted['tp'], $expect ), 'fee rows left out: required fees still charged (' . $expect . ', got ' . $omitted['tp'] . ')' );
	$mi = isset( $omitted['data']['rbfw_management_info'] ) ? (array) $omitted['data']['rbfw_management_info'] : array();
	$assert( isset( $mi['Cleaning fee'], $mi['Resort service'] ) && 'yes' === $mi['Cleaning fee'], 'fee rows left out: cart item records both required fees (order meta reads this)' );
	$assert( ! isset( $mi['Towels'] ), 'fee rows left out: the optional fee is not added' );
	$ticket = isset( $omitted['data']['rbfw_ticket_info'][0] ) ? $omitted['data']['rbfw_ticket_info'][0] : array();
	$assert( $near( $ticket['rbfw_management_price'] ?? null, 75 + 0.10 * $room ), 'fee rows left out: stored ticket fee total includes required fees' );
	$assert( $near( $ticket['ticket_price'] ?? null, $expect ), 'fee rows left out: stored ticket total matches the reference price' );

	// 3. A required fee posted as unticked.
	$unticked = $build( $rs, $form( array( 'rbfw_management_info' => $fee_rows( array() ) ) ) );
	$assert( $near( $unticked['tp'], $expect ), 'required fees posted unticked: still charged (got ' . $unticked['tp'] . ')' );

	// 4. Required fee rows with a tampered label.
	$tampered = array(
		array( 'label' => 'Cleaning fe', 'is_checked' => 'yes' ),
		array( 'label' => 'Something else', 'is_checked' => 'yes' ),
	);
	$tamper = $build( $rs, $form( array( 'rbfw_management_info' => $tampered ) ) );
	$assert( $near( $tamper['tp'], $expect ), 'tampered labels: required fees still charged, unknown labels ignored (got ' . $tamper['tp'] . ')' );
	$tamper_mi = isset( $tamper['data']['rbfw_management_info'] ) ? (array) $tamper['data']['rbfw_management_info'] : array();
	$assert( ! isset( $tamper_mi['Something else'] ) && ! isset( $tamper_mi['Cleaning fe'] ), 'tampered labels: unknown fee labels are not stored on the cart item' );

	// 5. Optional fees stay the customer's choice.
	$towels = $build( $rs, $form( array( 'rbfw_management_info' => $fee_rows( array( 'Cleaning fee', 'Resort service', 'Towels' ) ) ) ) );
	$assert( $near( $towels['tp'], $expect + 10 ), 'optional fee ticked: added once (' . ( $expect + 10 ) . ', got ' . $towels['tp'] . ')' );
	$only_towels = $build( $rs, $form( array( 'rbfw_management_info' => array( array( 'label' => 'Towels', 'is_checked' => 'yes' ) ) ) ) );
	$assert( $near( $only_towels['tp'], $expect + 10 ), 'only the optional fee posted: required fees added on top (got ' . $only_towels['tp'] . ')' );

	// 6. Fee management switched off: no fees, whatever is posted (unchanged behaviour).
	update_post_meta( $rs, 'rbfw_enable_fee_management', 'off' );
	$off = $build( $rs, $form( array( 'rbfw_management_info' => $fee_rows( array( 'Cleaning fee', 'Resort service', 'Towels' ) ) ) ) );
	$assert( $near( $off['tp'], $room ), 'fee management off: room price only (got ' . $off['tp'] . ')' );
	update_post_meta( $rs, 'rbfw_enable_fee_management', 'on' );

	// 7. The pricing helpers themselves apply the rule, whatever list they are handed.
	$calc = $builder->rbfw_resort_price_calculation( $rs, $start, $end, 'daynight', array( 'Deluxe' => 1 ), array(), array(), 'rbfw_room_management_price' );
	$assert( $near( $calc, 75 + 0.10 * $room ), 'rbfw_resort_price_calculation() with an empty fee list charges required fees (got ' . $calc . ')' );
	$resort_fn = new RBFW_Resort_Function();
	$info      = $resort_fn->rbfw_resort_ticket_info( $rs, $start, $end, 'daynight', array( 'Deluxe' => 1 ), array(), array(), array(), array() );
	$assert( $near( $info[0]['rbfw_management_price'] ?? null, 75 + 0.10 * $room ), 'rbfw_resort_ticket_info() with an empty fee list charges required fees' );
	$assert( isset( $info[0]['rbfw_management_info'][0], $info[0]['rbfw_management_info'][2] ) && ! isset( $info[0]['rbfw_management_info'][1] ), 'rbfw_resort_ticket_info() lists the required fees only' );

	// 8. The standalone (non-WooCommerce) checkout quote uses the same builder.
	if ( class_exists( 'RBFW_Native_Quote' ) ) {
		$quote = RBFW_Native_Quote::build( $rs, $form() );
		$assert( ! is_wp_error( $quote ) && $near( $quote['cart_data']['rbfw_tp'] ?? null, $expect ), 'standalone checkout quote without fee rows charges required fees' );
	}

	// 9. Order line meta lists the required fee even when the request left it out.
	if ( class_exists( 'WC_Order_Item_Product' ) ) {
		$item = new WC_Order_Item_Product();
		$builder->rbfw_validate_add_order_item_func( $omitted['data'], $item, $rs );
		$fee_meta = '';
		foreach ( $item->get_meta_data() as $meta ) {
			if ( false !== strpos( (string) $meta->key, 'Fee Management' ) ) {
				$fee_meta = (string) $meta->value;
			}
		}
		$assert( false !== strpos( $fee_meta, 'Cleaning fee' ) && false !== strpos( $fee_meta, 'Resort service' ), 'order line "Fee Management Info" lists the required fees' );
	}

	// 10. The legacy fee hook (WooCommerce product id read as the rental id, display-only price) is gone.
	$assert( false === has_filter( 'woocommerce_add_cart_item_data', 'rbfw_add_fees_to_cart_item' ), 'legacy rbfw_add_fees_to_cart_item is not hooked' );
	$assert( false === has_filter( 'woocommerce_cart_item_price', 'rbfw_apply_fees_to_price' ), 'legacy display-only fee price filter is not hooked' );
	$assert( function_exists( 'rbfw_add_fees_to_cart_item' ) && function_exists( 'rbfw_apply_fees_to_price' ), 'legacy fee functions stay defined for any external caller' );
} finally {
	foreach ( $ids as $fixture_id ) {
		wp_delete_post( $fixture_id, true );
	}
	if ( null === $saved_rbfw ) {
		unset( $GLOBALS['rbfw'] );
	} else {
		$GLOBALS['rbfw'] = $saved_rbfw;
	}
}
if ( $failures ) {
	WP_CLI::error( $failures . ' of ' . $checks . ' checks failed.' );
}
WP_CLI::success( $checks . ' checks passed.' );
