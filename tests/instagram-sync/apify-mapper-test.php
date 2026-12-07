<?php
/**
 * Unit tests for mapping Apify dataset items to the Graph-style post shape. No WordPress needed.
 *
 * Run from the repository root:
 *   php tests/instagram-sync/apify-mapper-test.php
 */

define( 'GOCNHAKIM_IG_TESTS', true );
require __DIR__ . '/../../wordpress/wp-content/plugins/gocnhakim-instagram-sync/includes/class-ig-apify.php';

$failures = 0;
$total    = 0;

function expect_same( $label, $expected, $actual ) {
	global $failures, $total;
	$total++;
	$ok = $expected === $actual;
	if ( ! $ok ) {
		$failures++;
	}
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $label;
	if ( ! $ok ) {
		echo '  expected ' . var_export( $expected, true ) . "\n      got      " . var_export( $actual, true );
	}
	echo PHP_EOL;
}

// A single image with a full image list.
$image = GOCNHAKIM_IG_Apify::map_post(
	array(
		'id'         => '111',
		'type'       => 'Image',
		'caption'    => 'Bó hồng đỏ Giá 350k',
		'displayUrl' => 'https://scontent.cdninstagram.com/thumb.jpg',
		'images'     => array( 'https://scontent.cdninstagram.com/full.jpg' ),
		'url'        => 'https://www.instagram.com/p/AAA/',
		'timestamp'  => '2026-12-01T10:00:00.000Z',
	)
);
expect_same( 'image: media type', 'IMAGE', $image['media_type'] );
expect_same( 'image: full-size URL preferred', 'https://scontent.cdninstagram.com/full.jpg', $image['media_url'] );
expect_same( 'image: thumbnail', 'https://scontent.cdninstagram.com/thumb.jpg', $image['thumbnail_url'] );
expect_same( 'image: permalink from url', 'https://www.instagram.com/p/AAA/', $image['permalink'] );
expect_same( 'image: caption kept', 'Bó hồng đỏ Giá 350k', $image['caption'] );
expect_same( 'image: id kept as string', '111', $image['id'] );

// An image with no images list falls back to displayUrl.
$bare = GOCNHAKIM_IG_Apify::map_post( array( 'id' => '112', 'type' => 'Image', 'displayUrl' => 'https://scontent.cdninstagram.com/only.jpg' ) );
expect_same( 'image without list: displayUrl used', 'https://scontent.cdninstagram.com/only.jpg', $bare['media_url'] );

// A video uses videoUrl, and the thumbnail is displayUrl.
$video = GOCNHAKIM_IG_Apify::map_post(
	array(
		'id'         => '113',
		'type'       => 'Video',
		'videoUrl'   => 'https://scontent.cdninstagram.com/v.mp4',
		'displayUrl' => 'https://scontent.cdninstagram.com/vthumb.jpg',
	)
);
expect_same( 'video: media type', 'VIDEO', $video['media_type'] );
expect_same( 'video: media URL is the video', 'https://scontent.cdninstagram.com/v.mp4', $video['media_url'] );
expect_same( 'video: thumbnail', 'https://scontent.cdninstagram.com/vthumb.jpg', $video['thumbnail_url'] );

