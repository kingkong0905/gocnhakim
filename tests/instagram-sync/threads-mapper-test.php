<?php
/**
 * Unit tests for the Threads settings parser and the mapping of Threads items to the sync's post shape. No WordPress
 * needed.
 *
 * Run from the repository root:
 *   php tests/instagram-sync/threads-mapper-test.php
 */

define( 'GOCNHAKIM_IG_TESTS', true );
require __DIR__ . '/../../wordpress/wp-content/plugins/gocnhakim-instagram-sync/includes/class-threads-apify.php';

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

// The settings parser: a plain username, an @name, or a profile link.
expect_same( 'username: plain', 'nasa', GOCNHAKIM_THREADS_Apify::parse_username( 'nasa' ) );
expect_same( 'username: @ and spaces', 'nasa', GOCNHAKIM_THREADS_Apify::parse_username( '  @nasa ' ) );
expect_same( 'username: threads.net link', 'nasa', GOCNHAKIM_THREADS_Apify::parse_username( 'https://www.threads.net/@nasa' ) );
expect_same( 'username: threads.com link with trailing slash', 'nasa.official', GOCNHAKIM_THREADS_Apify::parse_username( 'https://www.threads.com/@nasa.official/' ) );
expect_same( 'username: link with a post path ignores the post', 'nasa', GOCNHAKIM_THREADS_Apify::parse_username( 'https://www.threads.net/@nasa/post/ABC123' ) );
expect_same( 'username: a short /t/ post link is not a username', '', GOCNHAKIM_THREADS_Apify::parse_username( 'https://www.threads.net/t/ABC123' ) );
expect_same( 'username: invalid characters are rejected', '', GOCNHAKIM_THREADS_Apify::parse_username( 'nasa!' ) );
expect_same( 'username: empty', '', GOCNHAKIM_THREADS_Apify::parse_username( '' ) );
expect_same( 'username: too long is rejected', '', GOCNHAKIM_THREADS_Apify::parse_username( str_repeat( 'a', 31 ) ) );

// A single photo, with the text as the caption and the post's own link.
$photo = GOCNHAKIM_THREADS_Apify::map_post(
	array(
		'id'        => '3001',
		'text'      => "Bó hồng đỏ\nGiá 300k #hoatuoi",
		'url'       => 'https://www.threads.com/@nasa/post/ABC123',
		'createdAt' => '2026-12-01T10:00:00Z',
		'author'    => array( 'username' => 'nasa' ),
		'mediaType' => 'image',
		'media'     => array( array( 'type' => 'image', 'url' => 'https://cdn.threads.example/photo.jpg', 'thumbnailUrl' => null ) ),
	),
	'nasa'
);
expect_same( 'photo: id kept as string', '3001', $photo['id'] );
expect_same( 'photo: caption is the text', "Bó hồng đỏ\nGiá 300k #hoatuoi", $photo['caption'] );
expect_same( 'photo: permalink from url', 'https://www.threads.com/@nasa/post/ABC123', $photo['permalink'] );
expect_same( 'photo: timestamp from createdAt', '2026-12-01T10:00:00Z', $photo['timestamp'] );
expect_same( 'photo: media type', 'IMAGE', $photo['media_type'] );
expect_same( 'photo: media url', 'https://cdn.threads.example/photo.jpg', $photo['media_url'] );
expect_same( 'photo: thumbnail is the photo', 'https://cdn.threads.example/photo.jpg', $photo['thumbnail_url'] );
expect_same( 'photo: no children for a single photo', false, isset( $photo['children'] ) );

// A video uses its own URL, and its cover image is the thumbnail.
$video = GOCNHAKIM_THREADS_Apify::map_post(
	array(
		'id'     => '3002',
		'text'   => 'Video bó hoa',
		'author' => array( 'username' => 'nasa' ),
		'media'  => array( array( 'type' => 'video', 'url' => 'https://cdn.threads.example/v.mp4', 'thumbnailUrl' => 'https://cdn.threads.example/cover.jpg' ) ),
	),
	'nasa'
);
expect_same( 'video: media type', 'VIDEO', $video['media_type'] );
expect_same( 'video: media url is the video', 'https://cdn.threads.example/v.mp4', $video['media_url'] );
expect_same( 'video: thumbnail is the cover', 'https://cdn.threads.example/cover.jpg', $video['thumbnail_url'] );

