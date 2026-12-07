<?php
/**
 * Threads sync through an Apify webhook.
 *
 * The sync starts a Threads run on Apify and returns at once. When the run ends, Apify calls a REST route on the site
 * with the run ID. WP-Cron then reads the run and its dataset from the Apify API and makes the products.
 *
 * Apify webhooks cannot be signed, so the route checks a secret token in its URL. The payload is trusted only for the
 * run ID. The status, the dataset and the input are read again from the Apify API.
 *
 * Every step is written to the PHP error log with the prefix "GOCNHAKIM Threads:", including the input Apify gave the
 * run and the payload it sent back. The token is masked in the log.
 *
 * @package gocnhakim_instagram_sync
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'GOCNHAKIM_IG_TESTS' ) ) {
	exit;
}

class GOCNHAKIM_THREADS_Webhook {

	const ROUTE_NAMESPACE = 'gocnhakim/v1';
	const ROUTE           = '/apify-threads';
	const TOKEN_OPTION    = 'gocnhakim_threads_webhook_token';
	const PENDING_OPTION  = 'gocnhakim_threads_pending_run'; // The Threads run waiting for Apify: run_id, username, limit, input, started.
	const CRON_HOOK       = 'gocnhakim_threads_run_done';
	const EVENTS          = array( 'ACTOR.RUN.SUCCEEDED', 'ACTOR.RUN.FAILED', 'ACTOR.RUN.TIMED_OUT', 'ACTOR.RUN.ABORTED' );

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( self::CRON_HOOK, array( 'GOCNHAKIM_IG_Sync', 'process_threads_run' ) );
	}

	public static function register_route() {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'receive' ),
				'permission_callback' => '__return_true', // The token is checked in receive().
			)
		);
	}

	/**
	 * The URL Apify calls when a run ends. It carries the secret token.
	 *
	 * @return string
	 */
	public static function url() {
		return add_query_arg( 'token', self::token(), rest_url( self::ROUTE_NAMESPACE . self::ROUTE ) );
	}

	/**
	 * The secret token of the webhook. Created once, on first use.
	 *
	 * @return string
	 */
	public static function token() {
		$token = get_option( self::TOKEN_OPTION, '' );
		if ( ! is_string( $token ) || '' === $token ) {
			$token = wp_generate_password( 40, false );
			update_option( self::TOKEN_OPTION, $token, false );
		}
		return $token;
	}

	/**
	 * The value of the "webhooks" query parameter of a run request: a base64 JSON array of webhooks.
	 *
	 * @param string $url URL Apify calls.
	 * @return string
	 */
	public static function webhooks_param( $url ) {
		$webhooks = array(
			array(
				'eventTypes' => self::EVENTS,
				'requestUrl' => (string) $url,
			),
		);
		return base64_encode( json_encode( $webhooks, JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Starts a Threads run on Apify. Apify calls the webhook when the run ends, and the products are made then.
	 *
	 * @param string $token    Apify token.
	 * @param string $username Threads username, already parsed.
	 * @param int    $limit    Posts asked for, already within the actor's range.
	 * @return array|WP_Error The pending run that was saved.
	 */
	public static function start( $token, $username, $limit ) {
		$url   = self::url();
		$input = GOCNHAKIM_THREADS_Apify::request_input( $username, $limit );
		$run   = GOCNHAKIM_IG_Apify::start_run( GOCNHAKIM_THREADS_Apify::ACTOR, $token, $input, self::webhooks_param( $url ) );
		if ( is_wp_error( $run ) ) {
			return $run;
		}
		if ( empty( $run['id'] ) ) {
			return new WP_Error( 'gocnhakim_threads_run', __( 'Apify did not return a run ID for the Threads run.', 'gocnhakim-instagram-sync' ) );
		}

		$pending = array(
			'run_id'   => (string) $run['id'],
			'username' => $username,
			'limit'    => (int) $limit,
			'input'    => $input,
			'started'  => time(),
		);
		update_option( self::PENDING_OPTION, $pending, false );

		self::log(
			'run started',
			array(
				'run_id'      => $pending['run_id'],
				'input_sent'  => $input,
				'webhook'     => self::mask_url( $url ),
				'run_status'  => isset( $run['status'] ) ? (string) $run['status'] : '',
			)
		);
		return $pending;
	}

	/**
	 * Receives the call Apify makes when a run ends. It only queues the run: the work happens in WP-Cron.
	 *
	 * @param WP_REST_Request $request The call from Apify.
	 * @return array|WP_Error
	 */
	public static function receive( WP_REST_Request $request ) {
		$query = $request->get_query_params();
		$body  = $request->get_json_params();
		$body  = is_array( $body ) ? $body : array();
		self::log( 'webhook received', array( 'query' => self::mask_query( $query ), 'body' => $body ) );

		$given = isset( $query['token'] ) ? (string) $query['token'] : '';
		if ( ! hash_equals( self::token(), $given ) ) {
			self::log( 'webhook rejected: wrong token', array() );
			return new WP_Error( 'gocnhakim_threads_forbidden', __( 'Wrong token.', 'gocnhakim-instagram-sync' ), array( 'status' => 403 ) );
		}

		$run_id  = self::run_id_from_payload( $body );
		$event   = isset( $body['eventType'] ) ? (string) $body['eventType'] : '';
		$pending = get_option( self::PENDING_OPTION, array() );
		$pending = is_array( $pending ) ? $pending : array();

		if ( '' === $run_id || empty( $pending['run_id'] ) || (string) $pending['run_id'] !== $run_id ) {
			self::log(
				'webhook ignored: not the pending run',
				array( 'run_id' => $run_id, 'pending_run_id' => isset( $pending['run_id'] ) ? (string) $pending['run_id'] : '' )
			);
			return array( 'status' => 'ignored' );
		}
		if ( '' !== $event && ! in_array( $event, self::EVENTS, true ) ) {
			self::log( 'webhook ignored: event not used', array( 'event' => $event ) );
			return array( 'status' => 'ignored' );
		}

		if ( ! wp_next_scheduled( self::CRON_HOOK, array( $run_id ) ) ) {
			wp_schedule_single_event( time(), self::CRON_HOOK, array( $run_id ) );
		}
		return array( 'status' => 'queued' );
	}

	/**
	 * The run ID in an Apify webhook payload. Apify puts it in eventData.actorRunId; the other places are fallbacks.
	 *
	 * @param array $body Decoded payload.
	 * @return string '' when there is none.
	 */
	public static function run_id_from_payload( array $body ) {
		$candidates = array(
			isset( $body['eventData']['actorRunId'] ) ? $body['eventData']['actorRunId'] : null,
			isset( $body['actorRunId'] ) ? $body['actorRunId'] : null,
			isset( $body['resource']['id'] ) ? $body['resource']['id'] : null,
		);
		foreach ( $candidates as $candidate ) {
			if ( is_string( $candidate ) && '' !== $candidate ) {
				return $candidate;
			}
		}
		return '';
	}

	/**
	 * @param string $url A URL that may carry the token.
	 * @return string The same URL with the token hidden.
	 */
	public static function mask_url( $url ) {
		return (string) preg_replace( '/([?&]token=)[^&]*/', '$1***', (string) $url );
	}

	/**
	 * @param array $query Query parameters of a request.
	 * @return array The same parameters with the token hidden.
	 */
	public static function mask_query( array $query ) {
		if ( isset( $query['token'] ) ) {
			$query['token'] = '***';
		}
		return $query;
	}

	/**
	 * Writes one line to the PHP error log (docker logs for the WordPress container).
	 *
	 * @param string $message What happened.
	 * @param array  $data    Details, as JSON.
	 * @return void
	 */
	public static function log( $message, array $data ) {
		error_log( 'GOCNHAKIM Threads: ' . $message . ' ' . json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR ) );
	}
}
