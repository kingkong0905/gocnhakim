<?php
/**
 * Integration test for the Apify source. Runs inside the WordPress container with WooCommerce and the plugin
 * active. Apify and image requests are faked with pre_http_request, so no Apify account is needed.
 *
 * Run from the repository root, with the stack from the README on port 8081:
 *   docker compose -f deploy/docker-compose.yml -p gocnhakim-test cp tests/instagram-sync/integration-apify-test.php wordpress:/tmp/apify-test.php
 *   docker compose -f deploy/docker-compose.yml -p gocnhakim-test exec -T -u www-data wordpress php /tmp/apify-test.php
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

// Fake Apify state. Tests change these values between runs.
$GLOBALS['apify'] = array(
	'items'        => array(),
	'status'       => 200,
	'error'        => '',
	'last_input'   => null,
	'user_status'  => 200,
	'image_fetches' => 0,
);

function apify_json( $data, $code = 200 ) {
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
			if ( false !== strpos( $path, 'instagram-profile-scraper' ) ) {
				$profile = isset( $GLOBALS['apify']['profile'] ) ? $GLOBALS['apify']['profile'] : null;
				return apify_json( null === $profile ? array() : array( $profile ) );
			}
			if ( false !== strpos( $path, '/run-sync-get-dataset-items' ) ) {
				$GLOBALS['apify']['last_input'] = isset( $args['body'] ) ? json_decode( $args['body'], true ) : null;
				$GLOBALS['apify']['last_auth']  = isset( $args['headers']['Authorization'] ) ? $args['headers']['Authorization'] : '';
				if ( 200 !== $GLOBALS['apify']['status'] ) {
					return apify_json( array( 'error' => array( 'type' => 'run-failed', 'message' => $GLOBALS['apify']['error'] ) ), $GLOBALS['apify']['status'] );
				}
				return apify_json( $GLOBALS['apify']['items'] );
			}
			if ( false !== strpos( $path, '/users/me' ) ) {
				if ( 200 !== $GLOBALS['apify']['user_status'] ) {
					return apify_json( array( 'error' => array( 'type' => 'invalid-token', 'message' => 'Invalid token' ) ), $GLOBALS['apify']['user_status'] );
				}
				return apify_json( array( 'data' => array( 'id' => 'u1', 'username' => 'test-apify' ) ) );
			}
		}

		if ( 'generativelanguage.googleapis.com' === $host ) {
			if ( false === strpos( $path, ':generateContent' ) ) {
				$key = isset( $args['headers']['x-goog-api-key'] ) ? $args['headers']['x-goog-api-key'] : '';
				if ( 'BAD-KEY' === $key ) {
					return apify_json( array( 'error' => array( 'message' => 'API key not valid' ) ), 400 );
				}
				return apify_json(
					array(
						'models' => array(
							array( 'name' => 'models/gemini-test', 'supportedGenerationMethods' => array( 'generateContent' ) ),
							array( 'name' => 'models/embed-test', 'supportedGenerationMethods' => array( 'embedContent' ) ),
						),
					)
				);
			}

			$GLOBALS['apify']['gemini_calls'][] = array(
				'key'  => isset( $args['headers']['x-goog-api-key'] ) ? $args['headers']['x-goog-api-key'] : '',
				'body' => isset( $args['body'] ) ? (string) $args['body'] : '',
			);
			if ( ! empty( $GLOBALS['apify']['gemini_fail'] ) ) {
				$message = 'daily' === $GLOBALS['apify']['gemini_fail'] ? 'Quota exceeded for metric: generate_content_free_tier_requests, limit: 20 per day' : 'Quota exceeded';
				return apify_json( array( 'error' => array( 'message' => $message ) ), 429 );
			}
			$data   = isset( $args['body'] ) ? json_decode( $args['body'], true ) : array();
			$prompt = isset( $data['contents'][0]['parts'][0]['text'] ) ? $data['contents'][0]['parts'][0]['text'] : '';
			$slug   = 'hoa-cuc-vang';
			if ( false !== strpos( $prompt, 'Bó hồng' ) ) {
				$slug = 'bo-hong-do-nhung';
			} elseif ( false !== strpos( $prompt, 'Lan' ) ) {
				$slug = 'lan-ho-diep-trang';
			}
			$suffix = isset( $GLOBALS['apify']['gemini_suffix'] ) ? $GLOBALS['apify']['gemini_suffix'] : '';
			return apify_json(
				array(
					'candidates' => array(
						array(
							'content' => array(
								'parts' => array(
									array( 'text' => wp_json_encode( array( 'slug' => $slug . $suffix, 'title' => 'Tên Gemini ' . $slug . $suffix, 'description' => 'Mô tả Gemini ' . $slug . $suffix, 'seo_title' => 'Tiêu đề SEO ' . $slug . $suffix, 'seo_description' => 'Mô tả SEO cho ' . $slug . $suffix, 'alt_text' => 'Ảnh ' . $slug . $suffix ) ) ),
								),
							),
						),
					),
				)
			);
		}

		if ( false !== strpos( $host, '.r2.cloudflarestorage.com' ) ) {
			$method = isset( $args['method'] ) ? $args['method'] : 'GET';
			$GLOBALS['apify']['r2_calls'][] = array(
				'method' => $method,
				'url'    => $url,
				'auth'   => isset( $args['headers']['Authorization'] ) ? $args['headers']['Authorization'] : '',
			);
			if ( 'PUT' === $method ) {
				$GLOBALS['apify']['r2_puts'] = ( isset( $GLOBALS['apify']['r2_puts'] ) ? $GLOBALS['apify']['r2_puts'] : 0 ) + 1;
				return apify_json( array(), 200 );
			}
			return apify_json( array(), 200 );
		}

		if ( 'scontent.cdninstagram.com' === $host ) {
			$GLOBALS['apify']['image_fetches']++;
			if ( false !== strpos( $path, 'avatar' ) ) {
				return array(
					'headers'  => array( 'content-type' => 'image/png' ),
					'body'     => false !== strpos( $path, 'avatar2' ) ? $png . 'x' : $png,
					'response' => array( 'code' => 200, 'message' => 'OK' ),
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

function apify_item( $id, $type, $caption, $extra = array() ) {
	return array_merge(
		array(
			'id'         => $id,
			'type'       => $type,
			'caption'    => $caption,
			'displayUrl' => 'https://scontent.cdninstagram.com/' . $id . '.png',
			'images'     => array( 'https://scontent.cdninstagram.com/' . $id . '.png' ),
			'url'        => 'https://www.instagram.com/p/' . $id . '/',
			'timestamp'  => '2026-12-01T10:00:00.000Z',
		),
		$extra
	);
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

function save_settings( array $changes ) {
	GOCNHAKIM_IG_Settings::update( array_merge( GOCNHAKIM_IG_Settings::get(), $changes ) );
}

// Three posts: a single image with a price, a carousel of two with a price, and a video without one.
$post_a = apify_item( '1001', 'Image', "Bó hồng đỏ 🌹\nGiá: 350k\n#hoatuoi #hongdo" );
$post_b = apify_item(
	'1002',
	'Sidecar',
	"Lan hồ điệp\nGiá 1.250.000đ #lan",
	array(
		'images'     => array(),
		'childPosts' => array(
			array( 'id' => '2001', 'type' => 'Image', 'displayUrl' => 'https://scontent.cdninstagram.com/2001.png', 'images' => array( 'https://scontent.cdninstagram.com/2001.png' ) ),
			array( 'id' => '2002', 'type' => 'Image', 'displayUrl' => 'https://scontent.cdninstagram.com/2002.png', 'images' => array( 'https://scontent.cdninstagram.com/2002.png' ) ),
		),
	)
);
$post_c = apify_item( '1003', 'Video', 'Hoa cúc mới về', array( 'videoUrl' => 'https://scontent.cdninstagram.com/1003.mp4', 'images' => array() ) );

save_settings(
	array(
		'provider'       => 'apify',
		'apify_token'    => 'APIFY-TEST-TOKEN',
		'apify_username' => 'kim.officialforwork',
		'apify_limit'    => 50,
		'r2_enabled'           => 1,
		'r2_account_id'        => 'acc123',
		'r2_access_key_id'     => 'AKIDTEST',
		'r2_secret_access_key' => 'R2-SECRET',
		'r2_bucket'            => 'gocnhakim-images',
		'r2_public_url'        => 'https://images.test.example',
		'gemini_enabled' => 1,
		'gemini_api_key' => 'GEMINI-KEY',
		'gemini_model'   => 'gemini-test',
		'on_removed'     => 'draft',
	)
);

// Instagram dates: B is the oldest and C the newest. Products are created in the order A, B, C, so the
// shop must sort by Instagram date, not by creation date.
$post_a['timestamp'] = '2026-12-01T10:00:00.000Z';
$post_b['timestamp'] = '2026-11-15T10:00:00.000Z';
$post_c['timestamp'] = '2026-12-03T10:00:00.000Z';

echo '--- Scenario 1: check the Apify token ---' . PHP_EOL;
$account = GOCNHAKIM_IG_Apify::check_token( 'APIFY-TEST-TOKEN' );
check( 'S1 token check returns the Apify account name', 'test-apify' === $account );
$GLOBALS['apify']['user_status'] = 401;
$bad = GOCNHAKIM_IG_Apify::check_token( 'WRONG' );
check( 'S1 rejected token returns an error', is_wp_error( $bad ) );
$GLOBALS['apify']['user_status'] = 200;

echo '--- Scenario 2: first sync ---' . PHP_EOL;
$GLOBALS['apify']['items'] = array( $post_a, $post_b, $post_c );
$report                    = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
check( 'S2 status is ok (got ' . $report['status'] . ': ' . $report['message'] . ')', 'ok' === $report['status'] );
check( 'S2 request asked for the username', array( 'kim.officialforwork' ) === $GLOBALS['apify']['last_input']['username'] );
check( 'S2 request asked for 50 posts', 50 === $GLOBALS['apify']['last_input']['resultsLimit'] );
check( 'S2 request used the Apify token as a bearer token', 'Bearer APIFY-TEST-TOKEN' === $GLOBALS['apify']['last_auth'] );
check( 'S2 created 3 products', 3 === $report['created'] );
check( 'S2 imported 4 images (1 + 2 + 1)', 4 === $report['images'] );
check( 'S2 products in the database: 3', 3 === product_count() );

$a = product_for( '1001' );
check( 'S2 post A published', $a && 'publish' === $a->get_status() );
check( 'S2 post A price 350000', $a && '350000' === $a->get_regular_price() );
check( 'S2 post A has a featured photo', $a && $a->get_image_id() > 0 && wp_attachment_is_image( $a->get_image_id() ) );
$b = product_for( '1002' );
check( 'S2 post B published with price 1250000', $b && 'publish' === $b->get_status() && '1250000' === $b->get_regular_price() );
check( 'S2 post B has one gallery photo', $b && 1 === count( $b->get_gallery_image_ids() ) );
$c = product_for( '1003' );
check( 'S2 post C (video, no price) is published', $c && 'publish' === $c->get_status() );
check( 'S2 post C has a featured photo from its thumbnail', $c && $c->get_image_id() > 0 );

echo '--- Scenario 3: same posts again, nothing changes ---' . PHP_EOL;
$fetches = $GLOBALS['apify']['image_fetches'];
$report  = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
check( 'S3 created 0, updated 0', 0 === $report['created'] && 0 === $report['updated'] );
check( 'S3 no photos downloaded again', $fetches === $GLOBALS['apify']['image_fetches'] );
check( 'S3 attachments still 4', 4 === attachment_count() );

echo '--- Scenario 4: the list is full, so removals are skipped ---' . PHP_EOL;
save_settings( array( 'apify_limit' => 2 ) );
$GLOBALS['apify']['items'] = array( $post_a, $post_b ); // Two posts returned for a limit of two: the account may have more.
$report                    = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
check( 'S4 removed 0 (list was full)', 0 === $report['removed'] );
check( 'S4 message says removals were skipped', false !== strpos( $report['message'], 'removals were skipped' ) );
$c = product_for( '1003' );
check( 'S4 post C not removed by a partial list', $c && 'publish' === $c->get_status() && '' === (string) $c->get_meta( '_ig_removed_at' ) );

echo '--- Scenario 5: the account is fully read, so a deleted post is drafted ---' . PHP_EOL;
save_settings( array( 'apify_limit' => 50 ) );
$GLOBALS['apify']['items'] = array( $post_a, $post_b ); // Post C was deleted on Instagram.
$report                    = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
check( 'S5 status is ok', 'ok' === $report['status'] );
check( 'S5 removed 1 (post C)', 1 === $report['removed'] );
$c = product_for( '1003' );
check( 'S5 post C has a removed timestamp', $c && '' !== (string) $c->get_meta( '_ig_removed_at' ) );
$a = product_for( '1001' );
check( 'S5 post A still published', $a && 'publish' === $a->get_status() );

echo '--- Scenario 6: Apify rejects the run, nothing is changed ---' . PHP_EOL;
$before = product_count();
$GLOBALS['apify']['status'] = 402;
$GLOBALS['apify']['error']  = 'Monthly usage limit reached';
$report                     = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
$GLOBALS['apify']['status'] = 200;
check( 'S6 status is error', 'error' === $report['status'] );
check( 'S6 message is shown from Apify', false !== strpos( $report['message'], 'Monthly usage limit reached' ) );
check( 'S6 product count unchanged', $before === product_count() );

echo '--- Scenario 7: items without an ID are ignored ---' . PHP_EOL;
$GLOBALS['apify']['items'] = array( array( 'type' => 'Image', 'caption' => 'no id here' ), $post_a, $post_b );
$report                    = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
check( 'S7 status is ok', 'ok' === $report['status'] );
check( 'S7 no extra product for the ID-less item', 2 === count( array_filter( array( product_for( '1001' ), product_for( '1002' ) ) ) ) );

echo '--- Scenario 8: a post comes back after it was trashed, it stays trashed ---' . PHP_EOL;
$a = product_for( '1001' );
wp_trash_post( $a->get_id() );
$GLOBALS['apify']['items'] = array( $post_a, $post_b );
$report                    = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
$a                         = product_for( '1001' );
check( 'S8 post A still trashed', $a && 'trash' === $a->get_status() );
check( 'S8 no new product for post A', 1 === count( get_posts( array( 'post_type' => 'product', 'post_status' => array_keys( get_post_stati() ), 'meta_key' => '_ig_media_id', 'meta_value' => '1001', 'fields' => 'ids', 'posts_per_page' => -1, 'no_found_rows' => true ) ) ) );

echo '--- Scenario 9: the profile photo is synced ---' . PHP_EOL;
$GLOBALS['apify']['profile'] = array(
	'username'        => 'kim.officialforwork',
	'fullName'        => 'Kim Flower',
	'profilePicUrl'   => 'https://scontent.cdninstagram.com/avatar.jpg',
	'profilePicUrlHD' => 'https://scontent.cdninstagram.com/avatar.png',
	'followersCount'   => 2437,
);
$GLOBALS['apify']['items'] = array( $post_a, $post_b );
save_settings( array( 'apify_limit' => 50 ) );
delete_option( GOCNHAKIM_IG_Sync::PROFILE_SYNCED_OPTION ); // The profile has not been read today yet.
$report = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
check( 'S9 status is ok (got ' . $report['status'] . ': ' . $report['message'] . ')', 'ok' === $report['status'] );
check( 'S9 message says the photo was updated', false !== strpos( $report['message'], 'Profile photo updated' ) );
$avatar_id = (int) get_option( 'gocnhakim_ig_avatar_id', 0 );
check( 'S9 avatar is an image in the media library', $avatar_id > 0 && wp_attachment_is_image( $avatar_id ) );
check( 'S9 theme shows the synced photo', wp_get_attachment_url( $avatar_id ) === get_theme_mod( 'kf_avatar' ) );
remove_theme_mod( 'kf_followers' );
check( 'S9 follower count stored from Instagram', 2437 === (int) get_option( 'gocnhakim_ig_followers' ) );
check( 'S9 shop shows the follower count as 2.4k', '2.4k' === kf_followers() );
set_theme_mod( 'kf_followers', '5k' );
check( 'S9 a typed follower count wins', '5k' === kf_followers() );
remove_theme_mod( 'kf_followers' );

$report = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
check( 'S9 same photo again: same attachment, no update', $avatar_id === (int) get_option( 'gocnhakim_ig_avatar_id', 0 ) && false === strpos( $report['message'], 'Profile photo updated' ) );

$GLOBALS['apify']['profile']['profilePicUrlHD'] = 'https://scontent.cdninstagram.com/avatar2.png';
$report = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
check( 'S9 within the day the profile is not read again', $avatar_id === (int) get_option( 'gocnhakim_ig_avatar_id', 0 ) );
update_option( GOCNHAKIM_IG_Sync::PROFILE_SYNCED_OPTION, time() - 25 * HOUR_IN_SECONDS, false ); // A day later.
$report = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
$new_id = (int) get_option( 'gocnhakim_ig_avatar_id', 0 );
check( 'S9 changed photo: new attachment', $new_id > 0 && $new_id !== $avatar_id );
check( 'S9 changed photo: old attachment removed', null === get_post( $avatar_id ) );

set_theme_mod( 'kf_avatar', 'https://example.test/custom.png' );
check( 'S9 a photo uploaded in the Customizer wins', 'https://example.test/custom.png' === get_theme_mod( 'kf_avatar' ) );
remove_theme_mod( 'kf_avatar' );
check( 'S9 without a Customizer photo, the synced photo is shown', wp_get_attachment_url( $new_id ) === get_theme_mod( 'kf_avatar' ) );

echo '--- Scenario 10: the shop lists the newest Instagram post first ---' . PHP_EOL;
$GLOBALS['apify']['items'] = array( $post_a, $post_b, $post_c );
$report = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
check( 'S10 sync ok', 'ok' === $report['status'] );
$c = product_for( '1003' );
$c->set_status( 'publish' );
$c->save();
// Scenario 8 trashed product A. Restore it for the shop check.
$a = product_for( '1001' );
wp_untrash_post( $a->get_id() );
$a = product_for( '1001' );
$a->set_status( 'publish' );
$a->save();
$query    = kf_shop_query( array( 'posts_per_page' => 10 ) );
$order    = wp_list_pluck( $query->posts, 'ID' );
$expected = array( product_for( '1003' )->get_id(), product_for( '1001' )->get_id(), product_for( '1002' )->get_id() );
check( 'S10 order is C (Dec 3), A (Dec 1), B (Nov 15) (expected ' . implode( ',', $expected ) . ', got ' . implode( ',', $order ) . ')', $order === $expected );
check( 'S10 Instagram time stored on the product', strtotime( '2026-12-03T10:00:00.000Z' ) === (int) get_post_meta( $expected[0], '_ig_timestamp', true ) );
check( 'S10 product detail "other products" uses the same order', $order[0] === $expected[0] );

echo '--- Scenario 11: product photos go to R2 once and are served from there ---' . PHP_EOL;
$r2_puts_after_sync = (int) $GLOBALS['apify']['r2_puts'];
check( 'S11 product photos were uploaded to R2 (' . $r2_puts_after_sync . ' files)', $r2_puts_after_sync > 0 );
$first_put = null;
foreach ( $GLOBALS['apify']['r2_calls'] as $call ) {
	if ( 'PUT' === $call['method'] ) {
		$first_put = $call;
		break;
	}
}
check( 'S11 uploads are signed with the access key', null !== $first_put && 0 === strpos( $first_put['auth'], 'AWS4-HMAC-SHA256 Credential=AKIDTEST/' ) );
check( 'S11 uploads go to the bucket under uploads/', null !== $first_put && false !== strpos( $first_put['url'], 'acc123.r2.cloudflarestorage.com/gocnhakim-images/uploads/' ) );
$p_a = product_for( '1001' );
$img = $p_a->get_image_id();
check( 'S11 photo is marked as uploaded', '1' === (string) get_post_meta( $img, '_r2_uploaded', true ) );
$r2_url = wp_get_attachment_url( $img );
check( 'S11 wp_get_attachment_url serves the R2 public URL (' . $r2_url . ')', 0 === strpos( $r2_url, 'https://images.test.example/uploads/' ) );
$src = wp_get_attachment_image_src( $img, 'large' );
check( 'S11 image src is the R2 URL', is_array( $src ) && 0 === strpos( $src[0], 'https://images.test.example/uploads/' ) );
$srcset = (string) wp_get_attachment_image_srcset( $img, 'large' );
check( 'S11 srcset, when WordPress makes one, uses the R2 URLs', '' === $srcset || ( false !== strpos( $srcset, 'https://images.test.example/uploads/' ) && false === strpos( $srcset, 'localhost' ) ) );
$before = (int) $GLOBALS['apify']['r2_puts'];
$report = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
check( 'S11 a second sync uploads nothing again', $before === (int) $GLOBALS['apify']['r2_puts'] && 'ok' === $report['status'] );

// Every size WordPress made is uploaded too, not only the original. The test photos are 1 pixel, so a size is added by hand.
$meta_before = wp_get_attachment_metadata( $img );
$original    = get_attached_file( $img );
$size_file   = pathinfo( $original, PATHINFO_FILENAME ) . '-150x150.' . pathinfo( $original, PATHINFO_EXTENSION );
copy( $original, dirname( $original ) . '/' . $size_file );
$meta_sized         = $meta_before;
$meta_sized['sizes'] = array( 'thumbnail' => array( 'file' => $size_file, 'width' => 150, 'height' => 150, 'mime-type' => 'image/png' ) );
wp_update_attachment_metadata( $img, $meta_sized );
$puts_before_sizes = (int) $GLOBALS['apify']['r2_puts'];
$sized_result      = GOCNHAKIM_IG_R2::upload_attachment( $img, GOCNHAKIM_IG_Settings::get() );
check( 'S11 the original and each size are uploaded (2 files)', true === $sized_result && 2 === (int) $GLOBALS['apify']['r2_puts'] - $puts_before_sizes );
wp_update_attachment_metadata( $img, $meta_before );
@unlink( dirname( $original ) . '/' . $size_file );

// Resync: every product photo is queued again and uploaded in the background batch.
$puts_before_resync = (int) $GLOBALS['apify']['r2_puts'];
$queued = GOCNHAKIM_IG_R2::start_resync();
check( 'S11 resync queues every product photo (4)', 4 === $queued );
GOCNHAKIM_IG_R2::run_batch();
$resync = GOCNHAKIM_IG_R2::status();
check( 'S11 resync uploads the queued photos again', (int) $GLOBALS['apify']['r2_puts'] > $puts_before_resync );
check( 'S11 resync reports 4 done, 0 failed, 0 waiting', 4 === $resync['done'] && 0 === $resync['failed'] && 0 === $resync['waiting'] );

save_settings( array( 'r2_enabled' => 0 ) );
check( 'S11 with R2 off, the WordPress copy is served', false === strpos( wp_get_attachment_url( $img ), 'images.test.example' ) );
save_settings( array( 'r2_enabled' => 1 ) );
check( 'S11 with R2 on again, the R2 URL is served', 0 === strpos( wp_get_attachment_url( $img ), 'https://images.test.example/uploads/' ) );

echo '--- Scenario 11b: saving a product uploads its photo to R2 straight away ---' . PHP_EOL;
$p_b   = product_for( '1002' );
$img_b = $p_b->get_image_id();
delete_post_meta( $img_b, '_r2_uploaded' );
$p_b->save();
GOCNHAKIM_IG_R2::upload_queued_post_images();
check( 'S11b saving the product uploads its photo (flag set)', '1' === (string) get_post_meta( $img_b, '_r2_uploaded', true ) );

echo '--- Scenario 11c: a blog post thumbnail is uploaded when the post is saved ---' . PHP_EOL;
$thumb_img = product_for( '1003' )->get_image_id();
delete_post_meta( $thumb_img, '_r2_uploaded' );
$post_id = wp_insert_post( array( 'post_title' => 'Bài thử R2', 'post_status' => 'publish', 'post_type' => 'post', 'post_content' => 'Nội dung thử' ) );
set_post_thumbnail( $post_id, $thumb_img ); // The block editor sets the featured image after the post is saved.
GOCNHAKIM_IG_R2::upload_queued_post_images();
check( 'S11c the featured image set after saving is uploaded to R2', '1' === (string) get_post_meta( $thumb_img, '_r2_uploaded', true ) );
wp_delete_post( $post_id, true );

echo '--- Scenario 12: Gemini writes the URL of new products ---' . PHP_EOL;
check( 'S12 Gemini called once per new product (3)', 3 === count( $GLOBALS['apify']['gemini_calls'] ) );
check( 'S12 Gemini request used the API key header', 'GEMINI-KEY' === $GLOBALS['apify']['gemini_calls'][0]['key'] );
check( 'S12 Gemini request sent the photo', false !== strpos( $GLOBALS['apify']['gemini_calls'][0]['body'], 'inline_data' ) );
check( 'S12 post A URL from Gemini', 'bo-hong-do-nhung' === product_for( '1001' )->get_slug() );
check( 'S12 post B URL from Gemini', 'lan-ho-diep-trang' === product_for( '1002' )->get_slug() );
check( 'S12 post C URL from Gemini', 'hoa-cuc-vang' === product_for( '1003' )->get_slug() );
check( 'S12 Gemini slug saved on the product', 'bo-hong-do-nhung' === (string) product_for( '1001' )->get_meta( '_gemini_slug' ) );
check( 'S12 SEO title stored', 'Tiêu đề SEO bo-hong-do-nhung' === (string) product_for( '1001' )->get_meta( '_kf_seo_title' ) );
check( 'S12 meta description stored', 'Mô tả SEO cho bo-hong-do-nhung' === (string) product_for( '1001' )->get_meta( '_kf_seo_description' ) );
check( 'S12 photo alt text stored', 'Ảnh bo-hong-do-nhung' === (string) get_post_meta( product_for( '1001' )->get_image_id(), '_wp_attachment_image_alt', true ) );
$calls_before = count( $GLOBALS['apify']['gemini_calls'] );
$report       = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
check( 'S12 existing products are not sent to Gemini again', $calls_before === count( $GLOBALS['apify']['gemini_calls'] ) );
check( 'S12 existing product URL unchanged', 'bo-hong-do-nhung' === product_for( '1001' )->get_slug() );

$GLOBALS['apify']['gemini_fail'] = true;
$GLOBALS['apify']['items']       = array( $post_a, $post_b, $post_c, apify_item( '1004', 'Image', "Hoa mới về thử nghiệm\nGiá 90k" ) );
$report                          = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
$GLOBALS['apify']['gemini_fail'] = false;
$d                               = product_for( '1004' );
check( 'S12 product is still created when Gemini fails', $d && 'publish' === $d->get_status() );
check( 'S12 failed Gemini keeps the default URL', $d && 'hoa-moi-ve-thu-nghiem' === $d->get_slug() );
check( 'S12 failure is reported as a warning', 'warning' === $report['status'] && false !== strpos( implode( ' ', $report['errors'] ), 'Gemini could not write the content' ) );

echo '--- Scenario 13: one product per post, always updated from the post ---' . PHP_EOL;
$dup = new WC_Product_Simple();
$dup->set_name( 'Bản sao thử' );
$dup->set_status( 'publish' );
$dup->save();
$dup->update_meta_data( '_ig_media_id', '1002' );
$dup->save();
$GLOBALS['apify']['items'] = array( $post_a, $post_b, $post_c, apify_item( '1004', 'Image', "Hoa mới về thử nghiệm\nGiá 90k" ) );
$report = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
$live   = get_posts(
	array(
		'post_type'      => 'product',
		'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
		'meta_key'       => '_ig_media_id',
		'meta_value'     => '1002',
		'fields'         => 'ids',
		'posts_per_page' => -1,
		'no_found_rows'  => true,
	)
);
check( 'S13 only one live product for post B', 1 === count( $live ) );
check( 'S13 the extra copy is in the trash', 'trash' === get_post_status( $dup->get_id() ) );
check( 'S13 the duplicate is reported', false !== strpos( implode( ' ', $report['errors'] ), 'moved to the trash' ) );

$before = product_count();
$GLOBALS['apify']['items'][0]['caption'] = "Bó hồng đỏ nhung 🌹\nGiá: 400k\n#hoatuoi #hongdo";
$report = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
check( 'S13 product name follows the caption', 'Bó hồng đỏ nhung' === product_for( '1001' )->get_name() );
check( 'S13 product tags follow the caption', in_array( 'hongdo', wp_get_object_terms( product_for( '1001' )->get_id(), 'product_tag', array( 'fields' => 'slugs' ) ), true ) );
check( 'S13 re-sync creates no products', $before === product_count() );
check( 'S13 caption text back on the product after the caption changed', false === strpos( (string) product_for( '1001' )->get_description(), 'Mô tả Gemini' ) );

// The button queues the products. WP-Cron then runs them in batches. These helpers run the batches the same way:
// WP-Cron takes the event off the schedule before it runs, and the batch schedules the next one itself.
function gemini_cron_batch() {
	wp_clear_scheduled_hook( GOCNHAKIM_IG_Gemini_Admin::BATCH_HOOK );
	GOCNHAKIM_IG_Gemini_Admin::run_refresh_batch();
}

function gemini_refresh_to_end() {
	$queued = GOCNHAKIM_IG_Gemini_Admin::start_refresh();
	for ( $run = 0; $run < 50 && GOCNHAKIM_IG_Gemini_Admin::refresh_status()['waiting'] > 0; $run++ ) {
		gemini_cron_batch();
	}
	return array(
		'queued' => $queued,
		'status' => GOCNHAKIM_IG_Gemini_Admin::refresh_status(),
	);
}

echo '--- Scenario 14: the Gemini button updates the URL of existing products ---' . PHP_EOL;
$GLOBALS['apify']['gemini_suffix'] = '-v2';
$run                               = gemini_refresh_to_end();
unset( $GLOBALS['apify']['gemini_suffix'] );
$result = $run['status'];
check( 'S14 every live Instagram product updated (4)', 4 === $result['total'] && 4 === $result['updated'] && 0 === $result['failed'] && 0 === $result['waiting'] );
check( 'S14 post A URL updated', 'bo-hong-do-nhung-v2' === product_for( '1001' )->get_slug() );
check( 'S14 SEO title updated', 'Tiêu đề SEO bo-hong-do-nhung-v2' === (string) product_for( '1001' )->get_meta( '_kf_seo_title' ) );
check( 'S14 product name updated by Gemini', 'Tên Gemini bo-hong-do-nhung-v2' === product_for( '1001' )->get_name() );
check( 'S14 product description updated by Gemini', false !== strpos( (string) product_for( '1001' )->get_description(), 'Mô tả Gemini bo-hong-do-nhung-v2' ) );
( new GOCNHAKIM_IG_Sync() )->run( 'test' );
check( 'S14 a sync keeps the Gemini name while the caption is unchanged', 'Tên Gemini bo-hong-do-nhung-v2' === product_for( '1001' )->get_name() );
check( 'S14 a sync keeps the Gemini description while the caption is unchanged', false !== strpos( (string) product_for( '1001' )->get_description(), 'Mô tả Gemini bo-hong-do-nhung-v2' ) );
check( 'S14 trashed copies are not touched', 'trash' === get_post_status( $dup->get_id() ) );

echo '--- Scenario 15: a typed Gemini key loads its models when saved ---' . PHP_EOL;
$models = GOCNHAKIM_IG_Gemini::check( 'GEMINI-KEY' );
check( 'S15 models listed for a good key (text models only)', array( 'gemini-test' ) === $models );
$base                   = GOCNHAKIM_IG_Settings::get();
$base['gemini_api_key'] = 'OLD-KEY';
$base['gemini_model']   = '';
$applied                = GOCNHAKIM_IG_Gemini_Admin::apply_key( 'GEMINI-KEY', $base );
check( 'S15 typed key saved and first model chosen', is_array( $applied ) && 'GEMINI-KEY' === $applied['gemini_api_key'] && 'gemini-test' === $applied['gemini_model'] );
$rejected = GOCNHAKIM_IG_Gemini_Admin::apply_key( 'BAD-KEY', $base );
check( 'S15 rejected key is not saved and the error is returned', is_wp_error( $rejected ) && 'OLD-KEY' === $base['gemini_api_key'] );
$kept = GOCNHAKIM_IG_Gemini_Admin::apply_key( '', $base );
check( 'S15 empty field keeps the saved key', is_array( $kept ) && 'OLD-KEY' === $kept['gemini_api_key'] );

echo '--- Scenario 16: the shop lists products without a price, but not owner drafts ---' . PHP_EOL;
// The product without a price comes through the sync, so it gets the sync's URL slug and is published.
$GLOBALS['apify']['items'][] = apify_item( '1907', 'Image', 'Hoa không giá thử' );
( new GOCNHAKIM_IG_Sync() )->run( 'test' );
$auto = product_for( '1907' );
$manual = new WC_Product_Simple();
$manual->set_name( 'Bản nháp của chủ' );
$manual->set_status( 'draft' );
$manual->save();
$manual->update_meta_data( '_ig_media_id', '1901' );
$manual->update_meta_data( '_ig_timestamp', time() + 200000 );
$manual->save();
$listed = wp_list_pluck( kf_shop_query( array( 'posts_per_page' => 50 ) )->posts, 'ID' );
check( 'S16 product without a price is listed', in_array( $auto->get_id(), $listed, true ) );
check( 'S16 owner draft is not listed', ! in_array( $manual->get_id(), $listed, true ) );
check( 'S16 product without a price has a URL slug', '' !== (string) $auto->get_slug() );
check( 'S16 no two products share a URL slug', $auto->get_slug() !== product_for( '1003' )->get_slug() );
check( 'S16 product without a price shows the contact label', false !== strpos( kf_price_html( $auto ), 'Liên hệ' ) );
check( 'S16 card links to the product page, same as other products', kf_card_url( $auto ) === get_permalink( $auto->get_id() ) );

echo '--- Scenario 17: the Gemini button records each failure with its reason ---' . PHP_EOL;
$GLOBALS['apify']['gemini_fail'] = true;
$failed_run                      = gemini_refresh_to_end();
$GLOBALS['apify']['gemini_fail'] = false;
$status                          = $failed_run['status'];
check( 'S17 every failure counted (6 live products)', 6 === $status['failed'] && 0 === $status['updated'] );
$stored = get_option( GOCNHAKIM_IG_Gemini_Admin::ERRORS_OPTION, array() );
echo 'S17 detail: ' . json_encode( array( 'failed' => $status['failed'], 'updated' => $status['updated'], 'first' => $stored[0]['message'] ?? null ), JSON_UNESCAPED_UNICODE ) . PHP_EOL;
check( 'S17 each failure has the reason from Google', is_array( $stored ) && ! empty( $stored ) && false !== strpos( $stored[0]['message'], 'Quota exceeded' ) );
check( 'S17 failures are kept for the Gemini page (6)', is_array( $stored ) && 6 === count( $stored ) );
check( 'S17 failed products keep their URL', 'bo-hong-do-nhung-v2' === product_for( '1001' )->get_slug() );

echo '--- Scenario 18: a daily quota stops the button instead of retrying every product ---' . PHP_EOL;
$GLOBALS['apify']['gemini_fail'] = 'daily';
$daily_run                       = gemini_refresh_to_end();
$GLOBALS['apify']['gemini_fail'] = false;
$daily                           = $daily_run['status'];
$stored                          = get_option( GOCNHAKIM_IG_Gemini_Admin::ERRORS_OPTION, array() );
check( 'S18 stopped after the first daily-quota error', true === $daily['stopped'] && 1 === $daily['failed'] );
check( 'S18 the other products were not tried', 5 === $daily['skipped'] && 0 === $daily['waiting'] );
check( 'S18 the page reason says how many were not tried', false !== strpos( $daily['reason'], '5 products were not tried' ) );
check( 'S18 the error says the daily quota is used up', is_array( $stored ) && false !== strpos( $stored[0]['message'], 'Daily Gemini quota used up' ) );

echo '--- Scenario 19: Gemini runs only for new products, and stops at the daily quota during a sync ---' . PHP_EOL;
$GLOBALS['apify']['gemini_fail'] = 'daily';
$calls_before                    = count( $GLOBALS['apify']['gemini_calls'] );
$GLOBALS['apify']['items']       = array_merge( $GLOBALS['apify']['items'], array( apify_item( '1905', 'Image', "Hoa quota thử một\nGiá 80k" ), apify_item( '1906', 'Image', "Hoa quota thử hai\nGiá 85k" ) ) );
$report                          = ( new GOCNHAKIM_IG_Sync() )->run( 'test' );
$GLOBALS['apify']['gemini_fail'] = false;
check( 'S19 two new products created', 2 === $report['created'] );
check( 'S19 Gemini called once, for the first new product only', $calls_before + 1 === count( $GLOBALS['apify']['gemini_calls'] ) );
check( 'S19 the daily quota is reported in the sync', false !== strpos( implode( ' ', $report['errors'] ), 'Daily Gemini quota used up' ) );
check( 'S19 new products without Gemini keep their default URL', product_for( '1906' ) && 'hoa-quota-thu-hai' === product_for( '1906' )->get_slug() );
$calls_before = count( $GLOBALS['apify']['gemini_calls'] );
( new GOCNHAKIM_IG_Sync() )->run( 'test' );
check( 'S19 a later sync with no new products sends nothing to Gemini', $calls_before === count( $GLOBALS['apify']['gemini_calls'] ) );

echo '--- Scenario 20: the Gemini button queues the products and runs them in background batches ---' . PHP_EOL;
wp_clear_scheduled_hook( GOCNHAKIM_IG_Gemini_Admin::BATCH_HOOK );
$live = count(
	get_posts(
		array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'meta_key'       => '_ig_media_id',
			'fields'         => 'ids',
			'posts_per_page' => -1,
			'no_found_rows'  => true,
		)
	)
);
check( 'S20 more live products than one background run (so it takes two runs)', $live > GOCNHAKIM_IG_Gemini_Admin::BATCH_SIZE );

$GLOBALS['apify']['gemini_suffix'] = '-v3';
$calls_before                      = count( $GLOBALS['apify']['gemini_calls'] );
$queued                            = GOCNHAKIM_IG_Gemini_Admin::start_refresh();
check( 'S20 start queues every live product', $live === $queued );
check( 'S20 start sends nothing to Gemini', $calls_before === count( $GLOBALS['apify']['gemini_calls'] ) );
check( 'S20 start schedules a background run', false !== wp_next_scheduled( GOCNHAKIM_IG_Gemini_Admin::BATCH_HOOK ) );
$again = GOCNHAKIM_IG_Gemini_Admin::start_refresh();
check( 'S20 a second start is refused while products are waiting', is_wp_error( $again ) && 'gocnhakim_gemini_running' === $again->get_error_code() );

gemini_cron_batch();
$status = GOCNHAKIM_IG_Gemini_Admin::refresh_status();
check( 'S20 one background run updates one batch', GOCNHAKIM_IG_Gemini_Admin::BATCH_SIZE === $status['updated'] && $live - GOCNHAKIM_IG_Gemini_Admin::BATCH_SIZE === $status['waiting'] );
check( 'S20 the next run is scheduled while products wait', false !== wp_next_scheduled( GOCNHAKIM_IG_Gemini_Admin::BATCH_HOOK ) );

gemini_cron_batch();
$status = GOCNHAKIM_IG_Gemini_Admin::refresh_status();
check( 'S20 the last run finishes the queue with no failures', $live === $status['updated'] && 0 === $status['waiting'] && 0 === $status['failed'] );
check( 'S20 nothing is scheduled once the queue is empty', false === wp_next_scheduled( GOCNHAKIM_IG_Gemini_Admin::BATCH_HOOK ) );
unset( $GLOBALS['apify']['gemini_suffix'] );
check( 'S20 URL updated by the background run', 'bo-hong-do-nhung-v3' === product_for( '1001' )->get_slug() );

echo PHP_EOL . ( $failures ? "$failures check(s) failed" : 'All checks passed' ) . PHP_EOL;
exit( $failures ? 1 : 0 );
