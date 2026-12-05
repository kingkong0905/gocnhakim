<?php
/**
 * Calls the Instagram API with Instagram Login (graph.instagram.com).
 *
 * Every method returns the decoded response array, or a WP_Error. Error messages never contain the token.
 *
 * @package gocnhakim_instagram_sync
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GOCNHAKIM_IG_Api {

	const VERSION      = 'v25.0';
	const PAGE_SIZE    = 50;
	const MEDIA_FIELDS = 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp,children{id,media_type,media_url,thumbnail_url}';

	/** @var string */
	private $token;

	/**
	 * @param string $token Instagram user access token.
	 */
	public function __construct( $token ) {
		$this->token = (string) $token;
	}

	/**
	 * Base URL. Can be changed with the gocnhakim_ig_graph_host filter, for example to point tests at a fake server.
	 *
	 * @return string
	 */
	public static function host() {
		return (string) apply_filters( 'gocnhakim_ig_graph_host', 'https://graph.instagram.com' );
	}

	/**
	 * The account behind the token: array with id and username.
	 *
	 * @return array|WP_Error
	 */
	public function me() {
		return $this->get( self::host() . '/' . self::VERSION . '/me', array( 'fields' => 'id,username' ) );
	}

	/**
	 * One page of the account's posts.
	 *
	 * @param string|null $after Cursor from the previous page, or null for the first page.
	 * @return array|WP_Error array( 'items' => array, 'next' => string|null ). next is null on the last page.
	 */
	public function media_page( $after = null ) {
		$query = array(
			'fields' => self::MEDIA_FIELDS,
			'limit'  => self::PAGE_SIZE,
		);
		if ( $after ) {
			$query['after'] = $after;
		}

		$body = $this->get( self::host() . '/' . self::VERSION . '/me/media', $query );
		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$next = null;
		if ( ! empty( $body['paging']['next'] ) && ! empty( $body['paging']['cursors']['after'] ) ) {
			$next = (string) $body['paging']['cursors']['after'];
		}

		return array(
			'items' => isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array(),
			'next'  => $next,
		);
	}

	/**
	 * Gives a long-lived token a new 60 days. Needs a token at least 24 hours old.
	 *
	 * @param string $token Current long-lived token.
	 * @return array|WP_Error Array with access_token and expires_in.
	 */
	public static function refresh_token( $token ) {
		return self::request(
			add_query_arg(
				array(
					'grant_type'   => 'ig_refresh_token',
					'access_token' => $token,
				),
				self::host() . '/refresh_access_token'
			)
		);
	}

	/**
	 * Turns a short-lived token (about 1 hour) into a long-lived one (60 days). Needs the app secret.
	 *
	 * @param string $short_token Short-lived token from the Meta app dashboard.
	 * @param string $app_secret  App secret. Used once here and never stored.
	 * @return array|WP_Error Array with access_token and expires_in.
	 */
	public static function exchange_token( $short_token, $app_secret ) {
		return self::request(
			add_query_arg(
				array(
					'grant_type'    => 'ig_exchange_token',
					'client_secret' => $app_secret,
					'access_token'  => $short_token,
				),
				self::host() . '/access_token'
			)
		);
	}

	/**
	 * @param string $url   Full URL, without the token.
	 * @param array  $query Extra query arguments.
	 * @return array|WP_Error
	 */
	private function get( $url, array $query ) {
		$query['access_token'] = $this->token;
		return self::request( add_query_arg( $query, $url ) );
	}

	/**
	 * @param string $url Full URL with the token already in it.
	 * @return array|WP_Error
	 */
	private static function request( $url ) {
		$response = wp_remote_get( $url, array( 'timeout' => 30 ) );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'gocnhakim_ig_http', __( 'Could not reach Instagram.', 'gocnhakim-instagram-sync' ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) ) {
			return new WP_Error(
				'gocnhakim_ig_bad_response',
				/* translators: %d: HTTP status code */
				sprintf( __( 'Instagram sent an unreadable response (HTTP %d).', 'gocnhakim-instagram-sync' ), $status )
			);
		}

		if ( isset( $body['error'] ) ) {
			$message = isset( $body['error']['message'] )
				? (string) $body['error']['message']
				: __( 'Unknown Instagram error.', 'gocnhakim-instagram-sync' );
			$ig_code = isset( $body['error']['code'] ) ? (int) $body['error']['code'] : 0;

			// Code 190 means the token is invalid or has expired. The sync uses this to ask for a new token.
			return new WP_Error(
				'gocnhakim_ig_api',
				$message,
				array(
					'ig_code' => $ig_code,
					'status'  => $status,
				)
			);
		}

		return $body;
	}
}
