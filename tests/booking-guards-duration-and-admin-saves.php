<?php
/**
 * Run on a development site with WooCommerce active:
 * wp eval-file wp-content/plugins/booking-and-rental-manager-for-woocommerce/tests/booking-guards-duration-and-admin-saves.php
 *
 * 1. Multiple Items: only the duration types switched on for the item are bookable, and a
 *    chosen item without a rate for the billed period is refused instead of priced 0.00.
 * 2. The booking (rbfw_order) edit screen save only acts on a real booking, for a user with
 *    the bookings capability, with that screen's own nonce and a known status.
 * 3. A rental item only ever syncs/publishes the WooCommerce product it owns.
 * 4. Plugin link meta cannot be written through core Custom Fields; the modern editor stores
 *    explicit price types and does not let a Contributor publish.
 *
 * RBFW_TEST_SOFT=1 logs every failure and keeps going.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}
if ( ! function_exists( 'WC' ) ) {
	WP_CLI::error( 'WooCommerce is not active.' );
}
require_once ABSPATH . 'wp-admin/includes/user.php';
require_once ABSPATH . 'wp-admin/includes/post.php';

$checks = 0;
$failed = 0;
$soft   = (bool) getenv( 'RBFW_TEST_SOFT' );
$assert = static function ( $condition, $message ) use ( &$checks, &$failed, $soft ) {
	if ( ! $condition ) {
		if ( ! $soft ) {
			throw new RuntimeException( $message );
		}
		++$failed;
		WP_CLI::log( 'FAIL ' . $message );
		return;
	}
	++$checks;
	WP_CLI::log( 'PASS ' . $message );
};
$near = static function ( $a, $b ) {
	return abs( (float) $a - (float) $b ) < 0.001;
};

$saved_rbfw      = $GLOBALS['rbfw'] ?? null;
$GLOBALS['rbfw'] = $saved_rbfw ?: ( new ReflectionClass( 'MageRBFWClass' ) )->newInstanceWithoutConstructor();
$mode_filter     = static function () {
	return array( RBFW_Function::MODE_KEY => 'woocommerce' );
};
add_filter( 'pre_option_' . RBFW_Function::MODE_OPTION, $mode_filter );
add_filter( 'wp_doing_ajax', '__return_true' );

$posts    = array();
$users    = array();
$orders   = array();
$products = array();
$suffix   = wp_generate_password( 6, false );
$user     = static function ( $role ) use ( &$users, $suffix ) {
	$id      = wp_insert_user( array( 'user_login' => 'rbfwguard_' . $role . '_' . $suffix, 'user_pass' => wp_generate_password(), 'user_email' => 'rbfwguard_' . $role . '_' . $suffix . '@example.test', 'role' => $role ) );
	$users[] = $id;
	return $id;
};
$ajax = static function ( callable $handler, array $post ) {
	$_POST    = $post;
	$_REQUEST = $post;
	$die      = static function () {
		return static function () {
			throw new RuntimeException( 'rbfw-test-die' );
		};
	};
	add_filter( 'wp_die_handler', $die, PHP_INT_MAX );
	add_filter( 'wp_die_ajax_handler', $die, PHP_INT_MAX );
	ob_start();
	try {
		$handler();
	} catch ( RuntimeException $e ) {
		if ( 'rbfw-test-die' !== $e->getMessage() ) {
			ob_end_clean();
			throw $e;
		}
	} finally {
		remove_filter( 'wp_die_handler', $die, PHP_INT_MAX );
		remove_filter( 'wp_die_ajax_handler', $die, PHP_INT_MAX );
		$_POST    = array();
		$_REQUEST = array();
	}
	return ob_get_clean();
};

$admin       = $user( 'administrator' );
$editor      = $user( 'editor' );
$contributor = $user( 'contributor' );

try {
	/* ── 1. Multiple Items duration types and rates ─────────────────────────────── */
	wp_set_current_user( $admin );
	$mi = wp_insert_post( array( 'post_type' => 'rbfw_item', 'post_status' => 'publish', 'post_title' => 'Guard fixture camping gear' ) );
	$posts[] = $mi;
	update_post_meta( $mi, 'rbfw_item_type', 'multiple_items' );
	// How the modern editor stored a "Daily only" item before this change: no keys for the others.
	update_post_meta( $mi, 'pricing_types', array( 'daily' => 'on' ) );
	update_post_meta( $mi, 'multiple_items_info', array(
		array( 'item_name' => 'Camping Tent', 'available_qty' => 20, 'hourly_price' => '', 'daily_price' => '50', 'weekly_price' => '', 'monthly_price' => '' ),
		array( 'item_name' => 'Lantern', 'available_qty' => 20, 'hourly_price' => '', 'daily_price' => '', 'weekly_price' => '', 'monthly_price' => '' ),
	) );

	$builder = new RBFW_Woocommerce( false );
	$build   = static function ( $id, $payload ) use ( $builder ) {
		$payload['nonce'] = wp_create_nonce( 'rbfw_ajax_action' );
		$data             = $builder->rbfw_add_cart_item_func( array(), $id, $payload );
		return is_wp_error( $data ) ? $data : ( is_array( $data ) ? $data : new WP_Error( 'rbfw_test_no_data', 'no data' ) );
	};
	$mi_form = static function ( $type, $qty, $rows = array( 0 => 5 ) ) use ( $mi ) {
		$items = array();
		foreach ( $rows as $index => $count ) {
			$items[ $index ] = array( 'item_qty' => (string) $count );
		}
		return array(
			'rbfw_post_id'           => $mi,
			'rbfw_pickup_start_date' => gmdate( 'Y-m-d', strtotime( '+60 days' ) ),
			'rbfw_pickup_start_time' => '10:00',
			'durationType'           => $type,
			'durationQty'            => (string) $qty,
			'multiple_items_info'    => $items,
		);
	};

	$daily = $build( $mi, $mi_form( 'daily', 3 ) );
	$assert( is_array( $daily ) && $near( $daily['rbfw_tp'], 750 ), 'MI: enabled daily type is priced from the stored rate (5 x 50 x 3 = 750)' );
	foreach ( array( 'monthly', 'weekly', 'hourly' ) as $type ) {
		$res = $build( $mi, $mi_form( $type, 1 ) );
		$assert( is_wp_error( $res ) && 'rbfw_invalid_duration_type' === $res->get_error_code(), "MI: switched-off '$type' (no key stored) is refused" );
	}
	$res = $build( $mi, $mi_form( 'yearly', 1 ) );
	$assert( is_wp_error( $res ) && 'rbfw_invalid_duration_type' === $res->get_error_code(), 'MI: an unknown duration type is refused, not silently re-typed' );

	update_post_meta( $mi, 'pricing_types', array( 'hourly' => '', 'daily' => 'on', 'weekly' => 'off', 'monthly' => '' ) );
	$res = $build( $mi, $mi_form( 'monthly', 1 ) );
	$assert( is_wp_error( $res ), 'MI: monthly stored as "" (unticked box) is refused' );
	$res = $build( $mi, $mi_form( 'weekly', 1 ) );
	$assert( is_wp_error( $res ), 'MI: weekly stored as "off" is refused' );

	$res = $build( $mi, $mi_form( 'daily', 3, array( 0 => 5, 1 => 2 ) ) );
	$assert( is_wp_error( $res ) && 'rbfw_unpriced_rental' === $res->get_error_code(), 'MI: a chosen item with no rate for the period is refused' );
	$res = $build( $mi, $mi_form( 'daily', 3, array( 0 => 5, 1 => 0 ) ) );
	$assert( is_array( $res ) && $near( $res['rbfw_tp'], 750 ), 'MI: an unpriced item that is not chosen does not block the booking' );

	$rows                    = get_post_meta( $mi, 'multiple_items_info', true );
	$rows[0]['daily_price']  = '0';
	update_post_meta( $mi, 'multiple_items_info', $rows );
	$res = $build( $mi, $mi_form( 'daily', 3 ) );
	$assert( is_wp_error( $res ) && 'rbfw_unpriced_rental' === $res->get_error_code(), 'MI: a rate of 0 is refused' );
	$allow_free = static function () {
		return true;
	};
	add_filter( 'rbfw_mi_allow_free_item', $allow_free );
	$res = $build( $mi, $mi_form( 'daily', 3 ) );
	$assert( is_array( $res ) && $near( $res['rbfw_tp'], 0 ), 'MI: a shop can opt into free items with rbfw_mi_allow_free_item' );
	remove_filter( 'rbfw_mi_allow_free_item', $allow_free );

	$rows[0]['daily_price'] = '50';
	update_post_meta( $mi, 'multiple_items_info', $rows );
	update_post_meta( $mi, 'rbfw_mi_daily_to_weekly_pivot', 7 );
	$res = $build( $mi, $mi_form( 'daily', 10 ) );
	$assert( is_wp_error( $res ) && 'rbfw_unpriced_rental' === $res->get_error_code(), 'MI: a pivot into a weekly tier without a rate is refused, not billed 0.00' );
	update_post_meta( $mi, 'pricing_types', array( 'hourly' => 'off', 'daily' => 'on', 'weekly' => 'on', 'monthly' => 'off' ) );
	$rows[0]['weekly_price'] = '300';
	update_post_meta( $mi, 'multiple_items_info', $rows );
	$res = $build( $mi, $mi_form( 'daily', 10 ) );
	$assert( is_array( $res ) && $near( $res['rbfw_tp'], 5 * 300 * 2 ), 'MI: a pivot into an enabled, priced weekly tier still works (5 x 300 x 2 weeks)' );
	delete_post_meta( $mi, 'rbfw_mi_daily_to_weekly_pivot' );

	$quote = RBFW_Native_Quote::build( $mi, $mi_form( 'monthly', 1 ) );
	$assert( is_wp_error( $quote ) && 'rbfw_invalid_duration_type' === $quote->get_error_code(), 'MI: Custom Payment / Order Request quote refuses a switched-off type too' );

	$normalized = function_exists( 'rbfw_normalize_pricing_types' ) ? rbfw_normalize_pricing_types( array( 'daily' => 'on', 'weekly' => '', 'monthly' => 'yes' ) ) : null;
	$assert( array( 'hourly' => 'off', 'daily' => 'on', 'weekly' => 'off', 'monthly' => 'off', '_initialized' => '1' ) === $normalized, 'editors: price types are stored as explicit on/off' );

	/* ── 2. Booking (rbfw_order) save ───────────────────────────────────────────── */
	$make_order = static function () use ( &$orders ) {
		$order = wc_create_order();
		$order->set_total( 30 );
		$order->update_status( 'processing' );
		$orders[] = $order->get_id();
		return $order->get_id();
	};
	$order_a = $make_order();
	$order_b = $make_order();
	$booking = wp_insert_post( array( 'post_type' => 'rbfw_order', 'post_status' => 'publish', 'post_title' => 'Guard fixture booking' ) );
	$posts[] = $booking;
	update_post_meta( $booking, 'rbfw_link_order_id', $order_b );
	update_post_meta( $booking, 'rbfw_order_status', 'processing' );
	$status_of = static function ( $id ) {
		$order = wc_get_order( $id );
		return $order ? $order->get_status() : '';
	};

	wp_set_current_user( $contributor );
	$draft   = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Guard fixture draft', 'post_author' => $contributor ) );
	$posts[] = $draft;
	update_post_meta( $draft, 'rbfw_link_order_id', $order_a );
	$_POST = array(
		'nonce'             => wp_create_nonce( 'rbfw_nonce_action' ),
		'post_type'         => 'rbfw_order',
		'rbfw_order_status' => 'cancelled',
	);
	save_rbfw_order_meta_box( $draft );
	wp_update_post( array( 'ID' => $draft, 'post_title' => 'Guard fixture draft (rest)' ) );
	$_POST = array();
	$assert( 'processing' === $status_of( $order_a ), 'order save: a Contributor draft claiming to be a booking cannot change another customer\'s order' );

	$admin_form = static function ( $status, $nonce_for ) use ( $booking ) {
		return array(
			'nonce'                 => wp_create_nonce( 'rbfw_nonce_action' ),
			'rbfw_order_meta_nonce' => $nonce_for ? wp_create_nonce( 'rbfw_order_meta_save_' . $nonce_for ) : '',
			'post_type'             => 'rbfw_order',
			'rbfw_order_status'     => $status,
		);
	};
	wp_set_current_user( $editor );
	$_POST = $admin_form( 'cancelled', $booking );
	save_rbfw_order_meta_box( $booking );
	$assert( 'processing' === $status_of( $order_b ) && 'processing' === get_post_meta( $booking, 'rbfw_order_status', true ), 'order save: an Editor without the bookings capability cannot change a booking' );

	wp_set_current_user( $admin );
	$_POST = $admin_form( 'cancelled', 0 );
	save_rbfw_order_meta_box( $booking );
	$assert( 'processing' === $status_of( $order_b ), 'order save: the public rbfw_nonce_action nonce alone is not accepted' );
	$_POST = $admin_form( 'trash', $booking );
	save_rbfw_order_meta_box( $booking );
	$assert( 'processing' === get_post_meta( $booking, 'rbfw_order_status', true ) && 'processing' === $status_of( $order_b ), 'order save: an unknown status is refused' );
	$_POST = $admin_form( 'completed', $booking );
	save_rbfw_order_meta_box( $booking );
	$assert( 'completed' === get_post_meta( $booking, 'rbfw_order_status', true ) && 'completed' === $status_of( $order_b ), 'order save: an administrator still updates the booking and its WooCommerce order' );
	$_POST = $admin_form( 'returned', $booking );
	save_rbfw_order_meta_box( $booking );
	$assert( 'returned' === get_post_meta( $booking, 'rbfw_order_status', true ) && 'completed' === $status_of( $order_b ), 'order save: Returned maps to a completed WooCommerce order' );
	$_POST = array();

	/* ── 3. Backing product ownership ───────────────────────────────────────────── */
	$shop_product = new WC_Product_Simple();
	$shop_product->set_name( 'Guard fixture garden chair' );
	$shop_product->set_regular_price( '25' );
	$shop_product->set_manage_stock( true );
	$shop_product->set_stock_quantity( 5 );
	$shop_product->set_virtual( false );
	$shop_product->set_status( 'publish' );
	$product_a   = $shop_product->save();
	$draft_prod  = new WC_Product_Simple();
	$draft_prod->set_name( 'Guard fixture draft jacket' );
	$draft_prod->set_regular_price( '80' );
	$draft_prod->set_status( 'draft' );
	$product_d   = $draft_prod->save();
	$products    = array( $product_a, $product_d );

	wp_set_current_user( $contributor );
	$c_item  = wp_insert_post( array( 'post_type' => 'rbfw_item', 'post_status' => 'draft', 'post_title' => 'Guard fixture contributor item', 'post_author' => $contributor ) );
	$posts[] = $c_item;
	$own     = (int) get_post_meta( $c_item, 'link_wc_product', true );
	$assert( $own > 0 && (int) get_post_meta( $own, 'link_rbfw_id', true ) === $c_item, 'product link: a new item gets its own backing product' );

	foreach ( array( $product_a, $product_d ) as $target ) {
		update_post_meta( $c_item, 'link_wc_product', $target ); // what the Custom Fields bypass stored
		$_POST = array(
			'rbfw_ticket_type_nonce' => wp_create_nonce( 'rbfw_ticket_type_nonce' ),
			'shipping_enable'        => 'no',
			'rent_shipping_class'    => '',
		);
		wp_update_post( array( 'ID' => $c_item, 'post_title' => 'Guard fixture contributor item' ) );
		$_POST = array();
	}
	clean_post_cache( $product_a );
	$a = wc_get_product( $product_a );
	$assert( 'Guard fixture garden chair' === $a->get_name() && $a->get_manage_stock() && ! $a->get_virtual() && ! get_post_meta( $product_a, 'link_rbfw_id', true ), 'product link: a Contributor item pointed at a shop product does not rename or reconfigure it' );
	$assert( 'draft' === get_post_status( $product_d ) && ! get_post_meta( $product_d, 'link_rbfw_id', true ), 'product link: a draft shop product is not published or adopted' );
	$relinked = (int) get_post_meta( $c_item, 'link_wc_product', true );
	$assert( ! in_array( $relinked, array( $product_a, $product_d ), true ) && (int) get_post_meta( $relinked, 'link_rbfw_id', true ) === $c_item, 'product link: the item is re-pointed at a product it owns' );

	wp_set_current_user( $admin );
	$a_item   = wp_insert_post( array( 'post_type' => 'rbfw_item', 'post_status' => 'publish', 'post_title' => 'Guard fixture admin item' ) );
	$posts[]  = $a_item;
	$a_prod   = (int) get_post_meta( $a_item, 'link_wc_product', true );
	wp_update_post( array( 'ID' => $a_item, 'post_title' => 'Guard fixture admin item renamed' ) );
	$assert( $a_prod > 0 && (int) get_post_meta( $a_item, 'link_wc_product', true ) === $a_prod && 'Guard fixture admin item renamed' === get_the_title( $a_prod ), 'product link: re-saving keeps the same owned product and syncs its title' );
	$dup     = wp_insert_post( array( 'post_type' => 'rbfw_item', 'post_status' => 'publish', 'post_title' => 'Guard fixture duplicate' ) );
	$posts[] = $dup;
	update_post_meta( $dup, 'link_wc_product', $a_prod );
	wp_update_post( array( 'ID' => $dup, 'post_title' => 'Guard fixture duplicate' ) );
	$assert( (int) get_post_meta( $dup, 'link_wc_product', true ) !== $a_prod && (int) get_post_meta( $a_prod, 'link_rbfw_id', true ) === $a_item, 'product link: a duplicate sharing another item\'s product gets its own' );

	/* ── 4. Custom Fields guard and the modern editor ───────────────────────────── */
	wp_set_current_user( $contributor );
	foreach ( array( 'rbfw_link_order_id', 'link_wc_product', 'link_rbfw_id', 'check_if_run_once' ) as $key ) {
		$assert( ! current_user_can( 'add_post_meta', $draft, $key ) && ! current_user_can( 'edit_post_meta', $draft, $key ), "custom fields: a Contributor cannot add/edit '$key' on own post" );
	}
	$assert( current_user_can( 'add_post_meta', $draft, 'my_note' ), 'custom fields: other meta keys are unaffected' );
	$_POST = array( 'metakeyinput' => 'rbfw_link_order_id', 'metavalue' => (string) $order_a );
	$added = add_meta( $draft );
	$_POST = array();
	$assert( false === $added && (string) get_post_meta( $draft, 'rbfw_link_order_id', true ) === (string) $order_a && 1 === count( get_post_meta( $draft, 'rbfw_link_order_id' ) ), 'custom fields: core add_meta() refuses the key' );

	$editor_obj = new RBFW_Modern_Editor();
	$me_post    = static function ( $item, $status, $extra = array() ) {
		return array_merge( array(
			'nonce'          => wp_create_nonce( RBFW_Modern_Editor::NONCE_SAVE ),
			'post_id'        => $item,
			'post_title'     => get_the_title( $item ),
			'post_status'    => $status,
			'rbfw_item_type' => 'multiple_items',
			'pricing_types'  => array( 'hourly' => '', 'daily' => 'on', 'weekly' => '', 'monthly' => '' ),
		), $extra );
	};
	$c_item2 = wp_insert_post( array( 'post_type' => 'rbfw_item', 'post_status' => 'draft', 'post_title' => 'Guard fixture contributor item 2', 'post_author' => $contributor ) );
	$posts[] = $c_item2;
	update_post_meta( $c_item2, 'link_wc_product', $product_a );
	$ajax( array( $editor_obj, 'ajax_save' ), $me_post( $c_item2, 'publish', array( 'rbfw_has_frontend_settings' => '1', 'shipping_enable' => 'no' ) ) );
	clean_post_cache( $c_item2 );
	$assert( 'pending' === get_post_status( $c_item2 ), 'modern editor: a Contributor\'s Publish becomes Pending Review' );
	$assert( array( 'hourly' => 'off', 'daily' => 'on', 'weekly' => 'off', 'monthly' => 'off', '_initialized' => '1' ) === get_post_meta( $c_item2, 'pricing_types', true ), 'modern editor: price types are stored as explicit on/off' );
	clean_post_cache( $product_a );
	$assert( ! wc_get_product( $product_a )->get_virtual() && 'Guard fixture garden chair' === get_the_title( $product_a ), 'modern editor: shipping/tax sync never touches a product the item does not own' );
	$ajax( array( $editor_obj, 'ajax_save' ), $me_post( $c_item2, 'draft', array( 'pricing_types' => array() ) ) );
	$assert( array( 'hourly' => 'off', 'daily' => 'off', 'weekly' => 'off', 'monthly' => 'off', '_initialized' => '1' ) === get_post_meta( $c_item2, 'pricing_types', true ), 'modern editor: unticking every type is saved (used to keep the old map)' );

	wp_set_current_user( $admin );
	$a_draft = wp_insert_post( array( 'post_type' => 'rbfw_item', 'post_status' => 'draft', 'post_title' => 'Guard fixture admin draft' ) );
	$posts[] = $a_draft;
	$ajax( array( $editor_obj, 'ajax_save' ), $me_post( $a_draft, 'publish', array(
		'multiple_items_info' => array( array( 'item_name' => 'Chair', 'available_qty' => '5', 'daily_price' => '50' ) ),
	) ) );
	clean_post_cache( $a_draft );
	$assert( 'publish' === get_post_status( $a_draft ), 'modern editor: an administrator still publishes' );
} finally {
	$_POST = array();
	wp_set_current_user( 0 );
	remove_filter( 'pre_option_' . RBFW_Function::MODE_OPTION, $mode_filter );
	remove_filter( 'wp_doing_ajax', '__return_true' );
	foreach ( $posts as $id ) {
		if ( 'rbfw_item' === get_post_type( $id ) ) {
			$hidden = get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'fields' => 'ids', 'meta_key' => 'link_rbfw_id', 'meta_value' => $id, 'numberposts' => -1 ) );
			foreach ( $hidden as $pid ) {
				wp_delete_post( $pid, true );
			}
		}
		wp_delete_post( $id, true );
	}
	foreach ( $products as $pid ) {
		wp_delete_post( $pid, true );
	}
	foreach ( $orders as $oid ) {
		$order = wc_get_order( $oid );
		if ( $order ) {
			$order->delete( true );
		}
	}
	foreach ( $users as $uid ) {
		wp_delete_user( $uid );
	}
	$GLOBALS['rbfw'] = $saved_rbfw;
}

WP_CLI::log( sprintf( '%d checks, %d passed, %d failed.', $checks + $failed, $checks, $failed ) );
if ( $failed ) {
	WP_CLI::error( 'Booking guard checks failed.' );
}
WP_CLI::success( 'Booking guard checks passed.' );
