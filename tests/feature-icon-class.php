<?php
/**
 * Feature icons are CSS class names only (Wordfence CVE-2026-147575).
 *
 * The feature-category icon is printed inside class="...". The text sanitizers keep
 * double quotes, so a Contributor could save `" onclick="..." style="..." x="` through
 * the modern editor and the classic meta box (?rbfw_classic=1) printed it with
 * wp_kses_post(), which leaves quotes alone: an admin's click ran the script.
 *
 * Run on a development site with WooCommerce and this plugin active:
 * wp eval-file wp-content/plugins/booking-and-rental-manager-for-woocommerce/tests/feature-icon-class.php
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}
if ( 'production' === wp_get_environment_type() ) {
	WP_CLI::error( 'This site reports a production environment.' );
}
if ( ! class_exists( 'RBFW_Modern_Editor' ) || ! class_exists( 'RBFW_General_Info' ) ) {
	WP_CLI::error( 'Booking and Rental Manager must be active.' );
}

$pass   = 0;
$fail   = 0;
$assert = static function ( $condition, $message, $detail = '' ) use ( &$pass, &$fail ) {
	if ( $condition ) {
		++$pass;
		WP_CLI::log( 'PASS ' . $message );
	} else {
		++$fail;
		WP_CLI::log( 'FAIL ' . $message . ( '' !== $detail ? ' - ' . $detail : '' ) );
	}
};

$payload  = '" onclick="alert(document.domain)" style="position:fixed;top:0;left:0;width:100vw;height:100vh;z-index:99999" data-x="';
$is_class = static function ( $icon ) {
	return is_string( $icon ) && (bool) preg_match( '/^[A-Za-z0-9_ -]*$/', $icon );
};
// Real <i> elements carrying an on* handler or style attribute (text inside an attribute value does not count).
$icon_handlers = static function ( $html ) {
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>' );
	libxml_clear_errors();
	$found = array();
	foreach ( $doc->getElementsByTagName( 'i' ) as $el ) {
		foreach ( $el->attributes as $attr ) {
			if ( 'style' === strtolower( $attr->name ) || 0 === stripos( $attr->name, 'on' ) ) {
				$found[] = $attr->name . '=' . $attr->value;
			}
		}
	}
	return $found;
};
$feature_icon = static function ( $post_id ) {
	$meta = get_post_meta( $post_id, 'rbfw_feature_category', true );
	return is_array( $meta ) && isset( $meta[0]['cat_features'][0]['icon'] ) ? $meta[0]['cat_features'][0]['icon'] : null;
};
// Store meta exactly as an older version could have, bypassing the save sanitizer.
$store_raw = static function ( $post_id, $value ) {
	global $wpdb;
	delete_post_meta( $post_id, 'rbfw_feature_category' );
	$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $post_id, 'meta_key' => 'rbfw_feature_category', 'meta_value' => maybe_serialize( $value ) ) );
	wp_cache_delete( $post_id, 'post_meta' );
};
$throw = static function () {
	return static function ( $message ) {
		throw new RuntimeException( is_string( $message ) ? $message : 'wp_die' );
	};
};
$ajax = static function ( $action, array $post ) use ( $throw ) {
	$_POST    = $post;
	$_REQUEST = $post;
	add_filter( 'wp_doing_ajax', '__return_true' );
	add_filter( 'wp_die_ajax_handler', $throw );
	add_filter( 'wp_die_handler', $throw );
	ob_start();
	try {
		do_action( 'wp_ajax_' . $action );
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	$out = ob_get_clean();
	remove_filter( 'wp_doing_ajax', '__return_true' );
	remove_filter( 'wp_die_ajax_handler', $throw );
	remove_filter( 'wp_die_handler', $throw );
	$_POST = $_REQUEST = array();
	return json_decode( (string) $out, true );
};
$features = static function ( $icon, $title = 'Wifi' ) {
	return array( array( 'cat_title' => 'Features', 'cat_features' => array( array( 'icon' => $icon, 'title' => $title ) ) ) );
};

$users = array();
$posts = array();
$orig  = get_current_user_id();
try {
	foreach ( array( 'contributor', 'administrator' ) as $role ) {
		$users[ $role ] = wp_insert_user( array( 'user_login' => 'zz_icon_' . $role . '_' . wp_rand( 1000, 99999 ), 'user_pass' => wp_generate_password(), 'role' => $role ) );
	}

	// 1. Contributor saves the reported payload through the modern editor.
	wp_set_current_user( $users['contributor'] );
	$nonce   = wp_create_nonce( RBFW_Modern_Editor::NONCE_SAVE );
	$created = $ajax( 'rbfw_modern_editor_create', array( 'action' => 'rbfw_modern_editor_create', 'nonce' => $nonce ) );
	$own_id  = (int) ( $created['data']['post_id'] ?? 0 );
	$posts[] = $own_id;
	$assert( $own_id > 0, 'contributor can still create a draft rental item' );
	$saved = $ajax( 'rbfw_modern_editor_save', array(
		'action'                                         => 'rbfw_modern_editor_save',
		'nonce'                                          => $nonce,
		'post_id'                                        => (string) $own_id,
		'post_title'                                     => 'ZZ Icon Item',
		'rbfw_item_type'                                 => 'bike_car_sd',
		'rbfw_feature_category'                          => wp_slash( $features( $payload ) ),
	) );
	$assert( ! empty( $saved['success'] ), 'contributor save of their own item still succeeds' );
	$icon = $feature_icon( $own_id );
	$assert( $is_class( $icon ), 'modern editor stores the icon as class names only', var_export( $icon, true ) );
	$assert( 'Wifi' === ( get_post_meta( $own_id, 'rbfw_feature_category', true )[0]['cat_features'][0]['title'] ?? '' ), 'feature title is kept' );

	// 2. A real icon round-trips unchanged.
	$ajax( 'rbfw_modern_editor_save', array(
		'action'                => 'rbfw_modern_editor_save',
		'nonce'                 => $nonce,
		'post_id'               => (string) $own_id,
		'post_title'            => 'ZZ Icon Item',
		'rbfw_item_type'        => 'bike_car_sd',
		'rbfw_feature_category' => wp_slash( $features( 'fa-solid fa-car-side' ) ),
	) );
	$assert( 'fa-solid fa-car-side' === $feature_icon( $own_id ), 'a library icon is saved unchanged', var_export( $feature_icon( $own_id ), true ) );

	// 3. A contributor still cannot save someone else's item.
	wp_set_current_user( $users['administrator'] );
	$admin_id = wp_insert_post( array( 'post_type' => 'rbfw_item', 'post_status' => 'publish', 'post_title' => 'ZZ Admin Item' ) );
	$posts[]  = $admin_id;
	update_post_meta( $admin_id, 'rbfw_feature_category', $features( 'fas fa-wifi' ) );
	wp_set_current_user( $users['contributor'] );
	$denied = $ajax( 'rbfw_modern_editor_save', array(
		'action'                => 'rbfw_modern_editor_save',
		'nonce'                 => $nonce,
		'post_id'               => (string) $admin_id,
		'rbfw_feature_category' => wp_slash( $features( $payload ) ),
	) );
	$assert( empty( $denied['success'] ) && 'fas fa-wifi' === $feature_icon( $admin_id ), "contributor cannot change another user's item" );

	// 4. update_post_meta() from any other code path is cleaned by the meta sanitizer.
	wp_set_current_user( $users['administrator'] );
	update_post_meta( $admin_id, 'rbfw_feature_category', $features( $payload ) );
	$assert( $is_class( $feature_icon( $admin_id ) ), 'update_post_meta() stores class names only', var_export( $feature_icon( $admin_id ), true ) );

	// 5. Meta saved by an older version: the classic meta box prints no handler.
	$store_raw( $own_id, $features( $payload ) );
	ob_start();
	( new ReflectionClass( 'RBFW_General_Info' ) )->newInstanceWithoutConstructor()->features_category( $own_id );
	$html = (string) ob_get_clean();
	$assert( false !== strpos( $html, 'rbfw_feature_icon_preview' ), 'classic meta box renders the feature rows' );
	$assert( array() === $icon_handlers( $html ), 'classic meta box prints no onclick/style from the stored icon', implode( ' | ', $icon_handlers( $html ) ) );
	$assert( (bool) preg_match( '/<input[^>]*\[0\]\[cat_features\]\[0\]\[icon\][^>]*value="&quot; onclick=&quot;/', $html ), 'hidden icon input keeps the stored value escaped' );

	// 6. Front-end readers get class names for the same stored meta.
	$read = rbfw_get_feature_category_meta( $own_id );
	$assert( $is_class( $read[0]['cat_features'][0]['icon'] ?? null ), 'rbfw_get_feature_category_meta() returns class names only', var_export( $read[0]['cat_features'][0]['icon'] ?? null, true ) );

	// 7. Search popup AJAX (public): titles and icons are escaped.
	$store_raw( $admin_id, array( array( 'cat_title' => 'Tom\'s "Gear" & <b>more</b>', 'cat_features' => array( array( 'icon' => $payload, 'title' => 'Wi\'fi "5G"' ) ) ) ) );
	wp_set_current_user( 0 );
	$popup = $ajax( 'rbfw_get_rent_item_category_info', array( 'post_id' => (string) $admin_id, 'nonce' => wp_create_nonce( 'rbfw_get_rent_item_category_info_action' ) ) );
	$phtml = is_array( $popup ) ? (string) ( $popup['data'] ?? '' ) : '';
	$assert( false !== strpos( $phtml, 'rbfw_popup_fearure_lists' ), 'search popup still lists the features', $phtml );
	$assert( array() === $icon_handlers( $phtml ) && false === strpos( $phtml, '<b>' ), 'search popup prints no markup from stored text', $phtml );
	$assert( false !== strpos( $phtml, 'Tom&#039;s &quot;Gear&quot; &amp; more' ) && false === strpos( $phtml, '&amp;lt;' ), 'search popup title reads as typed', $phtml );
} catch ( Throwable $e ) {
	$assert( false, 'test ran without errors', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
} finally {
	wp_set_current_user( $orig );
	foreach ( array_filter( $posts ) as $id ) {
		wp_delete_post( $id, true );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $users as $id ) {
		if ( $id && ! is_wp_error( $id ) ) {
			wp_delete_user( $id );
		}
	}
}

WP_CLI::log( sprintf( '%d/%d checks passed', $pass, $pass + $fail ) );
if ( $fail ) {
	WP_CLI::halt( 1 );
}
