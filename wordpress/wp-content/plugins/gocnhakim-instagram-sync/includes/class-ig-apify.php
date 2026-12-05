<?php
/**
 * Reads Instagram posts with the Apify "Instagram Post Scraper" actor (apify/instagram-post-scraper).
 *
 * Needs an Apify API token and a public Instagram username. It needs no Meta app and no Instagram token.
 * Apify bills per returned post. Instagram's terms restrict scraping, so the scraper can be blocked or can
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

	const API       = 'https://api.apify.com/v2';
	const ACTOR     = 'apify~instagram-post-scraper';
	const MAX_LIMIT = 200;

	/**
	 * Runs the actor and returns the posts, newest first, in the Graph-style shape.
	 *
	 * @param string $token    Apify API token.
	 * @param string $username Instagram username, with or without @.
	 * @param int    $limit    Maximum posts to return (1 to 200).
	 * @return array|WP_Error
	 */
	public static function fetch_posts( $token, $username, $limit ) {
		$limit = max( 1, min( self::MAX_LIMIT, (int) $limit ) );

		$response = wp_remote_post(
			self::API . '/acts/' . self::ACTOR . '/run-sync-get-dataset-items',
			array(
				'timeout' => 280,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'username'     => array( ltrim( trim( $username ), '@' ) ),
						'resultsLimit' => $limit,
					)
				),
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

		$posts = array();
		foreach ( $body as $raw ) {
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
			return new WP_Error( 'gocnhakim_apify_token', __( 'Apify rejected the token. Copy it again from Apify > Settings > API & Integrations.', 'gocnhakim-instagram-sync' ) );
		}

		return (string) $body['data']['username'];
	}

	/**
	 * Maps one Apify dataset item to the Graph-style post shape.
	 *
	 * @param array $raw Item from the actor's dataset (see the actor's dataset schema).
	 * @return array|null Null when the item has no usable ID.
	 */
	public static function map_post( array $raw ) {
		$id = self::first_string( $raw, array( 'id', 'pk', 'shortCode' ) );
		if ( '' === $id ) {
			return null;
		}

		$type      = strtolower( self::string_of( $raw, 'type' ) );
		$display   = self::string_of( $raw, 'displayUrl' );
		$video     = self::string_of( $raw, 'videoUrl' );
		$children  = self::children( $raw, $id );
		$first     = self::first_image( $raw );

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
