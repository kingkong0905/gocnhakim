<?php
/**
 * Cloudflare R2: stores product photos in an R2 bucket and serves them from the bucket's public domain.
 *
 * Each photo is uploaded once during the Instagram sync, with every size WordPress made of it. The attachment is then
 * marked as uploaded and its URLs point to the public domain. The WordPress copy stays in the media library and is used
 * when R2 is off or the upload failed. "Resync" uploads every product photo again, in background batches.
 *
 * @package gocnhakim_instagram_sync
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'GOCNHAKIM_IG_TESTS' ) ) {
	exit;
}

class GOCNHAKIM_IG_R2 {

	const UPLOADED_META = '_r2_uploaded';
	const FILES_META    = '_r2_files'; // Local file (relative to uploads) => object name in R2.
	const QUEUE_OPTION  = 'gocnhakim_r2_resync_queue';
	const RESULT_OPTION = 'gocnhakim_r2_resync_result';
	const BATCH_HOOK    = 'gocnhakim_r2_resync_batch';
	const BATCH_SIZE    = 10;
	const LAST_ERROR_OPTION = 'gocnhakim_r2_last_error';

	/**
	 * Hooks that serve the R2 URL when R2 is enabled, and the background resync.
	 */
	public static function init() {
		add_filter( 'wp_get_attachment_url', array( __CLASS__, 'filter_url' ), 10, 2 );
		add_filter( 'wp_get_attachment_image_src', array( __CLASS__, 'filter_image_src' ), 10, 2 );
		add_filter( 'wp_calculate_image_srcset', array( __CLASS__, 'filter_srcset' ), 10, 5 );
		add_action( self::BATCH_HOOK, array( __CLASS__, 'run_batch' ) );
		// Saving a product or a blog post uploads its photos at the end of the request. The block editor sets the
		// featured image after the post is saved, so the end of the request is the first point where it is known.
		add_action( 'woocommerce_new_product', array( __CLASS__, 'queue_post_images' ) );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'queue_post_images' ) );
		add_action( 'save_post_post', array( __CLASS__, 'queue_post_images' ) );
		add_action( 'shutdown', array( __CLASS__, 'upload_queued_post_images' ) );
	}

	/**
	 * @param array $settings Plugin settings.
	 * @return bool True when R2 is on and every connection setting is filled in.
	 */
	public static function enabled( array $settings ) {
		foreach ( array( 'r2_account_id', 'r2_access_key_id', 'r2_secret_access_key', 'r2_bucket', 'r2_public_url' ) as $key ) {
			if ( '' === trim( (string) ( isset( $settings[ $key ] ) ? $settings[ $key ] : '' ) ) ) {
				return false;
			}
		}
		return ! empty( $settings['r2_enabled'] );
	}

	/**
	 * Uploads the attachment's files once. Photos already uploaded are skipped.
	 *
	 * @param int   $attachment_id Attachment ID.
	 * @param array $settings      Plugin settings.
	 * @return string|WP_Error|null '' when uploaded now or before, WP_Error on failure, null when R2 is off.
	 */
	public static function ensure_uploaded( $attachment_id, array $settings ) {
		if ( ! self::enabled( $settings ) ) {
			return null;
		}
		if ( self::is_uploaded( $attachment_id ) ) {
			return '';
		}

		$result = self::upload_attachment( (int) $attachment_id, $settings );
		return is_wp_error( $result ) ? $result : '';
	}

	/**
	 * Uploads every file of the attachment (the original and each size) and marks it as uploaded.
	 *
	 * @param int   $attachment_id Attachment ID.
	 * @param array $settings      Plugin settings.
	 * @return true|WP_Error
	 */
	public static function upload_attachment( $attachment_id, array $settings ) {
		$files = self::files_of( $attachment_id );
		if ( empty( $files ) ) {
			return new WP_Error( 'gocnhakim_r2_file', __( 'The image file is missing from the media library.', 'gocnhakim-instagram-sync' ) );
		}

		$upload  = wp_upload_dir();
		$basedir = $upload['basedir'];
		$main    = $files[0];
		$stem    = pathinfo( $main, PATHINFO_FILENAME );
		$base    = self::file_base( (int) $attachment_id );

		$mapping = array();
		foreach ( $files as $relative ) {
			$path = $basedir . '/' . $relative;
			if ( ! is_readable( $path ) ) {
				/* translators: %s: file name inside the uploads folder */
				return new WP_Error( 'gocnhakim_r2_file', sprintf( __( 'The file %s is missing from the media library.', 'gocnhakim-instagram-sync' ), $relative ) );
			}

			$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local media file.
			if ( false === $contents ) {
				return new WP_Error( 'gocnhakim_r2_file', __( 'Could not read the image file.', 'gocnhakim-instagram-sync' ) );
			}

			// The original and each size keep WordPress' naming, with the product name in place of the file name.
			$suffix = $relative === $main ? '' : substr( pathinfo( $relative, PATHINFO_FILENAME ), strlen( $stem ) );
			$dir    = dirname( $relative );
			$dir    = '.' === $dir ? '' : $dir . '/';

			$webp = self::to_webp( $path );
			if ( null !== $webp ) {
				$contents = $webp;
				$ext      = 'webp';
				$mime     = 'image/webp';
			} else {
				$ext  = strtolower( pathinfo( $relative, PATHINFO_EXTENSION ) );
				$type = wp_check_filetype( $relative );
				$mime = $type['type'] ? $type['type'] : 'application/octet-stream';
			}

			$target = $dir . $base . $suffix . '.' . $ext;
			$result = self::put_object( $settings, 'uploads/' . $target, $contents, $mime );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$mapping[ $relative ] = $target;
		}

		update_post_meta( $attachment_id, self::FILES_META, $mapping );
		update_post_meta( $attachment_id, self::UPLOADED_META, '1' );
		return true;
	}

	/**
	 * File name for the photos of an attachment: the product (or post) name, slugified, and the attachment ID so two
	 * photos with the same name do not clash. Example: bo-hoa-cam-tu-cau-xanh-pastel-4321.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	private static function file_base( $attachment_id ) {
		$title    = '';
		$products = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'numberposts'    => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'   => '_thumbnail_id',
						'value' => (string) $attachment_id,
					),
					array(
						'key'     => '_product_image_gallery',
						'value'   => '(^|,)' . (int) $attachment_id . '(,|$)',
						'compare' => 'REGEXP',
					),
				),
			)
		);
		if ( $products ) {
			$title = get_the_title( $products[0] );
		}
		if ( '' === $title ) {
			$posts = get_posts(
				array(
					'post_type'     => 'post',
					'post_status'   => 'any',
					'numberposts'   => 1,
					'fields'        => 'ids',
					'no_found_rows' => true,
					'meta_key'      => '_thumbnail_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one lookup per photo.
					'meta_value'    => (string) $attachment_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
				)
			);
			if ( $posts ) {
				$title = get_the_title( $posts[0] );
			}
		}
		if ( '' === $title ) {
			$title = get_the_title( $attachment_id );
		}

		$slug = sanitize_title( $title );
		return ( '' !== $slug ? $slug : 'bo-hoa' ) . '-' . (int) $attachment_id;
	}

	/**
	 * The photo as WebP (quality 82). Null when it cannot be converted, so the original is uploaded.
	 *
	 * @param string $path Local file.
	 * @return string|null File bytes.
	 */
	private static function to_webp( $path ) {
		if ( ! function_exists( 'imagewebp' ) ) {
			return null;
		}

		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$im  = null;
		if ( 'jpg' === $ext || 'jpeg' === $ext ) {
			$im = @imagecreatefromjpeg( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a broken file is handled below.
		} elseif ( 'png' === $ext ) {
			$im = @imagecreatefrompng( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- as above.
			if ( $im ) {
				imagepalettetotruecolor( $im );
				imagealphablending( $im, true );
				imagesavealpha( $im, true );
			}
		} elseif ( 'gif' === $ext ) {
			$im = @imagecreatefromgif( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- as above.
		}
		if ( ! $im ) {
			return null;
		}

		ob_start();
		imagewebp( $im, null, 82 );
		$bytes = ob_get_clean();
		return is_string( $bytes ) && '' !== $bytes ? $bytes : null;
	}

	/**
	 * Checks the account, access key and bucket with a small list request. Returns true, or WP_Error.
	 *
	 * @param array $settings Plugin settings.
	 * @return true|WP_Error
	 */
	public static function check( array $settings ) {
		$request  = self::signed_request( $settings, 'GET', '', '', '', 'max-keys=1' );
		$response = wp_remote_get(
			$request['url'],
			array(
				'timeout' => 30,
				'headers' => $request['headers'],
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'gocnhakim_r2_http', __( 'Could not reach Cloudflare R2.', 'gocnhakim-instagram-sync' ) );
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error( 'gocnhakim_r2_access', self::error_message( wp_remote_retrieve_body( $response ), __( 'R2 rejected the account ID, access key or bucket.', 'gocnhakim-instagram-sync' ) ) );
		}
		return true;
	}

	/**
	 * Starts the resync: every product photo is queued and uploaded again, in batches. Returns the number queued.
	 *
	 * @return int
	 */
	public static function start_resync() {
		$ids = self::product_attachment_ids();
		update_option( self::QUEUE_OPTION, $ids, false );
		update_option(
			self::RESULT_OPTION,
			array(
				'total'  => count( $ids ),
				'done'   => 0,
				'failed' => 0,
				'errors' => array(),
			),
			false
		);
		if ( $ids ) {
			self::schedule( 0 );
		}
		return count( $ids );
	}

	/**
	 * Uploads the next batch of the queue, then schedules the next one.
	 */
	public static function run_batch() {
		$queue    = (array) get_option( self::QUEUE_OPTION, array() );
		$settings = GOCNHAKIM_IG_Settings::get();
		if ( empty( $queue ) ) {
			return;
		}
		if ( ! self::enabled( $settings ) ) {
			// R2 was turned off: the queue is dropped, and the page says so.
			delete_option( self::QUEUE_OPTION );
			return;
		}

		$result = self::status_result();
		$batch  = array_splice( $queue, 0, self::BATCH_SIZE );
		foreach ( $batch as $attachment_id ) {
			$outcome = self::upload_attachment( (int) $attachment_id, $settings );
			if ( is_wp_error( $outcome ) ) {
				++$result['failed'];
				$result['errors'][] = get_the_title( (int) $attachment_id ) . ': ' . $outcome->get_error_message();
				$result['errors']   = array_slice( $result['errors'], -10 );
			} else {
				++$result['done'];
			}
		}

		update_option( self::QUEUE_OPTION, array_values( $queue ), false );
		update_option( self::RESULT_OPTION, $result, false );
		if ( ! empty( $queue ) ) {
			self::schedule( 30 );
		}
	}

	/**
	 * Progress of the resync, for the settings page.
	 *
	 * @return array{waiting:int,total:int,done:int,failed:int,errors:string[]}
	 */
	public static function status() {
		$result = self::status_result();
		return array_merge(
			$result,
			array(
				'waiting' => count( (array) get_option( self::QUEUE_OPTION, array() ) ),
			)
		);
	}

	/**
	 * Checks the signature code against the AWS example from its documentation. Used by the unit tests.
	 *
	 * @param string   $method       HTTP method.
	 * @param string   $path         Path, starting with "/".
	 * @param string   $query        Query string, sorted and encoded.
	 * @param array    $headers      Headers to sign, lowercase names.
	 * @param string   $payload_hash Hex SHA-256 of the body.
	 * @param string   $access_key   Access key ID.
	 * @param string   $secret_key   Secret access key.
	 * @param string   $amz_date     Time as YYYYMMDDTHHMMSSZ.
	 * @param string   $region       Region ("auto" for R2).
	 * @param string   $service      Service ("s3" for R2).
	 * @return string Authorization header value.
	 */
	public static function sign_v4( $method, $path, $query, array $headers, $payload_hash, $access_key, $secret_key, $amz_date, $region, $service ) {
		$headers = array_change_key_case( $headers, CASE_LOWER );
		ksort( $headers );

		$canonical_headers = '';
		foreach ( $headers as $name => $value ) {
			$canonical_headers .= $name . ':' . trim( (string) $value ) . "\n";
		}
		$signed_headers    = implode( ';', array_keys( $headers ) );
		$canonical_request = implode( "\n", array( $method, $path, $query, $canonical_headers, $signed_headers, $payload_hash ) );

		$date           = substr( $amz_date, 0, 8 );
		$scope          = $date . '/' . $region . '/' . $service . '/aws4_request';
		$string_to_sign = "AWS4-HMAC-SHA256\n" . $amz_date . "\n" . $scope . "\n" . hash( 'sha256', $canonical_request );

		$k_date    = hash_hmac( 'sha256', $date, 'AWS4' . $secret_key, true );
		$k_region  = hash_hmac( 'sha256', $region, $k_date, true );
		$k_service = hash_hmac( 'sha256', $service, $k_region, true );
		$k_signing = hash_hmac( 'sha256', 'aws4_request', $k_service, true );
		$signature = hash_hmac( 'sha256', $string_to_sign, $k_signing );

		return 'AWS4-HMAC-SHA256 Credential=' . $access_key . '/' . $scope . ', SignedHeaders=' . $signed_headers . ', Signature=' . $signature;
	}

	/**
	 * URL and headers for one request to the bucket.
	 *
	 * @param array  $settings     Plugin settings.
	 * @param string $method       HTTP method.
	 * @param string $key          Object key, may contain "/". Empty for the bucket itself.
	 * @param string $body         Request body.
	 * @param string $content_type Content type of the body, or empty.
	 * @param string $query        Query string.
	 * @return array{url:string,headers:array<string,string>}
	 */
	private static function signed_request( array $settings, $method, $key, $body, $content_type, $query = '' ) {
		$host = $settings['r2_account_id'] . '.r2.cloudflarestorage.com';
		$path = '/' . rawurlencode( $settings['r2_bucket'] );
		if ( '' !== $key ) {
			$path .= '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $key ) ) );
		}

		$amz_date     = gmdate( 'Ymd\THis\Z' );
		$payload_hash = hash( 'sha256', (string) $body );

		$sign_headers = array(
			'host'                 => $host,
			'x-amz-content-sha256' => $payload_hash,
			'x-amz-date'           => $amz_date,
		);
		if ( '' !== $content_type ) {
			$sign_headers['content-type'] = $content_type;
		}

		$request_headers = array(
			'Authorization'        => self::sign_v4( $method, $path, $query, $sign_headers, $payload_hash, $settings['r2_access_key_id'], $settings['r2_secret_access_key'], $amz_date, 'auto', 's3' ),
			'x-amz-content-sha256' => $payload_hash,
			'x-amz-date'           => $amz_date,
		);
		if ( '' !== $content_type ) {
			$request_headers['Content-Type'] = $content_type;
		}

		return array(
			'url'     => 'https://' . $host . $path . ( '' !== $query ? '?' . $query : '' ),
			'headers' => $request_headers,
		);
	}

	/**
	 * @param array  $settings     Plugin settings.
	 * @param string $key          Object key, for example uploads/2026/12/photo.jpg.
	 * @param string $contents     File bytes.
	 * @param string $content_type MIME type.
	 * @return true|WP_Error
	 */
	private static function put_object( array $settings, $key, $contents, $content_type ) {
		$request  = self::signed_request( $settings, 'PUT', $key, $contents, $content_type );
		$response = wp_remote_request(
			$request['url'],
			array(
				'method'  => 'PUT',
				'timeout' => 60,
				'headers' => $request['headers'],
				'body'    => $contents,
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'gocnhakim_r2_http', __( 'Could not upload the image to Cloudflare R2.', 'gocnhakim-instagram-sync' ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code > 299 ) {
			return new WP_Error( 'gocnhakim_r2_upload', self::error_message( wp_remote_retrieve_body( $response ), __( 'R2 did not accept the image.', 'gocnhakim-instagram-sync' ) ) );
		}
		return true;
	}

	/**
	 * Files of an attachment, relative to the uploads folder: the original and each size.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string[]
	 */
	private static function files_of( $attachment_id ) {
		$main = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
		if ( '' === $main ) {
			return array();
		}

		$dir   = dirname( $main );
		$files = array( $main );
		$meta  = wp_get_attachment_metadata( $attachment_id );
		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$files[] = ( '.' === $dir ? '' : $dir . '/' ) . $size['file'];
				}
			}
		}
		return array_values( array_unique( $files ) );
	}

	/**
	 * Every product photo: the main photo and the gallery of each product.
	 *
	 * @return int[]
	 */
	private static function product_attachment_ids() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return array();
		}

		$ids      = array();
		$products = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'numberposts'    => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		foreach ( $products as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue;
			}
			$ids[] = (int) $product->get_image_id();
			foreach ( $product->get_gallery_image_ids() as $gallery_id ) {
				$ids[] = (int) $gallery_id;
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Products and posts saved in this request. Their photos are uploaded by upload_queued_post_images().
	 *
	 * @var int[]
	 */
	private static $queued_posts = array();

	/**
	 * Remembers a saved product or post for the end of the request.
	 *
	 * @param int $post_id Product or post ID.
	 */
	public static function queue_post_images( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id > 0 && ! in_array( $post_id, self::$queued_posts, true ) ) {
			self::$queued_posts[] = $post_id;
		}
	}

	/**
	 * Uploads the photos of the products and posts saved in this request. Runs on shutdown.
	 */
	public static function upload_queued_post_images() {
		$ids                = self::$queued_posts;
		self::$queued_posts = array();
		foreach ( $ids as $post_id ) {
			self::upload_post_images( $post_id );
		}
	}

	/**
	 * Uploads the photos of a product or blog post when it is saved, so they are on R2 straight away.
	 *
	 * @param int $post_id Product or post ID.
	 */
	public static function upload_post_images( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		$settings = GOCNHAKIM_IG_Settings::get();
		if ( ! self::enabled( $settings ) ) {
			return;
		}

		$failed = false;
		foreach ( self::attachments_of( $post_id ) as $attachment_id ) {
			$result = self::ensure_uploaded( $attachment_id, $settings );
			if ( is_wp_error( $result ) ) {
				$failed = true;
				update_option(
					self::LAST_ERROR_OPTION,
					array(
						'time'    => time(),
						'message' => get_the_title( $post_id ) . ': ' . $result->get_error_message(),
					),
					false
				);
			}
		}
		if ( ! $failed ) {
			delete_option( self::LAST_ERROR_OPTION );
		}
	}

	/**
	 * Last failed upload when a product or post was saved, or an empty array.
	 *
	 * @return array{time?:int,message?:string}
	 */
	public static function last_error() {
		$error = get_option( self::LAST_ERROR_OPTION, array() );
		return is_array( $error ) ? $error : array();
	}

	/**
	 * The photos of a product (main and gallery) or of a blog post (featured image).
	 *
	 * @param int $post_id Product or post ID.
	 * @return int[]
	 */
	private static function attachments_of( $post_id ) {
		$ids = array();
		if ( 'product' === get_post_type( $post_id ) ) {
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $post_id ) : null;
			if ( $product ) {
				$ids[] = (int) $product->get_image_id();
				foreach ( $product->get_gallery_image_ids() as $gallery_id ) {
					$ids[] = (int) $gallery_id;
				}
			}
		} else {
			$ids[] = (int) get_post_thumbnail_id( $post_id );
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * @return array{total:int,done:int,failed:int,errors:string[]}
	 */
	private static function status_result() {
		$result = get_option(
			self::RESULT_OPTION,
			array(
				'total'  => 0,
				'done'   => 0,
				'failed' => 0,
				'errors' => array(),
			)
		);
		return is_array( $result ) ? array_merge( array( 'total' => 0, 'done' => 0, 'failed' => 0, 'errors' => array() ), $result ) : array( 'total' => 0, 'done' => 0, 'failed' => 0, 'errors' => array() );
	}

	/**
	 * @param int $delay Seconds from now.
	 */
	private static function schedule( $delay ) {
		if ( ! wp_next_scheduled( self::BATCH_HOOK ) ) {
			wp_schedule_single_event( time() + (int) $delay, self::BATCH_HOOK );
		}
	}

	/**
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	private static function is_uploaded( $attachment_id ) {
		return '1' === (string) get_post_meta( $attachment_id, self::UPLOADED_META, true );
	}

	/**
	 * The R2 URL of a file in the uploads folder, when R2 is on and the photo was uploaded.
	 *
	 * @param string $url           Local URL.
	 * @param int    $attachment_id Attachment ID.
	 * @return string
	 */
	private static function public_url_for( $url, $attachment_id ) {
		$settings = GOCNHAKIM_IG_Settings::get();
		if ( '' === (string) $url || ! self::enabled( $settings ) || ! self::is_uploaded( (int) $attachment_id ) ) {
			return (string) $url;
		}

		$upload = wp_upload_dir();
		$base   = untrailingslashit( $upload['baseurl'] ) . '/';
		if ( 0 !== strpos( $url, $base ) ) {
			return (string) $url;
		}
		$relative = substr( $url, strlen( $base ) );
		$mapping  = get_post_meta( (int) $attachment_id, self::FILES_META, true );
		$target   = is_array( $mapping ) && isset( $mapping[ $relative ] ) ? $mapping[ $relative ] : $relative; // Photos uploaded before the names changed keep theirs.
		return rtrim( (string) $settings['r2_public_url'], '/' ) . '/uploads/' . $target;
	}

	/**
	 * @param string $url           URL.
	 * @param int    $attachment_id Attachment ID.
	 * @return string
	 */
	public static function filter_url( $url, $attachment_id ) {
		return self::public_url_for( $url, (int) $attachment_id );
	}

	/**
	 * @param array|false $image         Image data: URL, width, height, resized.
	 * @param int         $attachment_id Attachment ID.
	 * @return array|false
	 */
	public static function filter_image_src( $image, $attachment_id ) {
		if ( ! is_array( $image ) || empty( $image ) ) {
			return $image;
		}
		$image[0] = self::public_url_for( $image[0], (int) $attachment_id );
		return $image;
	}

	/**
	 * @param array|mixed $sources       Sources for the srcset.
	 * @param array       $size_array    Requested width and height.
	 * @param string      $image_src     Default source.
	 * @param array       $image_meta    Attachment metadata.
	 * @param int         $attachment_id Attachment ID.
	 * @return array|mixed
	 */
	public static function filter_srcset( $sources, $size_array, $image_src, $image_meta, $attachment_id ) {
		if ( ! is_array( $sources ) ) {
			return $sources;
		}
		foreach ( $sources as $width => $source ) {
			if ( isset( $source['url'] ) ) {
				$sources[ $width ]['url'] = self::public_url_for( $source['url'], (int) $attachment_id );
			}
		}
		return $sources;
	}

	/**
	 * @param string $body     Response body from R2 (XML).
	 * @param string $fallback Message when R2 gives no error code.
	 * @return string
	 */
	private static function error_message( $body, $fallback ) {
		if ( preg_match( '#<Code>([^<]+)</Code>#', (string) $body, $match ) ) {
			return $fallback . ' (' . $match[1] . ')';
		}
		return $fallback;
	}
}
