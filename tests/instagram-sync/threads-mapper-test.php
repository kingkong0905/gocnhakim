<?php
/**
 * Unit tests for the Threads settings parser, the actor input, and the mapping of Threads rows to the sync's post
 * shape. No WordPress needed.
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

// A post row as the actor returns it for the account's own posts. Each test changes only the fields it needs.
function threads_row( array $changes = array() ) {
	return array_merge(
		array(
			'record_type'          => 'post',
			'post_code'            => 'ABC123',
			'post_url'             => 'https://www.threads.com/@nasa/post/ABC123',
			'text_content'         => "Bó hồng đỏ\nGiá 300k #hoatuoi",
			'created_at'           => '2026-12-01T10:00:00+00:00',
			'username'             => 'nasa',
			'source_tab'           => 'posts',
			'is_reply'             => false,
			'reply_to_username'    => '',
			'is_repost'            => false,
			'reposted_by_username' => '',
			'media_type'           => 'photo',
			'media_url'            => 'https://cdn.threads.example/photo.jpg',
			'media_urls'           => array(),
			'media_url_types'      => array(),
			'video_cover_url'      => '',
		),
		$changes
	);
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

// The actor input: user mode, one account, and the number of posts, kept within the actor's range.
$input = GOCNHAKIM_THREADS_Apify::request_input( 'nasa', 20 );
expect_same( 'input: user mode', 'user', $input['mode'] );
expect_same( 'input: the username', array( 'nasa' ), $input['usernames'] );
expect_same( 'input: max_posts is the limit', 20, $input['max_posts'] );
expect_same( 'input: only the three keys the actor needs', array( 'mode', 'usernames', 'max_posts' ), array_keys( $input ) );
expect_same( 'limit: below the actor minimum is raised to 10', 10, GOCNHAKIM_THREADS_Apify::effective_limit( 3 ) );
expect_same( 'limit: zero is raised to 10', 10, GOCNHAKIM_THREADS_Apify::effective_limit( 0 ) );
expect_same( 'limit: above the cap is cut to 200', 200, GOCNHAKIM_THREADS_Apify::effective_limit( 5000 ) );
expect_same( 'limit: a normal value is kept', 50, GOCNHAKIM_THREADS_Apify::effective_limit( 50 ) );
expect_same( 'input: a small limit is sent as 10', 10, GOCNHAKIM_THREADS_Apify::request_input( 'nasa', 5 )['max_posts'] );

// A single photo: the text is the caption, and the post's own link is the permalink.
$photo = GOCNHAKIM_THREADS_Apify::map_post( threads_row(), 'nasa' );
expect_same( 'photo: id is the post code', 'ABC123', $photo['id'] );
expect_same( 'photo: caption is the text', "Bó hồng đỏ\nGiá 300k #hoatuoi", $photo['caption'] );
expect_same( 'photo: permalink is post_url', 'https://www.threads.com/@nasa/post/ABC123', $photo['permalink'] );
expect_same( 'photo: timestamp is created_at', '2026-12-01T10:00:00+00:00', $photo['timestamp'] );
expect_same( 'photo: media type', 'IMAGE', $photo['media_type'] );
expect_same( 'photo: media url', 'https://cdn.threads.example/photo.jpg', $photo['media_url'] );
expect_same( 'photo: thumbnail is the photo', 'https://cdn.threads.example/photo.jpg', $photo['thumbnail_url'] );
expect_same( 'photo: no children for a single photo', false, isset( $photo['children'] ) );

// A single video: its own URL, and its cover image as the thumbnail.
$video = GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'post_code' => 'VID1', 'media_type' => 'video', 'media_url' => 'https://cdn.threads.example/v.mp4', 'video_cover_url' => 'https://cdn.threads.example/cover.jpg' ) ), 'nasa' );
expect_same( 'video: media type', 'VIDEO', $video['media_type'] );
expect_same( 'video: media url is the video', 'https://cdn.threads.example/v.mp4', $video['media_url'] );
expect_same( 'video: thumbnail is the cover', 'https://cdn.threads.example/cover.jpg', $video['thumbnail_url'] );
$video_no_cover = GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'post_code' => 'VID2', 'media_type' => 'video', 'media_url' => 'https://cdn.threads.example/v2.mp4', 'video_cover_url' => '' ) ), 'nasa' );
expect_same( 'video without a cover: thumbnail is empty', '', $video_no_cover['thumbnail_url'] );

// A carousel: media_urls lists the items, and media_url_types says what each one is. A video's cover is the
// video_cover entry next to it, and is not an item of its own.
$carousel = GOCNHAKIM_THREADS_Apify::map_post(
	threads_row(
		array(
			'post_code'       => 'CAR1',
			'media_type'      => 'carousel',
			'media_url'       => '',
			'media_urls'      => array( 'https://cdn.threads.example/1.jpg', 'https://cdn.threads.example/2.jpg', 'https://cdn.threads.example/3.mp4', 'https://cdn.threads.example/3.jpg' ),
			'media_url_types' => array( 'photo', 'photo', 'video', 'video_cover' ),
		)
	),
	'nasa'
);
expect_same( 'carousel: media type', 'CAROUSEL_ALBUM', $carousel['media_type'] );
expect_same( 'carousel: parent media url is the first photo', 'https://cdn.threads.example/1.jpg', $carousel['media_url'] );
expect_same( 'carousel: three children (the cover is not one)', 3, count( $carousel['children']['data'] ) );
expect_same( 'carousel: child ids in order', array( 'CAR1-0', 'CAR1-1', 'CAR1-2' ), array_column( $carousel['children']['data'], 'id' ) );
expect_same( 'carousel: video child is a VIDEO with its cover', array( 'VIDEO', 'https://cdn.threads.example/3.mp4', 'https://cdn.threads.example/3.jpg' ), array( $carousel['children']['data'][2]['media_type'], $carousel['children']['data'][2]['media_url'], $carousel['children']['data'][2]['thumbnail_url'] ) );

// The cover can come before its video as well.
$cover_first = GOCNHAKIM_THREADS_Apify::map_post(
	threads_row(
		array(
			'post_code'       => 'CAR2',
			'media_type'      => 'carousel',
			'media_url'       => '',
			'media_urls'      => array( 'https://cdn.threads.example/c.jpg', 'https://cdn.threads.example/4.mp4', 'https://cdn.threads.example/5.jpg' ),
			'media_url_types' => array( 'video_cover', 'video', 'photo' ),
		)
	),
	'nasa'
);
expect_same( 'carousel with the cover first: two children', 2, count( $cover_first['children']['data'] ) );
expect_same( 'carousel with the cover first: the video takes the cover before it', array( 'VIDEO', 'https://cdn.threads.example/c.jpg' ), array( $cover_first['children']['data'][0]['media_type'], $cover_first['children']['data'][0]['thumbnail_url'] ) );

// A carousel list with a single photo is a single photo.
$one_in_list = GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'post_code' => 'ONE1', 'media_urls' => array( 'https://cdn.threads.example/one.jpg' ), 'media_url_types' => array( 'photo' ), 'media_url' => '' ) ), 'nasa' );
expect_same( 'one-item list: a single IMAGE with no children', array( 'IMAGE', false ), array( $one_in_list['media_type'], isset( $one_in_list['children'] ) ) );

// User mode can fill media_urls without media_url_types. Then each slide is a photo, a .mp4 is a video, and a list with
// nothing usable falls back to media_url.
$no_kinds = GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'post_code' => 'NK1', 'media_type' => 'carousel', 'media_url' => 'https://cdn.threads.example/s1.jpg', 'media_urls' => array( 'https://cdn.threads.example/s1.jpg', 'https://cdn.threads.example/s2.jpg' ), 'media_url_types' => array() ) ), 'nasa' );
expect_same( 'carousel with a slide list but no kinds: kept as a carousel of two photos', array( 'CAROUSEL_ALBUM', 2 ), null === $no_kinds ? null : array( $no_kinds['media_type'], count( $no_kinds['children']['data'] ) ) );
$no_kinds_video = GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'post_code' => 'NK2', 'media_type' => 'carousel', 'media_url' => 'https://cdn.threads.example/s1.jpg', 'media_urls' => array( 'https://cdn.threads.example/s1.jpg', 'https://cdn.threads.example/v.mp4' ), 'media_url_types' => array() ) ), 'nasa' );
expect_same( 'carousel with no kinds: an .mp4 slide is a VIDEO', 'VIDEO', null === $no_kinds_video ? null : $no_kinds_video['children']['data'][1]['media_type'] );
$junk_list = GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'post_code' => 'NK3', 'media_type' => 'carousel', 'media_url' => 'https://cdn.threads.example/one.jpg', 'media_urls' => array( null, '' ), 'media_url_types' => array() ) ), 'nasa' );
expect_same( 'unusable slide list: falls back to media_url', array( 'IMAGE', 'https://cdn.threads.example/one.jpg' ), null === $junk_list ? null : array( $junk_list['media_type'], $junk_list['media_url'] ) );

// Text only, a GIF, and media without a URL have no photo, so they are skipped.
expect_same( 'text only: skipped', null, GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'media_type' => 'text', 'media_url' => '' ) ), 'nasa' ) );
expect_same( 'gif: skipped', null, GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'media_type' => 'gif', 'media_url' => 'https://cdn.threads.example/g.gif' ) ), 'nasa' ) );
expect_same( 'photo with no url: skipped', null, GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'media_url' => '' ) ), 'nasa' ) );

// User mode, as the actor really returns it: a carousel is media_type "carousel" with only its first image in media_url
// (media_urls is empty). It is kept as a photo, so the product gets its image.
$user_carousel = GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'post_code' => 'UCAR1', 'media_type' => 'carousel', 'media_url' => 'https://cdn.threads.example/first.jpg', 'media_urls' => array(), 'media_url_types' => array(), 'video_cover_url' => '' ) ), 'nasa' );
expect_same(
	'user-mode carousel: kept as one photo',
	array( 'UCAR1', 'IMAGE', 'https://cdn.threads.example/first.jpg', false ),
	null === $user_carousel ? null : array( $user_carousel['id'], $user_carousel['media_type'], $user_carousel['media_url'], isset( $user_carousel['children'] ) )
);

// Another account's post, a repost, and a reply under someone else's post are skipped.
expect_same( 'other author: skipped', null, GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'username' => 'someone_else' ) ), 'nasa' ) );
expect_same( 'repost flag: skipped', null, GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'is_repost' => true ) ), 'nasa' ) );
expect_same( 'reposted by the account: skipped', null, GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'reposted_by_username' => 'nasa' ) ), 'nasa' ) );
expect_same( 'reply under someone else: skipped', null, GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'is_reply' => true, 'reply_to_username' => 'someone_else' ) ), 'nasa' ) );

// The shop continuing its own thread is kept. Author names match without regard to case.
expect_same( 'own thread continuation: kept', 'CONT1', GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'post_code' => 'CONT1', 'username' => 'Nasa', 'is_reply' => true, 'reply_to_username' => 'nasa' ) ), 'nasa' )['id'] );

// Rows that are not the account's posts tab: the profile row, and reposts or replies from other tabs.
expect_same( 'profile row: skipped', null, GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'record_type' => 'profile' ) ), 'nasa' ) );
expect_same( 'replies tab: skipped', null, GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'source_tab' => 'replies', 'is_reply' => true, 'reply_to_username' => 'someone_else' ) ), 'nasa' ) );
expect_same( 'reposts tab: skipped', null, GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'source_tab' => 'reposts', 'reposted_by_username' => 'nasa' ) ), 'nasa' ) );
$no_tab = threads_row();
unset( $no_tab['source_tab'] );
expect_same( 'no source_tab: treated as a post', 'ABC123', GOCNHAKIM_THREADS_Apify::map_post( $no_tab, 'nasa' )['id'] );

// A missing post code cannot be tracked, so it is skipped. Null fields from the actor must not break the mapping.
expect_same( 'no post code: null', null, GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'post_code' => '' ) ), 'nasa' ) );
$nulls = GOCNHAKIM_THREADS_Apify::map_post( threads_row( array( 'text_content' => null, 'post_url' => null, 'created_at' => null, 'reply_to_username' => null ) ), 'nasa' );
expect_same( 'null fields: caption, permalink and timestamp are empty strings', array( '', '', '' ), array( $nulls['caption'], $nulls['permalink'], $nulls['timestamp'] ) );

echo PHP_EOL . ( $total - $failures ) . ' of ' . $total . ' passed' . PHP_EOL;
exit( $failures ? 1 : 0 );
