<?php
/**
 * Unit tests for the Apify webhook: the webhook parameter of the run request, the run ID in the payload Apify sends
 * back, the masking of the token in the log, the routes and names of the sources, and the collection of a finished
 * Threads run's rows. No WordPress needed.
 *
 * Run from the repository root:
 *   php tests/instagram-sync/apify-webhook-test.php
 */

define( 'GOCNHAKIM_IG_TESTS', true );
require __DIR__ . '/../../wordpress/wp-content/plugins/gocnhakim-instagram-sync/includes/class-threads-apify.php';
require __DIR__ . '/../../wordpress/wp-content/plugins/gocnhakim-instagram-sync/includes/class-apify-webhook.php';

$failures = 0;
$total    = 0;

function expect_same( $label, $expected, $actual ) {
	global $failures, $total;
	$total++;
	$ok = $expected === $actual;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $label . PHP_EOL;
	if ( ! $ok ) {
		$failures++;
		echo '      expected: ' . var_export( $expected, true ) . PHP_EOL;
		echo '      actual:   ' . var_export( $actual, true ) . PHP_EOL;
	}
}

/**
 * A post row as the actor returns it, for user mode.
 */
function webhook_row( array $changes = array() ) {
	return array_merge(
		array(
			'record_type'          => 'post',
			'post_code'            => 'ABC123',
			'username'             => 'nasa',
			'text_content'         => 'Hello',
			'created_at'           => '2026-12-07T01:42:54+00:00',
			'post_url'             => 'https://www.threads.com/@nasa/post/ABC123',
			'source_tab'           => 'posts',
			'is_reply'             => false,
			'reposted_by_username' => '',
			'media_type'           => 'photo',
			'media_url'            => 'https://cdn.example/photo.jpg',
		),
		$changes
	);
}

// The run request carries the callback URL, base64 encoded, with the events the sync waits for.
$url     = 'https://shop.example/wp-json/gocnhakim/v1/apify-threads?token=SECRET';
$decoded = json_decode( base64_decode( GOCNHAKIM_APIFY_Webhook::webhooks_param( $url ) ), true );
expect_same( 'webhooks param: one webhook', 1, count( $decoded ) );
expect_same( 'webhooks param: callback URL', $url, $decoded[0]['requestUrl'] );
expect_same( 'webhooks param: event types', GOCNHAKIM_APIFY_Webhook::EVENTS, $decoded[0]['eventTypes'] );
expect_same(
	'events: success, failure, timeout and abort',
	array( 'ACTOR.RUN.SUCCEEDED', 'ACTOR.RUN.FAILED', 'ACTOR.RUN.TIMED_OUT', 'ACTOR.RUN.ABORTED' ),
	GOCNHAKIM_APIFY_Webhook::EVENTS
);

// Each source has its own route, pending run and cron hook, so the two never share state.
expect_same( 'sources: routes', array( '/apify-threads', '/apify-instagram' ), array_column( GOCNHAKIM_APIFY_Webhook::SOURCES, 'route' ) );
expect_same( 'sources: pending options differ', 2, count( array_unique( array_column( GOCNHAKIM_APIFY_Webhook::SOURCES, 'pending' ) ) ) );
expect_same( 'sources: cron hooks differ', 2, count( array_unique( array_column( GOCNHAKIM_APIFY_Webhook::SOURCES, 'cron' ) ) ) );
expect_same(
	'sources: Threads keeps the names it had before',
	array( 'gocnhakim_threads_pending_run', 'gocnhakim_threads_run_done' ),
	array( GOCNHAKIM_APIFY_Webhook::SOURCES['threads']['pending'], GOCNHAKIM_APIFY_Webhook::SOURCES['threads']['cron'] )
);
expect_same( 'label: Threads', 'Threads', GOCNHAKIM_APIFY_Webhook::label( 'threads' ) );
expect_same( 'label: Instagram', 'Instagram', GOCNHAKIM_APIFY_Webhook::label( 'instagram' ) );

// The run ID comes from Apify's event data. The other places are fallbacks.
expect_same( 'run id: eventData.actorRunId', 'RUN1', GOCNHAKIM_APIFY_Webhook::run_id_from_payload( array( 'eventData' => array( 'actorRunId' => 'RUN1' ) ) ) );
expect_same( 'run id: top-level actorRunId', 'RUN2', GOCNHAKIM_APIFY_Webhook::run_id_from_payload( array( 'actorRunId' => 'RUN2' ) ) );
expect_same( 'run id: resource.id', 'RUN3', GOCNHAKIM_APIFY_Webhook::run_id_from_payload( array( 'resource' => array( 'id' => 'RUN3' ) ) ) );
expect_same( 'run id: none in the payload', '', GOCNHAKIM_APIFY_Webhook::run_id_from_payload( array( 'eventData' => 'text' ) ) );
expect_same( 'run id: empty string is not an ID', '', GOCNHAKIM_APIFY_Webhook::run_id_from_payload( array( 'eventData' => array( 'actorRunId' => '' ) ) ) );

// The token never reaches the log.
expect_same( 'mask url: token hidden', 'https://shop.example/x?token=***&a=1', GOCNHAKIM_APIFY_Webhook::mask_url( 'https://shop.example/x?token=SECRET&a=1' ) );
expect_same( 'mask url: no token, unchanged', 'https://shop.example/x?a=1', GOCNHAKIM_APIFY_Webhook::mask_url( 'https://shop.example/x?a=1' ) );
expect_same( 'mask query: token hidden, others kept', array( 'token' => '***', 'page' => '2' ), GOCNHAKIM_APIFY_Webhook::mask_query( array( 'token' => 'SECRET', 'page' => '2' ) ) );

// The finished run's rows become posts. Rows that cannot be products are counted by media type. The profile row is not a post.
$rows = array(
	webhook_row(),
	webhook_row( array( 'post_code' => 'CAR1', 'media_type' => 'carousel' ) ),
	webhook_row( array( 'post_code' => 'TXT1', 'media_type' => 'text', 'media_url' => '' ) ),
	webhook_row( array( 'post_code' => 'NONE1', 'media_type' => '', 'media_url' => '' ) ),
	webhook_row( array( 'record_type' => 'profile', 'post_code' => '' ) ),
);
$collected = GOCNHAKIM_THREADS_Apify::collect_posts( $rows, 'nasa', 20 );
expect_same( 'collect: usable posts, in row order', array( 'ABC123', 'CAR1' ), array_column( $collected['posts'], 'id' ) );
expect_same( 'collect: post rows read (the profile row is not counted)', 4, $collected['read'] );
expect_same( 'collect: left out by media type', array( 'text' => 1, '(none)' => 1 ), $collected['dropped'] );
expect_same( 'collect: limit passed through', 20, $collected['limit'] );
expect_same( 'collect: limit raised to the actor minimum', 10, GOCNHAKIM_THREADS_Apify::collect_posts( array(), 'nasa', 3 )['limit'] );
expect_same( 'collect: no rows, no posts', array( 'posts' => array(), 'read' => 0, 'limit' => 10, 'dropped' => array() ), GOCNHAKIM_THREADS_Apify::collect_posts( array(), 'nasa', 10 ) );

echo PHP_EOL . ( $total - $failures ) . ' of ' . $total . ' passed' . PHP_EOL;
exit( $failures ? 1 : 0 );
