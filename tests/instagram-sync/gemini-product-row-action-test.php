<?php
/**
 * Unit tests for the products list's "Update with Gemini" row action. No WordPress needed.
 *
 * Run from the repository root:
 *   php tests/instagram-sync/gemini-product-row-action-test.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'GOCNHAKIM_IG_TESTS', true );
require __DIR__ . '/../../wordpress/wp-content/plugins/gocnhakim-instagram-sync/includes/class-gemini-admin.php';

// WordPress pieces used by the row action. Enough for these tests.
class WP_Post {
	public $ID          = 0;
	public $post_type   = 'product';
	public $post_status = 'publish';
}

$GLOBALS['can_manage'] = true;

function current_user_can( $capability ) {
	return 'manage_woocommerce' === $capability && $GLOBALS['can_manage'];
}
function admin_url( $path = '' ) {
	return 'https://shop.test/wp-admin/' . $path;
}
function add_query_arg( $args, $url ) {
	return $url . '?' . http_build_query( $args );
}
function wp_nonce_url( $url, $action ) {
	return $url . '&_wpnonce=nonce-' . $action;
}
function esc_url( $url ) {
	return (string) $url;
}
function esc_js( $text ) {
	return addslashes( (string) $text );
}
function esc_html__( $text ) {
	return $text;
}
function __( $text ) {
	return $text;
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

function expect_true( $label, $condition ) {
	expect_equal( $label, true, (bool) $condition );
}

/**
 * A product row with WooCommerce's usual actions.
 *
 * @param array $overrides Post fields to change.
 * @return WP_Post
 */
function product( array $overrides = array() ) {
	$post = new WP_Post();
	foreach ( $overrides as $key => $value ) {
		$post->$key = $value;
	}
	return $post;
}

$row = array(
	'edit'  => '<a href="edit">Edit</a>',
	'trash' => '<a href="trash">Trash</a>',
	'view'  => '<a href="view">View</a>',
);

// A product gets the link right after "Edit".
$post           = product( array( 'ID' => 7 ) );
$actions        = GOCNHAKIM_IG_Gemini_Admin::add_row_action( $row, $post );
expect_equal(
	'link sits after Edit',
	array( 'edit', 'gocnhakim_gemini', 'trash', 'view' ),
	array_keys( $actions )
);

// The link points at the admin action for this product, with a nonce for this product only.
expect_true(
	'link calls the admin action for product 7',
	false !== strpos( $actions['gocnhakim_gemini'], 'href="https://shop.test/wp-admin/admin-post.php?action=gocnhakim_gemini_product&product=7&_wpnonce=' )
);
expect_true(
	'nonce is tied to product 7',
	false !== strpos( $actions['gocnhakim_gemini'], 'nonce-gocnhakim_gemini_product_7' )
);
expect_true(
	'link asks for confirmation before it runs',
	false !== strpos( $actions['gocnhakim_gemini'], 'onclick="return confirm(' )
);
expect_true(
	'link text is Update with Gemini',
	false !== strpos( $actions['gocnhakim_gemini'], '>Update with Gemini</a>' )
);

// A row without an Edit action gets the link at the end.
expect_equal(
	'link is added at the end when there is no Edit action',
	array( 'trash', 'view', 'gocnhakim_gemini' ),
	array_keys( GOCNHAKIM_IG_Gemini_Admin::add_row_action( array( 'trash' => 'x', 'view' => 'y' ), $post ) )
);

// Trashed products get no link.
expect_equal(
	'trashed product: no link',
	$row,
	GOCNHAKIM_IG_Gemini_Admin::add_row_action( $row, product( array( 'ID' => 8, 'post_status' => 'trash' ) ) )
);

// Other post types get no link.
expect_equal(
	'a post (not a product): no link',
	$row,
	GOCNHAKIM_IG_Gemini_Admin::add_row_action( $row, product( array( 'ID' => 9, 'post_type' => 'post' ) ) )
);

// A user who cannot manage WooCommerce gets no link.
$GLOBALS['can_manage'] = false;
expect_equal(
	'user without manage_woocommerce: no link',
	$row,
	GOCNHAKIM_IG_Gemini_Admin::add_row_action( $row, product( array( 'ID' => 10 ) ) )
);
$GLOBALS['can_manage'] = true;

// Draft and private products get the link too.
expect_true(
	'draft product: link added',
	isset( GOCNHAKIM_IG_Gemini_Admin::add_row_action( $row, product( array( 'ID' => 11, 'post_status' => 'draft' ) ) )['gocnhakim_gemini'] )
);

echo PHP_EOL . ( $total - $failures ) . ' of ' . $total . ' passed' . PHP_EOL;
exit( $failures ? 1 : 0 );
