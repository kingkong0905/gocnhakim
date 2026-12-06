<?php
/**
 * Integration test for the Instagram sync. Runs inside the WordPress container, with WooCommerce and the
 * gocnhakim Instagram Sync plugin active. Instagram and image requests are faked with pre_http_request, so
 * no Instagram account or internet access to Instagram is needed.
 *
 * Run from the repository root, with the stack from the README running on port 8081:
 *   docker compose -f deploy/docker-compose.yml -p gocnhakim-test cp tests/instagram-sync/integration-test.php wordpress:/tmp/ig-test.php
 *   docker compose -f deploy/docker-compose.yml -p gocnhakim-test exec -T -u www-data wordpress php /tmp/ig-test.php
 */

$_SERVER['HTTP_HOST']      = 'localhost';
$_SERVER['SERVER_NAME']    = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'GET';
define( 'WP_USE_THEMES', false );
require '/var/www/html/wp-load.php';

$failures = 0;

function check( $label, $ok ) {
	global $failures;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $label . PHP_EOL;
	if ( ! $ok ) {
		$failures++;
	}
}

// A 1x1 PNG, returned for every image download.
$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAAB1CNwIAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC' );

// Fake Instagram state. Tests change these values between runs.
$GLOBALS['ig'] = array(
	'pages'         => array(),
	'fail_media'    => false,
	'fail_refresh'  => false,
	'image_fetches' => 0,
);

function ig_json( $data, $code = 200 ) {
	return array(
		'headers'  => array( 'content-type' => 'application/json' ),
		'body'     => wp_json_encode( $data ),
		'response' => array(
			'code'    => $code,
			'message' => 'OK',
		),
		'cookies'  => array(),
		'filename' => null,
	);
}

add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( $png ) {
		$parts = wp_parse_url( $url );
		$host  = isset( $parts['host'] ) ? $parts['host'] : '';
		$path  = isset( $parts['path'] ) ? $parts['path'] : '';
		parse_str( isset( $parts['query'] ) ? $parts['query'] : '', $query );

		if ( 'graph.instagram.com' === $host ) {
			if ( false !== strpos( $path, 'refresh_access_token' ) ) {
				if ( $GLOBALS['ig']['fail_refresh'] ) {
					return ig_json( array( 'error' => array( 'message' => 'Refresh failed', 'code' => 1 ) ), 400 );
				}
				return ig_json( array( 'access_token' => 'REFRESHED-TOKEN', 'token_type' => 'bearer', 'expires_in' => 5184000 ) );
			}
			if ( false !== strpos( $path, '/me/media' ) ) {
				if ( $GLOBALS['ig']['fail_media'] ) {
					return ig_json( array( 'error' => array( 'message' => 'Error validating access token', 'code' => 190 ) ), 400 );
				}
				$cursor = isset( $query['after'] ) ? $query['after'] : 'page1';
				return ig_json( $GLOBALS['ig']['pages'][ $cursor ] );
			}
			if ( false !== strpos( $path, '/me' ) ) {
				return ig_json( array( 'id' => '17841400000001', 'username' => 'gocnhakim_flowers' ) );
			}
		}

		if ( 'scontent.cdninstagram.com' === $host ) {
			$GLOBALS['ig']['image_fetches']++;

			// Use a real photo when one exists for this post (for example /tmp/kf-photos/1001.jpg). Otherwise a 1x1 PNG.
			$photo = '/tmp/kf-photos/' . pathinfo( $path, PATHINFO_FILENAME ) . '.jpg';
			if ( is_file( $photo ) ) {
				return array(
					'headers'  => array( 'content-type' => 'image/jpeg' ),
					'body'     => file_get_contents( $photo ),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			}
			return array(
				'headers'  => array( 'content-type' => 'image/png' ),
				'body'     => $png,
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		}

		return $pre;
	},
	10,
	3
);

function ig_post( $id, $type, $caption, $extra = array() ) {
	return array_merge(
		array(
			'id'         => $id,
			'media_type' => $type,
			'caption'    => $caption,
			'media_url'  => 'https://scontent.cdninstagram.com/' . $id . '.png',
			'permalink'  => 'https://www.instagram.com/p/' . $id . '/',
			'timestamp'  => '2026-12-01T10:00:00+0000',
		),
		$extra
	);
}

function run_sync() {
	return ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
}

function product_for( $media_id ) {
	$ids = get_posts(
		array(
			'post_type'      => 'product',
			'post_status'    => array_keys( get_post_stati() ),
			'meta_key'       => '_ig_media_id',
			'meta_value'     => $media_id,
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'no_found_rows'  => true,
		)
	);
	return $ids ? wc_get_product( $ids[0] ) : null;
}

function product_count() {
	return count(
		get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array_keys( get_post_stati() ),
				'meta_key'       => '_ig_media_id',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			)
		)
	);
}

