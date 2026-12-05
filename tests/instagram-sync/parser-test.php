<?php
/**
 * Unit tests for the caption parser. No WordPress needed.
 *
 * Run from the repository root:
 *   php tests/instagram-sync/parser-test.php
 */

define( 'GOCNHAKIM_IG_TESTS', true );
require __DIR__ . '/../../wordpress/wp-content/plugins/gocnhakim-instagram-sync/includes/class-ig-parser.php';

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

// Prices.
$prices = array(
	'Bó hồng đỏ 🌹' . "\n" . 'Giá: 350k' . "\n" . '#hoatuoi'  => '350000',
	'Lan hồ điệp' . "\n" . 'Giá 1.250.000đ'                  => '1250000',
	'Hoa cúc 120.000 VND'                                    => '120000',
	'Price: $12.50 each'                                     => '12.50',
	'$25'                                                    => '25',
	'Giá 1,5k'                                               => '1500',
	'Giá: 250.000 đ'                                         => '250000',
	'Giá từ 300k'                                            => '300000',
	'Hoa hồng giá 350k và 500k'                              => '350000',
	'Giá 12 USD'                                             => '12',
	'Set 3 bó, giao hôm nay'                                 => null,
	'Đặt trước 2 ngày'                                       => null,
	'Hoa 350kg'                                              => null,
	'Giá liên hệ'                                            => null,
	''                                                       => null,
);
foreach ( $prices as $caption => $expected ) {
	expect_equal( 'price(' . json_encode( $caption, JSON_UNESCAPED_UNICODE ) . ')', $expected, GOCNHAKIM_IG_Parser::price( $caption ) );
}

// Titles.
expect_equal( 'title with emoji and hashtag', 'Bó hồng đỏ', GOCNHAKIM_IG_Parser::title( "🌹🌹 Bó hồng đỏ #hoatuoi\nGiá 350k", 'x' ) );
expect_equal( 'title skips a hashtag-only first line', 'Lan hồ điệp', GOCNHAKIM_IG_Parser::title( "#hoatuoi @shop_hoa\n\nLan hồ điệp - giá 1.250.000đ", 'x' ) );
expect_equal( 'title drops the price part', 'Hoa cúc', GOCNHAKIM_IG_Parser::title( 'Hoa cúc — Giá: 90k', 'x' ) );
expect_equal( 'title falls back when empty', 'Instagram post 123456', GOCNHAKIM_IG_Parser::title( '', 'Instagram post 123456' ) );
expect_equal( 'title falls back for emoji only', 'Fallback', GOCNHAKIM_IG_Parser::title( '🌸🌸', 'Fallback' ) );
expect_equal( 'title keeps word giá without a number', 'Hoa giá rẻ', GOCNHAKIM_IG_Parser::title( 'Hoa giá rẻ', 'x' ) );

// Subtitles (the shop's short description).
expect_equal( 'subtitle is the second line', 'Mẫu đơn · hồng vườn · lá xanh', GOCNHAKIM_IG_Parser::subtitle( "Bó hoa signature\nMẫu đơn · hồng vườn · lá xanh\nGiá 500k" ) );
expect_equal( 'subtitle empty for one-line caption', '', GOCNHAKIM_IG_Parser::subtitle( 'Lan hồ điệp Giá 1.250.000đ #lan' ) );
expect_equal( 'subtitle skips a hashtag-only line', 'Hồng vườn', GOCNHAKIM_IG_Parser::subtitle( "Bó hồng\n#hoatuoi\nHồng vườn 🌹" ) );

// Hashtags.
expect_equal( 'hashtags lower-cased and unique', array( 'hoatuoi', 'hong_do' ), GOCNHAKIM_IG_Parser::hashtags( 'Hoa #HoaTuoi #hong_do #hoatuoi' ) );
expect_equal( 'hashtags keep accents', array( 'hoa_đỏ' ), GOCNHAKIM_IG_Parser::hashtags( 'Đẹp quá #hoa_đỏ' ) );
expect_equal( 'hashtags none', array(), GOCNHAKIM_IG_Parser::hashtags( 'no tags here' ) );

echo PHP_EOL . ( $total - $failures ) . ' of ' . $total . ' passed' . PHP_EOL;
exit( $failures ? 1 : 0 );
