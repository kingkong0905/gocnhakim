<?php
/**
 * Unit tests for the wp-admin products list: the Source column (Instagram, Threads or Manual). No WordPress needed.
 *
 * Run from the repository root:
 *   php tests/instagram-sync/product-source-column-test.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'GOCNHAKIM_IG_TESTS', true );
require __DIR__ . '/../../wordpress/wp-content/plugins/gocnhakim-instagram-sync/includes/class-ig-sync.php';
require __DIR__ . '/../../wordpress/wp-content/plugins/gocnhakim-instagram-sync/includes/class-ig-admin.php';

// WordPress helpers used by the column code. Enough for these tests.
$GLOBALS['meta'] = array();

function get_post_meta( $post_id, $key, $single = false ) {
	return isset( $GLOBALS['meta'][ $post_id ][ $key ] ) ? $GLOBALS['meta'][ $post_id ][ $key ] : '';
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_html__( $text ) {
	return $text;
}
function esc_url( $url ) {
	return (string) $url;
}
function __( $text ) {
	return $text;
}

// The screen the style check sees. Set per test below.
$GLOBALS['screen_id'] = 'edit-product';
function get_current_screen() {
	return (object) array( 'id' => $GLOBALS['screen_id'] );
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

function render( $column, $post_id ) {
	ob_start();
	GOCNHAKIM_IG_Admin::render_source_column( $column, $post_id );
	return ob_get_clean();
}

// The column is added after the product name.
expect_equal(
	'column goes after the name',
	array( 'cb', 'name', 'gocnhakim_source', 'price' ),
	array_keys( GOCNHAKIM_IG_Admin::add_source_column( array( 'cb' => 'x', 'name' => 'Name', 'price' => 'Price' ) ) )
);
expect_equal(
	'column is added at the end when the list has no name column',
	array( 'cb', 'gocnhakim_source' ),
	array_keys( GOCNHAKIM_IG_Admin::add_source_column( array( 'cb' => 'x' ) ) )
);

// A Threads product links to its Threads post.
$GLOBALS['meta'][1] = array(
	'_ig_media_id'  => 'threads:T1',
	'_ig_permalink' => 'https://www.threads.net/@shop/post/T1',
);
expect_equal(
	'Threads product: Threads label linked to the post',
	'<a href="https://www.threads.net/@shop/post/T1" target="_blank" rel="noopener">Threads</a>',
	render( 'gocnhakim_source', 1 )
);

// An Instagram product links to its Instagram post.
$GLOBALS['meta'][2] = array(
	'_ig_media_id'  => '17901234567',
	'_ig_permalink' => 'https://www.instagram.com/p/ABC123/',
);
expect_equal(
	'Instagram product: Instagram label linked to the post',
	'<a href="https://www.instagram.com/p/ABC123/" target="_blank" rel="noopener">Instagram</a>',
	render( 'gocnhakim_source', 2 )
);

// A product made by hand has no media ID.
$GLOBALS['meta'][3] = array();
expect_equal(
	'product made by hand: Manual, no link',
	'<span class="description">Manual</span>',
	render( 'gocnhakim_source', 3 )
);

// A synced product without a stored link shows the label only.
$GLOBALS['meta'][4] = array( '_ig_media_id' => 'threads:T9' );
expect_equal(
	'synced product with no link: label only',
	'Threads',
	render( 'gocnhakim_source', 4 )
);

// Other columns are left alone.
expect_equal(
	'other columns print nothing',
	'',
	render( 'price', 1 )
);

// The Source column gets a width and no wrapping, on the products list only.
function list_styles( $screen_id ) {
	$GLOBALS['screen_id'] = $screen_id;
	ob_start();
	GOCNHAKIM_IG_Admin::print_list_styles();
	return ob_get_clean();
}
expect_equal(
	'products list: Source column width style printed',
	'<style>.wp-list-table .column-gocnhakim_source { width: 100px; white-space: nowrap; }</style>' . PHP_EOL,
	list_styles( 'edit-product' )
);
expect_equal(
	'posts list: no style printed',
	'',
	list_styles( 'edit-post' )
);

echo PHP_EOL . ( $total - $failures ) . ' of ' . $total . ' passed' . PHP_EOL;
exit( $failures ? 1 : 0 );