function attachment_count() {
	return count(
		get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'any',
				'meta_key'       => '_ig_media_key',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			)
		)
	);
}

function single_page( array $posts ) {
	return array( 'page1' => array( 'data' => $posts ) );
}

// Three posts across two pages: a single image with a price, a carousel of two with a price, and a video without one.
$post_a = ig_post( '1001', 'IMAGE', "Bó hồng đỏ 🌹\nGiá: 350k\n#hoatuoi #hongdo" );
$post_b = ig_post(
	'1002',
	'CAROUSEL_ALBUM',
	"Lan hồ điệp\nGiá 1.250.000đ #lan",
	array(
		'children' => array(
			'data' => array(
				array( 'id' => '2001', 'media_type' => 'IMAGE', 'media_url' => 'https://scontent.cdninstagram.com/2001.png' ),
				array( 'id' => '2002', 'media_type' => 'IMAGE', 'media_url' => 'https://scontent.cdninstagram.com/2002.png' ),
			),
		),
	)
);
$post_c = ig_post( '1003', 'VIDEO', 'Hoa cúc mới về', array( 'media_url' => '', 'thumbnail_url' => 'https://scontent.cdninstagram.com/1003.png' ) );

GOCNHAKIM_IG_Settings::update(
	array_merge(
		GOCNHAKIM_IG_Settings::get(),
		array(
			'provider'        => 'instagram',
			'access_token'    => 'TEST-TOKEN',
			'token_issued_at' => time(),
			'on_removed'      => 'draft',
			'frequency'       => 'hourly',
		)
	)
);

echo '--- Scenario 1: first sync, two pages ---' . PHP_EOL;
$GLOBALS['ig']['pages'] = array(
	'page1' => array(
		'data'   => array( $post_a, $post_b ),
		'paging' => array(
			'cursors' => array( 'after' => 'page2' ),
			'next'    => 'https://graph.instagram.com/v25.0/me/media?after=page2',
		),
	),
	'page2' => array( 'data' => array( $post_c ) ),
);
$report = run_sync();
check( 'S1 status is ok (got ' . $report['status'] . ': ' . $report['message'] . ')', 'ok' === $report['status'] );
check( 'S1 created 3 products', 3 === $report['created'] );
check( 'S1 imported 4 images (1 + 2 + 1)', 4 === $report['images'] );

$a = product_for( '1001' );
check( 'S1 post A is published', $a && 'publish' === $a->get_status() );
check( 'S1 post A price is 350000', $a && '350000' === $a->get_regular_price() );
check( 'S1 post A name is the first line', $a && 'Bó hồng đỏ' === $a->get_name() );
check( 'S1 post A has a featured image', $a && $a->get_image_id() > 0 && wp_attachment_is_image( $a->get_image_id() ) );
check( 'S1 post A has tag hoatuoi', $a && in_array( 'hoatuoi', wp_get_object_terms( $a->get_id(), 'product_tag', array( 'fields' => 'slugs' ) ), true ) );

$b = product_for( '1002' );
check( 'S1 post B is published', $b && 'publish' === $b->get_status() );
check( 'S1 post B price is 1250000', $b && '1250000' === $b->get_regular_price() );
check( 'S1 post B has one gallery image', $b && 1 === count( $b->get_gallery_image_ids() ) );

$c = product_for( '1003' );
check( 'S1 post C (no price) is published', $c && 'publish' === $c->get_status() );
check( 'S1 post C has no auto-draft flag', '' === (string) $c->get_meta( '_ig_auto_draft' ) );
check( 'S1 post C has a featured image from the video thumbnail', $c && $c->get_image_id() > 0 );
check( 'S1 attachments are 4', 4 === attachment_count() );
check( 'S1 products are 3', 3 === product_count() );

echo '--- Scenario 2: same feed again, nothing should change ---' . PHP_EOL;
$fetches_before = $GLOBALS['ig']['image_fetches'];
$report         = run_sync();
check( 'S2 created 0', 0 === $report['created'] );
check( 'S2 updated 0', 0 === $report['updated'] );
check( 'S2 no images downloaded again', $fetches_before === $GLOBALS['ig']['image_fetches'] );
check( 'S2 attachments still 4', 4 === attachment_count() );
check( 'S2 products still 3', 3 === product_count() );

