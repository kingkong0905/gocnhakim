<?php
/**
 * Integration test for Threads, read through Apify together with Instagram. Runs inside the WordPress container with
 * WooCommerce and the plugin active. Apify, Gemini and image requests are faked with pre_http_request, so no Apify or
 * Gemini account is needed. Run it on a freshly reset stack, like the other suites.
 *
 * Run from the repository root, with the stack from the README on port 8081:
 *   docker compose -f deploy/docker-compose.yml -p gocnhakim-test cp tests/instagram-sync/integration-threads-test.php wordpress:/tmp/threads-test.php
 *   docker compose -f deploy/docker-compose.yml -p gocnhakim-test exec -T -u www-data wordpress php /tmp/threads-test.php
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

$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAAB1CNwIAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC' );

// Fake state. Tests change these values between runs.
$GLOBALS['tt'] = array(
	'ig_items'     => array(),
	'th_items'     => array(),
	'ig_status'    => 200,
	'th_status'    => 200,
	'th_calls'     => array(),
	'gemini_calls' => array(),
);

function tt_json( $data, $code = 200 ) {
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

		if ( 'api.apify.com' === $host ) {
			if ( false !== strpos( $path, 'futurizerush~meta-threads-scraper' ) ) {
				$GLOBALS['tt']['th_calls'][] = isset( $args['body'] ) ? json_decode( $args['body'], true ) : null;
				if ( 200 !== $GLOBALS['tt']['th_status'] ) {
					return tt_json( array( 'error' => array( 'message' => 'Threads actor failed' ) ), $GLOBALS['tt']['th_status'] );
				}
				return tt_json( $GLOBALS['tt']['th_items'] );
			}
			if ( false !== strpos( $path, 'instagram-post-scraper' ) ) {
				if ( 200 !== $GLOBALS['tt']['ig_status'] ) {
					return tt_json( array( 'error' => array( 'message' => 'Instagram actor failed' ) ), $GLOBALS['tt']['ig_status'] );
				}
				return tt_json( $GLOBALS['tt']['ig_items'] );
			}
			if ( false !== strpos( $path, 'instagram-profile-scraper' ) ) {
				return tt_json( array() );
			}
		}

		if ( 'generativelanguage.googleapis.com' === $host && false !== strpos( $path, ':generateContent' ) ) {
			$GLOBALS['tt']['gemini_calls'][] = isset( $args['body'] ) ? (string) $args['body'] : '';
			return tt_json(
				array(
					'candidates' => array(
						array(
							'content' => array(
								'parts' => array(
									array( 'text' => wp_json_encode( array( 'slug' => 'hoa-threads-test', 'title' => 'Tên Gemini Threads', 'description' => 'Mô tả Gemini Threads', 'seo_title' => 'Tiêu đề SEO Threads', 'seo_description' => 'Mô tả SEO Threads', 'alt_text' => 'Ảnh Threads' ) ) ),
								),
							),
						),
					),
				)
			);
		}

		if ( 'scontent.cdninstagram.com' === $host ) {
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

function ig_item( $id, $caption ) {
	return array(
		'id'         => $id,
		'type'       => 'Image',
		'caption'    => $caption,
		'displayUrl' => 'https://scontent.cdninstagram.com/' . $id . '.png',
		'images'     => array( 'https://scontent.cdninstagram.com/' . $id . '.png' ),
		'url'        => 'https://www.instagram.com/p/' . $id . '/',
		'timestamp'  => '2026-12-01T10:00:00.000Z',
	);
}

// One media item for threads_item(): a photo, or a video with its cover image.
function threads_photo( $name ) {
	return array(
		'type'  => 'photo',
		'url'   => 'https://scontent.cdninstagram.com/' . $name . '.png',
		'cover' => '',
	);
}

function threads_video( $name ) {
	return array(
		'type'  => 'video',
		'url'   => 'https://scontent.cdninstagram.com/' . $name . '.mp4',
		'cover' => 'https://scontent.cdninstagram.com/' . $name . '-cover.png',
	);
}

// A row as the futurizerush actor returns it for the account's posts tab (its README, Mode 1). One media item fills
// media_url; several fill media_urls and media_url_types, with a video's cover listed after the video.
function threads_item( $id, $text, array $media, array $extra = array() ) {
	$row = array(
		'record_type'          => 'post',
		'post_code'            => $id,
		'post_url'             => 'https://www.threads.com/@nasa/post/' . $id,
		'text_content'         => $text,
		'created_at'           => '2026-12-02T09:00:00+00:00',
		'username'             => 'nasa',
		'source_tab'           => 'posts',
		'is_reply'             => false,
		'reply_to_username'    => '',
		'is_repost'            => false,
		'reposted_by_username' => '',
		'media_type'           => 'text',
		'media_url'            => '',
		'media_urls'           => array(),
		'media_url_types'      => array(),
		'video_cover_url'      => '',
	);
	if ( 1 === count( $media ) ) {
		$row['media_type']      = $media[0]['type'];
		$row['media_url']       = $media[0]['url'];
		$row['video_cover_url'] = $media[0]['cover'];
	} elseif ( count( $media ) > 1 ) {
		$row['media_type'] = 'carousel';
		foreach ( $media as $node ) {
			$row['media_urls'][]      = $node['url'];
			$row['media_url_types'][] = $node['type'];
			if ( '' !== $node['cover'] ) {
				$row['media_urls'][]      = $node['cover'];
				$row['media_url_types'][] = 'video_cover';
			}
		}
	}
	return array_merge( $row, $extra );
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

function synced_count() {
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

function run_sync() {
	return ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
}

function set_threads( $username ) {
	GOCNHAKIM_IG_Settings::update( array_merge( GOCNHAKIM_IG_Settings::get(), array( 'threads_username' => $username ) ) );
}

GOCNHAKIM_IG_Settings::update(
	array_merge(
		GOCNHAKIM_IG_Settings::defaults(),
		array(
			'provider'        => 'apify',
			'apify_token'     => 'APIFY-TEST-TOKEN',
			'apify_username'  => 'kim.officialforwork',
			'apify_limit'     => 50,
			'threads_username' => 'nasa',
			'threads_limit'    => 20,
			'gemini_enabled'  => 1,
			'gemini_api_key'  => 'GEMINI-KEY',
			'gemini_model'    => 'gemini-test',
			'r2_enabled'      => 0,
			'on_removed'      => 'draft',
		)
	)
);

$GLOBALS['tt']['ig_items'] = array( ig_item( '1001', "Bó hồng Instagram\nGiá: 350k" ) );
$GLOBALS['tt']['th_items'] = array(
	array( 'record_type' => 'profile', 'username' => 'nasa', 'display_name' => 'NASA' ),
	threads_item( 'T1', "Bó hồng Threads\nGiá 200k #hoa", array( threads_photo( 't1' ) ) ),
	threads_item( 'T2', "Lan Threads\nGiá 300k", array( threads_photo( 't2a' ), threads_video( 't2v' ) ) ),
	threads_item( 'T3', 'Chỉ có chữ, không có ảnh', array() ),
	threads_item( 'T4', 'Repost của người khác', array( threads_photo( 't4' ) ), array( 'reposted_by_username' => 'nasa' ) ),
	threads_item( 'T5', 'Trả lời người khác', array( threads_photo( 't5' ) ), array( 'source_tab' => 'replies', 'is_reply' => true, 'reply_to_username' => 'someone_else' ) ),
);

echo '--- Scenario 1: Instagram and Threads are read in the same run ---' . PHP_EOL;
$report = run_sync();
check( 'S1 run is ok', 'ok' === $report['status'] );
check( 'S1 message names both sources', false !== strpos( $report['message'], 'Instagram:' ) && false !== strpos( $report['message'], 'Threads:' ) );
$ig = product_for( '1001' );
check( 'S1 Instagram product created (350000)', $ig && 'publish' === $ig->get_status() && '350000' === $ig->get_regular_price() );
$t1 = product_for( 'threads:T1' );
check( 'S1 Threads photo post created with a prefixed ID', $t1 && 'publish' === $t1->get_status() );
check( 'S1 Threads product has its price (200000)', $t1 && '200000' === $t1->get_regular_price() );
check( 'S1 Threads product has its photo', $t1 && $t1->get_image_id() > 0 );
check( 'S1 Threads product keeps the post link', $t1 && 'https://www.threads.com/@nasa/post/T1' === (string) $t1->get_meta( '_ig_permalink' ) );
check( 'S1 Instagram product date is the post time (2026-12-01 10:00 UTC)', $ig && $ig->get_date_created() && gmmktime( 10, 0, 0, 12, 1, 2026 ) === $ig->get_date_created()->getTimestamp() );
check( 'S1 Threads product date is the post time (2026-12-02 09:00 UTC)', $t1 && $t1->get_date_created() && gmmktime( 9, 0, 0, 12, 2, 2026 ) === $t1->get_date_created()->getTimestamp() );
$t2 = product_for( 'threads:T2' );
check( 'S2 Threads carousel created from its photo and video cover', $t2 && $t2->get_image_id() > 0 && 1 === count( $t2->get_gallery_image_ids() ) );
check( 'S1 text-only Threads post is not imported', null === product_for( 'threads:T3' ) );
check( 'S1 repost is not imported', null === product_for( 'threads:T4' ) );
check( 'S1 reply under someone else is not imported', null === product_for( 'threads:T5' ) );
check( 'S1 three synced products in total', 3 === synced_count() );
check( 'S1 Threads request asks user mode for the account, 20 posts', 'user' === ( $GLOBALS['tt']['th_calls'][0]['mode'] ?? '' ) && 'nasa' === ( $GLOBALS['tt']['th_calls'][0]['usernames'][0] ?? '' ) && 20 === ( $GLOBALS['tt']['th_calls'][0]['max_posts'] ?? 0 ) );
check( 'S1 Gemini called for each new product (1 Instagram, 2 Threads)', 3 === count( $GLOBALS['tt']['gemini_calls'] ) );
check( 'S1 Gemini content saved on the Threads product', 'hoa-threads-test' === (string) $t1->get_meta( '_gemini_slug' ) );

echo '--- Scenario 2: the same posts again change nothing and send nothing new to Gemini ---' . PHP_EOL;
$calls_before = count( $GLOBALS['tt']['gemini_calls'] );
$report       = run_sync();
check( 'S2 run is ok', 'ok' === $report['status'] );
check( 'S2 no new products', 3 === synced_count() );
check( 'S2 Gemini not called again', $calls_before === count( $GLOBALS['tt']['gemini_calls'] ) );

echo '--- Scenario 3: the owner moves a Threads product to draft; a later sync does not publish it ---' . PHP_EOL;
$t1 = product_for( 'threads:T1' );
$t1->set_status( 'draft' );
$t1->save();
$GLOBALS['tt']['th_items'][1] = threads_item( 'T1', "Bó hồng Threads\nGiá 210k #hoa", array( threads_photo( 't1' ) ) );
$report = run_sync();
$t1     = product_for( 'threads:T1' );
check( 'S3 the draft stays a draft after a caption change', $t1 && 'draft' === $t1->get_status() );
check( 'S3 the price is still updated (210000)', $t1 && '210000' === $t1->get_regular_price() );

echo '--- Scenario 4: an Instagram-only run never drafts Threads products ---' . PHP_EOL;
set_threads( '' );
$report = run_sync();
check( 'S4 run is ok', 'ok' === $report['status'] );
check( 'S4 Threads product is untouched (still draft)', product_for( 'threads:T1' )->get_status() === 'draft' );
check( 'S4 Threads product has no removed marker', '' === (string) product_for( 'threads:T2' )->get_meta( '_ig_removed_at' ) );
check( 'S4 Threads product T2 is still published', 'publish' === product_for( 'threads:T2' )->get_status() );
set_threads( 'nasa' );

echo '--- Scenario 5: a Threads post that disappears is drafted; an Instagram run does not touch it ---' . PHP_EOL;
$GLOBALS['tt']['th_items'] = array_values( array_filter( $GLOBALS['tt']['th_items'], function ( $item ) {
	return ! isset( $item['post_code'] ) || 'T2' !== $item['post_code'];
} ) );
$report = run_sync();
check( 'S5 one Threads post removed', 1 === $report['removed'] );
check( 'S5 T2 is a draft with a removed marker', product_for( 'threads:T2' )->get_status() === 'draft' && '' !== (string) product_for( 'threads:T2' )->get_meta( '_ig_removed_at' ) );
check( 'S5 Instagram product is still published', product_for( '1001' )->get_status() === 'publish' );

echo '--- Scenario 6: the post comes back; it stays a draft because a sync never publishes a draft ---' . PHP_EOL;
$GLOBALS['tt']['th_items'][] = threads_item( 'T2', 'Lan Threads', array( threads_photo( 't2a' ) ) );
$report = run_sync();
check( 'S6 T2 stays a draft when it comes back', product_for( 'threads:T2' )->get_status() === 'draft' );
check( 'S6 T2 removed marker cleared', '' === (string) product_for( 'threads:T2' )->get_meta( '_ig_removed_at' ) );

echo '--- Scenario 7: an empty Threads list does not draft anything ---' . PHP_EOL;
$GLOBALS['tt']['th_items'] = array();
$report = run_sync();
check( 'S7 run is ok', 'ok' === $report['status'] );
check( 'S7 says no posts were found', false !== strpos( $report['message'], 'No posts were found' ) );
check( 'S7 Instagram product still published', product_for( '1001' )->get_status() === 'publish' );
check( 'S7 Threads products not moved to draft by the empty list', product_for( 'threads:T1' )->get_status() === 'draft' && '' === (string) product_for( 'threads:T1' )->get_meta( '_ig_removed_at' ) );

echo '--- Scenario 8: one source fails, the other still syncs ---' . PHP_EOL;
$GLOBALS['tt']['th_items']  = array( threads_item( 'T1', "Bó hồng Threads\nGiá 220k #hoa", array( threads_photo( 't1' ) ) ) );
$GLOBALS['tt']['th_status'] = 500;
$GLOBALS['tt']['ig_items']  = array( ig_item( '1001', "Bó hồng Instagram\nGiá: 360k" ) );
$report = run_sync();
check( 'S8 Threads failure makes the run a warning, not an error', 'warning' === $report['status'] );
check( 'S8 the failure names Threads', false !== strpos( implode( ' ', $report['errors'] ), 'Threads:' ) );
check( 'S8 Instagram still updated (360000)', '360000' === product_for( '1001' )->get_regular_price() );
$GLOBALS['tt']['th_status'] = 200;

$GLOBALS['tt']['ig_status'] = 500;
$GLOBALS['tt']['th_items']  = array( threads_item( 'T1', "Bó hồng Threads\nGiá 230k #hoa", array( threads_photo( 't1' ) ) ) );
$report = run_sync();
check( 'S8 Instagram failure makes the run a warning', 'warning' === $report['status'] );
check( 'S8 the failure names Instagram', false !== strpos( implode( ' ', $report['errors'] ), 'Instagram:' ) );
check( 'S8 Threads still updated (230000)', '230000' === product_for( 'threads:T1' )->get_regular_price() );
$GLOBALS['tt']['ig_status'] = 200;

$GLOBALS['tt']['th_status'] = 500;
$GLOBALS['tt']['ig_status'] = 500;
$report = run_sync();
check( 'S8 both failing is an error', 'error' === $report['status'] );
$GLOBALS['tt']['th_status'] = 200;
$GLOBALS['tt']['ig_status'] = 200;

echo PHP_EOL . ( $failures ? $failures . ' check(s) failed' : 'All checks passed' ) . PHP_EOL;
exit( $failures ? 1 : 0 );
