<?php
/**
 * Unit tests for the settings: the on/off switches of Instagram and Threads, and how settings saved before the switches
 * existed are read. No WordPress needed.
 *
 * Run from the repository root:
 *   php tests/instagram-sync/settings-test.php
 */

define( 'GOCNHAKIM_IG_TESTS', true );
require __DIR__ . '/../../wordpress/wp-content/plugins/gocnhakim-instagram-sync/includes/class-ig-settings.php';

$failures = 0;
$total    = 0;

function expect_same( $label, $expected, $actual ) {
	global $failures, $total;
	$total++;
	$ok = $expected === $actual;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $label . PHP_EOL;
	if ( ! $ok ) {
		$failures++;
		echo '      expected: ' . var_export( $expected, true ) . PHP_EOL;
		echo '      actual:   ' . var_export( $actual, true ) . PHP_EOL;
	}
}

// Settings saved before the switches existed: Threads is on when a Threads username is set, otherwise off. Instagram stays on.
expect_same( 'old settings with a Threads username: Threads on', 1, GOCNHAKIM_IG_Settings::resolve( array( 'threads_username' => 'nasa' ) )['threads_enabled'] );
expect_same( 'old settings without a Threads username: Threads off', 0, GOCNHAKIM_IG_Settings::resolve( array( 'apify_token' => 'x' ) )['threads_enabled'] );
expect_same( 'old settings: Instagram on', 1, GOCNHAKIM_IG_Settings::resolve( array() )['instagram_enabled'] );

// Once saved, a switch keeps the value it was saved with.
expect_same( 'saved off stays off, even with a username', 0, GOCNHAKIM_IG_Settings::resolve( array( 'threads_username' => 'nasa', 'threads_enabled' => 0 ) )['threads_enabled'] );
expect_same( 'saved on stays on', 1, GOCNHAKIM_IG_Settings::resolve( array( 'threads_enabled' => 1 ) )['threads_enabled'] );
expect_same( 'saved Instagram off stays off', 0, GOCNHAKIM_IG_Settings::resolve( array( 'instagram_enabled' => 0 ) )['instagram_enabled'] );

// Other values are kept. A damaged option falls back to the defaults.
expect_same( 'other values kept', 80, GOCNHAKIM_IG_Settings::resolve( array( 'apify_limit' => 80 ) )['apify_limit'] );
$damaged = GOCNHAKIM_IG_Settings::resolve( 'junk' );
expect_same( 'damaged option: provider default', 'apify', $damaged['provider'] );
expect_same( 'damaged option: Threads default off', 0, $damaged['threads_enabled'] );
expect_same( 'damaged option: Instagram default on', 1, $damaged['instagram_enabled'] );
expect_same( 'defaults: Threads off for a new site', 0, GOCNHAKIM_IG_Settings::defaults()['threads_enabled'] );

echo PHP_EOL . ( $total - $failures ) . ' of ' . $total . ' passed' . PHP_EOL;
exit( $failures ? 1 : 0 );