echo '--- Scenario 3: price changes, C gets a price, B is deleted on Instagram ---' . PHP_EOL;
$post_a['caption'] = "Bó hồng đỏ 🌹\nGiá: 400k\n#hoatuoi #hongdo";
$post_c['caption'] = "Hoa cúc mới về\nGiá 90k";
// An earlier sync drafted this product for lack of a price. Recreate that state. The sync must not publish a draft.
$legacy = product_for( '1003' );
$legacy->set_status( 'draft' );
$legacy->update_meta_data( '_ig_auto_draft', 1 );
$legacy->save();
$GLOBALS['ig']['pages'] = single_page( array( $post_a, $post_c ) );
$report = run_sync();
check( 'S3 status is ok', 'ok' === $report['status'] );
check( 'S3 updated 2 (A price, C price)', 2 === $report['updated'] );
check( 'S3 removed 1 (B)', 1 === $report['removed'] );

$a = product_for( '1001' );
check( 'S3 post A price is now 400000', $a && '400000' === $a->get_regular_price() );
$c = product_for( '1003' );
check( 'S3 post C stays a draft (a sync never publishes a draft)', $c && 'draft' === $c->get_status() );
check( 'S3 post C price is 90000', $c && '90000' === $c->get_regular_price() );
check( 'S3 post C legacy flag is left alone', '1' === (string) $c->get_meta( '_ig_auto_draft' ) );
$b = product_for( '1002' );
check( 'S3 post B is a draft', $b && 'draft' === $b->get_status() );
check( 'S3 post B has a removed timestamp', $b && '' !== (string) $b->get_meta( '_ig_removed_at' ) );
check( 'S3 no duplicate products (still 3)', 3 === product_count() );

echo '--- Scenario 4: a manual price typed by the owner is kept when the caption price does not change ---' . PHP_EOL;
$a = product_for( '1001' );
$a->set_regular_price( '999000' );
$a->save();
$report = run_sync();
$a     = product_for( '1001' );
check( 'S4 the caption price replaces a manual price (400000)', $a && '400000' === $a->get_regular_price() );

echo '--- Scenario 5: B comes back on Instagram, it stays a draft (the sync does not publish drafts) ---' . PHP_EOL;
$GLOBALS['ig']['pages'] = single_page( array( $post_a, $post_b, $post_c ) );
$report = run_sync();
$b      = product_for( '1002' );
check( 'S5 post B stays a draft when it comes back', $b && 'draft' === $b->get_status() );
check( 'S5 post B removed timestamp cleared', $b && '' === (string) $b->get_meta( '_ig_removed_at' ) );

echo '--- Scenario 6: token is 31 days old, so it is refreshed ---' . PHP_EOL;
GOCNHAKIM_IG_Settings::update( array_merge( GOCNHAKIM_IG_Settings::get(), array( 'token_issued_at' => time() - 31 * DAY_IN_SECONDS ) ) );
$report   = run_sync();
$settings = GOCNHAKIM_IG_Settings::get();
check( 'S6 token replaced by the refreshed token', 'REFRESHED-TOKEN' === $settings['access_token'] );
check( 'S6 token issue time is recent', time() - (int) $settings['token_issued_at'] < 60 );

echo '--- Scenario 7: Instagram rejects the token, nothing is drafted ---' . PHP_EOL;
$GLOBALS['ig']['fail_media'] = true;
$report                      = run_sync();
$GLOBALS['ig']['fail_media'] = false;
check( 'S7 status is error', 'error' === $report['status'] );
check( 'S7 message asks to connect again', false !== strpos( $report['message'], 'Connect again' ) );
$b = product_for( '1002' );
check( 'S7 post B is left as it was, still a draft (no changes on error)', $b && 'draft' === $b->get_status() );

echo '--- Scenario 8: shop owner trashed product A, the sync must not bring it back ---' . PHP_EOL;
$a = product_for( '1001' );
wp_trash_post( $a->get_id() );
$GLOBALS['ig']['pages'] = single_page( array( $post_a, $post_b, $post_c ) );
$report = run_sync();
$a      = product_for( '1001' );
check( 'S8 post A still trashed', $a && 'trash' === $a->get_status() );
check( 'S8 no new product for post A', 1 === count( get_posts( array( 'post_type' => 'product', 'post_status' => array_keys( get_post_stati() ), 'meta_key' => '_ig_media_id', 'meta_value' => '1001', 'fields' => 'ids', 'posts_per_page' => -1, 'no_found_rows' => true ) ) ) );

echo PHP_EOL . ( $failures ? "$failures check(s) failed" : 'All checks passed' ) . PHP_EOL;
exit( $failures ? 1 : 0 );