// A carousel with childPosts.
$carousel = GOCNHAKIM_IG_Apify::map_post(
	array(
		'id'         => '222',
		'type'       => 'Sidecar',
		'displayUrl' => 'https://scontent.cdninstagram.com/cover.jpg',
		'childPosts' => array(
			array( 'id' => 'c1', 'type' => 'Image', 'displayUrl' => 'https://scontent.cdninstagram.com/c1t.jpg', 'images' => array( 'https://scontent.cdninstagram.com/c1.jpg' ) ),
			array( 'id' => 'c2', 'type' => 'Video', 'displayUrl' => 'https://scontent.cdninstagram.com/c2t.jpg', 'videoUrl' => 'https://scontent.cdninstagram.com/c2.mp4' ),
		),
	)
);
expect_same( 'carousel: media type', 'CAROUSEL_ALBUM', $carousel['media_type'] );
expect_same( 'carousel: two children', 2, count( $carousel['children']['data'] ) );
expect_same( 'carousel: child 1 id', 'c1', $carousel['children']['data'][0]['id'] );
expect_same( 'carousel: child 1 is an image with its full URL', 'https://scontent.cdninstagram.com/c1.jpg', $carousel['children']['data'][0]['media_url'] );
expect_same( 'carousel: child 2 is a video', 'VIDEO', $carousel['children']['data'][1]['media_type'] );
expect_same( 'carousel: child 2 video URL', 'https://scontent.cdninstagram.com/c2.mp4', $carousel['children']['data'][1]['media_url'] );

// A sidecar with only an images list gets slide IDs from the post ID.
$list_carousel = GOCNHAKIM_IG_Apify::map_post(
	array(
		'id'     => '333',
		'type'   => 'Sidecar',
		'images' => array( 'https://scontent.cdninstagram.com/a.jpg', 'https://scontent.cdninstagram.com/b.jpg' ),
	)
);
expect_same( 'sidecar with images list: slide IDs', array( '333-0', '333-1' ), array_column( $list_carousel['children']['data'], 'id' ) );

// The sync needs a non-empty ID. pk and shortCode are used when id is missing.
expect_same( 'pk used when id is missing', '444', GOCNHAKIM_IG_Apify::map_post( array( 'pk' => '444', 'type' => 'Image' ) )['id'] );
expect_same( 'shortCode used when id and pk are missing', 'AbC123', GOCNHAKIM_IG_Apify::map_post( array( 'shortCode' => 'AbC123', 'type' => 'Image' ) )['id'] );
expect_same( 'no ID at all returns null', null, GOCNHAKIM_IG_Apify::map_post( array( 'type' => 'Image', 'caption' => 'x' ) ) );

// Null fields from the actor must not break the mapping.
$nulls = GOCNHAKIM_IG_Apify::map_post( array( 'id' => '555', 'type' => null, 'caption' => null, 'displayUrl' => null, 'images' => null, 'url' => null ) );
expect_same( 'null fields: caption is empty string', '', $nulls['caption'] );
expect_same( 'null fields: permalink is empty string', '', $nulls['permalink'] );
expect_same( 'null fields: still an image', 'IMAGE', $nulls['media_type'] );

// The input of the webhook run: the username without @, and a limit within the actor's range.
expect_same( 'limit: kept when in range', 50, GOCNHAKIM_IG_Apify::effective_limit( 50 ) );
expect_same( 'limit: raised to 1', 1, GOCNHAKIM_IG_Apify::effective_limit( 0 ) );
expect_same( 'limit: capped at 200', 200, GOCNHAKIM_IG_Apify::effective_limit( 500 ) );
expect_same(
	'request input: @ removed, limit sent as resultsLimit',
	array( 'username' => array( 'kim.official' ), 'resultsLimit' => 30 ),
	GOCNHAKIM_IG_Apify::request_input( '@kim.official', 30 )
);

// The dataset items become posts; items that are not arrays or have no ID are skipped.
$mapped = GOCNHAKIM_IG_Apify::map_items( array( 'not an item', array( 'id' => '600', 'type' => 'Image', 'displayUrl' => 'https://cdn.example/a.jpg' ), array( 'type' => 'Image' ) ) );
expect_same( 'map items: only the item with an ID is kept', array( '600' ), array_column( $mapped, 'id' ) );
expect_same( 'map items: empty list gives no posts', array(), GOCNHAKIM_IG_Apify::map_items( array() ) );

echo PHP_EOL . ( $total - $failures ) . ' of ' . $total . ' passed' . PHP_EOL;
exit( $failures ? 1 : 0 );
