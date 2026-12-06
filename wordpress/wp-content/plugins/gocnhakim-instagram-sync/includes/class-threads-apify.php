<?php
/**
 * Reads Threads posts with the Apify actor socialscrapers/threads-scraper.
 *
 * It uses the same Apify token as the Instagram scraper, and needs no Meta app. The actor reads public profiles
 * from threads.com (threads.net links work too). Apify bills each returned post.
 *
 * Each post is mapped to the same shape the Instagram sync uses (id, caption, permalink, timestamp, media_type,
 * media_url, thumbnail_url, children), so the product logic does not change. Text-only posts, reposts and replies
 * to other accounts are skipped: a product needs a photo, and only the shop's own posts count.
 *
 * @package gocnhakim_instagram_sync
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'GOCNHAKIM_IG_TESTS' ) ) {
	exit;
}

class GOCNHAKIM_THREADS_Apify {

	const ACTOR     = 'socialscrapers~threads-scraper';
	const MAX_LIMIT = 200;

	/**
	 * Reads the newest posts of a Threads account.
	 *
	 * @param string $token    Apify API token.
	 * @param string $username Threads username, or a threads.com or threads.net profile link.
	 * @param int    $limit    Maximum posts to read (1 to 200).
	 * @return array|WP_Error Array with 'posts' (mapped posts, newest first) and 'read' (posts the actor returned).
	 */
	public static function fetch_posts( $token, $username, $limit ) {
		$username = self::parse_username( $username );
		if ( '' === $username ) {
			return new WP_Error( 'gocnhakim_threads_username', __( 'The Threads username is not valid.', 'gocnhakim-instagram-sync' ) );
		}
		$limit = max( 1, min( self::MAX_LIMIT, (int) $limit ) );

		$raw_items = GOCNHAKIM_IG_Apify::run_actor(
			self::ACTOR,
			$token,
			array(
				'usernames'           => array( $username ),
				'maxPostsPerProfile'  => $limit,
				'includeReplies'      => false,
			)
		);
		if ( is_wp_error( $raw_items ) ) {
			return $raw_items;
		}

		$posts = array();
		$read  = 0;
		foreach ( $raw_items as $raw ) {
			// The same dataset also holds one "profile" item for the account. Only posts are used.
			if ( ! is_array( $raw ) || ! isset( $raw['dataType'] ) || 'post' !== $raw['dataType'] ) {
				continue;
			}
			++$read;
			$post = self::map_post( $raw, $username );
			if ( null !== $post ) {
				$posts[] = $post;
			}
		}

		return array(
			'posts' => $posts,
			'read'  => $read,
		);
	}

	/**
	 * Turns what the shop owner typed into a Threads username. Accepts "nasa", "@nasa", or a profile link such as
	 * https://www.threads.net/@nasa or threads.com/@nasa/.
	 *
	 * @param string $input Text from the settings field.
	 * @return string Username, or '' when the text is not a valid username or link.
	 */
	public static function parse_username( $input ) {
		$value = trim( (string) $input );
		if ( '' === $value ) {
			return '';
		}

		if ( preg_match( '#threads\.(?:net|com)/@([A-Za-z0-9._]+)#i', $value, $m ) ) {
			return $m[1];
		}

		$name = ltrim( (string) preg_replace( '/\s+/', '', $value ), '@' );
		return preg_match( '/^[A-Za-z0-9._]{1,30}$/', $name ) ? $name : '';
	}

	/**
	 * Maps one post item to the sync's post shape.
	 *
	 * @param array  $raw      Post item from the dataset (dataType "post").
	 * @param string $username The account being read.
	 * @return array|null Null when the item is not a usable post of this account.
	 */
	public static function map_post( array $raw, $username ) {
		$id = isset( $raw['id'] ) && is_scalar( $raw['id'] ) ? (string) $raw['id'] : '';
		if ( '' === $id ) {
			return null;
		}

		$author = isset( $raw['author']['username'] ) && is_string( $raw['author']['username'] ) ? $raw['author']['username'] : '';
		if ( '' === $author || 0 !== strcasecmp( $author, (string) $username ) ) {
			return null; // Another account's post.
		}
		if ( ! empty( $raw['repostedPost'] ) ) {
			return null; // A repost of someone else's post.
		}

		$reply_to = isset( $raw['replyToUsername'] ) && is_string( $raw['replyToUsername'] ) ? $raw['replyToUsername'] : '';
		if ( ! empty( $raw['isReply'] ) && '' !== $reply_to && 0 !== strcasecmp( $reply_to, (string) $username ) ) {
			return null; // A reply under someone else's post.
		}

		$media = array();
		if ( isset( $raw['media'] ) && is_array( $raw['media'] ) ) {
			foreach ( $raw['media'] as $node ) {
				if ( ! is_array( $node ) ) {
					continue;
				}
				$type  = isset( $node['type'] ) && is_string( $node['type'] ) ? strtolower( $node['type'] ) : '';
				$url   = isset( $node['url'] ) && is_string( $node['url'] ) ? $node['url'] : '';
				$thumb = isset( $node['thumbnailUrl'] ) && is_string( $node['thumbnailUrl'] ) ? $node['thumbnailUrl'] : '';
				if ( '' === $url ) {
					continue;
				}
				if ( 'image' === $type ) {
					$media[] = array(
						'media_type'    => 'IMAGE',
						'media_url'     => $url,
						'thumbnail_url' => $url,
					);
				} elseif ( 'video' === $type ) {
					$media[] = array(
						'media_type'    => 'VIDEO',
						'media_url'     => $url,
						'thumbnail_url' => $thumb,
					);
				}
			}
		}
		if ( ! $media ) {
			return null; // Text only: no photo for the product.
		}

		$post = array(
			'id'        => $id,
			'caption'   => isset( $raw['text'] ) && is_string( $raw['text'] ) ? $raw['text'] : '',
			'permalink' => isset( $raw['url'] ) && is_string( $raw['url'] ) ? $raw['url'] : '',
			'timestamp' => isset( $raw['createdAt'] ) && is_string( $raw['createdAt'] ) ? $raw['createdAt'] : '',
		);

		if ( count( $media ) > 1 ) {
			$children = array();
			foreach ( $media as $index => $node ) {
				$node['id'] = $id . '-' . $index;
				$children[] = $node;
			}
			$post['media_type']    = 'CAROUSEL_ALBUM';
			$post['media_url']     = $media[0]['media_url'];
			$post['thumbnail_url'] = $media[0]['thumbnail_url'];
			$post['children']      = array( 'data' => $children );
		} else {
			$post['media_type']    = $media[0]['media_type'];
			$post['media_url']     = $media[0]['media_url'];
			$post['thumbnail_url'] = $media[0]['thumbnail_url'];
		}

		return $post;
	}
}