// Two photos and a video: a carousel with a child per item, in order.
$carousel = GOCNHAKIM_THREADS_Apify::map_post(
	array(
		'id'     => '3003',
		'text'   => 'Bộ ba bó hoa',
		'author' => array( 'username' => 'nasa' ),
		'media'  => array(
			array( 'type' => 'image', 'url' => 'https://cdn.threads.example/1.jpg' ),
			array( 'type' => 'image', 'url' => 'https://cdn.threads.example/2.jpg' ),
			array( 'type' => 'video', 'url' => 'https://cdn.threads.example/3.mp4', 'thumbnailUrl' => 'https://cdn.threads.example/3.jpg' ),
		),
	),
	'nasa'
);
expect_same( 'carousel: media type', 'CAROUSEL_ALBUM', $carousel['media_type'] );
expect_same( 'carousel: parent media url is the first photo', 'https://cdn.threads.example/1.jpg', $carousel['media_url'] );
expect_same( 'carousel: three children', 3, count( $carousel['children']['data'] ) );
expect_same( 'carousel: child ids in order', array( '3003-0', '3003-1', '3003-2' ), array_column( $carousel['children']['data'], 'id' ) );
expect_same( 'carousel: video child is a VIDEO with its cover', array( 'VIDEO', 'https://cdn.threads.example/3.mp4', 'https://cdn.threads.example/3.jpg' ), array( $carousel['children']['data'][2]['media_type'], $carousel['children']['data'][2]['media_url'], $carousel['children']['data'][2]['thumbnail_url'] ) );

// A text-only post has no photo, so it is skipped.
expect_same( 'text only: skipped', null, GOCNHAKIM_THREADS_Apify::map_post( array( 'id' => '3004', 'text' => 'Chỉ có chữ', 'author' => array( 'username' => 'nasa' ), 'media' => array() ), 'nasa' ) );
expect_same( 'media with no url: skipped', null, GOCNHAKIM_THREADS_Apify::map_post( array( 'id' => '3005', 'author' => array( 'username' => 'nasa' ), 'media' => array( array( 'type' => 'image', 'url' => '' ) ) ), 'nasa' ) );

// Another account's post, a repost, and a reply under someone else's post are skipped.
$photo_media = array( array( 'type' => 'image', 'url' => 'https://cdn.threads.example/x.jpg' ) );
expect_same( 'other author: skipped', null, GOCNHAKIM_THREADS_Apify::map_post( array( 'id' => '3006', 'author' => array( 'username' => 'someone_else' ), 'media' => $photo_media ), 'nasa' ) );
expect_same( 'repost: skipped', null, GOCNHAKIM_THREADS_Apify::map_post( array( 'id' => '3007', 'author' => array( 'username' => 'nasa' ), 'repostedPost' => array( 'id' => '9' ), 'media' => $photo_media ), 'nasa' ) );
expect_same( 'reply under someone else: skipped', null, GOCNHAKIM_THREADS_Apify::map_post( array( 'id' => '3008', 'author' => array( 'username' => 'nasa' ), 'isReply' => true, 'replyToUsername' => 'someone_else', 'media' => $photo_media ), 'nasa' ) );

// The shop continuing its own thread is kept. Author names match without regard to case.
expect_same( 'own thread continuation: kept', '3009', GOCNHAKIM_THREADS_Apify::map_post( array( 'id' => '3009', 'author' => array( 'username' => 'Nasa' ), 'isReply' => true, 'replyToUsername' => 'nasa', 'media' => $photo_media ), 'nasa' )['id'] );

// Missing ID, and null fields from the actor, must not break the mapping.
expect_same( 'no id: null', null, GOCNHAKIM_THREADS_Apify::map_post( array( 'author' => array( 'username' => 'nasa' ), 'media' => $photo_media ), 'nasa' ) );
expect_same( 'null fields: caption and permalink are empty strings', array( '', '' ), array( GOCNHAKIM_THREADS_Apify::map_post( array( 'id' => '3010', 'text' => null, 'url' => null, 'author' => array( 'username' => 'nasa' ), 'media' => $photo_media ), 'nasa' )['caption'], GOCNHAKIM_THREADS_Apify::map_post( array( 'id' => '3010', 'text' => null, 'url' => null, 'author' => array( 'username' => 'nasa' ), 'media' => $photo_media ), 'nasa' )['permalink'] ) );

echo PHP_EOL . ( $total - $failures ) . ' of ' . $total . ' passed' . PHP_EOL;
exit( $failures ? 1 : 0 );
