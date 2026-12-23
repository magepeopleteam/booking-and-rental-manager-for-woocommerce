<?php
/**
 * Security regression for stored XSS planted by a Contributor in their own
 * rental item (Patchstack, Booking and Rental Manager <= 2.8.12):
 *
 *  A. Additional service name / price / price type: the Classic editor save
 *     stored wp_json_encode() output without wp_slash(), so typed "\u003c"
 *     became a live JSON escape, and templates/forms/multi-items-registration.php
 *     printed the decoded values into value="" attributes without esc_attr().
 *  B. FAQ answer: wp_kses_post() keeps class and data-*, so a
 *     <div class="dependency-field" data-depends=...> reached the admin
 *     field-dependency script on the item's edit screen.
 *
 * Run on a development site with WooCommerce and this plugin active:
 *   wp eval-file wp-content/plugins/booking-and-rental-manager-for-woocommerce/tests/service-name-faq-xss.php
 * The browser half is tests/service-name-faq-xss.cjs.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}
if ( ! class_exists( 'RBFW_Extra_Service' ) || ! class_exists( 'RBFW_Faq_Settings' ) ) {
	WP_CLI::error( 'Booking and Rental Manager is not active.' );
}
require_once ABSPATH . 'wp-admin/includes/user.php';

$checks = 0;
$failed = 0;
$soft   = (bool) getenv( 'RBFW_TEST_SOFT' ); // RBFW_TEST_SOFT=1 logs every failure and keeps going.
$assert = static function ( $condition, $message ) use ( &$checks, &$failed, $soft ) {
	++$checks;
	if ( ! $condition ) {
		if ( ! $soft ) {
			throw new RuntimeException( 'FAIL: ' . $message );
		}
		++$failed;
		WP_CLI::log( 'FAIL: ' . $message );
		return;
	}
	WP_CLI::log( 'PASS: ' . $message );
};
// Versions before the fix have no FAQ filter of their own; they used wp_kses_post().
$faq_kses = function_exists( 'rbfw_faq_kses' ) ? 'rbfw_faq_kses' : 'wp_kses_post';

// The reporter's marker, typed as six-character escapes (backslash, u, 0, 0, 3, c ...).
$p1 = 'Helmet\u0022\u003e\u003cimg src=x onerror=window.vhxss=(window.vhxss||0)+1;document.title=`VHXSS`+document.title;console.log(`VHXSS`,`A`)\u003e';
// The reporter's FAQ payload (Code tab), as sent by the browser.
$p2 = '<p>Bring an ID card.</p><div class=dependency-field data-depends=[{&quot;&lt;img&#32;src=x&#32;onerror=window.vhxss=(window.vhxss||0)+1;document.title=`VHXSS`+document.title;console.log(`VHXSS`,`F`)&gt;&quot;:{&quot;type&quot;:&quot;empty&quot;}}]>Deposit</div>';

$users      = array();
$posts      = array();
$saved_user = get_current_user_id();
$saved_post = $_POST;
$saved_req  = $_REQUEST;

$make_user = static function ( $role ) use ( &$users ) {
	$id      = wp_insert_user(
		array(
			'user_login' => 'rbfwxss_' . $role . '_' . wp_generate_password( 6, false ),
			'user_pass'  => wp_generate_password( 20 ),
			'user_email' => 'rbfwxss_' . $role . '_' . wp_generate_password( 6, false ) . '@example.invalid',
			'role'       => $role,
		)
	);
	$users[] = $id;
	return $id;
};

$render_multi_items = static function ( $post_id ) {
	ob_start();
	include RBFW_TEMPLATE_PATH . 'forms/multi-items-registration.php';
	return ob_get_clean();
};

$ajax = static function ( $callback, array $post ) {
	$_POST    = wp_slash( $post );
	$_REQUEST = $_POST;
	$die      = static function () {
		return static function () {
			throw new RuntimeException( 'rbfw-test-die' );
		};
	};
	add_filter( 'wp_doing_ajax', '__return_true' );
	add_filter( 'wp_die_ajax_handler', $die );
	ob_start();
	try {
		call_user_func( $callback );
	} catch ( RuntimeException $e ) {
		if ( 'rbfw-test-die' !== $e->getMessage() ) {
			ob_end_clean();
			throw $e;
		}
	} finally {
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', $die );
	}
	$out = ob_get_clean();
	return json_decode( $out, true );
};

try {
	$contributor = $make_user( 'contributor' );
	$subscriber  = $make_user( 'subscriber' );
	$editor      = $make_user( 'editor' );

	$item = wp_insert_post(
		array(
			'post_type'   => 'rbfw_item',
			'post_status' => 'pending',
			'post_title'  => 'RBFW XSS probe',
			'post_author' => $contributor,
		)
	);
	$posts[] = $item;
	update_post_meta( $item, 'rbfw_item_type', 'multiple_items' );
	update_post_meta( $item, 'rbfw_enable_category_service_price', 'on' );
	update_post_meta( $item, 'rbfw_enable_daily_rate', 'yes' );
	update_post_meta( $item, 'multiple_items_info', array( array( 'item_name' => 'Bike', 'available_qty' => 5, 'daily_price' => 20 ) ) );

	/* ── A1. Classic editor save stores the typed text, not live JSON escapes ── */
	wp_set_current_user( $contributor );
	$_POST = wp_slash(
		array(
			'rbfw_ticket_type_nonce'             => wp_create_nonce( 'rbfw_ticket_type_nonce' ),
			'post_ID'                            => $item,
			'rbfw_item_type'                     => 'multiple_items',
			'rbfw_enable_category_service_price' => 'on',
			'rbfw_service_category_price'        => array(
				array(
					'cat_title'    => 'Service Type',
					'cat_services' => array(
						array( 'icon' => '', 'title' => $p1, 'price' => '5', 'service_price_type' => 'day_wise' ),
						array( 'icon' => '', 'title' => 'Child seat', 'price' => '3', 'service_price_type' => 'one_time' ),
					),
				),
			),
		)
	);
	$_REQUEST = $_POST;
	$saver    = ( new ReflectionClass( 'RBFW_Extra_Service' ) )->newInstanceWithoutConstructor();
	$saver->settings_save( $item );
	$stored = get_post_meta( $item, 'rbfw_service_category_price', true );
	$assert( is_array( $stored ), 'classic save stores the service categories as an array' );
	$title = $stored[0]['cat_services'][0]['title'] ?? null;
	$assert( $p1 === $title, 'typed \\u003c text is kept literally (backslashes not stripped)' );
	$assert( false === strpos( (string) $title, '<' ) && false === strpos( (string) $title, '"' ), 'stored title holds no quote or angle bracket' );
	$assert( 'Child seat' === ( $stored[0]['cat_services'][1]['title'] ?? '' ) && '3' === ( $stored[0]['cat_services'][1]['price'] ?? '' ) && 'one_time' === ( $stored[0]['cat_services'][1]['service_price_type'] ?? '' ), 'ordinary service row saved unchanged' );

	// Every reader that decodes this meta still gets the rows.
	$assert( 2 === count( rbfw_get_extra_service_category_rows_for_test( $item ) ), 'array form is read back by the template reader logic' );

	// Wrong nonce: nothing is written.
	update_post_meta( $item, 'rbfw_service_category_price', array( 'sentinel' ) );
	$_POST['rbfw_ticket_type_nonce'] = 'bad';
	$saver->settings_save( $item );
	$assert( array( 'sentinel' ) === get_post_meta( $item, 'rbfw_service_category_price', true ), 'save with an invalid nonce changes nothing' );
	// Another user's item: nothing is written.
	wp_set_current_user( $subscriber );
	$_POST['rbfw_ticket_type_nonce'] = wp_create_nonce( 'rbfw_ticket_type_nonce' );
	$saver->settings_save( $item );
	$assert( array( 'sentinel' ) === get_post_meta( $item, 'rbfw_service_category_price', true ), 'save by a user who cannot edit the item changes nothing' );
	wp_set_current_user( $contributor );
	$_POST['rbfw_ticket_type_nonce'] = wp_create_nonce( 'rbfw_ticket_type_nonce' );
	$saver->settings_save( $item );

	/* ── A2. Item page output, array data from the fixed save ── */
	wp_set_current_user( $editor );
	$html = $render_multi_items( $item );
	$assert( false !== strpos( $html, 'rbfw_category_wise_info[0][0][name]' ), 'multi-items form renders the service rows' );
	$assert( false === stripos( $html, '<img src=x' ), 'no <img> element in the rendered form (new data)' );
	$assert( false !== strpos( $html, 'value="Child seat" name="rbfw_category_wise_info[0][1][name]"' ), 'ordinary service name still posted with the form' );
	$assert( false !== strpos( $html, 'value="one_time" name="rbfw_category_wise_info[0][1][service_price_type]"' ) && false !== strpos( $html, 'value="3" name="rbfw_category_wise_info[0][1][price]"' ), 'ordinary price type and price still posted with the form' );

	/* ── A3. Item page output, JSON stored by 2.8.12 (live escapes) ── */
	$legacy = array(
		array(
			'cat_title'    => 'Service Type',
			'cat_services' => array(
				array( 'icon' => '', 'title' => $p1, 'price' => '5', 'service_price_type' => 'day_wise' ),
				array( 'icon' => '', 'title' => 'Lock', 'price' => '5\u0022\u003e\u003cimg src=x onerror=window.vhprice=1\u003e', 'service_price_type' => 'day_wise\u0022\u003e\u003cimg src=x onerror=window.vhtype=1\u003e' ),
			),
		),
	);
	update_post_meta( $item, 'rbfw_service_category_price', wp_json_encode( $legacy ) ); // 2.8.12 save, no wp_slash().
	$decoded = json_decode( get_post_meta( $item, 'rbfw_service_category_price', true ), true );
	$assert( false !== strpos( $decoded[0]['cat_services'][0]['title'], '"><img' ), 'precondition: 2.8.12-stored JSON decodes to markup' );
	$html = $render_multi_items( $item );
	$assert( false === stripos( $html, '<img src=x' ), 'no <img> element in the rendered form (2.8.12 data)' );
	$assert( false !== strpos( $html, 'value="Helmet&quot;&gt;&lt;img src=x onerror=' ), 'service name is attribute-escaped' );
	$assert( false !== strpos( $html, 'value="5&quot;&gt;&lt;img src=x onerror=window.vhprice=1&gt;" name="rbfw_category_wise_info[0][1][price]"' ), 'service price is attribute-escaped' );
	$assert( false !== strpos( $html, 'value="day_wise&quot;&gt;&lt;img src=x onerror=window.vhtype=1&gt;" name="rbfw_category_wise_info[0][1][service_price_type]"' ), 'service price type is attribute-escaped' );

	/* ── B1. FAQ filter ── */
	$clean = $faq_kses( $p2 );
	$assert( false === stripos( $clean, 'data-depends' ) && false === stripos( $clean, 'dependency-field' ) && false === stripos( $clean, 'class' ), 'FAQ filter drops class and data-depends' );
	$assert( false !== strpos( $clean, '<p>Bring an ID card.</p>' ) && false !== strpos( $clean, 'Deposit</div>' ), 'FAQ filter keeps the answer text and tags' );
	$rich = '<p><strong>Bold</strong> <a href="https://example.com/x" title="t">link</a> <img src="https://example.com/a.png" alt="A" data-x="1" class="alignleft"></p><ul><li>one</li></ul>';
	$rich_clean = $faq_kses( $rich );
	$assert( false !== strpos( $rich_clean, '<strong>Bold</strong>' ) && false !== strpos( $rich_clean, 'href="https://example.com/x"' ) && false !== strpos( $rich_clean, 'alt="A"' ) && false !== strpos( $rich_clean, '<li>one</li>' ), 'FAQ filter keeps ordinary formatting, links and images' );
	$assert( false === strpos( $rich_clean, 'data-x' ) && false === strpos( $rich_clean, 'alignleft' ), 'FAQ filter drops class and data-* on every tag' );
	$assert( 'rbfw_faq_kses' === $faq_kses && '' === rbfw_faq_kses( array( '<b>x</b>' ) ), 'FAQ filter returns an empty string for non-scalar input' );

	/* ── B2. FAQ saves through the real AJAX handlers ── */
	$faq = ( new ReflectionClass( 'RBFW_Faq_Settings' ) )->newInstanceWithoutConstructor();
	delete_post_meta( $item, 'mep_event_faq' );
	wp_set_current_user( $contributor );
	$res = $ajax( array( $faq, 'save_faq_data_settings' ), array( 'nonce' => wp_create_nonce( 'rbfw_faq_data_save_action' ), 'rbfw_faq_postID' => $item, 'rbfw_faq_title' => 'What to bring?', 'rbfw_faq_content' => $p2 ) );
	$assert( ! empty( $res['success'] ), 'Contributor can still add a FAQ to their own item (classic)' );
	$stored_faq = get_post_meta( $item, 'mep_event_faq', true );
	$assert( false === stripos( $stored_faq[0]['rbfw_faq_content'], 'data-depends' ) && false === stripos( $stored_faq[0]['rbfw_faq_content'], 'dependency-field' ), 'classic FAQ add stores no data-depends/class' );
	$assert( false !== strpos( $stored_faq[0]['rbfw_faq_content'], 'Bring an ID card.' ), 'classic FAQ add keeps the answer' );

	$res = $ajax( array( $faq, 'faq_data_update' ), array( 'nonce' => wp_create_nonce( 'rbfw_faq_data_update_action' ), 'rbfw_faq_postID' => $item, 'rbfw_faq_itemID' => 0, 'rbfw_faq_title' => 'What to bring?', 'rbfw_faq_content' => $p2 . '<p>Updated.</p>' ) );
	$stored_faq = get_post_meta( $item, 'mep_event_faq', true );
	$assert( ! empty( $res['success'] ) && false === stripos( $stored_faq[0]['rbfw_faq_content'], 'data-depends' ), 'classic FAQ update stores no data-depends' );

	$res = $ajax( array( $faq, 'me_faq_save' ), array( 'nonce' => wp_create_nonce( 'rbfw_faq_data_save_action' ), 'rbfw_faq_postID' => $item, 'rbfw_faq_title' => 'Modern', 'rbfw_faq_content' => $p2 ) );
	$stored_faq = get_post_meta( $item, 'mep_event_faq', true );
	$assert( ! empty( $res['success'] ) && 2 === count( $stored_faq ) && false === stripos( $stored_faq[1]['rbfw_faq_content'], 'data-depends' ), 'modern FAQ add stores no data-depends' );
	$res = $ajax( array( $faq, 'me_faq_update' ), array( 'nonce' => wp_create_nonce( 'rbfw_faq_data_update_action' ), 'rbfw_faq_postID' => $item, 'rbfw_faq_itemID' => 1, 'rbfw_faq_title' => 'Modern', 'rbfw_faq_content' => $p2 . '<p>Updated.</p>' ) );
	$stored_faq = get_post_meta( $item, 'mep_event_faq', true );
	$assert( ! empty( $res['success'] ) && false === stripos( $stored_faq[1]['rbfw_faq_content'], 'data-depends' ), 'modern FAQ update stores no data-depends' );

	// Rejected access is unchanged.
	wp_set_current_user( $subscriber );
	$res = $ajax( array( $faq, 'save_faq_data_settings' ), array( 'nonce' => wp_create_nonce( 'rbfw_faq_data_save_action' ), 'rbfw_faq_postID' => $item, 'rbfw_faq_title' => 'x', 'rbfw_faq_content' => 'x' ) );
	$assert( empty( $res['success'] ) && 2 === count( get_post_meta( $item, 'mep_event_faq', true ) ), 'Subscriber cannot add a FAQ to the item' );
	wp_set_current_user( $contributor );
	$res = $ajax( array( $faq, 'save_faq_data_settings' ), array( 'nonce' => 'bad', 'rbfw_faq_postID' => $item, 'rbfw_faq_title' => 'x', 'rbfw_faq_content' => 'x' ) );
	$assert( empty( $res['success'] ) && 2 === count( get_post_meta( $item, 'mep_event_faq', true ) ), 'FAQ add with an invalid nonce is refused' );

	/* ── B3. FAQ stored by 2.8.12 is filtered when printed ── */
	update_post_meta( $item, 'mep_event_faq', array( array( 'rbfw_faq_title' => 'Old', 'rbfw_faq_content' => $p2 ) ) );
	wp_set_current_user( $editor );
	ob_start();
	$faq->show_faq_data( $item );
	$classic = ob_get_clean();
	ob_start();
	RBFW_Faq_Settings::show_faq_data_modern( $item );
	$modern = ob_get_clean();
	ob_start();
	rbfw_get_faq_func( $item );
	$front1 = ob_get_clean();
	ob_start();
	rbfw_the_faq_style_two_func( $item );
	$front2 = ob_get_clean();
	foreach ( array( 'Classic edit screen' => $classic, 'Modern edit screen' => $modern, 'item page (default FAQ)' => $front1, 'item page (FAQ style two)' => $front2 ) as $where => $out ) {
		$assert( false !== strpos( $out, 'Bring an ID card.' ), $where . ': FAQ answer is shown' );
		$assert( false === stripos( $out, 'data-depends' ) && false === stripos( $out, 'dependency-field' ), $where . ': stored data-depends payload is not printed' );
	}
} finally {
	foreach ( $posts as $id ) {
		wp_delete_post( $id, true );
	}
	foreach ( $users as $id ) {
		wp_delete_user( $id );
	}
	wp_set_current_user( $saved_user );
	$_POST    = $saved_post;
	$_REQUEST = $saved_req;
}

/**
 * Mirrors the read in templates/forms/multi-items-registration.php: the meta
 * may be an array (current saves) or a JSON string (older saves).
 */
function rbfw_get_extra_service_category_rows_for_test( $post_id ) {
	$value = get_post_meta( $post_id, 'rbfw_service_category_price', true );
	if ( ! is_array( $value ) ) {
		$value = json_decode( $value, true );
	}
	$rows = array();
	foreach ( (array) $value as $cat ) {
		foreach ( (array) ( $cat['cat_services'] ?? array() ) as $service ) {
			$rows[] = $service;
		}
	}
	return $rows;
}

if ( $failed ) {
	WP_CLI::error( "{$failed} of {$checks} checks failed." );
}
WP_CLI::success( "{$checks} checks passed." );
