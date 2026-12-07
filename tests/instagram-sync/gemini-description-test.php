<?php
/**
 * Unit tests for the Gemini description HTML, including products whose stored details are missing or malformed.
 * No WordPress needed.
 *
 * Run from the repository root:
 *   php tests/instagram-sync/gemini-description-test.php
 */

define( 'GOCNHAKIM_IG_TESTS', true );
require __DIR__ . '/../../wordpress/wp-content/plugins/gocnhakim-instagram-sync/includes/class-gemini.php';

// Minimal WordPress helpers used by description_html(). Enough for these tests.
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) {
		return (string) $url;
	}
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text ) {
		return $text;
	}
}
if ( ! function_exists( 'wp_kses_post' ) ) {
	function wp_kses_post( $html ) {
		return $html;
	}
}
if ( ! function_exists( 'wpautop' ) ) {
	function wpautop( $text ) {
		return '<p>' . $text . '</p>';
	}
}

$failures = 0;
$total    = 0;

function expect_equal( $label, $expected, $actual ) {
	global $failures, $total;
	$total++;
	$ok = $expected === $actual;
	if ( ! $ok ) {
		$failures++;
	}
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $label;
	if ( ! $ok ) {
		echo '  expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true );
	}
	echo PHP_EOL;
}

$link = '<p><a href="https://www.instagram.com/p/1/" target="_blank" rel="noopener">View on Instagram</a></p>';

// Products with no stored details: the call site passes array(), so there is no list.
expect_equal(
	'no details: text and link only',
	'<p>Mô tả</p>' . $link,
	GOCNHAKIM_IG_Gemini::description_html( 'Mô tả', 'https://www.instagram.com/p/1/', array() )
);

// Regression: get_meta() returns '' for a product described before the details list existed.
// The old (array) cast turned that into array( '' ), which crashed on $item['label'].
expect_equal(
	'regression: array( "" ) from a missing meta does not crash',
	'<p>Mô tả</p>',
	GOCNHAKIM_IG_Gemini::description_html( 'Mô tả', '', array( '' ) )
);

expect_equal(
	'a plain string instead of an array does not crash',
	'<p>Mô tả</p>',
	GOCNHAKIM_IG_Gemini::description_html( 'Mô tả', '', 'abc' )
);

expect_equal(
	'items without a value are skipped',
	'<p>Mô tả</p>',
	GOCNHAKIM_IG_Gemini::description_html( 'Mô tả', '', array( array( 'label' => 'Giao hàng' ) ) )
);

// Valid items are rendered, and malformed ones among them are dropped.
expect_equal(
	'valid details render; malformed items are dropped',
	'<p>Mô tả</p><ul class="kf-details"><li><strong>Thành phần hoa:</strong> cẩm tú cầu xanh pastel</li><li><strong>Giao hàng:</strong> Giao hỏa tốc nội thành TP.HCM (1–2 giờ).</li></ul>',
	GOCNHAKIM_IG_Gemini::description_html(
		'Mô tả',
		'',
		array(
			array(
				'label' => 'Thành phần hoa',
				'value' => 'cẩm tú cầu xanh pastel',
			),
			'stray string',
			array(
				'label' => 'Giao hàng',
				'value' => 'Giao hỏa tốc nội thành TP.HCM (1–2 giờ).',
			),
		)
	)
);

echo PHP_EOL . ( $total - $failures ) . ' of ' . $total . ' passed' . PHP_EOL;
exit( $failures ? 1 : 0 );
