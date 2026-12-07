<?php
/**
 * Reads Instagram data with Apify actors:
 *  - apify/instagram-post-scraper: posts (captions, photos, prices).
 *  - apify/instagram-profile-scraper: the account's profile photo and name.
 *
 * Needs an Apify API token and a public Instagram username. It needs no Meta app and no Instagram token.
 * Apify bills per returned item. Instagram's terms restrict scraping, so the scrapers can be blocked or can
 * stop working when Instagram changes its pages.
 *
 * Each post is mapped to the same shape the official Graph API returns (id, caption, media_type, media_url,
 * thumbnail_url, permalink, children), so the sync logic does not change.
 *
 * @package gocnhakim_instagram_sync
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'GOCNHAKIM_IG_TESTS' ) ) {
	exit;
}

class GOCNHAKIM_IG_Apify {

	const API           = 'https://api.apify.com/v2';
	const POST_ACTOR    = 'apify~instagram-post-scraper';
	const PROFILE_ACTOR = 'apify~instagram-profile-scraper';
	const MAX_LIMIT     = 200;

	/**
	 * The input of the post scraper: the account's newest posts, up to the limit.
	 *
	 * @param string $username Instagram username, with or without @.
	 * @param int    $limit    Posts to ask for.
	 * @return array
	 */
	public static function request_input( $username, $limit ) {
		return array(
			'username'     => array( self::clean_username( $username ) ),
			'resultsLimit' => self::effective_limit( $limit ),
		);
	}

	/**
	 * Keeps a limit between 1 and MAX_LIMIT, the range the post scraper accepts.
	 *
	 * @param mixed $limit Limit from the settings.
	 * @return int
	 */
	public static function effective_limit( $limit ) {
		return max( 1, min( self::MAX_LIMIT, (int) $limit ) );
	}

	/**
	 * Maps the items of a post scraper run to posts in the Graph-style shape, in the order of the dataset.
	 * Items without an ID are skipped.
	 *
	 * @param array $raw_items Dataset items of the run.
	 * @return array[]
	 */
	public static function map_items( array $raw_items ) {
		$posts = array();
		foreach ( $raw_items as $raw ) {
			if ( is_array( $raw ) ) {
				$post = self::map_post( $raw );
				if ( null !== $post ) {
					$posts[] = $post;
				}
			}
		}
		return $posts;
	}

	/**
	 * Reads the account's profile photo and name.
	 *
	 * @param string $token    Apify API token.
	 * @param string $username Instagram username, with or without @.
	 * @return array|WP_Error Array with avatar_url (may be '') and full_name.
	 */
	public static function fetch_profile( $token, $username ) {
		$raw_items = self::run_actor(
			self::PROFILE_ACTOR,
			$token,
			array(
				'usernames' => array( self::clean_username( $username ) ),
			)
		);
		if ( is_wp_error( $raw_items ) ) {
			return $raw_items;
		}

		$first = isset( $raw_items[0] ) && is_array( $raw_items[0] ) ? $raw_items[0] : array();
		return self::map_profile( $first );
	}

	/**
	 * Checks an Apify token. Returns the Apify account's username, or WP_Error.
	 *
	 * @param string $token Apify API token.
	 * @return string|WP_Error
	 */
	public static function check_token( $token ) {
		$response = wp_remote_get(
			self::API . '/users/me',
			array(
				'timeout' => 30,
				'headers' => array( 'Authorization' => 'Bearer ' . $token ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'gocnhakim_apify_http', __( 'Could not reach Apify.', 'gocnhakim-instagram-sync' ) );
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! is_array( $body ) || empty( $body['data']['username'] ) ) {
			$apify_message = is_array( $body ) && isset( $body['error']['message'] ) ? (string) $body['error']['message'] : '';
			$message       = __( 'Apify rejected the token. Copy it again from Apify > Settings > API & Integrations.', 'gocnhakim-instagram-sync' );
			return new WP_Error( 'gocnhakim_apify_token', '' !== $apify_message ? $message . ' (' . $apify_message . ')' : $message );
		}

		return (string) $body['data']['username'];
	}

	/**
	 * Maps one profile item to the avatar URL and name.
	 *
	 * @param array $raw Item from the profile actor's dataset.
	 * @return array
	 */
	public static function map_profile( array $raw ) {
		$avatar = self::string_of( $raw, 'profilePicUrlHD' );
		if ( '' === $avatar ) {
			$avatar = self::string_of( $raw, 'profilePicUrl' );
		}

		$followers = isset( $raw['followersCount'] ) && is_numeric( $raw['followersCount'] ) ? (int) $raw['followersCount'] : null;

		return array(
			'avatar_url' => $avatar,
			'full_name'  => self::string_of( $raw, 'fullName' ),
			'followers'  => $followers,
		);
	}

	/**
	 * Maps one post item to the Graph-style post shape.
	 *
	 * @param array $raw Item from the post actor's dataset.
	 * @return array|null Null when the item has no usable ID.
	 */
	public static function map_post( array $raw ) {
		$id = self::first_string( $raw, array( 'id', 'pk', 'shortCode' ) );
		if ( '' === $id ) {
			return null;
		}

		$type     = strtolower( self::string_of( $raw, 'type' ) );
		$display  = self::string_of( $raw, 'displayUrl' );
		$video    = self::string_of( $raw, 'videoUrl' );
		$children = self::children( $raw, $id );
		$first    = self::first_image( $raw );

		$post = array(
			'id'        => $id,
			'caption'   => self::string_of( $raw, 'caption' ),
			'permalink' => self::string_of( $raw, 'url' ),
			'timestamp' => self::string_of( $raw, 'timestamp' ),
		);

		if ( 'sidecar' === $type || count( $children ) > 1 ) {
			$post['media_type']    = 'CAROUSEL_ALBUM';
			$post['media_url']     = '' !== $first ? $first : $display;
			$post['thumbnail_url'] = $display;
			$post['children']      = array( 'data' => $children );
		} elseif ( 'video' === $type || ( '' !== $video && 'image' !== $type ) ) {
			$post['media_type']    = 'VIDEO';
			$post['media_url']     = $video;
			$post['thumbnail_url'] = $display;
		} else {
			$post['media_type']    = 'IMAGE';
			$post['media_url']     = '' !== $first ? $first : $display;
			$post['thumbnail_url'] = $display;
		}

		return $post;
	}

	/**
	 * Runs an Apify actor synchronously and returns its dataset items.
	 *
	 * @param string $actor Actor ID in the form owner~name.
	 * @param string $token Apify API token.
	 * @param array  $input Actor input.
	 * @return array|WP_Error List of items.
	 */
	public static function run_actor( $actor, $token, array $input ) {
		$response = wp_remote_post(
			self::API . '/acts/' . $actor . '/run-sync-get-dataset-items',
			array(
				'timeout' => 280,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $input ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'gocnhakim_apify_http', __( 'Could not reach Apify. The run may have taken too long; try again.', 'gocnhakim-instagram-sync' ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $status && 201 !== $status ) {
			$message = is_array( $body ) && isset( $body['error']['message'] ) ? (string) $body['error']['message'] : '';
			/* translators: %d: HTTP status code */
			return new WP_Error( 'gocnhakim_apify_api', '' !== $message ? $message : sprintf( __( 'Apify returned HTTP %d.', 'gocnhakim-instagram-sync' ), $status ) );
		}
		if ( ! is_array( $body ) ) {
			return new WP_Error( 'gocnhakim_apify_bad_response', __( 'Apify sent an unreadable response.', 'gocnhakim-instagram-sync' ) );
		}

		return $body;
	}

	/**
	 * Starts an actor run and returns at once, without waiting for the run. Apify calls the webhooks in $webhooks when
	 * the run ends.
	 *
	 * @param string $actor    Actor ID, such as futurizerush~meta-threads-scraper.
	 * @param string $token    Apify token.
	 * @param array  $input    Actor input.
	 * @param string $webhooks Base64 JSON array of webhooks, from GOCNHAKIM_APIFY_Webhook::webhooks_param(). '' for none.
	 * @return array|WP_Error The run, with id, status, defaultDatasetId and defaultKeyValueStoreId.
	 */
	public static function start_run( $actor, $token, array $input, $webhooks = '' ) {
		$url = self::API . '/acts/' . $actor . '/runs';
		if ( '' !== $webhooks ) {
			$url = add_query_arg( 'webhooks', $webhooks, $url );
		}
		$body = self::request( 'POST', $url, $token, $input );
		return is_wp_error( $body ) ? $body : self::data( $body );
	}

	/**
	 * @param string $token  Apify token.
	 * @param string $run_id Run ID.
	 * @return array|WP_Error The run: status, statusMessage, defaultDatasetId, defaultKeyValueStoreId and more.
	 */
	public static function get_run( $token, $run_id ) {
		$body = self::request( 'GET', self::API . '/actor-runs/' . rawurlencode( (string) $run_id ), $token );
		return is_wp_error( $body ) ? $body : self::data( $body );
	}

	/**
	 * The input a run received. Apify keeps it in the run's key-value store, as the record INPUT.
	 *
	 * @param string $token    Apify token.
	 * @param string $store_id Key-value store ID of the run.
	 * @return array|WP_Error
	 */
	public static function get_input( $token, $store_id ) {
		return self::request( 'GET', self::API . '/key-value-stores/' . rawurlencode( (string) $store_id ) . '/records/INPUT', $token );
	}

	/**
	 * @param string $token      Apify token.
	 * @param string $dataset_id Dataset ID of the run.
	 * @return array|WP_Error The items, as a list.
	 */
	public static function get_dataset_items( $token, $dataset_id ) {
		return self::request( 'GET', self::API . '/datasets/' . rawurlencode( (string) $dataset_id ) . '/items?format=json', $token );
	}

	/**
	 * @param array $body Decoded response.
	 * @return array|WP_Error The "data" object of the response.
	 */
	private static function data( array $body ) {
		if ( ! isset( $body['data'] ) || ! is_array( $body['data'] ) ) {
			return new WP_Error( 'gocnhakim_apify_bad_response', __( 'Apify sent an unreadable response.', 'gocnhakim-instagram-sync' ) );
		}
		return $body['data'];
	}

	/**
	 * One call to the Apify API. Returns the decoded JSON, or an error.
	 *
	 * @param string     $method GET or POST.
	 * @param string     $url    Full URL.
	 * @param string     $token  Apify token.
	 * @param array|null $body   Request body, or null for none.
	 * @return array|WP_Error
	 */
	private static function request( $method, $url, $token, $body = null ) {
		$args = array(
			'method'  => $method,
			'timeout' => 60,
			'headers' => array( 'Authorization' => 'Bearer ' . $token ),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'gocnhakim_apify_http', __( 'Could not reach Apify.', 'gocnhakim-instagram-sync' ) );
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $status && 201 !== $status ) {
			$message = is_array( $decoded ) && isset( $decoded['error']['message'] ) ? (string) $decoded['error']['message'] : '';
			/* translators: %d: HTTP status code */
			return new WP_Error( 'gocnhakim_apify_api', '' !== $message ? $message : sprintf( __( 'Apify returned HTTP %d.', 'gocnhakim-instagram-sync' ), $status ) );
		}
		if ( ! is_array( $decoded ) ) {
			return new WP_Error( 'gocnhakim_apify_bad_response', __( 'Apify sent an unreadable response.', 'gocnhakim-instagram-sync' ) );
		}
		return $decoded;
	}

	/**
	 * @param string $username Instagram username, with or without @ or spaces.
	 * @return string
	 */
	private static function clean_username( $username ) {
		return ltrim( trim( (string) $username ), '@' );
	}

	/**
	 * Carousel slides. Uses childPosts when the actor returns them, otherwise the images list.
	 *
	 * @param array  $raw Post.
	 * @param string $id  Post ID, used to build slide IDs.
	 * @return array[]
	 */
	private static function children( array $raw, $id ) {
		$slides = array();

		if ( ! empty( $raw['childPosts'] ) && is_array( $raw['childPosts'] ) ) {
			foreach ( $raw['childPosts'] as $index => $child ) {
				if ( ! is_array( $child ) ) {
					continue;
				}
				$child_id = self::first_string( $child, array( 'id', 'pk', 'shortCode' ) );
				if ( '' === $child_id ) {
					$child_id = $id . '-' . $index;
				}
				$child_display = self::string_of( $child, 'displayUrl' );
				$child_video   = self::string_of( $child, 'videoUrl' );
				$child_type    = strtolower( self::string_of( $child, 'type' ) );
				$child_images  = self::string_list( $child, 'images' );

				if ( 'video' === $child_type || ( '' !== $child_video && 'image' !== $child_type ) ) {
					$slides[] = array(
						'id'            => $child_id,
						'media_type'    => 'VIDEO',
						'media_url'     => $child_video,
						'thumbnail_url' => $child_display,
					);
				} else {
					$slides[] = array(
						'id'            => $child_id,
						'media_type'    => 'IMAGE',
						'media_url'     => $child_images ? $child_images[0] : $child_display,
						'thumbnail_url' => $child_display,
					);
				}
			}
			return $slides;
		}

		foreach ( self::string_list( $raw, 'images' ) as $index => $url ) {
			$slides[] = array(
				'id'            => $id . '-' . $index,
				'media_type'    => 'IMAGE',
				'media_url'     => $url,
				'thumbnail_url' => $url,
			);
		}
		return $slides;
	}

	private static function first_image( array $raw ) {
		$images = self::string_list( $raw, 'images' );
		return $images ? $images[0] : '';
	}

	/**
	 * @param array    $raw  Source array.
	 * @param string[] $keys Keys to try, in order.
	 * @return string '' when none of the keys has a value.
	 */
	private static function first_string( array $raw, array $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $raw[ $key ] ) && ( is_string( $raw[ $key ] ) || is_numeric( $raw[ $key ] ) ) && '' !== (string) $raw[ $key ] ) {
				return (string) $raw[ $key ];
			}
		}
		return '';
	}

	private static function string_of( array $raw, $key ) {
		return isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? (string) $raw[ $key ] : '';
	}

	/**
	 * @return string[] Non-empty string values of a list field.
	 */
	private static function string_list( array $raw, $key ) {
		if ( empty( $raw[ $key ] ) || ! is_array( $raw[ $key ] ) ) {
			return array();
		}
		return array_values( array_filter( array_map( 'strval', array_filter( $raw[ $key ], 'is_string' ) ) ) );
	}
}
