<?php
/**
 * Unit tests for the product date taken from the Instagram or Threads post. No WordPress needed.
 *
 * Run from the repository root:
 *   php tests/instagram-sync/post-date-test.php
 */

// class-ig-sync.php exits unless ABSPATH is defined, so it is defined here. Without it the file would exit silently.
define( 'ABSPATH', __DIR__ . '/' );
define( 'GOCNHAKIM_IG_TESTS', true );
require __DIR__ . '/../../wordpress/wp-content/plugins/gocnhakim-instagram-sync/includes/class-ig-sync.php';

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
		echo '  expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true );
	}
	echo PHP_EOL;
}

$now  = gmmktime( 0, 0, 0, 12, 7, 2026 );  // Fixed "now" for the tests.
$post = gmmktime( 10, 0, 0, 12, 1, 2026 ); // 2026-12-01 10:00 UTC, the post time used in the test fixtures.

// The publish time: the post's own time, or 0 when it is missing or in the future.
expect_same( 'no time: 0', 0, GOCNHAKIM_IG_Sync::publish_time( 0, $now ) );
expect_same( 'negative time: 0', 0, GOCNHAKIM_IG_Sync::publish_time( -5, $now ) );
expect_same( 'past post: its own time is used', $post, GOCNHAKIM_IG_Sync::publish_time( $post, $now ) );
expect_same( 'post at exactly now: used', $now, GOCNHAKIM_IG_Sync::publish_time( $now, $now ) );
expect_same( 'future post: 0, so the product is not held back as scheduled', 0, GOCNHAKIM_IG_Sync::publish_time( $now + 1, $now ) );

// The three time formats the sources send all parse to the same Unix time.
expect_same( 'Apify (Instagram): 2026-12-01T10:00:00.000Z', $post, strtotime( '2026-12-01T10:00:00.000Z' ) );
expect_same( 'Graph API (Instagram): 2026-12-01T10:00:00+0000', $post, strtotime( '2026-12-01T10:00:00+0000' ) );
expect_same( 'Threads: 2026-12-01T10:00:00+00:00', $post, strtotime( '2026-12-01T10:00:00+00:00' ) );

// An unreadable time gives 0, so the product date is left alone.
expect_same( 'unreadable time: 0', 0, GOCNHAKIM_IG_Sync::publish_time( (int) strtotime( 'not a date' ), $now ) );

// A Threads post goes through its own mapper first. Its product date comes from the post's created_at.
require __DIR__ . '/../../wordpress/wp-content/plugins/gocnhakim-instagram-sync/includes/class-threads-apify.php';

// A post row as the actor returns it (the same shape the mapper test uses).
function threads_post_row( array $changes = array() ) {
	return array_merge(
		array(
			'record_type'          => 'post',
			'post_code'            => 'ABC123',
			'post_url'             => 'https://www.threads.com/@nasa/post/ABC123',
			'text_content'         => "Bó hồng đỏ\nGiá 300k",
			'created_at'           => '2026-12-02T09:00:00+00:00',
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

$threads_post = GOCNHAKIM_THREADS_Apify::map_post( threads_post_row(), 'nasa' );
expect_same( 'Threads post: timestamp is its created_at', '2026-12-02T09:00:00+00:00', $threads_post['timestamp'] );
expect_same(
	'Threads post: product date is the post time (2026-12-02 09:00 UTC)',
	gmmktime( 9, 0, 0, 12, 2, 2026 ),
	GOCNHAKIM_IG_Sync::publish_time( (int) strtotime( $threads_post['timestamp'] ), $now )
);

$threads_no_time = GOCNHAKIM_THREADS_Apify::map_post( threads_post_row( array( 'created_at' => null ) ), 'nasa' );
expect_same(
	'Threads post with no created_at: no date set',
	0,
	GOCNHAKIM_IG_Sync::publish_time( (int) strtotime( $threads_no_time['timestamp'] ), $now )
);

echo PHP_EOL . ( $total - $failures ) . ' of ' . $total . ' passed' . PHP_EOL;
exit( $failures ? 1 : 0 );
