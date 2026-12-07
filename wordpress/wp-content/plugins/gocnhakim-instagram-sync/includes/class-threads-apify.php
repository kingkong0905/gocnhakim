<?php
/**
 * Reads Threads posts with the Apify actor futurizerush/meta-threads-scraper.
 *
 * It uses the same Apify token as the Instagram scraper, and needs no Meta app. The actor reads public profiles from
 * threads.com (threads.net links work too). Apify bills each returned post.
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

	const ACTOR     = 'futurizerush~meta-threads-scraper';
	const MIN_LIMIT = 10; // The actor reads at least 10 posts per account.
	const MAX_LIMIT = 200;

	/**
	 * Turns the items of an actor run into posts: the rows of the account's own posts that can become products.
	 *
	 * @param array  $raw_items The dataset items of the run.
	 * @param string $username  The account being read.
	 * @param int    $limit     The number of posts asked for.
	 * @return array Array with 'posts' (mapped posts, in the order of the rows), 'read' (post rows in the dataset),
	 *               'limit' and 'dropped' (post rows left out, counted by media_type).
	 */
	public static function collect_posts( array $raw_items, $username, $limit ) {
		$limit = self::effective_limit( $limit );

		$posts   = array();
		$read    = 0;
		$dropped = array(); // Post rows that could not be made into products, counted by media_type.
		foreach ( $raw_items as $raw ) {
			// The dataset also holds a "profile" row for the account, and rows from other tabs. Only posts count.
			if ( ! is_array( $raw ) || ! self::is_post_row( $raw ) ) {
				continue;
			}
			++$read;
			$post = self::map_post( $raw, $username );
			if ( null !== $post ) {
				$posts[] = $post;
				continue;
			}
			$type             = strtolower( self::text_field( $raw, 'media_type' ) );
			$type             = '' === $type ? '(none)' : $type;
			$dropped[ $type ] = isset( $dropped[ $type ] ) ? $dropped[ $type ] + 1 : 1;
		}

		return array(
			'posts'   => $posts,
			'read'    => $read,
			'limit'   => $limit,
			'dropped' => $dropped,
		);
	}

	/**
	 * The input sent to the actor: the newest posts of one account, up to the limit.
	 *
	 * @param string $username Threads username.
	 * @param int    $limit    Posts to ask for.
	 * @return array
	 */
	public static function request_input( $username, $limit ) {
		return array(
			'mode'      => 'user',
			'usernames' => array( (string) $username ),
			'max_posts' => self::effective_limit( $limit ),
		);
	}

	/**
	 * Keeps a limit between MIN_LIMIT and MAX_LIMIT, the range the actor accepts.
	 *
	 * @param mixed $limit Limit from the settings.
	 * @return int
	 */
	public static function effective_limit( $limit ) {
		return max( self::MIN_LIMIT, min( self::MAX_LIMIT, (int) $limit ) );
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
	 * Maps one post row to the sync's post shape.
	 *
	 * @param array  $raw      Post row from the dataset (record_type "post").
	 * @param string $username The account being read.
	 * @return array|null Null when the row is not a usable post of this account.
	 */
	public static function map_post( array $raw, $username ) {
		if ( ! self::is_post_row( $raw ) ) {
			return null;
		}

		$id = self::text_field( $raw, 'post_code' );
		if ( '' === $id ) {
			return null;
		}

		$author = self::text_field( $raw, 'username' );
		if ( '' === $author || 0 !== strcasecmp( $author, (string) $username ) ) {
			return null; // Another account's post.
		}
		if ( ! empty( $raw['is_repost'] ) || '' !== self::text_field( $raw, 'reposted_by_username' ) ) {
			return null; // A repost of someone else's post.
		}

		$reply_to = self::text_field( $raw, 'reply_to_username' );
		if ( ! empty( $raw['is_reply'] ) && '' !== $reply_to && 0 !== strcasecmp( $reply_to, (string) $username ) ) {
			return null; // A reply under someone else's post.
		}

		$media = self::media_items( $raw );
		if ( ! $media ) {
			return null; // Text only: no photo for the product.
		}

		$post = array(
			'id'        => $id,
			'caption'   => self::text_field( $raw, 'text_content' ),
			'permalink' => self::text_field( $raw, 'post_url' ),
			'timestamp' => self::text_field( $raw, 'created_at' ),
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

	/**
	 * True for a post row from the author's posts tab. Reposts and replies come from other tabs.
	 *
	 * @param array $raw Row from the dataset.
	 * @return bool
	 */
	private static function is_post_row( array $raw ) {
		$tab = self::text_field( $raw, 'source_tab' );
		return isset( $raw['record_type'] ) && 'post' === $raw['record_type'] && in_array( $tab, array( '', 'posts' ), true );
	}

	/**
	 * The photos and videos of a post, in order. A carousel lists its items in media_urls, with a kind for each entry.
	 * A single photo or video is in media_url, and a single video's cover is in video_cover_url.
	 *
	 * @param array $raw Post row from the dataset.
	 * @return array[] Each entry has media_type (IMAGE or VIDEO), media_url and thumbnail_url.
	 */
	private static function media_items( array $raw ) {
		$urls  = isset( $raw['media_urls'] ) && is_array( $raw['media_urls'] ) ? array_values( $raw['media_urls'] ) : array();
		$kinds = isset( $raw['media_url_types'] ) && is_array( $raw['media_url_types'] ) ? array_values( $raw['media_url_types'] ) : array();

		if ( $urls ) {
			$media = array();
			foreach ( $urls as $index => $url ) {
				$url  = is_string( $url ) ? $url : '';
				$kind = isset( $kinds[ $index ] ) && is_string( $kinds[ $index ] ) ? $kinds[ $index ] : '';
				if ( '' === $url ) {
					continue;
				}
				// Without media_url_types (user mode) a .mp4 is a video and any other URL is a photo.
				if ( 'video' === $kind || ( '' === $kind && self::is_video_url( $url ) ) ) {
					$media[] = self::media_node( 'VIDEO', $url, self::cover_beside( $urls, $kinds, $index ) );
				} elseif ( 'photo' === $kind || '' === $kind ) {
					$media[] = self::media_node( 'IMAGE', $url, $url );
				}
				// A video_cover entry is used as its video's thumbnail, never as an item of its own.
			}
			if ( $media ) {
				return $media;
			}
		}

		$url = self::text_field( $raw, 'media_url' );
		if ( '' === $url ) {
			return array();
		}
		$type = strtolower( self::text_field( $raw, 'media_type' ) );
		// In user mode a carousel comes as media_type "carousel" with only its first image in media_url, so it is kept as a photo.
		if ( 'photo' === $type || 'carousel' === $type ) {
			return array( self::media_node( 'IMAGE', $url, $url ) );
		}
		if ( 'video' === $type ) {
			return array( self::media_node( 'VIDEO', $url, self::text_field( $raw, 'video_cover_url' ) ) );
		}
		return array(); // A GIF, a text post, or anything else that is not a photo or video.
	}

	/**
	 * True when a URL points to a video file (.mp4 or .mov). Used only when the row gives no media_url_types.
	 *
	 * @param string $url Media URL.
	 * @return bool
	 */
	private static function is_video_url( $url ) {
		return 1 === preg_match( '/\.(mp4|mov)(\?|$)/i', (string) $url );
	}

	/**
	 * The cover image of the video at $index: the video_cover entry right after it, or right before it.
	 *
	 * @param array $urls  Entries of media_urls.
	 * @param array $kinds Entries of media_url_types.
	 * @param int   $index Position of the video.
	 * @return string Cover URL, or '' when there is none.
	 */
	private static function cover_beside( array $urls, array $kinds, $index ) {
		foreach ( array( $index + 1, $index - 1 ) as $near ) {
			if ( isset( $urls[ $near ], $kinds[ $near ] ) && is_string( $urls[ $near ] ) && 'video_cover' === $kinds[ $near ] ) {
				return $urls[ $near ];
			}
		}
		return '';
	}

	/**
	 * @param string $media_type IMAGE or VIDEO.
	 * @param string $url        The photo or video.
	 * @param string $thumbnail  The photo itself, or the video's cover.
	 * @return array
	 */
	private static function media_node( $media_type, $url, $thumbnail ) {
		return array(
			'media_type'    => $media_type,
			'media_url'     => $url,
			'thumbnail_url' => $thumbnail,
		);
	}

	/**
	 * @param array  $raw Row from the dataset.
	 * @param string $key Field name.
	 * @return string The field's value, or '' when it is missing, null or not text.
	 */
	private static function text_field( array $raw, $key ) {
		return isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) ? $raw[ $key ] : '';
	}
}
