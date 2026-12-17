<?php
/**
 * Regression tests: the settings object is a real global even when WordPress is loaded
 * from inside a function, and rbfw_get_option() never fatals or returns null without it.
 *
 * WP-CLI loads WordPress from inside a function, exactly like BlogVault, MalCare and
 * WP Remote do, so this file exercises the reported situation by itself.
 *
 * Run with:
 *   wp --path=/var/www/html/magepeople eval-file wp-content/plugins/booking-and-rental-manager-for-woocommerce/tests/settings-global-scope.php
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$checks = 0;
$failed = 0;
$assert = static function ( $condition, $message ) use ( &$checks, &$failed ) {
	if ( ! $condition ) {
		++$failed;
		WP_CLI::log( 'FAIL ' . $message );
		return;
	}
	++$checks;
	WP_CLI::log( 'PASS ' . $message );
};

$section      = 'zz_rbfw_scope_test';
$loaded_rbfw  = $GLOBALS['rbfw'] ?? null;
$loaded_slots = $GLOBALS['RBFW_Timeslots_Page'] ?? null;

update_option(
	$section,
	array(
		'text'     => 'stored',
		'markup'   => '<script>alert(1)</script>',
		'empty'    => '',
		'zero'     => '0',
		'statuses' => array( 'processing' => 'processing' ),
	),
	false
);

$expected = array(
	'text'     => 'stored',
	'markup'   => '&lt;script&gt;alert(1)&lt;/script&gt;',
	'empty'    => 'default',
	'zero'     => 'default',
	'statuses' => array( 'processing' => 'processing' ),
	'missing'  => 'default',
);

try {
	$assert( $loaded_rbfw instanceof MageRBFWClass, 'the settings object is a global after a function-scope load' );
	$assert( $loaded_slots instanceof RBFW_Timeslots_Page, 'the time slots object is a global after a function-scope load' );

	foreach ( array( 'with the settings object' => $loaded_rbfw, 'without the settings object' => null ) as $label => $object ) {
		$GLOBALS['rbfw'] = $object;

		foreach ( $expected as $key => $value ) {
			try {
				$actual = rbfw_get_option( $key, $section, 'default' );
			} catch ( Error $e ) {
				$actual = $e;
			}
			$assert( $value === $actual, "'$key' resolves as on a normal page load $label" );
		}
		try {
			$actual = rbfw_get_option( 'text', 'zz_rbfw_section_that_does_not_exist', 'default' );
		} catch ( Error $e ) {
			$actual = $e;
		}
		$assert( 'default' === $actual, "a section that was never saved returns the default $label" );
	}
} finally {
	$GLOBALS['rbfw'] = $loaded_rbfw;
	delete_option( $section );
}

if ( $failed ) {
	WP_CLI::error( "$failed checks failed, $checks passed." );
}
WP_CLI::success( "$checks checks passed." );
