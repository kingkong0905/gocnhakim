<?php
/**
 * Unit tests for the R2 request signing (AWS Signature Version 4) and the R2 settings check. No WordPress needed.
 *
 * Run from the repository root:
 *   php tests/instagram-sync/r2-signature-test.php
 */

define( 'GOCNHAKIM_IG_TESTS', true );
require __DIR__ . '/../../wordpress/wp-content/plugins/gocnhakim-instagram-sync/includes/class-r2-images.php';

$failures = 0;

/**
 * @param string $label Description of the check.
 * @param bool   $ok    Result.
 */
function r2_check( $label, $ok ) {
	global $failures;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $label . PHP_EOL;
	if ( ! $ok ) {
		++$failures;
	}
}

// Known answer: the "get-vanilla" example in the AWS Signature Version 4 test suite.
$expected = 'AWS4-HMAC-SHA256 Credential=AKIDEXAMPLE/20150830/us-east-1/service/aws4_request, SignedHeaders=host;x-amz-date, Signature=5fa00fa31553b73ebf1942676e86291e8372ff2a2260956d9b8aae1d763fbf31';
$auth     = GOCNHAKIM_IG_R2::sign_v4(
	'GET',
	'/',
	'',
	array(
		'host'       => 'example.amazonaws.com',
		'x-amz-date' => '20150830T123600Z',
	),
	hash( 'sha256', '' ),
	'AKIDEXAMPLE',
	'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY',
	'20150830T123600Z',
	'us-east-1',
	'service'
);
r2_check( 'signature matches the AWS example', $expected === $auth );

// Header names are case-insensitive.
$auth_other_case = GOCNHAKIM_IG_R2::sign_v4(
	'GET',
	'/',
	'',
	array(
		'Host'       => 'example.amazonaws.com',
		'X-Amz-Date' => '20150830T123600Z',
	),
	hash( 'sha256', '' ),
	'AKIDEXAMPLE',
	'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY',
	'20150830T123600Z',
	'us-east-1',
	'service'
);
r2_check( 'header names are case-insensitive', $auth === $auth_other_case );

// R2 is ready only when it is switched on and every connection setting is filled in.
$full = array(
	'r2_enabled'           => 1,
	'r2_account_id'        => 'acc123',
	'r2_access_key_id'     => 'AKIDTEST',
	'r2_secret_access_key' => 'secret',
	'r2_bucket'            => 'gocnhakim-images',
	'r2_public_url'        => 'https://images.example',
);
r2_check( 'enabled with every setting', GOCNHAKIM_IG_R2::enabled( $full ) );
r2_check( 'off when the switch is off', ! GOCNHAKIM_IG_R2::enabled( array_merge( $full, array( 'r2_enabled' => 0 ) ) ) );
r2_check( 'off without the secret key', ! GOCNHAKIM_IG_R2::enabled( array_merge( $full, array( 'r2_secret_access_key' => '' ) ) ) );
r2_check( 'off without the public URL', ! GOCNHAKIM_IG_R2::enabled( array_merge( $full, array( 'r2_public_url' => '  ' ) ) ) );
r2_check( 'off without a bucket', ! GOCNHAKIM_IG_R2::enabled( array_merge( $full, array( 'r2_bucket' => '' ) ) ) );

echo $failures ? $failures . ' check(s) failed' : 'All checks passed', PHP_EOL;
exit( $failures ? 1 : 0 );
