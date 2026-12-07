<?php
/**
 * Apify webhooks: a sync starts an actor run and returns at once. When the run ends, Apify calls a REST route on the
 * site with the run ID. WP-Cron then reads the run and its dataset from the Apify API and makes the products.
 *
 * Each source has its own route, pending run and cron hook: Threads (/apify-threads) and Instagram (/apify-instagram).
 * Both routes check the same secret token.
 *
 * Apify webhooks cannot be signed, so the route checks the token in its URL. The payload is trusted only for the run
 * ID. The status, the dataset and the input are read again from the Apify API.
 *
 * Every step is written to the PHP error log with the source's name, such as "GOCNHAKIM Threads:", including the input
 * Apify gave the run and the payload it sent back. The token is masked in the log.
 *
 * @package gocnhakim_instagram_sync
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'GOCNHAKIM_IG_TESTS' ) ) {
	exit;
}

class GOCNHAKIM_APIFY_Webhook {

	const ROUTE_NAMESPACE = 'gocnhakim/v1';
	// Shared by every source. Kept under its first name, so the webhook URL already set in Apify keeps working.
	const TOKEN_OPTION    = 'gocnhakim_threads_webhook_token';
	const EVENTS          = array( 'ACTOR.RUN.SUCCEEDED', 'ACTOR.RUN.FAILED', 'ACTOR.RUN.TIMED_OUT', 'ACTOR.RUN.ABORTED' );

	/**
	 * Per source: the REST route, the option that holds its pending run, and the WP-Cron hook that makes its products.
	 * The pending run holds run_id, username, limit, input and started.
	 */
	const SOURCES = array(
		'threads'   => array(
			'route'   => '/apify-threads',
			'pending' => 'gocnhakim_threads_pending_run',
			'cron'    => 'gocnhakim_threads_run_done',
		),
		'instagram' => array(
			'route'   => '/apify-instagram',
			'pending' => 'gocnhakim_instagram_pending_run',
			'cron'    => 'gocnhakim_instagram_run_done',
		),
	);

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		foreach ( self::SOURCES as $source => $config ) {
			add_action(
				$config['cron'],
				function ( $run_id ) use ( $source ) {
					GOCNHAKIM_IG_Sync::process_run( $source, $run_id );
				}
			);
		}
	}

	public static function register_routes() {
		foreach ( self::SOURCES as $source => $config ) {
			register_rest_route(
				self::ROUTE_NAMESPACE,
				$config['route'],
				array(
					'methods'             => 'POST',
					'callback'            => function ( WP_REST_Request $request ) use ( $source ) {
						return self::receive( $source, $request );
					},
					'permission_callback' => '__return_true', // The token is checked in receive().
				)
			);
		}
	}

	/**
	 * The URL Apify calls when a run of this source ends. It carries the secret token.
	 *
	 * @param string $source threads or instagram.
	 * @return string
	 */
	public static function url( $source ) {
		return add_query_arg( 'token', self::token(), rest_url( self::ROUTE_NAMESPACE . self::SOURCES[ $source ]['route'] ) );
	}

	/**
	 * The secret token of the webhooks. Created once, on first use.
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
	 * Starts an actor run on Apify. Apify calls the webhook when the run ends, and the products are made then.
	 *
	 * @param string $source   threads or instagram.
	 * @param string $token    Apify token.
	 * @param string $actor    Actor ID.
	 * @param array  $input    Actor input, already built for the actor.
	 * @param string $username Account being read.
	 * @param int    $limit    Posts asked for, already within the actor's range.
	 * @return array|WP_Error The pending run that was saved.
	 */
	public static function start( $source, $token, $actor, array $input, $username, $limit ) {
		$url = self::url( $source );
		$run = GOCNHAKIM_IG_Apify::start_run( $actor, $token, $input, self::webhooks_param( $url ) );
		if ( is_wp_error( $run ) ) {
			return $run;
		}
		if ( empty( $run['id'] ) ) {
			/* translators: %s: source name, Threads or Instagram */
			return new WP_Error( 'gocnhakim_apify_run', sprintf( __( 'Apify did not return a run ID for the %s run.', 'gocnhakim-instagram-sync' ), self::label( $source ) ) );
		}

		$pending = array(
			'run_id'   => (string) $run['id'],
			'username' => (string) $username,
			'limit'    => (int) $limit,
			'input'    => $input,
			'started'  => time(),
		);
		update_option( self::SOURCES[ $source ]['pending'], $pending, false );

		self::log(
			$source,
			'run started',
			array(
				'run_id'     => $pending['run_id'],
				'input_sent' => $input,
				'webhook'    => self::mask_url( $url ),
				'run_status' => isset( $run['status'] ) ? (string) $run['status'] : '',
			)
		);
		return $pending;
	}

	/**
	 * Receives the call Apify makes when a run ends. It only queues the run: the work happens in WP-Cron.
	 *
	 * @param string          $source  threads or instagram: the route that was called.
	 * @param WP_REST_Request $request The call from Apify.
	 * @return array|WP_Error
	 */
	public static function receive( $source, WP_REST_Request $request ) {
		$query = $request->get_query_params();
		$body  = $request->get_json_params();
		$body  = is_array( $body ) ? $body : array();
		self::log( $source, 'webhook received', array( 'query' => self::mask_query( $query ), 'body' => $body ) );

		$given = isset( $query['token'] ) ? (string) $query['token'] : '';
		if ( ! hash_equals( self::token(), $given ) ) {
			self::log( $source, 'webhook rejected: wrong token', array() );
			return new WP_Error( 'gocnhakim_apify_forbidden', __( 'Wrong token.', 'gocnhakim-instagram-sync' ), array( 'status' => 403 ) );
		}

		$run_id  = self::run_id_from_payload( $body );
		$event   = isset( $body['eventType'] ) ? (string) $body['eventType'] : '';
		$pending = self::pending_run( $source );

		if ( '' === $run_id || empty( $pending['run_id'] ) || (string) $pending['run_id'] !== $run_id ) {
			self::log(
				$source,
				'webhook ignored: not the pending run',
				array( 'run_id' => $run_id, 'pending_run_id' => isset( $pending['run_id'] ) ? (string) $pending['run_id'] : '' )
			);
			return array( 'status' => 'ignored' );
		}
		if ( '' !== $event && ! in_array( $event, self::EVENTS, true ) ) {
			self::log( $source, 'webhook ignored: event not used', array( 'event' => $event ) );
			return array( 'status' => 'ignored' );
		}

		$hook = self::cron_hook( $source );
		if ( ! wp_next_scheduled( $hook, array( $run_id ) ) ) {
			wp_schedule_single_event( time(), $hook, array( $run_id ) );
		}
		return array( 'status' => 'queued' );
	}

	/**
	 * The run waiting for Apify for one source.
	 *
	 * @param string $source threads or instagram.
	 * @return array Empty when no run is waiting.
	 */
	public static function pending_run( $source ) {
		$pending = get_option( self::SOURCES[ $source ]['pending'], array() );
		return is_array( $pending ) ? $pending : array();
	}

	/**
	 * Forgets the run waiting for one source, so the next sync can start a new one.
	 *
	 * @param string $source threads or instagram.
	 * @return void
	 */
	public static function clear_pending( $source ) {
		delete_option( self::SOURCES[ $source ]['pending'] );
	}

	/**
	 * The WP-Cron hook that makes a source's products once its run has ended.
	 *
	 * @param string $source threads or instagram.
	 * @return string
	 */
	public static function cron_hook( $source ) {
		return self::SOURCES[ $source ]['cron'];
	}

	/**
	 * @param string $source threads or instagram.
	 * @return string Name used in messages and the log. Brand names are not translated.
	 */
	public static function label( $source ) {
		return 'threads' === $source ? 'Threads' : 'Instagram';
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
	 * @param string $source  threads or instagram.
	 * @param string $message What happened.
	 * @param array  $data    Details, as JSON.
	 * @return void
	 */
	public static function log( $source, $message, array $data ) {
		error_log( 'GOCNHAKIM ' . self::label( $source ) . ': ' . $message . ' ' . json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR ) );
	}
}
