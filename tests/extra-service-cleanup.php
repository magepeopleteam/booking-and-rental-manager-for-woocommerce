<?php
/**
 * Regression & security test: Global Extra Services Cleanup tool & meta deletion.
 *
 * Run via:
 *   wp --path=/var/www/html/magepeople eval-file /var/www/html/magepeople/wp-content/plugins/booking-and-rental-manager-for-woocommerce/tests/extra-service-cleanup.php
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

$make = static function ( $title, $services ) use ( &$ids ) {
	$id = wp_insert_post( array(
		'post_type'   => 'rbfw_item',
		'post_status' => 'publish',
		'post_title'  => $title,
	) );
	update_post_meta( $id, 'rbfw_item_type', 'bike_car_sd' );
	update_post_meta( $id, 'rbfw_extra_service_data', $services );
	$ids[] = $id;
	return $id;
};

try {
	$p1 = $make( 'ES Cleanup Item 1', array(
		array( 'service_name' => 'Insurance Coverage', 'service_price' => '15', 'service_qty' => '50' ),
		array( 'service_name' => 'Extra Cleaning', 'service_price' => '10', 'service_qty' => '50' ),
	) );
	$p2 = $make( 'ES Cleanup Item 2', array(
		array( 'service_name' => 'Insurance Coverage', 'service_price' => '15', 'service_qty' => '50' ),
		array( 'service_name' => 'Helmet', 'service_price' => '5', 'service_qty' => '10' ),
	) );

	// 1. Counts.
	$counts = RBFW_Extra_Service::get_global_extra_service_counts();
	$assert( isset( $counts['Insurance Coverage'] ) && $counts['Insurance Coverage'] >= 2, 'Counts Insurance Coverage across items' );
	$assert( isset( $counts['Extra Cleaning'] ) && $counts['Extra Cleaning'] >= 1, 'Counts Extra Cleaning across items' );
	$assert( isset( $counts['Helmet'] ) && $counts['Helmet'] >= 1, 'Counts Helmet across items' );

	// 2. Selective removal preserves Helmet on item 2 and clears item 1.
	$updated = RBFW_Extra_Service::bulk_remove_extra_services( 'selected', array( 'Insurance Coverage', 'Extra Cleaning' ) );
	$assert( $updated >= 2, 'Selective bulk remove updated >= 2 items' );
	$assert( empty( get_post_meta( $p1, 'rbfw_extra_service_data', true ) ), 'Item 1 meta deleted after removing all its services' );
	$p2_left = get_post_meta( $p2, 'rbfw_extra_service_data', true );
	$assert( is_array( $p2_left ) && count( $p2_left ) === 1 && 'Helmet' === $p2_left[0]['service_name'], 'Item 2 preserved Helmet while removing Insurance Coverage' );

	// 3. AJAX security: subscriber rejected with 403.
	$sub = wp_insert_user( array(
		'user_login' => 'rbfw_es_sub_' . wp_generate_password( 6, false ),
		'user_pass'  => wp_generate_password( 12 ),
		'role'       => 'subscriber',
	) );
	$ids[] = 'user:' . $sub;
	wp_set_current_user( $sub );

	$die_json = static function () {
		return static function ( $msg ) {
			throw new RuntimeException( 'AJAX_DIE:' . $msg );
		};
	};
	add_filter( 'wp_doing_ajax', '__return_true' );
	add_filter( 'wp_die_ajax_handler', $die_json );

	$es_obj = new RBFW_Extra_Service();
	$nonce  = wp_create_nonce( 'rbfw_bulk_remove_extra_services_action' );
	$_POST  = array( 'nonce' => $nonce, 'mode' => 'all' );
	$_REQUEST['nonce'] = $nonce;

	ob_start();
	try {
		$es_obj->ajax_bulk_remove_extra_services();
	} catch ( RuntimeException $e ) {
		// expected
	}
	$sub_out = json_decode( ob_get_clean(), true );
	$assert( is_array( $sub_out ) && false === $sub_out['success'], 'Subscriber rejected from ajax_bulk_remove_extra_services' );
	$assert( ! empty( get_post_meta( $p2, 'rbfw_extra_service_data', true ) ), 'Item 2 untouched after subscriber rejection' );

	// 4. AJAX as admin removes remaining Helmet with mode=all.
	$admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
	wp_set_current_user( $admins[0]->ID );
	$nonce = wp_create_nonce( 'rbfw_bulk_remove_extra_services_action' );
	$_POST = array( 'nonce' => $nonce, 'mode' => 'all' );
	$_REQUEST['nonce'] = $nonce;

	ob_start();
	try {
		$es_obj->ajax_bulk_remove_extra_services();
	} catch ( RuntimeException $e ) {
		// expected
	}
	$adm_out = json_decode( ob_get_clean(), true );
	remove_filter( 'wp_die_ajax_handler', $die_json );
	$assert( is_array( $adm_out ) && true === $adm_out['success'], 'Admin ajax_bulk_remove_extra_services(all) succeeds' );
	$assert( empty( get_post_meta( $p2, 'rbfw_extra_service_data', true ) ), 'Item 2 meta deleted after mode=all' );

	// 5. Cleanup UI renders cleanly without PHP errors.
	ob_start();
	rbfw_render_extra_service_cleanup_tool();
	$ui_html = ob_get_clean();
	$assert( strpos( $ui_html, 'rbfw-extra-service-cleanup-wrap' ) !== false, 'Cleanup UI renders in Settings' );
} finally {
	foreach ( $ids as $id ) {
		if ( is_string( $id ) && 0 === strpos( $id, 'user:' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( (int) substr( $id, 5 ) );
		} else {
			wp_delete_post( $id, true );
		}
	}
}

echo "\nSummary: {$pass} passed, {$fail} failed\n";
if ( $fail > 0 ) {
	exit( 1 );
}
